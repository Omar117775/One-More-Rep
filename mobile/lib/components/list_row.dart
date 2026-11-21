import 'package:flutter/material.dart';

import '../design/app_icons.dart';
import '../design/tokens.dart';
import 'common.dart';

/// Standard list row: leading icon, title, optional subtitle and trailing
/// widget. Shows a direction-aware chevron when tappable and no [trailing]
/// is given. At least 48dp tall.
class OmrListRow extends StatelessWidget {
  const OmrListRow({
    required this.title,
    this.subtitle,
    this.leadingIcon,
    this.trailing,
    this.onTap,
    this.destructive = false,
    super.key,
  });

  final String title;
  final String? subtitle;
  final IconData? leadingIcon;
  final Widget? trailing;
  final VoidCallback? onTap;
  final bool destructive;

  @override
  Widget build(BuildContext context) {
    final tint = destructive ? AppColors.danger : AppColors.silverMid;
    final end =
        trailing ??
        (onTap == null
            ? null
            : const Icon(
                AppIcons.chevronForward,
                size: AppIconSizes.sm,
                color: AppColors.silverDim,
              ));
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(AppRadii.md),
      child: ConstrainedBox(
        constraints: const BoxConstraints(minHeight: AppSpacing.touchTarget),
        child: Padding(
          padding: const EdgeInsets.symmetric(
            horizontal: AppSpacing.md,
            vertical: AppSpacing.xs,
          ),
          child: Row(
            children: [
              if (leadingIcon != null) ...[
                Icon(leadingIcon, size: AppIconSizes.md, color: tint),
                const SizedBox(width: AppSpacing.md),
              ],
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      title,
                      style: AppText.body.copyWith(
                        color: destructive ? AppColors.danger : AppColors.white,
                      ),
                    ),
                    if (subtitle != null)
                      Text(subtitle!, style: AppText.secondary),
                  ],
                ),
              ),
              if (end != null) ...[const SizedBox(width: AppSpacing.sm), end],
            ],
          ),
        ),
      ),
    );
  }
}

/// A card of [OmrListRow]s separated by hairlines. Optional [title] renders a
/// [SectionHeader] above the group.
class OmrListGroup extends StatelessWidget {
  const OmrListGroup({required this.children, this.title, super.key});

  final List<Widget> children;
  final String? title;

  @override
  Widget build(BuildContext context) {
    final rows = <Widget>[];
    for (var i = 0; i < children.length; i++) {
      if (i > 0) {
        rows.add(const Divider(height: 1, indent: AppSpacing.md));
      }
      rows.add(children[i]);
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (title != null) SectionHeader(title: title!),
        OmrCard(
          padding: const EdgeInsets.symmetric(vertical: AppSpacing.xxs),
          child: Column(children: rows),
        ),
      ],
    );
  }
}
