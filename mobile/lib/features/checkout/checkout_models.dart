import '../../core/api_exception.dart';
import '../../core/parsing.dart';

Map<dynamic, dynamic> _data(dynamic raw) {
  final data = raw is Map && raw['data'] is Map ? raw['data'] : raw;
  if (data is! Map) throw const FormatException('checkout');
  return data;
}

/// Voucher the server applied to a quote. [percentBp] is basis points
/// (1500 = 15%); display only.
class AppliedVoucher {
  const AppliedVoucher({required this.code, required this.percentBp});

  final String code;
  final int percentBp;

  /// `15` or `12.5`; formatting only, never used to compute an amount.
  String get percentLabel {
    if (percentBp % 100 == 0) return '${percentBp ~/ 100}';
    return (percentBp / 100)
        .toStringAsFixed(2)
        .replaceFirst(RegExp(r'0+$'), '');
  }

  static AppliedVoucher? tryParse(dynamic raw) {
    if (raw is! Map) return null;
    final code = raw['code']?.toString() ?? '';
    if (code.isEmpty) return null;
    return AppliedVoucher(
      code: code,
      percentBp: parseInt(raw['percent_bp']) ?? 0,
    );
  }
}

/// `POST /checkout/quote`. Every amount is computed by the server in integer
/// minor units; the app only displays them.
class CheckoutQuote {
  const CheckoutQuote({
    required this.planId,
    required this.priceMinor,
    required this.discountMinor,
    required this.finalMinor,
    required this.currency,
    required this.paymentRequired,
    this.voucher,
    this.methods = const [],
    this.testMode = false,
  });

  final int planId;
  final int priceMinor;
  final AppliedVoucher? voucher;
  final int discountMinor;
  final int finalMinor;
  final String currency;
  final bool paymentRequired;
  final List<String> methods;
  final bool testMode;

  /// Nothing to pay: the server activates it without any payment step.
  bool get isFree => finalMinor <= 0;

  /// The test (mock) payment can be used for this quote: the server is in test
  /// mode and offers at least one method (the mock gateway offers `card`).
  bool get canPayWithMock => testMode && methods.isNotEmpty;

  /// Method sent with a paid checkout: the first one the server offered.
  String? get paymentMethod => methods.isEmpty ? null : methods.first;

  factory CheckoutQuote.fromJson(dynamic raw) {
    final json = _data(raw);
    final priceMinor = parseInt(json['price_minor']);
    final finalMinor = parseInt(json['final_minor']);
    if (priceMinor == null || finalMinor == null) {
      throw const FormatException('checkout quote');
    }
    return CheckoutQuote(
      planId: parseInt(json['plan_id']) ?? 0,
      priceMinor: priceMinor,
      voucher: AppliedVoucher.tryParse(json['voucher']),
      discountMinor: parseInt(json['discount_minor']) ?? 0,
      finalMinor: finalMinor,
      currency: json['currency']?.toString() ?? '',
      paymentRequired: json.containsKey('payment_required')
          ? parseBool(json['payment_required'])
          : finalMinor > 0,
      methods: [
        for (final m in json['methods'] is List ? json['methods'] as List : [])
          m.toString(),
      ],
      testMode: parseBool(json['test_mode']),
    );
  }
}

/// `POST /checkout`: `activated` (free), `pending` (waiting for payment) or a
/// terminal failure. The status is the server's word; nothing is assumed.
class CheckoutResult {
  const CheckoutResult({
    required this.status,
    this.paymentId,
    this.receiptNumber,
    this.checkoutUrl,
    this.testMode = false,
  });

  final String status;
  final int? paymentId;
  final String? receiptNumber;
  final String? checkoutUrl;
  final bool testMode;

  bool get activated => status == 'activated';
  bool get pending => status == 'pending';

  factory CheckoutResult.fromJson(dynamic raw) {
    final json = _data(raw);
    final status = json['status']?.toString() ?? '';
    if (status.isEmpty) throw const FormatException('checkout result');
    return CheckoutResult(
      status: status,
      paymentId: parseInt(json['payment_id']),
      receiptNumber: json['receipt_number']?.toString(),
      checkoutUrl: json['checkout_url']?.toString(),
      testMode: parseBool(json['test_mode']),
    );
  }
}

/// Payment state returned by `POST /payments/{id}/mock/complete` and
/// `GET /payments/{id}` (only the fields this flow needs).
class CheckoutPayment {
  const CheckoutPayment({
    required this.status,
    this.failureReason,
    this.receiptNumber,
  });

  /// `pending|paid|failed|expired|canceled|fully_discounted`.
  final String status;
  final String? failureReason;
  final String? receiptNumber;

  /// Paid for or fully discounted: access is granted by the backend.
  bool get succeeded => status == 'paid' || status == 'fully_discounted';
  bool get pending => status == 'pending';

  /// Still pending after a declined attempt: the user may try again.
  bool get declined => pending && failureReason == 'last_attempt_declined';

  factory CheckoutPayment.fromJson(dynamic raw) {
    final json = _data(raw);
    final status = json['status']?.toString() ?? '';
    if (status.isEmpty) throw const FormatException('payment');
    return CheckoutPayment(
      status: status,
      failureReason: json['failure_reason']?.toString(),
      receiptNumber: json['receipt_number']?.toString(),
    );
  }
}

enum MockOutcome {
  success('success'),
  decline('decline');

  const MockOutcome(this.wire);

  final String wire;
}

/// Why a checkout call failed, in the shape the UI needs (mapping only).
enum CheckoutFailureKind {
  network,
  voucherInvalid,
  validation,
  rateLimited,
  paymentsUnavailable,

  /// 409 `idempotency_key_reused` / `checkout_conflict`.
  conflict,

  /// 502 `gateway_error`.
  gatewayError,

  /// 404 on the mock endpoint (not own / not a mock payment).
  notFound,
  other,
}

class CheckoutFailure {
  const CheckoutFailure(this.kind, {this.message, this.networkError});

  final CheckoutFailureKind kind;

  /// Server text for [CheckoutFailureKind.validation].
  final String? message;
  final ApiException? networkError;

  factory CheckoutFailure.from(Object error) {
    if (error is! ApiException) {
      return const CheckoutFailure(CheckoutFailureKind.other);
    }
    if (error.isNetwork) {
      return CheckoutFailure(CheckoutFailureKind.network, networkError: error);
    }
    final code = error.code;
    final status = error.statusCode;
    if (code == 'voucher_invalid') {
      return const CheckoutFailure(CheckoutFailureKind.voucherInvalid);
    }
    if (status == 429 || code == 'too_many_requests') {
      return const CheckoutFailure(CheckoutFailureKind.rateLimited);
    }
    if (status == 503 || code == 'payments_unavailable') {
      return const CheckoutFailure(CheckoutFailureKind.paymentsUnavailable);
    }
    if (code == 'idempotency_key_reused' || code == 'checkout_conflict') {
      return const CheckoutFailure(CheckoutFailureKind.conflict);
    }
    if (status == 502 || code == 'gateway_error') {
      return const CheckoutFailure(CheckoutFailureKind.gatewayError);
    }
    if (status == 404) {
      return const CheckoutFailure(CheckoutFailureKind.notFound);
    }
    if (status == 422) {
      // 'voucher_code' field error without the code: still a voucher problem.
      if (error.fieldErrors.containsKey('voucher_code')) {
        return const CheckoutFailure(CheckoutFailureKind.voucherInvalid);
      }
      return CheckoutFailure(
        CheckoutFailureKind.validation,
        message: error.firstFieldError,
      );
    }
    return const CheckoutFailure(CheckoutFailureKind.other);
  }
}
