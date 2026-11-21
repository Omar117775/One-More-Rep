import 'package:mobile/core/api_exception.dart';
import 'package:mobile/features/subscriptions/subscription.dart';
import 'package:mobile/features/subscriptions/subscription_repository.dart';

/// In-memory [SubscriptionRepository] for widget/view-model tests only.
class FakeSubscriptionRepository implements SubscriptionRepository {
  FakeSubscriptionRepository({SubscriptionOverview? overview})
    : overviewToReturn = overview ?? sampleOverview();

  SubscriptionOverview overviewToReturn;
  List<PaymentRecord> paymentsToReturn = [];
  List<Receipt> receiptsToReturn = [];
  List<AvailableDiscount> discountsToReturn = [];

  /// When set, [redeemCode] throws it.
  ApiException? redeemError;
  int redeemCalls = 0;
  String? lastRedeemedCode;

  /// Overview returned after a successful redeem.
  SubscriptionOverview? overviewAfterRedeem;

  @override
  Future<SubscriptionOverview> overview() async => overviewToReturn;

  @override
  Future<List<PaymentRecord>> payments() async => paymentsToReturn;

  @override
  Future<PaymentRecord> payment(int id) async =>
      paymentsToReturn.firstWhere((p) => p.id == id);

  @override
  Future<List<Receipt>> receipts() async => receiptsToReturn;

  @override
  Future<Receipt> receipt(int id) async =>
      receiptsToReturn.firstWhere((r) => r.id == id);

  @override
  Future<List<AvailableDiscount>> discounts() async => discountsToReturn;

  @override
  Future<RedeemResult> redeemCode(String code) async {
    redeemCalls++;
    lastRedeemedCode = code;
    final error = redeemError;
    if (error != null) throw error;
    final service = serviceRedeemResult;
    if (service != null) return service;
    if (overviewAfterRedeem != null) overviewToReturn = overviewAfterRedeem!;
    return PlatformRedeemResult(overviewToReturn.current!);
  }

  /// When set, [redeemCode] returns this service entitlement result.
  RedeemResult? serviceRedeemResult;

  ServicePlanCatalog? catalogToReturn;
  Object? lastServicePlansCoach;
  int? lastRelationshipId;

  @override
  Future<ServicePlanCatalog> servicePlans(Object? coachId) async {
    lastServicePlansCoach = coachId;
    return catalogToReturn ??
        (throw StateError('no catalog configured for the fake'));
  }
}

SubscriptionOverview sampleOverview({
  bool hasAccess = false,
  String? currentStatus,
  DateTime? endsAt,
  List<Map<String, dynamic>> history = const [],
}) {
  return SubscriptionOverview.fromJson({
    'data': {
      'account_type': 'trainee',
      'has_access': hasAccess,
      'current': currentStatus == null
          ? null
          : {
              'id': 1,
              'plan_name': 'Monthly',
              'duration_unit': 'month',
              'duration_value': 1,
              'status': currentStatus,
              'starts_at': DateTime.now()
                  .toUtc()
                  .subtract(const Duration(days: 10))
                  .toIso8601String(),
              'ends_at':
                  (endsAt ??
                          DateTime.now().toUtc().add(const Duration(days: 20)))
                      .toIso8601String(),
            },
      'history': history,
      'available_plans': [
        {
          'id': 7,
          'name': 'Monthly',
          'description': 'Full access',
          'duration_unit': 'month',
          'duration_value': 1,
          'price_minor': 65050,
          'currency': 'EGP',
        },
      ],
    },
  });
}
