import 'package:flutter/material.dart';

import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import 'exercise.dart';
import '../../design/app_icons.dart';

/// Presentation helpers shared by the library screens. Icons per muscle group
/// and localized labels — the model itself stays localization-free.
IconData groupIcon(ExerciseGroup group) => switch (group) {
  ExerciseGroup.chest => AppIcons.shieldActive,
  ExerciseGroup.back => AppIcons.hand,
  ExerciseGroup.legs => AppIcons.walk,
  ExerciseGroup.shoulders => AppIcons.body,
  ExerciseGroup.arms => AppIcons.workout,
  ExerciseGroup.core => AppIcons.focus,
  ExerciseGroup.fullBody => AppIcons.body,
};

String groupLabel(AppStrings strings, ExerciseGroup group) => switch (group) {
  ExerciseGroup.chest => strings.groupChest,
  ExerciseGroup.back => strings.groupBack,
  ExerciseGroup.legs => strings.groupLegs,
  ExerciseGroup.shoulders => strings.groupShoulders,
  ExerciseGroup.arms => strings.groupArms,
  ExerciseGroup.core => strings.groupCore,
  ExerciseGroup.fullBody => strings.groupFullBody,
};

String difficultyLabel(AppStrings strings, ExerciseDifficulty difficulty) =>
    switch (difficulty) {
      ExerciseDifficulty.beginner => strings.difficultyBeginner,
      ExerciseDifficulty.intermediate => strings.difficultyIntermediate,
      ExerciseDifficulty.advanced => strings.difficultyAdvanced,
    };

/// Pill-shaped difficulty badge (token colors, label from [strings]).
class DifficultyPill extends StatelessWidget {
  const DifficultyPill({
    required this.strings,
    required this.difficulty,
    super.key,
  });

  final AppStrings strings;
  final ExerciseDifficulty difficulty;

  @override
  Widget build(BuildContext context) {
    final badge = difficultyBadge(strings, difficulty);
    return Container(
      padding: const EdgeInsets.symmetric(
        horizontal: AppSpacing.sm,
        vertical: AppSpacing.xxs,
      ),
      decoration: BoxDecoration(
        color: badge.color.withValues(alpha: 0.14),
        borderRadius: BorderRadius.circular(AppRadii.pill),
        border: Border.all(color: badge.color.withValues(alpha: 0.45)),
      ),
      child: Text(
        badge.label,
        style: AppText.microLabel.copyWith(color: badge.color),
      ),
    );
  }
}

/// Badge styling per difficulty: gold = advanced emphasis, bronze =
/// intermediate, muted = beginner. Token-driven only.
({String label, Color color}) difficultyBadge(
  AppStrings strings,
  ExerciseDifficulty difficulty,
) => switch (difficulty) {
  ExerciseDifficulty.beginner => (
    label: difficultyLabel(strings, difficulty),
    color: AppColors.muted,
  ),
  ExerciseDifficulty.intermediate => (
    label: difficultyLabel(strings, difficulty),
    color: AppColors.silverMid,
  ),
  ExerciseDifficulty.advanced => (
    label: difficultyLabel(strings, difficulty),
    color: AppColors.silver,
  ),
};
