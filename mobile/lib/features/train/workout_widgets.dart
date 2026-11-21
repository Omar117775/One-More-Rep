import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/meta_chip.dart';
import '../../components/status_chip.dart';
import '../../core/formatters.dart';
import '../../data/models/assignment.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/ai_strings.dart';
import '../../localization/app_strings.dart';
import '../../localization/count_strings.dart';
import '../programs/workout_program.dart';
import 'workout_path.dart';

/// Accent per path: gold for coach-managed, silver for personal. Used by
/// badges, hero icons and plan cards so the two paths never look alike.
Color workoutPathColor(WorkoutPath path) => switch (path) {
  WorkoutPath.coach => AppColors.silver,
  WorkoutPath.personal => AppColors.silver,
};

IconData workoutPathIcon(WorkoutPath path) => switch (path) {
  WorkoutPath.coach => AppIcons.groups,
  WorkoutPath.personal => AppIcons.profile,
};

String workoutPathBadgeLabel(AppStrings strings, WorkoutPath path) =>
    switch (path) {
      WorkoutPath.coach => strings.workoutBadgeCoach,
      WorkoutPath.personal => strings.workoutBadgePersonal,
    };

/// "COACH" / "PERSONAL" badge: icon plus label (never color alone).
class WorkoutPathBadge extends StatelessWidget {
  const WorkoutPathBadge({required this.path, super.key});

  final WorkoutPath path;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final color = workoutPathColor(path);
    return Container(
      padding: const EdgeInsets.symmetric(
        horizontal: AppSpacing.sm,
        vertical: AppSpacing.xxs,
      ),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.14),
        borderRadius: BorderRadius.circular(AppRadii.pill),
        border: Border.all(color: color.withValues(alpha: 0.5)),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(workoutPathIcon(path), size: AppIconSizes.xs, color: color),
          const SizedBox(width: AppSpacing.xxs),
          Flexible(
            child: Text(
              workoutPathBadgeLabel(strings, path),
              style: AppText.microLabel.copyWith(color: color),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
          ),
        ],
      ),
    );
  }
}

/// Metal hero card that opens each path: badge, title, supporting copy and an
/// optional call to action.
class WorkoutHeroCard extends StatelessWidget {
  const WorkoutHeroCard({
    required this.path,
    required this.title,
    required this.subtitle,
    this.action,
    super.key,
  });

  final WorkoutPath path;
  final String title;
  final String subtitle;
  final Widget? action;

  @override
  Widget build(BuildContext context) {
    final color = workoutPathColor(path);
    return OmrCard(
      metal: true,
      padding: const EdgeInsets.all(AppSpacing.lg),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: AppSpacing.xxl - AppSpacing.xs,
                height: AppSpacing.xxl - AppSpacing.xs,
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  color: color.withValues(alpha: 0.14),
                  border: Border.all(color: color.withValues(alpha: 0.5)),
                ),
                child: Icon(
                  workoutPathIcon(path),
                  size: AppIconSizes.md,
                  color: color,
                ),
              ),
              const SizedBox(width: AppSpacing.sm),
              Flexible(child: WorkoutPathBadge(path: path)),
            ],
          ),
          const SizedBox(height: AppSpacing.md),
          Text(title, style: AppText.headline),
          const SizedBox(height: AppSpacing.xs),
          Text(subtitle, style: AppText.secondary),
          if (action != null) ...[
            const SizedBox(height: AppSpacing.md),
            action!,
          ],
        ],
      ),
    );
  }
}

String assignmentStatusLabel(AppStrings strings, Assignment a) => a.isActive
    ? strings.trainActive
    : a.isUpcoming
    ? strings.trainUpcoming
    : strings.trainEnded;

Color assignmentStatusColor(Assignment a) => a.isActive
    ? AppColors.silver
    : a.isUpcoming
    ? AppColors.silverMid
    : AppColors.muted;

/// Card for one coach-assigned plan: name, status, coach instructions (the
/// program description), counts and the assignment window.
class CoachPlanCard extends StatelessWidget {
  const CoachPlanCard({
    required this.assignment,
    required this.onTap,
    super.key,
  });

  final Assignment assignment;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final program = assignment.program;
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpacing.md),
      child: OmrCard(
        onTap: onTap,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    program.name,
                    style: AppText.title,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
                const SizedBox(width: AppSpacing.sm),
                OmrStatusChip(
                  label: assignmentStatusLabel(strings, assignment),
                  color: assignmentStatusColor(assignment),
                ),
              ],
            ),
            if (program.description.isNotEmpty) ...[
              const SizedBox(height: AppSpacing.xs),
              Text(
                program.description,
                style: AppText.secondary,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
              ),
            ],
            const SizedBox(height: AppSpacing.sm),
            Wrap(
              spacing: AppSpacing.sm,
              runSpacing: AppSpacing.xs,
              children: [
                const WorkoutPathBadge(path: WorkoutPath.coach),
                OmrMetaChip(
                  icon: AppIcons.calendarWeek,
                  text: strings.countDays(program.days.length),
                ),
                OmrMetaChip(
                  icon: AppIcons.workout,
                  text: strings.countExercises(program.totalExercises),
                ),
                if (assignment.startsOn != null)
                  OmrMetaChip(
                    text:
                        '${strings.trainStarts} ${formatDate(assignment.startsOn, locale: locale)}',
                  ),
                if (assignment.endsOn != null)
                  OmrMetaChip(
                    text:
                        '${strings.trainEnds} ${formatDate(assignment.endsOn, locale: locale)}',
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

/// Card for one personal plan with its "Start Workout" action.
class PersonalPlanCard extends StatelessWidget {
  const PersonalPlanCard({
    required this.program,
    required this.onOpen,
    required this.onStart,
    super.key,
  });

  final WorkoutProgram program;
  final VoidCallback onOpen;

  /// Null when the plan cannot be started (inactive, no self-assignment).
  final VoidCallback? onStart;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpacing.md),
      child: OmrCard(
        onTap: onOpen,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    program.name,
                    style: AppText.title,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
                const SizedBox(width: AppSpacing.sm),
                OmrStatusChip(
                  label: program.isActive
                      ? strings.trainActive
                      : strings.programsInactive,
                  color: program.isActive
                      ? AppColors.silverHigh
                      : AppColors.muted,
                ),
              ],
            ),
            if (program.description.isNotEmpty) ...[
              const SizedBox(height: AppSpacing.xs),
              Text(
                program.description,
                style: AppText.secondary,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
              ),
            ],
            const SizedBox(height: AppSpacing.sm),
            Wrap(
              spacing: AppSpacing.sm,
              runSpacing: AppSpacing.xs,
              children: [
                const WorkoutPathBadge(path: WorkoutPath.personal),
                if (program.isAi)
                  OmrMetaChip(icon: AppIcons.ai, text: strings.aiAiBadge),
                OmrMetaChip(
                  icon: AppIcons.calendarWeek,
                  text: strings.countDays(program.days.length),
                ),
                OmrMetaChip(
                  icon: AppIcons.workout,
                  text: strings.countExercises(program.totalExercises),
                ),
              ],
            ),
            if (onStart != null) ...[
              const SizedBox(height: AppSpacing.md),
              OmrStartWorkoutButton(onPressed: onStart!),
            ],
          ],
        ),
      ),
    );
  }
}

/// "Start Workout" action shared by plan cards and day rows.
class OmrStartWorkoutButton extends StatelessWidget {
  const OmrStartWorkoutButton({required this.onPressed, super.key});

  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    return OmrButton(
      label: AppStrings.of(context).workoutStart,
      icon: AppIcons.play,
      onPressed: onPressed,
    );
  }
}
