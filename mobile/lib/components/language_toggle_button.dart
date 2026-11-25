import 'package:flutter/material.dart';

import '../core/app_scope.dart';
import '../design/tokens.dart';
import '../localization/app_strings.dart';

/// Compact language switch for screens a user sees before signing in
/// (splash, onboarding, auth, activation). Shows the language it will switch
/// TO, always written in that language ("English" while Arabic is active,
/// "العربية" while English is active). The choice goes through
/// `AppController.setLocale`, so it persists exactly like the Settings one.
/// Renders nothing when no `AppScope` is installed.
class LanguageToggleButton extends StatelessWidget {
  const LanguageToggleButton({super.key});

  @override
  Widget build(BuildContext context) {
    final controller = AppScope.maybeOf(context);
    if (controller == null) return const SizedBox.shrink();
    final toEnglish = controller.isArabic;
    final label = toEnglish
        ? AppStrings.english.languageEnglish
        : AppStrings.arabic.languageArabic;
    void toggle() => controller.setLocale(Locale(toEnglish ? 'en' : 'ar'));
    // excludeSemantics drops the TextButton's own tap action, so the merged
    // node needs onTap or screen readers could not activate it (device QA).
    return Semantics(
      button: true,
      label: label,
      onTap: toggle,
      excludeSemantics: true,
      child: TextButton(
        key: const Key('language-toggle'),
        style: TextButton.styleFrom(
          minimumSize: const Size(
            AppSpacing.touchTarget,
            AppSpacing.touchTarget,
          ),
          padding: const EdgeInsets.symmetric(horizontal: AppSpacing.sm),
          foregroundColor: AppColors.silver,
        ),
        onPressed: toggle,
        child: Directionality(
          textDirection: toEnglish ? TextDirection.ltr : TextDirection.rtl,
          child: Text(label, style: AppText.caption),
        ),
      ),
    );
  }
}
