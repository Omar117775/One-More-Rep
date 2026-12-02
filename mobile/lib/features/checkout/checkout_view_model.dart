import 'package:flutter/foundation.dart';

import '../../core/uuid.dart';
import 'checkout_models.dart';
import 'checkout_repository.dart';

enum CheckoutPhase {
  /// First quote in flight.
  loading,

  /// Quote shown; the user can apply a voucher or confirm.
  ready,

  /// `POST /checkout` in flight.
  submitting,

  /// Server created a pending test payment; waiting for the simulate step.
  awaitingTestPayment,

  /// `POST /payments/{id}/mock/complete` in flight.
  simulating,

  /// The server confirmed the purchase (activated / paid).
  succeeded,

  /// The first quote failed (retry offered).
  loadFailed,
}

/// Drives one checkout. It only relays server decisions: amounts, voucher
/// validity and payment status all come from the API; nothing is computed or
/// assumed here.
class CheckoutViewModel extends ChangeNotifier {
  CheckoutViewModel({
    required this.repository,
    required this.planId,
    this.relationshipId,
    this.service,
    String Function()? newIdempotencyKey,
  }) : _newKey = newIdempotencyKey ?? generateUuidV4;

  final CheckoutRepository repository;
  final int planId;
  final int? relationshipId;

  /// `workout` | `nutrition` for coach service plans; null for platform plans.
  final String? service;
  final String Function() _newKey;

  CheckoutPhase _phase = CheckoutPhase.loading;
  CheckoutQuote? _quote;
  CheckoutFailure? _loadFailure;
  CheckoutFailure? _voucherFailure;
  CheckoutFailure? _actionFailure;
  bool _voucherBusy = false;
  bool _declined = false;
  bool _paymentsUnavailable = false;
  int? _paymentId;
  String? _receiptNumber;
  String? _voucherCode;
  String? _idempotencyKey;
  bool _disposed = false;

  CheckoutPhase get phase => _phase;
  CheckoutQuote? get quote => _quote;
  CheckoutFailure? get loadFailure => _loadFailure;

  /// Why the last voucher attempt was rejected (the previous quote stays).
  CheckoutFailure? get voucherFailure => _voucherFailure;

  /// Failure of the last confirm / simulate step.
  CheckoutFailure? get actionFailure => _actionFailure;
  bool get voucherBusy => _voucherBusy;

  /// The last simulated payment was declined; it can be retried.
  bool get declined => _declined;
  int? get paymentId => _paymentId;
  String? get receiptNumber => _receiptNumber;
  String? get idempotencyKey => _idempotencyKey;

  /// The server said payments are unavailable, or a quote needs a payment
  /// this app cannot take (no test method offered).
  bool get paymentsUnavailable {
    if (_paymentsUnavailable) return true;
    final quote = _quote;
    return quote != null && !quote.isFree && !quote.canPayWithMock;
  }

  bool get busy =>
      _voucherBusy ||
      _phase == CheckoutPhase.loading ||
      _phase == CheckoutPhase.submitting ||
      _phase == CheckoutPhase.simulating;

  void _notify() {
    if (!_disposed) notifyListeners();
  }

  @override
  void dispose() {
    _disposed = true;
    super.dispose();
  }

  Future<void> load() async {
    _phase = CheckoutPhase.loading;
    _loadFailure = null;
    _notify();
    try {
      _quote = await _quoteFor(null);
      _voucherCode = null;
      _phase = CheckoutPhase.ready;
    } catch (error) {
      final failure = CheckoutFailure.from(error);
      if (failure.kind == CheckoutFailureKind.paymentsUnavailable) {
        _paymentsUnavailable = true;
      }
      _loadFailure = failure;
      _phase = CheckoutPhase.loadFailed;
    }
    _notify();
  }

  Future<CheckoutQuote> _quoteFor(String? code) => repository.quote(
    planId: planId,
    relationshipId: relationshipId,
    service: service,
    voucherCode: code,
  );

  /// Re-quotes with [code]. On rejection the previous quote stays and
  /// [voucherFailure] explains why. Returns whether it was applied.
  Future<bool> applyVoucher(String code) async {
    final trimmed = code.trim();
    if (trimmed.isEmpty || busy) return false;
    _voucherBusy = true;
    _voucherFailure = null;
    _actionFailure = null;
    _notify();
    var applied = false;
    try {
      final quote = await _quoteFor(trimmed);
      if (quote.voucher == null) {
        // The server did not apply any voucher: never show it as applied.
        _voucherFailure = const CheckoutFailure(
          CheckoutFailureKind.voucherInvalid,
        );
      } else {
        _quote = quote;
        _voucherCode = trimmed;
        _idempotencyKey = null;
        applied = true;
      }
    } catch (error) {
      _voucherFailure = CheckoutFailure.from(error);
      if (_voucherFailure!.kind == CheckoutFailureKind.paymentsUnavailable) {
        _paymentsUnavailable = true;
      }
    }
    _voucherBusy = false;
    _notify();
    return applied;
  }

  /// Drops the voucher and re-quotes without it.
  Future<void> removeVoucher() async {
    if (busy) return;
    _voucherBusy = true;
    _voucherFailure = null;
    _actionFailure = null;
    _notify();
    try {
      _quote = await _quoteFor(null);
      _voucherCode = null;
      _idempotencyKey = null;
    } catch (error) {
      _voucherFailure = CheckoutFailure.from(error);
    }
    _voucherBusy = false;
    _notify();
  }

  /// Confirms the purchase. Free: activated by the server. Otherwise the
  /// server creates a pending test payment, completed by [simulate].
  Future<void> submit() async {
    final quote = _quote;
    if (quote == null || busy || paymentsUnavailable) return;
    _phase = CheckoutPhase.submitting;
    _actionFailure = null;
    _declined = false;
    _notify();
    // One key per attempt on the same quote: a retry after a network error
    // is safe, a changed quote or a terminal failure gets a new key.
    final key = _idempotencyKey ??= _newKey();
    try {
      final result = await repository.checkout(
        planId: planId,
        relationshipId: relationshipId,
        service: service,
        voucherCode: _voucherCode,
        method: quote.isFree ? null : quote.paymentMethod,
        idempotencyKey: key,
      );
      _paymentId = result.paymentId;
      _receiptNumber = result.receiptNumber;
      if (result.activated) {
        _phase = CheckoutPhase.succeeded;
      } else if (result.pending && quote.canPayWithMock) {
        _phase = CheckoutPhase.awaitingTestPayment;
      } else if (result.pending) {
        _paymentsUnavailable = true;
        _phase = CheckoutPhase.ready;
      } else {
        // failed | expired | canceled (or anything unknown): start over.
        _idempotencyKey = null;
        _actionFailure = const CheckoutFailure(CheckoutFailureKind.other);
        _phase = CheckoutPhase.ready;
      }
    } catch (error) {
      final failure = CheckoutFailure.from(error);
      if (failure.kind == CheckoutFailureKind.conflict) _idempotencyKey = null;
      if (failure.kind == CheckoutFailureKind.paymentsUnavailable) {
        _paymentsUnavailable = true;
      }
      _actionFailure = failure;
      _phase = CheckoutPhase.ready;
    }
    _notify();
  }

  /// Completes the pending test payment with [outcome]. Success is only what
  /// the server reports (`paid`); a decline leaves the payment pending.
  Future<void> simulate(MockOutcome outcome) async {
    final id = _paymentId;
    if (id == null || _phase != CheckoutPhase.awaitingTestPayment) return;
    _phase = CheckoutPhase.simulating;
    _actionFailure = null;
    _declined = false;
    _notify();
    try {
      _applyPayment(await repository.mockComplete(id, outcome));
    } catch (error) {
      final failure = CheckoutFailure.from(error);
      _phase = CheckoutPhase.awaitingTestPayment;
      _actionFailure = failure;
      // 409: it is no longer pending (e.g. the first answer was lost). Ask
      // the server where the payment stands instead of guessing.
      if (failure.kind == CheckoutFailureKind.other ||
          failure.kind == CheckoutFailureKind.conflict) {
        try {
          _applyPayment(await repository.payment(id));
        } catch (_) {
          // Keep the original failure.
        }
      }
    }
    _notify();
  }

  void _applyPayment(CheckoutPayment payment) {
    if (payment.succeeded) {
      _receiptNumber = payment.receiptNumber ?? _receiptNumber;
      _phase = CheckoutPhase.succeeded;
      _actionFailure = null;
    } else if (payment.pending) {
      _declined = payment.declined;
      _phase = CheckoutPhase.awaitingTestPayment;
    } else {
      // failed | expired | canceled: a new attempt needs a new key.
      _idempotencyKey = null;
      _paymentId = null;
      _actionFailure = const CheckoutFailure(CheckoutFailureKind.other);
      _phase = CheckoutPhase.ready;
    }
  }
}
