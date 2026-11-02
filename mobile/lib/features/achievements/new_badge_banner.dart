import 'package:flutter/material.dart';

import '../../design/motion/app_motion.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';

/// One subtle celebration for badges earned since the last view. Always a
/// single banner (first badge plus a count), never a stack. Fades in unless
/// reduced motion is on.
class NewBadgeBanner extends StatelessWidget {
  const NewBadgeBanner({
    required this.badgeKeys,
    required this.onDismiss,
    required this.onOpen,
    super.key,
  });

  final List<String> badgeKeys;
  final VoidCallback onDismiss;
  final VoidCallback onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final more = badgeKeys.length - 1;
    final suffix = more > 0 ? ' +$more' : '';
    final label =
        '${strings.achievementsNewBadge}: '
        '${strings.achievementTitle(badgeKeys.first)}$suffix';
    return TweenAnimationBuilder<double>(
      tween: Tween(begin: 0, end: 1),
      duration: AppMotion.resolve(context, AppMotion.medium),
      curve: AppMotion.easeOut,
      builder: (context, value, child) => Opacity(opacity: value, child: child),
      child: Semantics(
        liveRegion: true,
        child: DecoratedBox(
          decoration: BoxDecoration(
            color: AppColors.surface,
            borderRadius: BorderRadius.circular(AppRadii.pill),
            border: Border.all(color: AppColors.metallicGold),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Flexible(
                child: InkWell(
                  borderRadius: BorderRadius.circular(AppRadii.pill),
                  onTap: onOpen,
                  child: Padding(
                    padding: const EdgeInsetsDirectional.only(
                      start: AppSpacing.md,
                      top: AppSpacing.compact,
                      bottom: AppSpacing.compact,
                    ),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        const Icon(
                          Icons.military_tech,
                          color: AppColors.metallicGold,
                          size: 20,
                        ),
                        const SizedBox(width: AppSpacing.xs),
                        Flexible(
                          child: Text(
                            label,
                            style: AppText.secondary.copyWith(
                              color: AppColors.metallicGold,
                            ),
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
              IconButton(
                visualDensity: VisualDensity.compact,
                tooltip: strings.achievementsDismiss,
                icon: const Icon(Icons.close, size: 18),
                onPressed: onDismiss,
              ),
            ],
          ),
        ),
      ),
    );
  }
}
