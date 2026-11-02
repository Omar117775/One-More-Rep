import '../../localization/app_strings.dart';
import 'subscription.dart';

/// Localized "3 month(s)" style label for a plan/subscription duration.
String durationLabel(AppStrings strings, String unit, int value) {
  final template = switch (unit) {
    'day' => strings.subDurationDay,
    'week' => strings.subDurationWeek,
    'month' => strings.subDurationMonth,
    'year' => strings.subDurationYear,
    _ => '{n}',
  };
  return template.replaceAll('{n}', '$value');
}

String paymentMethodLabel(AppStrings strings, PaymentMethod? method) =>
    switch (method) {
      PaymentMethod.vodafoneCash => strings.paymentMethodVodafoneCash,
      PaymentMethod.bankTransfer => strings.paymentMethodBankTransfer,
      null => '—',
    };

String paymentStatusLabel(AppStrings strings, PaymentStatus status) =>
    switch (status) {
      PaymentStatus.approved => strings.paymentStatusApproved,
      PaymentStatus.rejected => strings.paymentStatusRejected,
      PaymentStatus.submitted ||
      PaymentStatus.unknown => strings.paymentStatusPending,
    };
