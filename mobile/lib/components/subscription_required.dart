import 'package:flutter/material.dart';

import '../design/tokens.dart';
import '../features/subscriptions/subscriptions_screen.dart';
import '../localization/app_strings.dart';
import 'common.dart';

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
              const Icon(
                Icons.lock_outline_rounded,
                color: AppColors.goldLight,
                size: 22,
              ),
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
