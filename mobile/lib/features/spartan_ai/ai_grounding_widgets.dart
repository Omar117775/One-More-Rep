import 'package:flutter/material.dart';

import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/ai_strings.dart';
import '../../localization/app_strings.dart';
import 'ai_chat_widgets.dart' show textDirectionFor;
import 'ai_models.dart';

/// Grounding of an assistant answer, visually separate from the AI text:
/// verified records (success edge, chips), an "AI suggestion" badge with a
/// not-verified note (warning edge) and an estimate warning. Renders nothing
/// without grounding (old messages, user bubbles).
class AiGroundingSection extends StatelessWidget {
  const AiGroundingSection({required this.grounding, super.key});

  final AiGrounding? grounding;

  @override
  Widget build(BuildContext context) {
    final grounding = this.grounding;
    if (grounding == null || grounding.isEmpty) {
      return const SizedBox.shrink();
    }
    final strings = AppStrings.of(context);
    return Padding(
      key: const ValueKey('ai-grounding'),
      padding: const EdgeInsets.only(top: AppSpacing.sm),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisSize: MainAxisSize.min,
        children: [
          if (grounding.sources.isNotEmpty)
            _VerifiedSources(sources: grounding.sources),
          if (grounding.hasSuggestion) ...[
            if (grounding.sources.isNotEmpty)
              const SizedBox(height: AppSpacing.xs),
            _Note(
              key: const ValueKey('ai-suggestion-note'),
              icon: AppIcons.sparkle,
              color: AppColors.warning,
              title: strings.aiSuggestionBadge,
              text: strings.aiSuggestionNote,
            ),
          ],
          if (grounding.nutritionEstimate) ...[
            if (grounding.sources.isNotEmpty || grounding.hasSuggestion)
              const SizedBox(height: AppSpacing.xs),
            _Note(
              key: const ValueKey('ai-estimate-note'),
              icon: AppIcons.warning,
              color: AppColors.warning,
              text: strings.aiEstimateNote,
            ),
          ],
        ],
      ),
    );
  }
}

IconData _iconFor(AiGroundingType type) => switch (type) {
  AiGroundingType.exercise => AppIcons.weight,
  AiGroundingType.food => AppIcons.nutrition,
  AiGroundingType.workoutPlan => AppIcons.workout,
  AiGroundingType.nutritionPlan => AppIcons.checklist,
};

class _VerifiedSources extends StatelessWidget {
  const _VerifiedSources({required this.sources});

  final List<AiGroundingSource> sources;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Semantics(
      container: true,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Icon(
                AppIcons.verified,
                size: AppIconSizes.xs,
                color: AppColors.success,
              ),
              const SizedBox(width: AppSpacing.xs),
              Flexible(
                child: Text(
                  strings.aiVerifiedTitle,
                  style: AppText.microLabel.copyWith(color: AppColors.success),
                ),
              ),
            ],
          ),
          const SizedBox(height: AppSpacing.xs),
          Wrap(
            spacing: AppSpacing.xs,
            runSpacing: AppSpacing.xs,
            children: [
              for (final source in sources) _SourceChip(source: source),
            ],
          ),
        ],
      ),
    );
  }
}

class _SourceChip extends StatelessWidget {
  const _SourceChip({required this.source});

  final AiGroundingSource source;

  @override
  Widget build(BuildContext context) {
    return DecoratedBox(
      key: ValueKey('ai-source-${source.type.wire}-${source.label}'),
      decoration: BoxDecoration(
        color: AppColors.success.withValues(alpha: 0.12),
        borderRadius: BorderRadius.circular(AppRadii.sm),
        border: Border.all(color: AppColors.success.withValues(alpha: 0.5)),
      ),
      child: Padding(
        padding: const EdgeInsets.symmetric(
          horizontal: AppSpacing.sm,
          vertical: AppSpacing.xs,
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(
              _iconFor(source.type),
              size: AppIconSizes.xs,
              color: AppColors.success,
            ),
            const SizedBox(width: AppSpacing.xs),
            Flexible(
              child: Text(
                source.label,
                textDirection: textDirectionFor(source.label),
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: AppText.caption.copyWith(color: AppColors.silverHigh),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _Note extends StatelessWidget {
  const _Note({
    required this.icon,
    required this.color,
    required this.text,
    this.title,
    super.key,
  });

  final IconData icon;
  final Color color;
  final String text;
  final String? title;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      container: true,
      child: DecoratedBox(
        decoration: BoxDecoration(
          color: color.withValues(alpha: 0.1),
          borderRadius: BorderRadius.circular(AppRadii.sm),
          border: Border.all(color: color.withValues(alpha: 0.5)),
        ),
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.sm),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Padding(
                padding: const EdgeInsets.only(top: AppSpacing.hairline),
                child: Icon(icon, size: AppIconSizes.xs, color: color),
              ),
              const SizedBox(width: AppSpacing.xs),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    if (title != null)
                      Text(
                        title!,
                        style: AppText.microLabel.copyWith(color: color),
                      ),
                    Text(
                      text,
                      style: AppText.caption.copyWith(color: AppColors.silver),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
