import '../../core/api_client.dart';
import '../../core/parsing.dart';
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
  Future<UserSubscription> redeemCode(String code) async {
    final body = await _client.post(
      '/activation-codes/redeem',
      body: {'code': code.trim()},
    );
    return UserSubscription.fromJson(body);
  }

  @override
  Future<PaymentRecord> submitPayment({
    required int planId,
    int? discountId,
    required PaymentMethod method,
    required String payerIdentifier,
    required String transactionReference,
    required String amount,
    required DateTime transactionDate,
  }) async {
    final body = await _client.post(
      '/payments',
      body: {
        'plan_id': planId,
        'discount_id': ?discountId,
        'method': method.apiValue,
        'payer_identifier': payerIdentifier.trim(),
        'transaction_reference': transactionReference.trim(),
        'amount': amount.trim(),
        'transaction_date': formatDateYdm(transactionDate),
      },
    );
    return PaymentRecord.fromJson(body);
  }
}
