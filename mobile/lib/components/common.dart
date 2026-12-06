import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../design/app_icons.dart';
import '../design/motion/pressable_scale.dart';
import '../design/tokens.dart';
import '../localization/account_strings.dart';
import '../localization/app_strings.dart';
import 'buttons.dart';

/// Show/hide toggle for password fields. Always carries a localized tooltip,
/// which is also the screen-reader label ("Show password" / "Hide password").
class PasswordVisibilityToggle extends StatelessWidget {
  const PasswordVisibilityToggle({
    super.key,
    required this.obscured,
    required this.onPressed,
  });

  /// True while the password is hidden (the button then offers "Show").
  final bool obscured;
  final VoidCallback? onPressed;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return IconButton(
      onPressed: onPressed,
      tooltip: obscured ? strings.showPassword : strings.hidePassword,
      icon: Icon(obscured ? AppIcons.visibilityOff : AppIcons.visibility),
    );
  }
}

/// Premium dark card. [metal] adds the brushed-metal fill with a silver edge
/// (hero and featured cards); the default is a flat graphite layer.
/// Tappable cards get motion-system press feedback (honors reduced motion).
class OmrCard extends StatelessWidget {
  const OmrCard({
    required this.child,
    this.onTap,
    this.padding = const EdgeInsets.all(AppSpacing.md),
    this.metal = false,
    super.key,
  });

  final Widget child;
  final VoidCallback? onTap;
  final EdgeInsetsGeometry padding;
  final bool metal;

  @override
  Widget build(BuildContext context) {
    final radius = BorderRadius.circular(AppRadii.md);
    final Widget card = metal
        ? DecoratedBox(
            // 1dp gradient edge: light silver at the top-left fading to border.
            decoration: BoxDecoration(
              borderRadius: radius,
              gradient: const LinearGradient(
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
                colors: [AppColors.silverDim, AppColors.border],
              ),
            ),
            child: Padding(
              padding: const EdgeInsets.all(1),
              child: DecoratedBox(
                decoration: BoxDecoration(
                  borderRadius: BorderRadius.circular(AppRadii.md - 1),
                  gradient: AppGradients.metal,
                ),
                child: Padding(padding: padding, child: child),
              ),
            ),
          )
        : DecoratedBox(
            decoration: BoxDecoration(
              color: AppColors.surface,
              borderRadius: radius,
              border: Border.all(color: AppColors.border),
            ),
            child: Padding(padding: padding, child: child),
          );
    if (onTap == null) return card;
    return PressableScale(
      child: Material(
        color: AppColors.transparent,
        borderRadius: radius,
        clipBehavior: Clip.antiAlias,
        child: InkWell(onTap: onTap, borderRadius: radius, child: card),
      ),
    );
  }
}

/// Section header with accent bar and optional action.
class SectionHeader extends StatelessWidget {
  const SectionHeader({
    required this.title,
    this.actionLabel,
    this.onAction,
    super.key,
  });

  final String title;
  final String? actionLabel;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Padding(
      padding: const EdgeInsetsDirectional.only(
        start: AppSpacing.xs,
        end: AppSpacing.xs,
        bottom: AppSpacing.sm,
      ),
      child: Row(
        children: [
          Container(
            width: AppNav.indicatorThickness,
            height: AppIconSizes.sm,
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(AppRadii.xs),
              gradient: AppGradients.silver,
            ),
          ),
          const SizedBox(width: AppSpacing.sm),
          Expanded(
            child: Text(
              title,
              style: AppText.title,
              overflow: TextOverflow.ellipsis,
            ),
          ),
          if (actionLabel != null)
            TextButton(onPressed: onAction, child: Text(strings.seeAll)),
        ],
      ),
    );
  }
}

/// Primary full-width gold button with loading state. Thin wrapper over
/// [OmrButton] kept for existing call sites.
class PrimaryButton extends StatelessWidget {
  const PrimaryButton({
    required this.label,
    this.onPressed,
    this.loading = false,
    super.key,
  });

  final String label;
  final VoidCallback? onPressed;
  final bool loading;

  @override
  Widget build(BuildContext context) =>
      OmrButton(label: label, onPressed: onPressed, loading: loading);
}

/// Rounded icon action chip used for quick actions and card rows.
class QuickActionTile extends StatelessWidget {
  const QuickActionTile({
    required this.icon,
    required this.label,
    required this.onTap,
    super.key,
  });

  final IconData icon;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: AppColors.transparent,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(AppRadii.md),
        child: Container(
          constraints: const BoxConstraints(minHeight: AppSpacing.touchTarget),
          padding: const EdgeInsets.all(AppSpacing.xs),
          decoration: BoxDecoration(
            gradient: AppGradients.metal,
            borderRadius: BorderRadius.circular(AppRadii.md),
            border: Border.all(color: AppColors.border),
          ),
          // Scale down instead of overflowing in short grid cells at large
          // text scales.
          child: FittedBox(
            fit: BoxFit.scaleDown,
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(icon, color: AppColors.silver, size: AppIconSizes.md),
                const SizedBox(height: AppSpacing.xxs),
                // Single line keeps the tile usable at narrow phone widths where
                // the grid cell is short; the full label remains in the tooltip.
                Tooltip(
                  message: label,
                  child: Text(
                    label,
                    style: AppText.secondary.copyWith(
                      fontSize: AppFontSizes.label,
                    ),
                    textAlign: TextAlign.center,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// Icon pill button (edit/delete confirm rows), 44dp touch target.
class IconPill extends StatelessWidget {
  const IconPill({
    required this.icon,
    required this.tooltip,
    this.onPressed,
    super.key,
  });

  final IconData icon;
  final String tooltip;
  final VoidCallback? onPressed;

  @override
  Widget build(BuildContext context) {
    return IconButton(
      tooltip: tooltip,
      onPressed: onPressed,
      icon: Icon(icon, size: AppIconSizes.md),
      style: IconButton.styleFrom(
        backgroundColor: AppColors.surface,
        side: const BorderSide(color: AppColors.border),
      ),
    );
  }
}

/// Localized text field with consistent dark styling.
class OmrTextField extends StatelessWidget {
  const OmrTextField({
    required this.label,
    this.controller,
    this.validator,
    this.keyboardType,
    this.obscure = false,
    this.enabled = true,
    this.suffixIcon,
    this.hintText,
    this.autoValidate,
    this.onChanged,
    this.textInputAction,
    this.textDirection,
    this.inputFormatters,
    this.maxLength,
    this.autofillHints,
    super.key,
  });

  final String label;
  final TextEditingController? controller;
  final String? Function(String?)? validator;

  /// Optional input filters (e.g. digits only for one-time codes).
  final List<TextInputFormatter>? inputFormatters;

  /// Hard character limit; the length counter is hidden.
  final int? maxLength;

  /// Autofill hints (e.g. one-time code); needs an enclosing AutofillGroup.
  final Iterable<String>? autofillHints;
  final TextInputType? keyboardType;
  final bool obscure;
  final bool enabled;
  final Widget? suffixIcon;
  final String? hintText;
  final AutovalidateMode? autoValidate;
  final ValueChanged<String>? onChanged;

  /// Keyboard action. [TextInputAction.next] moves focus to the next field.
  final TextInputAction? textInputAction;

  /// Forces the typing direction for inherently LTR values (e-mail, codes)
  /// so they stay readable inside an Arabic (RTL) layout.
  final TextDirection? textDirection;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: AppText.caption),
        const SizedBox(height: AppSpacing.xs),
        TextFormField(
          controller: controller,
          validator: validator,
          keyboardType: keyboardType,
          obscureText: obscure,
          textDirection: textDirection,
          enabled: enabled,
          onChanged: onChanged,
          textInputAction: textInputAction,
          inputFormatters: inputFormatters,
          maxLength: maxLength,
          autofillHints: autofillHints,
          autovalidateMode: autoValidate ?? AutovalidateMode.onUserInteraction,
          decoration: InputDecoration(
            counterText: maxLength == null ? null : '',
            hintText: hintText,
            suffixIcon: suffixIcon,
          ),
        ),
      ],
    );
  }
}
