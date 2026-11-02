import 'subscription.dart';

/// Source of truth for subscription, payment, receipt and activation-code
/// data. Backed by the Laravel API; all pricing, discount and entitlement
/// decisions stay server-side.
abstract class SubscriptionRepository {
  Future<SubscriptionOverview> overview();

  Future<List<PaymentRecord>> payments();

  Future<List<Receipt>> receipts();

  Future<Receipt> receipt(int id);

  Future<List<AvailableDiscount>> discounts();

  /// Redeems an activation code; returns the created subscription. Throws
  /// `ApiException` (422 generic / 429 throttled) on failure.
  Future<UserSubscription> redeemCode(String code);

  /// Submits a manual payment for review. Prices are computed by the server;
  /// [amount] is only what the payer reports having paid (major units).
  Future<PaymentRecord> submitPayment({
    required int planId,
    int? discountId,
    required PaymentMethod method,
    required String payerIdentifier,
    required String transactionReference,
    required String amount,
    required DateTime transactionDate,
  });
}
