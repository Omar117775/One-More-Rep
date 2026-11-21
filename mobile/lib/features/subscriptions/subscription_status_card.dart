import 'package:flutter/material.dart';

import '../../components/metal_text.dart';
import '../../components/progress_ring.dart';
import '../../components/status_chip.dart';
import '../../core/formatters.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/count_strings.dart';
import 'subscription.dart';
import '../../design/app_icons.dart';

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
      color = AppColors.silver;
      icon = AppIcons.verified;
    } else if (overview.hasLapsed) {
      title = strings.subExpiredTitle;
      body = strings.subExpiredBody.replaceAll(
        '{date}',
        formatDate(_lastEnd(overview.history)?.toLocal(), locale: locale),
      );
      chip = strings.subStatusExpired;
      color = AppColors.danger;
      icon = AppIcons.lockTimed;
    } else {
      title = strings.subNoneTitle;
      body = strings.subNoneBody;
      chip = strings.subStatusExpired;
      color = AppColors.muted;
      icon = AppIcons.membership;
    }

    final active = overview.hasAccess;
    final remaining = active && current != null
        ? _cycle(current)
        : (days: 0, progress: 0.0);

    // Premium status panel: metal surface, edge tinted by state (gold when
    // access is granted, danger when lapsed), metallic title.
    return DecoratedBox(
      decoration: BoxDecoration(
        gradient: AppGradients.metal,
        borderRadius: BorderRadius.circular(AppRadii.md),
        border: Border.all(
          color: active
              ? AppColors.silverDim
              : (overview.hasLapsed ? AppColors.danger : AppColors.border),
        ),
        boxShadow: active ? AppShadows.goldGlow : AppShadows.none,
      ),
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.md),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Icon(icon, color: color, size: AppIconSizes.md),
                const SizedBox(width: AppSpacing.xs),
                if (active || overview.hasLapsed)
                  OmrStatusChip(label: chip, color: color),
              ],
            ),
            const SizedBox(height: AppSpacing.md),
            Row(
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      OmrMetalText(
                        title,
                        style: AppText.headline,
                        gradient: active
                            ? AppGradients.silver
                            : AppGradients.silver,
                        maxLines: 2,
                      ),
                      const SizedBox(height: AppSpacing.xs),
                      Text(body, style: AppText.secondary),
                    ],
                  ),
                ),
                if (active && current != null) ...[
                  const SizedBox(width: AppSpacing.md),
                  OmrProgressRing(
                    value: remaining.progress,
                    centerLabel: formatInteger(
                      remaining.days,
                      locale: strings.localeName,
                    ),
                    caption: strings.daysRemainingFor(remaining.days),
                    size: 96,
                  ),
                ],
              ],
            ),
            if (next?.startsAt != null) ...[
              const SizedBox(height: AppSpacing.md),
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
      ),
    );
  }

  /// Remaining-time figures derived from the subscription's own start/end
  /// dates (display only; the backend decides when access actually ends).
  static ({int days, double progress}) _cycle(UserSubscription subscription) {
    final start = subscription.startsAt;
    final end = subscription.endsAt;
    var days = 0;
    var progress = 0.0;
    if (start != null && end != null && end.isAfter(start)) {
      final now = DateTime.now().toUtc();
      final total = end.difference(start).inHours;
      final left = end.difference(now).inHours;
      days = left <= 0 ? 0 : (left / 24).ceil();
      progress = total > 0 ? (left / total).clamp(0.0, 1.0) : 0.0;
    }
    return (days: days, progress: progress);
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
