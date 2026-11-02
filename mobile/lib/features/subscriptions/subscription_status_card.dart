import 'package:flutter/material.dart';

import '../../components/common.dart';
import '../../components/status_chip.dart';
import '../../core/formatters.dart';
import '../../design/motion/progress_ring_bar.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import 'subscription.dart';

/// Shows whether the backend currently grants access: active until a date,
/// expired, or never subscribed. Purely presentational: the state comes from
/// `has_access` / `current` as returned by the API.
class SubscriptionStatusCard extends StatelessWidget {
  const SubscriptionStatusCard({required this.overview, super.key});

  final SubscriptionOverview overview;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final current = overview.current;
    final next = overview.next;

    final String title;
    final String body;
    final String chip;
    final Color color;
    final IconData icon;
    if (overview.hasAccess) {
      title = current?.planName.isNotEmpty == true
          ? current!.planName
          : strings.subStatusActive;
      body = current?.endsAt == null
          ? strings.subStatusActive
          : strings.subActiveUntil.replaceAll(
              '{date}',
              formatDate(current!.endsAt!.toLocal(), locale: locale),
            );
      chip = strings.subStatusActive;
      color = AppColors.goldLight;
      icon = Icons.verified_outlined;
    } else if (overview.hasLapsed) {
      title = strings.subExpiredTitle;
      body = strings.subExpiredBody.replaceAll(
        '{date}',
        formatDate(_lastEnd(overview.history)?.toLocal(), locale: locale),
      );
      chip = strings.subStatusExpired;
      color = AppColors.danger;
      icon = Icons.lock_clock_outlined;
    } else {
      title = strings.subNoneTitle;
      body = strings.subNoneBody;
      chip = strings.subStatusExpired;
      color = AppColors.muted;
      icon = Icons.card_membership_outlined;
    }

    return OmrCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              if (overview.hasAccess && current != null) ...[
                _CycleRing(subscription: current, strings: strings),
                const SizedBox(width: AppSpacing.md),
              ] else ...[
                Icon(icon, color: color, size: 32),
                const SizedBox(width: AppSpacing.md),
              ],
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      title,
                      style: AppText.headline.copyWith(
                        fontSize: AppFontSizes.heading,
                      ),
                    ),
                    const SizedBox(height: AppSpacing.xs / 2),
                    Text(body, style: AppText.secondary),
                  ],
                ),
              ),
            ],
          ),
          if (overview.hasAccess || overview.hasLapsed) ...[
            const SizedBox(height: AppSpacing.sm),
            OmrStatusChip(label: chip, color: color),
          ],
          if (next?.startsAt != null) ...[
            const SizedBox(height: AppSpacing.sm),
            Text(
              strings.subNextStarts.replaceAll(
                '{date}',
                formatDate(next!.startsAt!.toLocal(), locale: locale),
              ),
              style: AppText.caption,
            ),
          ],
        ],
      ),
    );
  }

  static DateTime? _lastEnd(List<UserSubscription> history) {
    DateTime? best;
    for (final item in history) {
      final end = item.endsAt;
      if (end != null && (best == null || end.isAfter(best))) best = end;
    }
    return best;
  }
}

/// Remaining-time ring derived from the subscription's own start/end dates
/// (display only; the backend decides when access actually ends).
class _CycleRing extends StatelessWidget {
  const _CycleRing({required this.subscription, required this.strings});

  final UserSubscription subscription;
  final AppStrings strings;

  @override
  Widget build(BuildContext context) {
    final start = subscription.startsAt;
    final end = subscription.endsAt;
    var remaining = 0;
    var progress = 0.0;
    if (start != null && end != null && end.isAfter(start)) {
      final now = DateTime.now().toUtc();
      final total = end.difference(start).inHours;
      final left = end.difference(now).inHours;
      remaining = left <= 0 ? 0 : (left / 24).ceil();
      progress = total > 0 ? (left / total).clamp(0.0, 1.0) : 0.0;
    }
    return Stack(
      alignment: Alignment.center,
      children: [
        ProgressRingBar(value: progress, size: 84, strokeWidth: 9),
        Text(
          '${formatInteger(remaining, locale: strings.localeName)}\n'
          '${strings.subscriptionsDaysRemaining}',
          textAlign: TextAlign.center,
          style: AppText.microLabel.copyWith(height: 1.2),
        ),
      ],
    );
  }
}
