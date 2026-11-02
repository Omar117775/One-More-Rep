/// Subscription / payment / receipt domain models parsed from the Laravel
/// API. Amounts are integer minor units plus a currency code; the client only
/// displays them and never computes prices, discounts or entitlement — the
/// backend owns those decisions.
library;

import '../../core/parsing.dart';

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
  });

  factory SubscriptionPlan.fromJson(dynamic raw) {
    final json = _asMap(raw);
    final id = parseInt(json['id']);
    final price = Money.tryParse(json['price_minor'], json['currency']);
    if (id == null || price == null) {
      throw const FormatException('Invalid plan');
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
    );
  }

  final int id;
  final String name;
  final String? description;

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
    );
  }

  final int id;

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
  });

  factory SubscriptionOverview.fromJson(dynamic raw) {
    final json = _asMap(_unwrap(raw));
    return SubscriptionOverview(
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
  vodafoneCash('vodafone_cash'),
  bankTransfer('bank_transfer');

  const PaymentMethod(this.apiValue);

  final String apiValue;

  static PaymentMethod? fromApi(Object? raw) {
    for (final method in values) {
      if (method.apiValue == raw) return method;
    }
    return null;
  }
}

enum PaymentStatus { submitted, approved, rejected, unknown }

PaymentStatus _paymentStatus(Object? raw) => switch (raw) {
  'submitted' => PaymentStatus.submitted,
  'approved' => PaymentStatus.approved,
  'rejected' => PaymentStatus.rejected,
  _ => PaymentStatus.unknown,
};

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
  });

  factory PaymentRecord.fromJson(dynamic raw) {
    final json = _asMap(_unwrap(raw));
    final id = parseInt(json['id']);
    final currency = json['currency'];
    final price = Money.tryParse(json['price_minor'], currency);
    final finalAmount = Money.tryParse(json['final_minor'], currency);
    if (id == null || price == null || finalAmount == null) {
      throw const FormatException('Invalid payment');
    }
    return PaymentRecord(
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
