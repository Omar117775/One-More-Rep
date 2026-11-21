import 'package:flutter/material.dart';

import '../design/tokens.dart';
import '../features/activation/plans_screen.dart';
import '../features/subscriptions/subscriptions_screen.dart';
import '../localization/app_strings.dart';
import '../localization/plan_strings.dart';
import 'buttons.dart';
import 'common.dart';
import '../design/app_icons.dart';

/// Branded notice shown wherever a trainee write is rejected by the backend
/// with `subscription_expired`. It explains the state and links to the
/// subscriptions screen; the backend alone decides whether access exists.
class SubscriptionRequiredPanel extends StatelessWidget {
  const SubscriptionRequiredPanel({this.onViewSubscription, super.key});

  /// Overrides the default navigation to [SubscriptionsScreen] (tests).
  final VoidCallback? onViewSubscription;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return OmrCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(AppIcons.lock, color: AppColors.silver, size: 22),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: Text(strings.subRequiredTitle, style: AppText.title),
              ),
            ],
          ),
          const SizedBox(height: AppSpacing.xs),
          Text(strings.subRequiredBody, style: AppText.secondary),
          const SizedBox(height: AppSpacing.md),
          SizedBox(
            width: double.infinity,
            child: OutlinedButton(
              onPressed:
                  onViewSubscription ??
                  () => Navigator.of(context).push(
                    MaterialPageRoute<void>(
                      builder: (_) => const SubscriptionsScreen(),
                    ),
                  ),
              child: Text(strings.subRequiredCta),
            ),
          ),
        ],
      ),
    );
  }
}

/// Notice for a 403 `subscription_feature_required`: the active plan does not
/// include [feature] (`workout` or `nutrition`). The backend decides; this
/// only explains and offers the plans flow.
class SubscriptionFeatureRequiredPanel extends StatelessWidget {
  const SubscriptionFeatureRequiredPanel({
    this.feature,
    this.onViewPlans,
    super.key,
  });

  final String? feature;

  /// Overrides the default navigation to [PlansScreen] (tests).
  final VoidCallback? onViewPlans;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return OmrCard(
      key: const ValueKey('feature-required-panel'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(
                AppIcons.lock,
                color: AppColors.silver,
                size: AppIconSizes.md,
              ),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: Text(
                  strings.featureRequiredTitle(feature),
                  style: AppText.title,
                ),
              ),
            ],
          ),
          const SizedBox(height: AppSpacing.xs),
          Text(strings.featureRequiredBody, style: AppText.secondary),
          const SizedBox(height: AppSpacing.md),
          OmrButton(
            label: strings.featureViewPlans,
            icon: AppIcons.arrowForward,
            variant: OmrButtonVariant.secondary,
            onPressed:
                onViewPlans ??
                () => Navigator.of(context).push(
                  MaterialPageRoute<void>(builder: (_) => const PlansScreen()),
                ),
          ),
        ],
      ),
    );
  }
}
