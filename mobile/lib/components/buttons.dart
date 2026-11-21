import 'package:flutter/material.dart';

import '../design/tokens.dart';

enum OmrButtonVariant {
  /// Gold fill, the single main action on a screen.
  primary,

  /// Silver outline for supporting actions.
  secondary,

  /// Text-only, lowest emphasis.
  ghost,

  /// Danger fill for irreversible actions.
  destructive,
}

/// Brand button with four variants, optional leading icon and loading state.
/// Full width by default (matches the theme buttons); set [expand] false for
/// inline use inside rows.
class OmrButton extends StatelessWidget {
  const OmrButton({
    required this.label,
    this.onPressed,
    this.variant = OmrButtonVariant.primary,
    this.icon,
    this.loading = false,
    this.expand = true,
    super.key,
  });

  final String label;
  final VoidCallback? onPressed;
  final OmrButtonVariant variant;
  final IconData? icon;
  final bool loading;
  final bool expand;

  @override
  Widget build(BuildContext context) {
    final disabled = loading || onPressed == null;
    final VoidCallback? handler = disabled ? null : onPressed;
    final size = expand
        ? const Size.fromHeight(AppSpacing.touchTarget + 4)
        : const Size(AppSpacing.touchTarget, AppSpacing.touchTarget + 4);

    final Widget content = loading
        ? SizedBox.square(
            dimension: AppIconSizes.md,
            child: CircularProgressIndicator(
              strokeWidth: 2.4,
              color: variant == OmrButtonVariant.secondary
                  ? AppColors.silver
                  : variant == OmrButtonVariant.ghost
                  ? AppColors.silver
                  : AppColors.onAccent,
            ),
          )
        : Text(label, maxLines: 1, overflow: TextOverflow.ellipsis);

    final Widget? lead = icon == null || loading
        ? null
        : Icon(icon, size: AppIconSizes.sm);

    Widget button;
    switch (variant) {
      case OmrButtonVariant.primary:
      case OmrButtonVariant.destructive:
        final style = FilledButton.styleFrom(
          minimumSize: size,
          backgroundColor: variant == OmrButtonVariant.destructive
              ? AppColors.danger
              : null,
          foregroundColor: variant == OmrButtonVariant.destructive
              ? AppColors.onAccent
              : null,
        );
        button = lead == null
            ? FilledButton(onPressed: handler, style: style, child: content)
            : FilledButton.icon(
                onPressed: handler,
                style: style,
                icon: lead,
                label: content,
              );
      case OmrButtonVariant.secondary:
        final style = OutlinedButton.styleFrom(minimumSize: size);
        button = lead == null
            ? OutlinedButton(onPressed: handler, style: style, child: content)
            : OutlinedButton.icon(
                onPressed: handler,
                style: style,
                icon: lead,
                label: content,
              );
      case OmrButtonVariant.ghost:
        final style = TextButton.styleFrom(minimumSize: size);
        button = lead == null
            ? TextButton(onPressed: handler, style: style, child: content)
            : TextButton.icon(
                onPressed: handler,
                style: style,
                icon: lead,
                label: content,
              );
    }
    return expand ? SizedBox(width: double.infinity, child: button) : button;
  }
}
