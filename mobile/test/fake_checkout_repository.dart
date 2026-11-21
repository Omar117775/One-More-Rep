import 'package:mobile/core/api_exception.dart';
import 'package:mobile/features/checkout/checkout_models.dart';
import 'package:mobile/features/checkout/checkout_repository.dart';
import 'package:mobile/features/subscriptions/subscription.dart';

/// In-memory [CheckoutRepository] for tests. The quote math lives here only
/// to stand in for the backend (the app never computes it).
class FakeCheckoutRepository implements CheckoutRepository {
  int priceMinor = 50000;
  List<String> methods = ['card', 'wallet'];

  /// Voucher code -> basis points (what the fake "server" accepts).
  Map<String, int> vouchers = {'SAVE20': 2000, 'FREE100': 10000};

  ApiException? quoteError;

  /// Consumed in order by [checkout]; each entry is a response or an error.
  final List<Object> checkoutScript = [];

  /// Consumed in order by [payment]; the last one repeats.
  final List<Object> paymentScript = [];

  /// Consumed in order by [cancel]; each entry is a payment body or error.
  final List<Object> cancelScript = [];
  final List<int> canceled = [];

  final List<String?> quoteVouchers = [];
  final List<String> keys = [];
  final List<PaymentMethod?> checkoutMethods = [];
  final List<String?> checkoutVouchers = [];
  final List<CheckoutTarget> targets = [];
  int paymentCalls = 0;

  static Map<String, dynamic> pendingBody({
    int id = 41,
    String url = 'https://pay.example/checkout/41',
  }) => {
    'data': {'status': 'pending', 'payment_id': id, 'checkout_url': url},
  };

  static Map<String, dynamic> activatedBody({
    int id = 42,
    String receipt = 'OMR-2026-000007',
  }) => {
    'data': {
      'status': 'activated',
      'payment_id': id,
      'receipt_number': receipt,
    },
  };

  static Map<String, dynamic> closedBody(String status, {int id = 41}) => {
    'data': {'status': status, 'payment_id': id, 'failure_reason': 'x'},
  };

  static Map<String, dynamic> paymentBody(String status, {int id = 41}) => {
    'data': {
      'id': id,
      'status': status,
      'currency': 'EGP',
      'final_minor': 40000,
      'plan_name': 'Monthly',
      'receipt_number': status == 'paid' || status == 'fully_discounted'
          ? 'OMR-2026-000009'
          : null,
    },
  };

  @override
  Future<CheckoutQuote> quote(
    CheckoutTarget target, {
    String? voucherCode,
  }) async {
    quoteVouchers.add(voucherCode);
    final error = quoteError;
    if (error != null) throw error;
    final code = voucherCode?.trim().toUpperCase();
    int? bp;
    if (code != null && code.isNotEmpty) {
      bp = vouchers[code];
      if (bp == null) {
        throw const ApiException.server(
          message: 'This voucher is not valid.',
          statusCode: 422,
          code: 'voucher_invalid',
        );
      }
    }
    final discount = bp == null ? 0 : priceMinor * bp ~/ 10000;
    final finalMinor = priceMinor - discount;
    return CheckoutQuote.fromJson({
      'data': {
        'plan_id': target.planId,
        'price_minor': priceMinor,
        'voucher': bp == null ? null : {'code': code, 'percent_bp': bp},
        'discount_minor': discount,
        'final_minor': finalMinor,
        'currency': 'EGP',
        'payment_required': finalMinor > 0,
        'methods': finalMinor > 0 ? methods : <String>[],
      },
    });
  }

  @override
  Future<CheckoutResponse> checkout(
    CheckoutTarget target, {
    String? voucherCode,
    PaymentMethod? method,
    required String idempotencyKey,
  }) async {
    targets.add(target);
    keys.add(idempotencyKey);
    checkoutMethods.add(method);
    checkoutVouchers.add(voucherCode);
    if (checkoutScript.isEmpty) throw StateError('no checkout scripted');
    final next = checkoutScript.removeAt(0);
    if (next is ApiException) throw next;
    return CheckoutResponse.fromJson(next);
  }

  @override
  Future<PaymentRecord> cancel(int id) async {
    canceled.add(id);
    if (cancelScript.isEmpty) throw StateError('no cancel scripted');
    final next = cancelScript.removeAt(0);
    if (next is ApiException) throw next;
    return PaymentRecord.fromJson(next);
  }

  @override
  Future<PaymentRecord> payment(int id) async {
    paymentCalls++;
    if (paymentScript.isEmpty) throw StateError('no payment scripted');
    final next = paymentScript.length > 1
        ? paymentScript.removeAt(0)
        : paymentScript.first;
    if (next is ApiException) throw next;
    return PaymentRecord.fromJson(next);
  }
}
