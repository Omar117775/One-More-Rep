/// Subscription / payment / receipt domain models parsed from the Laravel
/// API. Amounts are integer minor units plus a currency code; the client only
/// displays them and never computes prices, discounts or entitlement — the
/// backend owns those decisions.
library;

import '../../core/parsing.dart';
import '../coach/coach_models.dart';

/// Integer minor-unit amount (e.g. piastres) with its currency.
class Money {
  const Money({required this.minor, required this.currency});

  final int minor;
  final String currency;

  static Money? tryParse(Object? minor, Object? currency) {
    final value = parseInt(minor);
    if (value == null) return null;
    final code = currency is String && currency.isNotEmpty ? currency : 'EGP';
    return Money(minor: value, currency: code);
  }
}

Map<String, dynamic> _asMap(dynamic raw) {
  if (raw is Map) return Map<String, dynamic>.from(raw);
  throw const FormatException('Expected an object');
}

dynamic _unwrap(dynamic raw) =>
    raw is Map && raw['data'] is Map ? raw['data'] : raw;

String _str(Object? raw, [String fallback = '']) =>
    raw is String ? raw : fallback;

class SubscriptionPlan {
  const SubscriptionPlan({
    required this.id,
    required this.name,
    required this.description,
    required this.durationUnit,
    required this.durationValue,
    required this.price,
    this.service,
  });

  factory SubscriptionPlan.fromJson(dynamic raw) {
    final json = _asMap(raw);
    final id = parseInt(json['id']);
    // Coach-specific pricing: the server resolves the price the user pays.
    final price = Money.tryParse(
      json['effective_price_minor'] ?? json['price_minor'],
      json['currency'],
    );
    if (id == null || price == null) {
      throw const FormatException('Invalid plan');
    }
    // A plan the coach made unavailable cannot be bought: skip it (list
    // parsers drop malformed entries).
    if (json['is_available'] == false) {
      throw const FormatException('Plan not available');
    }
    return SubscriptionPlan(
      id: id,
      name: _str(json['name']),
      description: json['description'] is String
          ? json['description'] as String
          : null,
      durationUnit: _str(json['duration_unit']),
      durationValue: parseInt(json['duration_value']) ?? 0,
      price: price,
      service: CoachService.parse(json['service']?.toString()),
    );
  }

  final int id;
  final String name;
  final String? description;

  /// Set for a per-coach service plan (workout / nutrition); null for a
  /// platform plan.
  final CoachService? service;

  /// Backend value: `day`, `week`, `month`, `year`.
  final String durationUnit;
  final int durationValue;
  final Money price;
}

enum SubscriptionState { scheduled, active, expired, canceled, unknown }

SubscriptionState _subscriptionState(Object? raw) => switch (raw) {
  'scheduled' => SubscriptionState.scheduled,
  'active' => SubscriptionState.active,
  'expired' => SubscriptionState.expired,
  'canceled' => SubscriptionState.canceled,
  _ => SubscriptionState.unknown,
};

class UserSubscription {
  const UserSubscription({
    required this.id,
    required this.planName,
    required this.durationUnit,
    required this.durationValue,
    required this.status,
    required this.startsAt,
    required this.endsAt,
    this.includesWorkout,
    this.includesNutrition,
  });

  factory UserSubscription.fromJson(dynamic raw) {
    final json = _asMap(_unwrap(raw));
    final id = parseInt(json['id']);
    if (id == null) throw const FormatException('Invalid subscription');
    return UserSubscription(
      id: id,
      planName: _str(json['plan_name']),
      durationUnit: _str(json['duration_unit']),
      durationValue: parseInt(json['duration_value']) ?? 0,
      status: _subscriptionState(json['status']),
      startsAt: parseDate(json['starts_at']),
      endsAt: parseDate(json['ends_at']),
      includesWorkout: _feature(json, 'workout'),
      includesNutrition: _feature(json, 'nutrition'),
    );
  }

  /// Included services as snapshotted by the server (`features.{x}` or
  /// `features_{x}`); null when the server did not report them.
  static bool? _feature(Map<String, dynamic> json, String name) {
    final features = json['features'];
    if (features is Map && features.containsKey(name)) {
      return parseBool(features[name]);
    }
    final flat = json['features_$name'];
    return flat == null ? null : parseBool(flat);
  }

  final int id;

  /// Services the plan snapshot includes; null when not reported.
  final bool? includesWorkout;
  final bool? includesNutrition;

  /// Plan name snapshot taken when the subscription was created.
  final String planName;
  final String durationUnit;
  final int durationValue;
  final SubscriptionState status;
  final DateTime? startsAt;
  final DateTime? endsAt;
}

/// `GET /subscription`: current access, history and purchasable plans.
class SubscriptionOverview {
  const SubscriptionOverview({
    required this.accountType,
    required this.hasAccess,
    required this.current,
    required this.history,
    required this.availablePlans,
    this.includesWorkout,
    this.includesNutrition,
  });

  factory SubscriptionOverview.fromJson(dynamic raw) {
    final json = _asMap(_unwrap(raw));
    final features = json['features'];
    return SubscriptionOverview(
      includesWorkout: features is Map && features.containsKey('workout')
          ? parseBool(features['workout'])
          : null,
      includesNutrition: features is Map && features.containsKey('nutrition')
          ? parseBool(features['nutrition'])
          : null,
      accountType: _str(json['account_type']),
      hasAccess: parseBool(json['has_access']),
      current: json['current'] is Map
          ? UserSubscription.fromJson(json['current'])
          : null,
      history: mapList(json['history'], UserSubscription.fromJson),
      availablePlans: mapList(
        json['available_plans'],
        SubscriptionPlan.fromJson,
      ),
    );
  }

  final String accountType;
  final bool hasAccess;
  final UserSubscription? current;
  final List<UserSubscription> history;
  final List<SubscriptionPlan> availablePlans;

  /// Union of included services across covering subscriptions (`features`);
  /// null when the server did not report them.
  final bool? includesWorkout;
  final bool? includesNutrition;

  /// Earliest queued subscription (starts in the future), if any.
  UserSubscription? get next {
    UserSubscription? best;
    for (final item in history) {
      if (item.status != SubscriptionState.scheduled) continue;
      final start = item.startsAt;
      if (best == null ||
          (start != null &&
              best.startsAt != null &&
              start.isBefore(best.startsAt!))) {
        best = item;
      }
    }
    return best;
  }

  /// True when the account had a subscription before but has none now.
  bool get hasLapsed =>
      !hasAccess &&
      current == null &&
      history.any((s) => s.status != SubscriptionState.scheduled);
}

/// Payment methods accepted by the backend.
enum PaymentMethod {
  card('card'),
  wallet('wallet'),
  fullyDiscounted('fully_discounted'),
  legacy('legacy'),
  vodafoneCash('vodafone_cash'),
  bankTransfer('bank_transfer');

  const PaymentMethod(this.apiValue);

  final String apiValue;

  /// Methods a trainee can pick at online checkout.
  bool get isOnline => this == card || this == wallet;

  static PaymentMethod? fromApi(Object? raw) {
    for (final method in values) {
      if (method.apiValue == raw) return method;
    }
    return null;
  }
}

enum PaymentStatus {
  pending,
  paid,
  failed,
  expired,
  canceled,
  fullyDiscounted,
  // Legacy manual flow, kept for history.
  submitted,
  approved,
  rejected,
  unknown;

  /// Backend-confirmed money received / zero-value activation.
  bool get isSettled =>
      this == paid || this == fullyDiscounted || this == approved;

  /// Checkout ended without payment; retrying needs a new idempotency key.
  bool get isClosedUnpaid =>
      this == failed || this == expired || this == canceled || this == rejected;
}

PaymentStatus _paymentStatus(Object? raw) => switch (raw) {
  'pending' => PaymentStatus.pending,
  'paid' => PaymentStatus.paid,
  'failed' => PaymentStatus.failed,
  'expired' => PaymentStatus.expired,
  'canceled' => PaymentStatus.canceled,
  'fully_discounted' => PaymentStatus.fullyDiscounted,
  'submitted' => PaymentStatus.submitted,
  'approved' => PaymentStatus.approved,
  'rejected' => PaymentStatus.rejected,
  _ => PaymentStatus.unknown,
};

/// Owner-visible refund state of a payment/receipt (backend-decided).
enum RefundStatus {
  none,
  partial,
  full;

  static RefundStatus parse(Object? raw) => switch (raw) {
    'partial' => RefundStatus.partial,
    'full' => RefundStatus.full,
    _ => RefundStatus.none,
  };
}

enum RefundKind { refund, voidTx }

enum RefundState { requested, pending, succeeded, failed, unknown }

/// One refund or void of a payment (`refunds[]`). Display only.
class PaymentRefund {
  const PaymentRefund({
    required this.id,
    required this.kind,
    required this.status,
    required this.amount,
    this.requestedAt,
    this.confirmedAt,
  });

  factory PaymentRefund.fromJson(dynamic raw, String currency) {
    final json = _asMap(raw);
    final amount = Money.tryParse(
      json['amount_minor'],
      json['currency'] is String ? json['currency'] : currency,
    );
    if (amount == null) throw const FormatException('Invalid refund');
    return PaymentRefund(
      id: parseInt(json['id']) ?? 0,
      kind: json['kind'] == 'void' ? RefundKind.voidTx : RefundKind.refund,
      status: switch (json['status']) {
        'requested' => RefundState.requested,
        'pending' => RefundState.pending,
        'succeeded' => RefundState.succeeded,
        'failed' => RefundState.failed,
        _ => RefundState.unknown,
      },
      amount: amount,
      requestedAt: parseDate(json['requested_at']),
      confirmedAt: parseDate(json['confirmed_at']),
    );
  }

  final int id;
  final RefundKind kind;
  final RefundState status;
  final Money amount;
  final DateTime? requestedAt;
  final DateTime? confirmedAt;

  bool get isSucceeded => status == RefundState.succeeded;

  /// Requested or pending: the provider has not confirmed it yet.
  bool get isProcessing =>
      status == RefundState.requested || status == RefundState.pending;

  /// Refunds the trainee should see (failed ones are hidden).
  bool get isVisible => isSucceeded || isProcessing;
}

List<PaymentRefund> _refunds(Object? raw, String currency) => [
  if (raw is List)
    for (final item in raw)
      if (item is Map) PaymentRefund.fromJson(item, currency),
];

class PaymentRecord {
  const PaymentRecord({
    required this.id,
    required this.status,
    required this.planName,
    required this.price,
    required this.discount,
    required this.finalAmount,
    required this.method,
    required this.transactionReference,
    required this.transactionDate,
    required this.submittedAt,
    required this.rejectionReason,
    required this.receiptNumber,
    this.service,
    this.relationshipId,
    this.coachName,
    this.voucherCode,
    this.voucherPercentBp,
    this.paidAt,
    this.checkoutExpiresAt,
    this.failureReason,
    this.checkoutUrl,
    this.refundStatus = RefundStatus.none,
    this.refundedAmount,
    this.refunds = const [],
  });

  factory PaymentRecord.fromJson(dynamic raw) {
    final json = _asMap(_unwrap(raw));
    final id = parseInt(json['id']);
    final currency = json['currency'];
    final finalAmount = Money.tryParse(json['final_minor'], currency);
    final price = Money.tryParse(json['price_minor'], currency) ?? finalAmount;
    if (id == null || price == null || finalAmount == null) {
      throw const FormatException('Invalid payment');
    }
    final voucher = json['voucher'];
    return PaymentRecord(
      voucherCode: voucher is Map && voucher['code'] is String
          ? voucher['code'] as String
          : null,
      voucherPercentBp: voucher is Map ? parseInt(voucher['percent_bp']) : null,
      paidAt: parseDate(json['paid_at']),
      checkoutExpiresAt: parseDate(json['checkout_expires_at']),
      failureReason: json['failure_reason'] is String
          ? json['failure_reason'] as String
          : null,
      checkoutUrl: json['checkout_url'] is String
          ? json['checkout_url'] as String
          : null,
      refundStatus: RefundStatus.parse(json['refund_status']),
      refundedAmount: Money.tryParse(json['refunded_minor'], currency),
      refunds: _refunds(json['refunds'], finalAmount.currency),
      id: id,
      status: _paymentStatus(json['status']),
      planName: _str(json['plan_name']),
      price: price,
      discount: Money.tryParse(json['discount_minor'], currency),
      finalAmount: finalAmount,
      method: PaymentMethod.fromApi(json['method']),
      transactionReference: json['transaction_reference'] is String
          ? json['transaction_reference'] as String
          : null,
      transactionDate: parseDate(json['transaction_date']),
      submittedAt: parseDate(json['submitted_at']),
      rejectionReason: json['rejection_reason'] is String
          ? json['rejection_reason'] as String
          : null,
      receiptNumber: json['receipt_number'] is String
          ? json['receipt_number'] as String
          : null,
      service: CoachService.parse(json['service']?.toString()),
      relationshipId: parseInt(json['relationship_id']),
      coachName: _coachName(json['coach']),
    );
  }

  final int id;
  final PaymentStatus status;
  final String planName;
  final Money price;
  final Money? discount;
  final Money finalAmount;
  final PaymentMethod? method;
  final String? transactionReference;
  final DateTime? transactionDate;
  final DateTime? submittedAt;

  /// Reason supplied by the reviewing admin when rejected.
  final String? rejectionReason;
  final String? receiptNumber;

  /// Service and coach for a per-coach service purchase; null for platform
  /// payments.
  final CoachService? service;
  final int? relationshipId;
  final String? coachName;

  /// Online checkout details (null for legacy manual payments).
  final String? voucherCode;
  final int? voucherPercentBp;
  final DateTime? paidAt;
  final DateTime? checkoutExpiresAt;
  final String? failureReason;

  /// Only present while the payment is pending.
  final String? checkoutUrl;

  /// Refund state; [refunds] is only filled by GET /payments/{id}.
  final RefundStatus refundStatus;
  final Money? refundedAmount;
  final List<PaymentRefund> refunds;
}

String? _coachName(Object? raw) {
  if (raw is! Map) return null;
  final name = raw['display_name'];
  return name is String && name.trim().isNotEmpty ? name.trim() : null;
}

enum ReceiptLineKind { price, discount, other }

class ReceiptLine {
  const ReceiptLine({
    required this.kind,
    required this.description,
    required this.amount,
  });

  factory ReceiptLine.fromJson(dynamic raw, String currency) {
    final json = _asMap(raw);
    final amount = Money.tryParse(json['amount_minor'], currency);
    if (amount == null) throw const FormatException('Invalid receipt line');
    return ReceiptLine(
      kind: switch (json['kind']) {
        'price' => ReceiptLineKind.price,
        'discount' => ReceiptLineKind.discount,
        _ => ReceiptLineKind.other,
      },
      description: _str(json['description']),
      amount: amount,
    );
  }

  final ReceiptLineKind kind;
  final String description;

  /// Signed: discount lines are negative.
  final Money amount;
}

class Receipt {
  const Receipt({
    required this.id,
    required this.number,
    required this.paymentId,
    required this.issuedAt,
    required this.planName,
    required this.lines,
    required this.total,
    required this.isVoid,
    this.service,
    this.coachName,
    this.method,
    this.gatewayReference,
    this.paidAt,
    this.paymentStatus,
    this.refundStatus = RefundStatus.none,
    this.refundedAmount,
    this.refunds = const [],
  });

  factory Receipt.fromJson(dynamic raw) {
    final json = _asMap(_unwrap(raw));
    final id = parseInt(json['id']);
    final currency = _str(json['currency'], 'EGP');
    final total = Money.tryParse(json['total_minor'], currency);
    if (id == null || total == null) {
      throw const FormatException('Invalid receipt');
    }
    return Receipt(
      id: id,
      number: _str(json['number']),
      paymentId: parseInt(json['payment_id']),
      issuedAt: parseDate(json['issued_at']),
      planName: _str(json['plan_name']),
      lines: mapList(
        json['lines'],
        (line) => ReceiptLine.fromJson(line, currency),
      ),
      total: total,
      isVoid: parseBool(json['is_void']),
      service: CoachService.parse(json['service']?.toString()),
      coachName: _coachName(json['coach']),
      method: PaymentMethod.fromApi(json['method']),
      gatewayReference: json['gateway_reference'] is String
          ? json['gateway_reference'] as String
          : null,
      paidAt: parseDate(json['paid_at']),
      paymentStatus: json['payment_status'] == null
          ? null
          : _paymentStatus(json['payment_status']),
      refundStatus: RefundStatus.parse(json['refund_status']),
      refundedAmount: Money.tryParse(json['refunded_minor'], currency),
      refunds: _refunds(json['refunds'], currency),
    );
  }

  final int id;
  final String number;
  final int? paymentId;
  final DateTime? issuedAt;
  final String planName;
  final List<ReceiptLine> lines;
  final Money total;
  final bool isVoid;
  final CoachService? service;
  final String? coachName;

  /// Online checkout snapshot (card / wallet / fully discounted / legacy).
  final PaymentMethod? method;
  final String? gatewayReference;
  final DateTime? paidAt;
  final PaymentStatus? paymentStatus;

  /// Refunds are separate records; the receipt itself never changes.
  final RefundStatus refundStatus;
  final Money? refundedAmount;
  final List<PaymentRefund> refunds;
}

/// `GET /trainee/coaches/{coach}/service-plans`: the service plans for one
/// live relationship. Prices are the server's, in minor units.
class ServicePlanCatalog {
  const ServicePlanCatalog({
    required this.plans,
    required this.relationshipId,
    this.coachId,
    this.coachName,
  });

  factory ServicePlanCatalog.fromJson(dynamic raw) {
    final json = _asMap(raw);
    final meta = json['meta'] is Map
        ? Map<String, dynamic>.from(json['meta'] as Map)
        : const <String, dynamic>{};
    final relationshipId = parseInt(meta['relationship_id']);
    if (relationshipId == null) {
      throw const FormatException('Missing relationship');
    }
    final coach = meta['coach'];
    return ServicePlanCatalog(
      plans: [
        for (final plan in mapList(json['data'], SubscriptionPlan.fromJson))
          if (plan.service != null) plan,
      ],
      relationshipId: relationshipId,
      coachId: coach is Map ? coach['id'] : null,
      coachName: _coachName(coach),
    );
  }

  final List<SubscriptionPlan> plans;
  final int relationshipId;
  final Object? coachId;
  final String? coachName;

  List<SubscriptionPlan> forService(CoachService service) => [
    for (final plan in plans)
      if (plan.service == service) plan,
  ];
}

/// Result of redeeming an activation code: a platform code yields a
/// subscription, a service code a service entitlement for one relationship.
sealed class RedeemResult {
  const RedeemResult();

  /// A body carrying `service` and `relationship_id` is a service
  /// entitlement; anything else is parsed as a subscription.
  factory RedeemResult.fromJson(dynamic raw) {
    final json = _asMap(_unwrap(raw));
    if (json['service'] != null && json['relationship_id'] != null) {
      final entitlement = ServiceEntitlement.tryParse(json);
      if (entitlement == null) {
        throw const FormatException('Invalid service entitlement');
      }
      return ServiceRedeemResult(
        entitlement: entitlement,
        relationshipId: json['relationship_id'],
      );
    }
    return PlatformRedeemResult(UserSubscription.fromJson(json));
  }
}

class PlatformRedeemResult extends RedeemResult {
  const PlatformRedeemResult(this.subscription);

  final UserSubscription subscription;
}

class ServiceRedeemResult extends RedeemResult {
  const ServiceRedeemResult({
    required this.entitlement,
    required this.relationshipId,
  });

  final ServiceEntitlement entitlement;
  final Object? relationshipId;
}

/// A discount granted to the trainee by the backend. Display-only: the server
/// decides applicability and the resulting amount when a payment is submitted.
class AvailableDiscount {
  const AvailableDiscount({
    required this.id,
    required this.amount,
    required this.percentBp,
    required this.planId,
    required this.validUntil,
  });

  factory AvailableDiscount.fromJson(dynamic raw) {
    final json = _asMap(raw);
    final id = parseInt(json['id']);
    if (id == null) throw const FormatException('Invalid discount');
    return AvailableDiscount(
      id: id,
      amount: Money.tryParse(json['amount_minor'], json['currency']),
      percentBp: parseInt(json['percent_bp']),
      planId: parseInt(json['plan_id']),
      validUntil: parseDate(json['valid_until']),
    );
  }

  final int id;

  /// Fixed discount (type `fixed`), otherwise null.
  final Money? amount;

  /// Percentage discount in basis points (10000 = 100%), otherwise null.
  final int? percentBp;

  /// Restricts the discount to one plan when set.
  final int? planId;
  final DateTime? validUntil;
}
