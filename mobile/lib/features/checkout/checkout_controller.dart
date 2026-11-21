import 'package:flutter/foundation.dart';

import '../../core/api_exception.dart';
import '../../core/legal_links.dart';
import '../../core/uuid.dart';
import '../subscriptions/subscription.dart';
import 'checkout_models.dart';
import 'checkout_repository.dart';

enum CheckoutPhase { loading, ready, submitting, pending, success, closed }

/// Why the last action did not go through. The backend decides all of them.
enum CheckoutIssue {
  none,
  voucherInvalid,
  unavailable,
  gateway,
  network,
  throttled,
  conflict,
  forbidden,
  retired,
  generic,
}

typedef CheckoutPollDelay = Future<void> Function(Duration duration);

/// Drives one checkout attempt: quote, voucher, method, pay, external
/// browser, status polling. Success is ONLY ever set from a backend answer
/// (`activated` from POST /checkout or a settled status from GET
/// /payments/{id}); returning from the browser proves nothing.
class CheckoutController extends ChangeNotifier {
  CheckoutController({
    required this.repository,
    required this.target,
    this.onSuccess,
    this.launcher,
    CheckoutPollDelay? delay,
    String Function()? newKey,
    this.maxPolls = 20,
  }) : _delay = delay ?? Future<void>.delayed,
       _newKey = newKey ?? generateUuidV4;

  final CheckoutRepository repository;
  final CheckoutTarget target;

  /// Called once when the backend confirms the purchase.
  final VoidCallback? onSuccess;
  final int maxPolls;

  final ExternalUrlLauncher? launcher;
  final CheckoutPollDelay _delay;
  final String Function() _newKey;

  CheckoutPhase phase = CheckoutPhase.loading;
  CheckoutIssue issue = CheckoutIssue.none;
  CheckoutQuote? quote;
  PaymentMethod? method;

  /// True while a voucher quote is in flight.
  bool applying = false;

  /// True while a status request is in flight.
  bool checking = false;

  /// The last status check failed to reach the server.
  bool statusUnreachable = false;

  /// Polling stopped after [maxPolls]; the user can still check manually.
  bool pollingPaused = false;
  bool launchFailed = false;

  /// True while a cancel request is in flight.
  bool canceling = false;

  /// The last cancel attempt did not go through (shown on the pending card).
  CheckoutIssue cancelIssue = CheckoutIssue.none;

  /// Backend reports the last attempt was declined; the payment is still
  /// pending and the user may retry inside the same checkout.
  bool lastAttemptDeclined = false;

  int? paymentId;
  String? checkoutUrl;
  PaymentStatus? closedStatus;
  String? receiptNumber;

  /// A checkout attempt keeps ONE key until its inputs change or it closes,
  /// so a retry after a network error can never create a second payment.
  String? _key;
  String? get idempotencyKey => _key;

  String? _voucher;
  String? get voucherCode => _voucher;

  int _generation = 0;
  bool _disposed = false;

  @override
  void dispose() {
    _disposed = true;
    _generation++;
    super.dispose();
  }

  void _notify() {
    if (!_disposed) notifyListeners();
  }

  /// Loads the base quote (no voucher).
  Future<void> load() async {
    phase = CheckoutPhase.loading;
    issue = CheckoutIssue.none;
    _notify();
    await _requote(code: _voucher);
    if (_disposed) return;
    if (issue == CheckoutIssue.voucherInvalid && quote == null) {
      // The voucher died while the checkout was closed: quote without it.
      await _requote();
      if (_disposed) return;
      issue = CheckoutIssue.voucherInvalid;
    }
    phase = CheckoutPhase.ready;
    _notify();
  }

  Future<void> _requote({String? code}) async {
    try {
      final next = await repository.quote(target, voucherCode: code);
      if (_disposed) return;
      quote = next;
      _voucher = next.voucher?.code;
      _pickMethod(next);
    } on ApiException catch (error) {
      if (_disposed) return;
      issue = _issueOf(error);
      if (issue == CheckoutIssue.voucherInvalid) _voucher = null;
    } catch (_) {
      if (_disposed) return;
      issue = CheckoutIssue.generic;
    }
  }

  void _pickMethod(CheckoutQuote next) {
    if (method != null && next.methods.contains(method)) return;
    method = next.methods.isEmpty ? null : next.methods.first;
  }

  /// Quotes with [code]. An invalid voucher keeps the current quote and
  /// shows the single generic error.
  Future<void> applyVoucher(String code) async {
    final trimmed = code.trim();
    if (trimmed.isEmpty || applying || phase != CheckoutPhase.ready) return;
    applying = true;
    issue = CheckoutIssue.none;
    _notify();
    final previous = quote;
    await _requote(code: trimmed);
    if (_disposed) return;
    if (issue != CheckoutIssue.none) {
      quote = previous;
      _voucher = previous?.voucher?.code;
    } else {
      _key = null; // purchase changed: never replay the old key
    }
    applying = false;
    _notify();
  }

  Future<void> removeVoucher() async {
    if (_voucher == null || applying) return;
    applying = true;
    issue = CheckoutIssue.none;
    _voucher = null;
    _key = null;
    _notify();
    await _requote();
    if (_disposed) return;
    applying = false;
    _notify();
  }

  void selectMethod(PaymentMethod value) {
    if (method == value) return;
    method = value;
    _key = null;
    _notify();
  }

  /// Pays (or activates when nothing is due). A repeated call after a network
  /// error reuses the same idempotency key.
  Future<void> submit() async {
    final current = quote;
    if (current == null || phase != CheckoutPhase.ready) return;
    final free = current.isFree;
    if (!free && method == null) return;
    final key = _key ??= _newKey();
    phase = CheckoutPhase.submitting;
    issue = CheckoutIssue.none;
    launchFailed = false;
    _notify();
    try {
      final response = await repository.checkout(
        target,
        voucherCode: _voucher,
        method: free ? null : method,
        idempotencyKey: key,
      );
      if (_disposed) return;
      switch (response) {
        case CheckoutActivated():
          receiptNumber = response.receiptNumber;
          paymentId = response.paymentId;
          _succeed();
        case CheckoutClosed():
          paymentId = response.paymentId;
          _close(response.status);
        case CheckoutPending():
          paymentId = response.paymentId;
          checkoutUrl = response.checkoutUrl;
          phase = CheckoutPhase.pending;
          pollingPaused = false;
          statusUnreachable = false;
          _notify();
          await _open();
          _startPolling();
      }
    } on ApiException catch (error) {
      if (_disposed) return;
      issue = _issueOf(error);
      // Only a network failure may be retried with the same key. Everything
      // else is a definite answer, so the next attempt starts fresh.
      if (issue != CheckoutIssue.network && issue != CheckoutIssue.throttled) {
        _key = null;
      }
      if (issue == CheckoutIssue.voucherInvalid) {
        _voucher = null;
        await _requote();
      }
      phase = CheckoutPhase.ready;
      _notify();
    } catch (_) {
      if (_disposed) return;
      issue = CheckoutIssue.generic;
      _key = null;
      phase = CheckoutPhase.ready;
      _notify();
    }
  }

  /// Opens the Paymob page in the external browser.
  Future<void> _open() async {
    final url = checkoutUrl;
    if (url == null) return;
    var launched = false;
    try {
      launched = await (launcher ?? externalUrlLauncher)(Uri.parse(url));
    } catch (_) {
      launched = false;
    }
    launchFailed = !launched;
    _notify();
  }

  Future<void> openPaymentPage() => _open();

  /// After a closed (failed / expired / canceled) checkout: back to the
  /// summary with a NEW idempotency key.
  Future<void> retry() async {
    _key = null;
    paymentId = null;
    checkoutUrl = null;
    closedStatus = null;
    pollingPaused = false;
    _generation++;
    await load();
  }

  /// Cancels the pending gateway checkout. The backend decides: 200 closes it
  /// as canceled; 409 `payment_not_cancelable` means it already changed, so
  /// the status is refreshed instead of assumed.
  Future<void> cancelCheckout() async {
    final id = paymentId;
    if (id == null || phase != CheckoutPhase.pending || canceling) return;
    canceling = true;
    cancelIssue = CheckoutIssue.none;
    _notify();
    try {
      final record = await repository.cancel(id);
      if (_disposed) return;
      canceling = false;
      if (record.status.isSettled) {
        receiptNumber = record.receiptNumber ?? receiptNumber;
        _succeed();
      } else {
        _close(
          record.status.isClosedUnpaid ? record.status : PaymentStatus.canceled,
        );
      }
    } on ApiException catch (error) {
      if (_disposed) return;
      canceling = false;
      if (error.code == 'payment_not_cancelable' || error.statusCode == 409) {
        _notify();
        await _check();
        if (_disposed) return;
        if (phase == CheckoutPhase.pending) {
          cancelIssue = CheckoutIssue.conflict;
          _notify();
        }
      } else {
        cancelIssue = _issueOf(error);
        _notify();
      }
    } catch (_) {
      if (_disposed) return;
      canceling = false;
      cancelIssue = CheckoutIssue.generic;
      _notify();
    }
  }

  /// Manual "I've completed payment" action and app-resume hook.
  Future<void> checkNow() async {
    if (phase != CheckoutPhase.pending) return;
    _generation++;
    pollingPaused = false;
    await _check();
    if (phase == CheckoutPhase.pending) _startPolling();
  }

  void onAppResumed() {
    if (phase == CheckoutPhase.pending) checkNow();
  }

  Duration _interval(int attempt) => Duration(
    seconds: attempt < 5
        ? 2
        : attempt < 10
        ? 4
        : 8,
  );

  void _startPolling() {
    final generation = ++_generation;
    _poll(generation);
  }

  Future<void> _poll(int generation) async {
    var attempt = 0;
    while (!_disposed &&
        generation == _generation &&
        phase == CheckoutPhase.pending &&
        attempt < maxPolls) {
      await _delay(_interval(attempt));
      if (_disposed || generation != _generation) return;
      await _check();
      attempt++;
    }
    if (!_disposed &&
        generation == _generation &&
        phase == CheckoutPhase.pending) {
      pollingPaused = true;
      _notify();
    }
  }

  Future<void> _check() async {
    final id = paymentId;
    if (id == null || checking) return;
    checking = true;
    _notify();
    try {
      final record = await repository.payment(id);
      if (_disposed) return;
      statusUnreachable = false;
      checking = false;
      lastAttemptDeclined =
          !record.status.isSettled &&
          !record.status.isClosedUnpaid &&
          record.failureReason == 'last_attempt_declined';
      if (record.status.isSettled) {
        receiptNumber = record.receiptNumber ?? receiptNumber;
        _succeed();
      } else if (record.status.isClosedUnpaid) {
        _close(record.status);
      } else {
        _notify();
      }
    } catch (_) {
      if (_disposed) return;
      checking = false;
      statusUnreachable = true;
      _notify();
    }
  }

  void _succeed() {
    if (phase == CheckoutPhase.success) return;
    _generation++;
    phase = CheckoutPhase.success;
    _key = null;
    _notify();
    onSuccess?.call();
  }

  void _close(PaymentStatus status) {
    _generation++;
    closedStatus = status;
    phase = CheckoutPhase.closed;
    _key = null; // a closed checkout needs a new key
    _notify();
  }

  CheckoutIssue _issueOf(ApiException error) {
    if (error.isNetwork) return CheckoutIssue.network;
    return switch (error.code) {
      'voucher_invalid' => CheckoutIssue.voucherInvalid,
      'payments_unavailable' => CheckoutIssue.unavailable,
      'gateway_error' => CheckoutIssue.gateway,
      'too_many_requests' => CheckoutIssue.throttled,
      'idempotency_key_reused' || 'checkout_conflict' => CheckoutIssue.conflict,
      'manual_payments_retired' || 'issuance_retired' => CheckoutIssue.retired,
      _ => switch (error.statusCode) {
        410 => CheckoutIssue.retired,
        429 => CheckoutIssue.throttled,
        503 => CheckoutIssue.unavailable,
        502 => CheckoutIssue.gateway,
        403 => CheckoutIssue.forbidden,
        _ => CheckoutIssue.generic,
      },
    };
  }
}
