/// Display-only snapshot of the plan shown in the preview-only checkout. It
/// carries labels exactly as the plans API provided them; nothing here is
/// sent anywhere and nothing is charged.
library;

import '../../data/contract/plan_codes_contract.dart';
import '../../localization/app_strings.dart';
import '../activation/plan_widgets.dart';
import '../coach/coach_models.dart';
import '../subscriptions/subscription.dart';
import '../subscriptions/subscription_labels.dart' as labels;
import '../../core/formatters.dart';

class CheckoutPlanPreview {
  const CheckoutPlanPreview({
    required this.name,
    required this.priceLabel,
    required this.durationLabel,
    this.description,
    this.includesWorkout = false,
    this.includesNutrition = false,
  });

  /// Platform plan from GET /activation/plans.
  factory CheckoutPlanPreview.fromActivationPlan(
    AppStrings strings,
    ActivationPlan plan,
  ) => CheckoutPlanPreview(
    name: plan.name,
    priceLabel: planPriceLabel(strings, plan),
    durationLabel: planDurationLabel(strings, plan),
    description: plan.description,
    includesWorkout: plan.includesWorkout,
    includesNutrition: plan.includesNutrition,
  );

  /// Coach service plan from the service-plans catalog.
  factory CheckoutPlanPreview.fromSubscriptionPlan(
    AppStrings strings,
    SubscriptionPlan plan,
  ) => CheckoutPlanPreview(
    name: plan.name,
    priceLabel: formatMinorUnits(
      plan.price.minor,
      currency: plan.price.currency,
      locale: strings.localeName,
    ),
    durationLabel: labels.durationLabel(
      strings,
      plan.durationUnit,
      plan.durationValue,
    ),
    description: plan.description,
    includesWorkout: plan.service == CoachService.workout,
    includesNutrition: plan.service == CoachService.nutrition,
  );

  final String name;
  final String priceLabel;
  final String durationLabel;
  final String? description;
  final bool includesWorkout;
  final bool includesNutrition;
}
