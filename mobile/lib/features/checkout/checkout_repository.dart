import '../../core/api_client.dart';
import 'checkout_models.dart';

/// Server-side checkout: quote, checkout and the test-mode payment steps. All
/// pricing, voucher and payment decisions are the backend's.
abstract class CheckoutRepository {
  /// `POST /checkout/quote`.
  Future<CheckoutQuote> quote({
    required int planId,
    int? relationshipId,
    String? service,
    String? voucherCode,
  });

  /// `POST /checkout`. [method] is sent only when the quote needs a payment.
  Future<CheckoutResult> checkout({
    required int planId,
    required String idempotencyKey,
    int? relationshipId,
    String? service,
    String? voucherCode,
    String? method,
  });

  /// `POST /payments/{id}/mock/complete` (test mode only).
  Future<CheckoutPayment> mockComplete(int paymentId, MockOutcome outcome);

  /// `GET /payments/{id}`.
  Future<CheckoutPayment> payment(int paymentId);
}

class ApiCheckoutRepository implements CheckoutRepository {
  ApiCheckoutRepository(this._client);

  final ApiClient _client;

  Map<String, Object?> _body({
    required int planId,
    int? relationshipId,
    String? service,
    String? voucherCode,
  }) => {
    'plan_id': planId,
    'relationship_id': ?relationshipId,
    'service': ?service,
    if (voucherCode != null && voucherCode.trim().isNotEmpty)
      'voucher_code': voucherCode.trim(),
  };

  @override
  Future<CheckoutQuote> quote({
    required int planId,
    int? relationshipId,
    String? service,
    String? voucherCode,
  }) async => CheckoutQuote.fromJson(
    await _client.post(
      '/checkout/quote',
      body: _body(
        planId: planId,
        relationshipId: relationshipId,
        service: service,
        voucherCode: voucherCode,
      ),
    ),
  );

  @override
  Future<CheckoutResult> checkout({
    required int planId,
    required String idempotencyKey,
    int? relationshipId,
    String? service,
    String? voucherCode,
    String? method,
  }) async => CheckoutResult.fromJson(
    await _client.post(
      '/checkout',
      body: {
        ..._body(
          planId: planId,
          relationshipId: relationshipId,
          service: service,
          voucherCode: voucherCode,
        ),
        'method': ?method,
        'idempotency_key': idempotencyKey,
      },
    ),
  );

  @override
  Future<CheckoutPayment> mockComplete(
    int paymentId,
    MockOutcome outcome,
  ) async => CheckoutPayment.fromJson(
    await _client.post(
      '/payments/$paymentId/mock/complete',
      body: {'outcome': outcome.wire},
    ),
  );

  @override
  Future<CheckoutPayment> payment(int paymentId) async =>
      CheckoutPayment.fromJson(await _client.get('/payments/$paymentId'));
}
