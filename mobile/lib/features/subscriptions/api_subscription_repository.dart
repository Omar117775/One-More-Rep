import '../../core/api_client.dart';
import '../../core/parsing.dart';
import '../../data/contract/plan_codes_contract.dart';
import '../../data/repositories/pagination_helper.dart';
import 'subscription.dart';
import 'subscription_repository.dart';

/// Backend-backed [SubscriptionRepository] (`/subscription`, `/payments`,
/// `/receipts`, `/discounts`, `/activation-codes/redeem`).
class ApiSubscriptionRepository implements SubscriptionRepository {
  ApiSubscriptionRepository(this._client);

  final ApiClient _client;

  @override
  Future<SubscriptionOverview> overview() async =>
      SubscriptionOverview.fromJson(await _client.get('/subscription'));

  @override
  Future<List<PaymentRecord>> payments() async => mapList(
    await fetchAllPageEntries(_client, '/payments'),
    PaymentRecord.fromJson,
  );

  @override
  Future<PaymentRecord> payment(int id) async =>
      PaymentRecord.fromJson(await _client.get('/payments/$id'));

  @override
  Future<List<Receipt>> receipts() async => mapList(
    await fetchAllPageEntries(_client, '/receipts'),
    Receipt.fromJson,
  );

  @override
  Future<Receipt> receipt(int id) async =>
      Receipt.fromJson(await _client.get('/receipts/$id'));

  @override
  Future<List<AvailableDiscount>> discounts() async {
    final body = await _client.get('/discounts');
    return mapList(
      body is Map ? body['data'] : body,
      AvailableDiscount.fromJson,
    );
  }

  @override
  Future<ServicePlanCatalog> servicePlans(Object? coachId) async =>
      ServicePlanCatalog.fromJson(
        await _client.get('/trainee/coaches/$coachId/service-plans'),
      );

  @override
  Future<RedeemResult> redeemCode(String code) async {
    final body = await _client.post(
      '/activation-codes/redeem',
      body: {'code': normalizeActivationCodeInput(code)},
    );
    return RedeemResult.fromJson(body);
  }
}
