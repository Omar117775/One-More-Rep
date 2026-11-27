import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/checkout_strings.dart';
import '../../localization/plan_strings.dart';

/// Visual-only success / failure designs of the future checkout. It reads no
/// state, calls no repository and returns to the previous screen unchanged.
class CheckoutPreviewResultScreen extends StatelessWidget {
  const CheckoutPreviewResultScreen({required this.success, super.key});

  final bool success;

  static Future<void> push(BuildContext context, {required bool success}) =>
      Navigator.of(context).push(
        MaterialPageRoute<void>(
          builder: (_) => CheckoutPreviewResultScreen(success: success),
        ),
      );

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final color = success ? AppColors.success : AppColors.danger;
    return Scaffold(
      appBar: AppBar(title: Text(strings.previewBadge)),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(
            maxWidth: AppBreakpoints.contentMax,
          ),
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(AppSpacing.lg),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                PreviewBanner(
                  key: const ValueKey('preview-result-banner'),
                  text: strings.previewBanner,
                ),
                const SizedBox(height: AppSpacing.lg),
                OmrCard(
                  key: ValueKey(
                    success ? 'preview-success-card' : 'preview-failure-card',
                  ),
                  metal: true,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Center(
                        child: Icon(
                          success
                              ? AppIcons.checkCircle
                              : AppIcons.cancelCircle,
                          color: color,
                          size: AppIconSizes.xl,
                        ),
                      ),
                      const SizedBox(height: AppSpacing.sm),
                      Text(
                        success
                            ? strings.previewSuccessTitle
                            : strings.previewFailureTitle,
                        style: AppText.title,
                        textAlign: TextAlign.center,
                      ),
                      const SizedBox(height: AppSpacing.xs),
                      Text(
                        success
                            ? strings.previewSuccessBody
                            : strings.previewFailureBody,
                        style: AppText.secondary,
                        textAlign: TextAlign.center,
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: AppSpacing.lg),
                OmrButton(
                  key: const ValueKey('preview-result-back'),
                  label: strings.planBack,
                  icon: AppIcons.arrowBack,
                  onPressed: () => Navigator.of(context).maybePop(),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// Prominent "Preview only" notice.
class PreviewBanner extends StatelessWidget {
  const PreviewBanner({required this.text, super.key});

  final String text;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      liveRegion: true,
      container: true,
      child: DecoratedBox(
        decoration: BoxDecoration(
          color: AppColors.warning.withValues(alpha: 0.16),
          borderRadius: BorderRadius.circular(AppRadii.md),
          border: Border.all(color: AppColors.warning),
        ),
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.md),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Icon(
                AppIcons.info,
                color: AppColors.warning,
                size: AppIconSizes.md,
              ),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: Text(
                  text,
                  style: AppText.body.copyWith(color: AppColors.warning),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
