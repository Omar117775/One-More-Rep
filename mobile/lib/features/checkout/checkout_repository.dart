import '../../core/api_client.dart';
import '../subscriptions/subscription.dart';
import 'checkout_models.dart';

/// Checkout endpoints (`/checkout/quote`, `/checkout`, `/payments/{id}`).
/// Throws `ApiException`; the backend owns every price and status.
abstract class CheckoutRepository {
  /// POST /checkout/quote. Nothing is stored. A bad voucher is 422
  /// `voucher_invalid` (one generic message).
  Future<CheckoutQuote> quote(CheckoutTarget target, {String? voucherCode});

  /// POST /checkout. The same [idempotencyKey] replays the same payment.
  Future<CheckoutResponse> checkout(
    CheckoutTarget target, {
    String? voucherCode,
    PaymentMethod? method,
    required String idempotencyKey,
  });

  /// GET /payments/{id}.
  Future<PaymentRecord> payment(int id);

  /// POST /payments/{id}/cancel (owner; pending gateway checkout only).
  /// 409 `payment_not_cancelable` otherwise.
  Future<PaymentRecord> cancel(int id);
}

class ApiCheckoutRepository implements CheckoutRepository {
  ApiCheckoutRepository(this._client);

  final ApiClient _client;

  Map<String, Object> _body(CheckoutTarget target, String? voucherCode) => {
    ...target.toJson(),
    if (voucherCode != null && voucherCode.trim().isNotEmpty)
      'voucher_code': voucherCode.trim(),
  };

  @override
  Future<CheckoutQuote> quote(
    CheckoutTarget target, {
    String? voucherCode,
  }) async => CheckoutQuote.fromJson(
    await _client.post('/checkout/quote', body: _body(target, voucherCode)),
  );

  @override
  Future<CheckoutResponse> checkout(
    CheckoutTarget target, {
    String? voucherCode,
    PaymentMethod? method,
    required String idempotencyKey,
  }) async => CheckoutResponse.fromJson(
    await _client.post(
      '/checkout',
      body: {
        ..._body(target, voucherCode),
        'method': ?method?.apiValue,
        'idempotency_key': idempotencyKey,
      },
    ),
  );

  @override
  Future<PaymentRecord> payment(int id) async =>
      PaymentRecord.fromJson(await _client.get('/payments/$id'));

  @override
  Future<PaymentRecord> cancel(int id) async =>
      PaymentRecord.fromJson(await _client.post('/payments/$id/cancel'));
}
