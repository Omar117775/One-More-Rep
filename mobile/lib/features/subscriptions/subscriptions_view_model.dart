import 'package:flutter/foundation.dart';

import '../../core/api_exception.dart';
import 'subscription.dart';
import 'subscription_repository.dart';

enum SubscriptionsStatus { loading, error, ready }

/// Outcome of an activation-code redemption. Failures are intentionally
/// coarse: the backend answers every invalid/expired/used code with the same
/// generic 422 so codes cannot be probed.
enum RedeemOutcome { success, invalid, throttled, network, failed }

/// Outcome of a manual payment submission.
class PaymentSubmitResult {
  const PaymentSubmitResult.success(this.record)
    : errorMessage = null,
      throttled = false;

  const PaymentSubmitResult.failure({this.errorMessage, this.throttled = false})
    : record = null;

  final PaymentRecord? record;

  /// Server validation text (422) when available.
  final String? errorMessage;
  final bool throttled;

  bool get ok => record != null;
}

/// Loads and mutates subscription state. Nothing here decides prices,
/// entitlement or code validity: the backend owns all of it, and the screen
/// simply re-fetches the status after each mutation.
class SubscriptionsViewModel extends ChangeNotifier {
  SubscriptionsViewModel({required this._repository});

  final SubscriptionRepository _repository;

  SubscriptionsStatus status = SubscriptionsStatus.loading;
  String? errorMessage;

  SubscriptionOverview? overview;
  List<PaymentRecord> payments = const [];
  List<Receipt> receipts = const [];
  List<AvailableDiscount> discounts = const [];

  bool _busy = false;
  bool get busy => _busy;

  List<SubscriptionPlan> get plans => overview?.availablePlans ?? const [];

  Future<void> load() async {
    final keepReady = status == SubscriptionsStatus.ready;
    if (!keepReady) {
      status = SubscriptionsStatus.loading;
      notifyListeners();
    }
    try {
      final results = await Future.wait<Object>([
        _repository.overview(),
        _repository.payments(),
        _repository.receipts(),
        _loadDiscounts(),
      ]);
      overview = results[0] as SubscriptionOverview;
      payments = results[1] as List<PaymentRecord>;
      receipts = results[2] as List<Receipt>;
      discounts = results[3] as List<AvailableDiscount>;
      errorMessage = null;
      status = SubscriptionsStatus.ready;
    } on ApiException catch (error) {
      errorMessage = error.message;
      if (!keepReady) status = SubscriptionsStatus.error;
    } catch (_) {
      errorMessage = null;
      if (!keepReady) status = SubscriptionsStatus.error;
    }
    notifyListeners();
  }

  /// Discounts only enrich the payment form; failing to load them must not
  /// block the whole screen.
  Future<List<AvailableDiscount>> _loadDiscounts() async {
    try {
      return await _repository.discounts();
    } on ApiException {
      return const [];
    }
  }

  Future<RedeemOutcome> redeem(String code) async {
    if (_busy) return RedeemOutcome.failed;
    _busy = true;
    notifyListeners();
    try {
      await _repository.redeemCode(code);
      _busy = false;
      await load();
      return RedeemOutcome.success;
    } on ApiException catch (error) {
      _busy = false;
      notifyListeners();
      if (error.isNetwork) return RedeemOutcome.network;
      if (error.isRateLimited) return RedeemOutcome.throttled;
      if (error.isValidation) return RedeemOutcome.invalid;
      return RedeemOutcome.failed;
    } catch (_) {
      _busy = false;
      notifyListeners();
      return RedeemOutcome.failed;
    }
  }

  Future<PaymentSubmitResult> submitPayment({
    required int planId,
    int? discountId,
    required PaymentMethod method,
    required String payerIdentifier,
    required String transactionReference,
    required String amount,
    required DateTime transactionDate,
  }) async {
    if (_busy) return const PaymentSubmitResult.failure();
    _busy = true;
    notifyListeners();
    try {
      final record = await _repository.submitPayment(
        planId: planId,
        discountId: discountId,
        method: method,
        payerIdentifier: payerIdentifier,
        transactionReference: transactionReference,
        amount: amount,
        transactionDate: transactionDate,
      );
      _busy = false;
      payments = [record, ...payments];
      notifyListeners();
      return PaymentSubmitResult.success(record);
    } on ApiException catch (error) {
      _busy = false;
      notifyListeners();
      return PaymentSubmitResult.failure(
        errorMessage: error.isValidation ? error.firstFieldError : null,
        throttled: error.isRateLimited,
      );
    } catch (_) {
      _busy = false;
      notifyListeners();
      return const PaymentSubmitResult.failure();
    }
  }
}
