import 'package:mobile/core/api_exception.dart';
import 'package:mobile/features/checkout/checkout_models.dart';
import 'package:mobile/features/checkout/checkout_repository.dart';

/// Plays the backend for checkout widget tests: it quotes, applies vouchers
/// and completes test payments exactly like the server contract, so the UI
/// under test only ever displays what this fake "decides".
class FakeCheckoutRepository implements CheckoutRepository {
  FakeCheckoutRepository({
    this.priceMinor = 50000,
    this.currency = 'EGP',
    this.testMode = true,
    this.methods = const ['card'],
  });

  int priceMinor;
  String currency;
  bool testMode;
  List<String> methods;

  /// Voucher code -> percent in basis points.
  Map<String, int> vouchers = {'SAVE15': 1500, 'FREE100': 10000};

  ApiException? quoteError;
  ApiException? checkoutError;
  ApiException? mockError;

  /// Status `POST /checkout` answers with for a paid quote.
  String paidCheckoutStatus = 'pending';

  /// Remaining declines before a success is accepted (each decline keeps the
  /// payment pending).
  final quoteCalls = <String?>[];
  final checkoutKeys = <String>[];
  final checkoutBodies = <Map<String, Object?>>[];
  final mockOutcomes = <MockOutcome>[];

  CheckoutQuote _quote(String? code) {
    final error = quoteError;
    if (error != null) throw error;
    int? bp;
    if (code != null && code.isNotEmpty) {
      bp = vouchers[code];
      if (bp == null) {
        throw const ApiException.server(
          message: 'invalid',
          statusCode: 422,
          code: 'voucher_invalid',
        );
      }
    }
    final discount = bp == null ? 0 : priceMinor * bp ~/ 10000;
    final finalMinor = priceMinor - discount;
    return CheckoutQuote(
      planId: 1,
      priceMinor: priceMinor,
      voucher: bp == null ? null : AppliedVoucher(code: code!, percentBp: bp),
      discountMinor: discount,
      finalMinor: finalMinor,
      currency: currency,
      paymentRequired: finalMinor > 0,
      methods: finalMinor > 0 ? methods : const [],
      testMode: testMode,
    );
  }

  @override
  Future<CheckoutQuote> quote({
    required int planId,
    int? relationshipId,
    String? service,
    String? voucherCode,
  }) async {
    quoteCalls.add(voucherCode);
    return _quote(voucherCode);
  }

  @override
  Future<CheckoutResult> checkout({
    required int planId,
    required String idempotencyKey,
    int? relationshipId,
    String? service,
    String? voucherCode,
    String? method,
  }) async {
    checkoutKeys.add(idempotencyKey);
    checkoutBodies.add({
      'plan_id': planId,
      'relationship_id': relationshipId,
      'service': service,
      'voucher_code': voucherCode,
      'method': method,
    });
    final error = checkoutError;
    if (error != null) throw error;
    final quote = _quote(voucherCode);
    if (quote.finalMinor == 0) {
      return const CheckoutResult(
        status: 'activated',
        paymentId: 70,
        receiptNumber: 'OMR-2026-000070',
      );
    }
    return CheckoutResult(
      status: paidCheckoutStatus,
      paymentId: 77,
      checkoutUrl: 'mock://pay/77',
      testMode: true,
    );
  }

  @override
  Future<CheckoutPayment> mockComplete(
    int paymentId,
    MockOutcome outcome,
  ) async {
    mockOutcomes.add(outcome);
    final error = mockError;
    if (error != null) throw error;
    if (outcome == MockOutcome.success) {
      return const CheckoutPayment(
        status: 'paid',
        receiptNumber: 'OMR-2026-000077',
      );
    }
    return const CheckoutPayment(
      status: 'pending',
      failureReason: 'last_attempt_declined',
    );
  }

  @override
  Future<CheckoutPayment> payment(int paymentId) async =>
      const CheckoutPayment(status: 'pending');
}
