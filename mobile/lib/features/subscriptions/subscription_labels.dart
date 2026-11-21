import '../../core/formatters.dart';
import '../../localization/app_strings.dart';
import '../../localization/checkout_strings.dart';
import '../../localization/count_strings.dart';
import '../coach/coach_models.dart';
import 'subscription.dart';

/// Localized, plural-correct duration ("1 month", "3 months", "شهر واحد", "٣ أشهر"; QA D14).
String durationLabel(AppStrings strings, String unit, int value) =>
    switch (unit) {
      'day' => strings.countDays(value),
      'week' => strings.countWeeks(value),
      'month' => strings.countMonths(value),
      'year' => strings.countYears(value),
      _ => formatInteger(value, locale: strings.localeName),
    };

String paymentMethodLabel(AppStrings strings, PaymentMethod? method) =>
    switch (method) {
      PaymentMethod.vodafoneCash => strings.paymentMethodVodafoneCash,
      PaymentMethod.bankTransfer => strings.paymentMethodBankTransfer,
      PaymentMethod.card => strings.checkoutMethodCard,
      PaymentMethod.wallet => strings.checkoutMethodWallet,
      PaymentMethod.fullyDiscounted => strings.checkoutMethodFullyDiscounted,
      PaymentMethod.legacy => strings.checkoutMethodLegacy,
      null => '—',
    };

String paymentStatusLabel(AppStrings strings, PaymentStatus status) =>
    switch (status) {
      PaymentStatus.paid => strings.paymentStatusPaid,
      PaymentStatus.failed => strings.paymentStatusFailed,
      PaymentStatus.expired => strings.paymentStatusExpired,
      PaymentStatus.canceled => strings.paymentStatusCanceled,
      PaymentStatus.fullyDiscounted => strings.paymentStatusFullyDiscounted,
      PaymentStatus.pending => strings.paymentStatusPending,
      PaymentStatus.approved => strings.paymentStatusApproved,
      PaymentStatus.rejected => strings.paymentStatusRejected,
      PaymentStatus.submitted ||
      PaymentStatus.unknown => strings.paymentStatusPending,
    };

String coachServiceLabel(AppStrings strings, CoachService service) =>
    switch (service) {
      CoachService.workout => strings.coachServiceWorkout,
      CoachService.nutrition => strings.coachServiceNutrition,
    };

/// "Workout · Coach name" for a per-coach service purchase; null for a
/// platform payment/receipt.
String? serviceSummary(
  AppStrings strings,
  CoachService? service,
  String? coachName,
) {
  final parts = [
    if (service != null) coachServiceLabel(strings, service),
    if (coachName != null && coachName.isNotEmpty) coachName,
  ];
  return parts.isEmpty ? null : parts.join(' · ');
}
