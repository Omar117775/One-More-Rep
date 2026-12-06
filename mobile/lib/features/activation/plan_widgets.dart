import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/meta_chip.dart';
import '../../components/metal_text.dart';
import '../../components/states.dart';
import '../../core/api_exception.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../data/contract/plan_codes_contract.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/plan_strings.dart';
import '../subscriptions/subscription_labels.dart';
import '../../components/spartan_loader.dart';

/// "30 days" from `duration_days`; otherwise the unit and value ("3 months").
String planDurationLabel(AppStrings strings, ActivationPlan plan) {
  final days = plan.durationDays;
  if (days != null && days > 0) return durationLabel(strings, 'day', days);
  final unit = plan.durationUnit.endsWith('s')
      ? plan.durationUnit.substring(0, plan.durationUnit.length - 1)
      : plan.durationUnit;
  return durationLabel(strings, unit, plan.durationValue);
}

/// Server-formatted price when present, otherwise the minor units.
String planPriceLabel(AppStrings strings, ActivationPlan plan) =>
    plan.priceDisplay ??
    formatMinorUnits(
      plan.priceMinor,
      currency: plan.currency,
      locale: strings.localeName,
    );

/// Workout / Nutrition badges for the services a plan or subscription
/// includes. Renders nothing when neither is included.
class PlanServiceBadges extends StatelessWidget {
  const PlanServiceBadges({
    required this.workout,
    required this.nutrition,
    super.key,
  });

  final bool workout;
  final bool nutrition;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    if (!workout && !nutrition) return const SizedBox.shrink();
    return Wrap(
      spacing: AppSpacing.xs,
      runSpacing: AppSpacing.xs,
      children: [
        if (workout)
          OmrMetaChip(text: strings.planBadgeWorkout, icon: AppIcons.workout),
        if (nutrition)
          OmrMetaChip(
            text: strings.planBadgeNutrition,
            icon: AppIcons.nutrition,
          ),
      ],
    );
  }
}

/// One plan: name, description, duration, price, included services and the
/// "Choose plan" action. Everything shown is whatever the API returned.
class ActivationPlanCard extends StatelessWidget {
  const ActivationPlanCard({
    required this.plan,
    required this.onChoose,
    super.key,
  });

  final ActivationPlan plan;
  final VoidCallback onChoose;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return OmrCard(
      metal: true,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(plan.name, style: AppText.title),
          const SizedBox(height: AppSpacing.sm),
          Wrap(
            crossAxisAlignment: WrapCrossAlignment.end,
            spacing: AppSpacing.sm,
            children: [
              OmrMetalText(
                planPriceLabel(strings, plan),
                style: AppText.statLarge,
                gradient: AppGradients.silver,
                maxLines: 1,
              ),
              Text(planDurationLabel(strings, plan), style: AppText.secondary),
            ],
          ),
          if (plan.description != null) ...[
            const SizedBox(height: AppSpacing.sm),
            Text(plan.description!, style: AppText.body),
          ],
          if (plan.includesWorkout || plan.includesNutrition) ...[
            const SizedBox(height: AppSpacing.sm),
            Text(strings.planIncludesLabel, style: AppText.microLabel),
            const SizedBox(height: AppSpacing.xs),
            PlanServiceBadges(
              workout: plan.includesWorkout,
              nutrition: plan.includesNutrition,
            ),
          ],
          const SizedBox(height: AppSpacing.md),
          OmrButton(
            label: strings.planChoose,
            icon: AppIcons.arrowForward,
            onPressed: onChoose,
          ),
        ],
      ),
    );
  }
}

/// Loads GET /activation/plans and renders one card per plan. There are no
/// hardcoded plans: loading, error and empty states cover everything else.
class PlansList extends StatefulWidget {
  const PlansList({required this.onChoose, this.loader, super.key});

  final ValueChanged<ActivationPlan> onChoose;

  /// Test hook; defaults to the app's activation repository.
  final Future<List<ActivationPlan>> Function()? loader;

  @override
  State<PlansList> createState() => _PlansListState();
}

class _PlansListState extends State<PlansList> {
  Future<List<ActivationPlan>>? _future;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _future ??= _load();
  }

  Future<List<ActivationPlan>> _load() =>
      (widget.loader ?? AppScope.of(context).activation.plans)();

  void _retry() {
    final next = _load();
    setState(() {
      _future = next;
    });
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(strings.planChooseTitle, style: AppText.title),
        const SizedBox(height: AppSpacing.xs),
        Text(strings.planChooseBody, style: AppText.secondary),
        const SizedBox(height: AppSpacing.md),
        FutureBuilder<List<ActivationPlan>>(
          future: _future,
          builder: (context, snapshot) {
            if (snapshot.connectionState != ConnectionState.done) {
              return const Center(child: SpartanLoader());
            }
            if (snapshot.hasError) {
              final error = snapshot.error;
              return OmrErrorPanel(
                key: const ValueKey('plans-error'),
                message: error is ApiException && error.isNetwork
                    ? error.message
                    : strings.errorGeneric,
                onRetry: _retry,
              );
            }
            final plans = snapshot.data ?? const <ActivationPlan>[];
            if (plans.isEmpty) {
              return OmrEmptyPanel(
                key: const ValueKey('plans-empty'),
                icon: AppIcons.membership,
                title: strings.plansNoneTitle,
                subtitle: strings.plansNoneBody,
              );
            }
            return Column(
              children: [
                for (final plan in plans)
                  Padding(
                    padding: const EdgeInsets.only(bottom: AppSpacing.md),
                    child: ActivationPlanCard(
                      key: ValueKey('plan-${plan.id}'),
                      plan: plan,
                      onChoose: () => widget.onChoose(plan),
                    ),
                  ),
              ],
            );
          },
        ),
      ],
    );
  }
}
