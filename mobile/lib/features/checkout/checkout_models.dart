/// Online checkout (Paymob) models. Amounts are integer minor units straight
/// from the backend quote; the client never computes a price, discount or
/// voucher outcome, and never treats anything but a backend status as paid.
library;

import '../../core/parsing.dart';
import '../coach/coach_models.dart';
import '../subscriptions/subscription.dart';

/// What is being bought. Coaching-service plans carry the relationship and
/// service; the server verifies both.
class CheckoutTarget {
  const CheckoutTarget({
    required this.planId,
    this.relationshipId,
    this.service,
  });

  final int planId;
  final int? relationshipId;
  final CoachService? service;

  Map<String, Object> toJson() => {
    'plan_id': planId,
    'relationship_id': ?relationshipId,
    if (service != null) 'service': service!.name,
  };
}

class QuoteVoucher {
  const QuoteVoucher({required this.code, required this.percentBp});

  final String code;

  /// Basis points as validated by the server (10000 = 100%).
  final int percentBp;
}

class CheckoutQuote {
  const CheckoutQuote({
    required this.planId,
    required this.price,
    required this.discount,
    required this.finalAmount,
    required this.paymentRequired,
    required this.methods,
    this.voucher,
  });

  factory CheckoutQuote.fromJson(dynamic raw) {
    final data = _data(raw);
    final currency = data['currency'];
    final price = Money.tryParse(data['price_minor'], currency);
    final finalAmount = Money.tryParse(data['final_minor'], currency);
    if (price == null || finalAmount == null) {
      throw const FormatException('Invalid quote');
    }
    final voucher = data['voucher'];
    return CheckoutQuote(
      planId: parseInt(data['plan_id']) ?? 0,
      price: price,
      discount:
          Money.tryParse(data['discount_minor'], currency) ??
          Money(minor: 0, currency: price.currency),
      finalAmount: finalAmount,
      paymentRequired: data.containsKey('payment_required')
          ? parseBool(data['payment_required'])
          : finalAmount.minor > 0,
      methods: [
        for (final item
            in data['methods'] is List ? data['methods'] as List : const [])
          if (PaymentMethod.fromApi(item) case final method?
              when method.isOnline)
            method,
      ],
      voucher: voucher is Map && voucher['code'] is String
          ? QuoteVoucher(
              code: voucher['code'] as String,
              percentBp: parseInt(voucher['percent_bp']) ?? 0,
            )
          : null,
    );
  }

  final int planId;
  final Money price;
  final Money discount;
  final Money finalAmount;
  final bool paymentRequired;

  /// Methods the backend offers now (empty when nothing is due or the
  /// gateway is not configured).
  final List<PaymentMethod> methods;
  final QuoteVoucher? voucher;

  /// Nothing is due: the checkout activates without a gateway.
  bool get isFree => !paymentRequired || finalAmount.minor == 0;
}

/// Answer of POST /checkout.
sealed class CheckoutResponse {
  const CheckoutResponse({required this.paymentId});

  factory CheckoutResponse.fromJson(dynamic raw) {
    final data = _data(raw);
    final paymentId = parseInt(data['payment_id']);
    if (paymentId == null) throw const FormatException('Invalid checkout');
    switch (data['status']) {
      case 'pending':
        final url = data['checkout_url'];
        if (url is! String || Uri.tryParse(url) == null) {
          throw const FormatException('Missing checkout url');
        }
        return CheckoutPending(paymentId: paymentId, checkoutUrl: url);
      case 'activated':
        return CheckoutActivated(
          paymentId: paymentId,
          receiptNumber: data['receipt_number'] is String
              ? data['receipt_number'] as String
              : null,
        );
      case 'failed':
        return CheckoutClosed(
          paymentId: paymentId,
          status: PaymentStatus.failed,
        );
      case 'expired':
        return CheckoutClosed(
          paymentId: paymentId,
          status: PaymentStatus.expired,
        );
      case 'canceled':
        return CheckoutClosed(
          paymentId: paymentId,
          status: PaymentStatus.canceled,
        );
      default:
        throw const FormatException('Unknown checkout status');
    }
  }

  final int paymentId;
}

class CheckoutPending extends CheckoutResponse {
  const CheckoutPending({required super.paymentId, required this.checkoutUrl});

  final String checkoutUrl;
}

class CheckoutActivated extends CheckoutResponse {
  const CheckoutActivated({required super.paymentId, this.receiptNumber});

  final String? receiptNumber;
}

/// Replay of a closed checkout: a NEW idempotency key is needed to retry.
class CheckoutClosed extends CheckoutResponse {
  const CheckoutClosed({required super.paymentId, required this.status});

  final PaymentStatus status;
}

Map<String, dynamic> _data(dynamic raw) {
  final body = raw is Map && raw['data'] is Map ? raw['data'] : raw;
  if (body is Map) return Map<String, dynamic>.from(body);
  throw const FormatException('Expected an object');
}
