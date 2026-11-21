import 'subscription.dart';

/// Source of truth for subscription, payment, receipt and activation-code
/// data. Backed by the Laravel API; all pricing, discount and entitlement
/// decisions stay server-side.
abstract class SubscriptionRepository {
  Future<SubscriptionOverview> overview();

  Future<List<PaymentRecord>> payments();

  /// `GET /payments/{id}` (includes `refunds[]`).
  Future<PaymentRecord> payment(int id);

  Future<List<Receipt>> receipts();

  Future<Receipt> receipt(int id);

  Future<List<AvailableDiscount>> discounts();

  /// `GET /trainee/coaches/{coach}/service-plans`.
  Future<ServicePlanCatalog> servicePlans(Object? coachId);

  /// Redeems an activation code; returns the created subscription (platform
  /// code) or service entitlement (service code). Throws `ApiException`
  /// (422 generic / 429 throttled) on failure.
  Future<RedeemResult> redeemCode(String code);
}
