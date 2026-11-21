import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/day_header.dart';
import '../../components/status_chip.dart';
import '../../data/models/assignment.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/builder_strings.dart';
import '../programs/program_ui.dart';
import 'session_log_screen.dart';
import 'workout_path.dart';
import 'workout_widgets.dart';

/// Coach-assigned plan: status, the coach's instructions and every day with
/// its prescribed exercises. Each day starts a logging session through the
/// assignment; the backend decides whether that is allowed.
class AssignmentDetailScreen extends StatelessWidget {
  const AssignmentDetailScreen({required this.assignment, super.key});

  final Assignment assignment;

  static Future<void> push(BuildContext context, Assignment assignment) {
    return Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => AssignmentDetailScreen(assignment: assignment),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final program = assignment.program;
    return Scaffold(
      appBar: AppBar(
        title: Text(program.name, maxLines: 1, overflow: TextOverflow.ellipsis),
      ),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(
            maxWidth: AppBreakpoints.contentMax,
          ),
          child: ListView(
            padding: const EdgeInsets.all(AppSpacing.lg),
            children: [
              Wrap(
                spacing: AppSpacing.sm,
                runSpacing: AppSpacing.xs,
                children: [
                  const WorkoutPathBadge(path: WorkoutPath.coach),
                  OmrStatusChip(
                    label: assignmentStatusLabel(strings, assignment),
                    color: assignmentStatusColor(assignment),
                  ),
                ],
              ),
              if (program.description.isNotEmpty) ...[
                const SizedBox(height: AppSpacing.md),
                OmrCard(
                  metal: true,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(strings.workoutInstructions, style: AppText.caption),
                      const SizedBox(height: AppSpacing.xs),
                      Text(program.description, style: AppText.body),
                    ],
                  ),
                ),
              ],
              for (final day in program.days)
                _DayCard(assignment: assignment, day: day),
              if (program.days.isEmpty)
                const Padding(
                  padding: EdgeInsets.only(top: AppSpacing.md),
                  child: OmrCard(child: SizedBox.shrink()),
                ),
              const SizedBox(height: AppSpacing.xl),
            ],
          ),
        ),
      ),
    );
  }
}

class _DayCard extends StatelessWidget {
  const _DayCard({required this.assignment, required this.day});

  final Assignment assignment;
  final ProgramDay day;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;

    return Padding(
      padding: const EdgeInsets.only(top: AppSpacing.md),
      child: OmrCard(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            OmrDayHeader(dayNumber: day.dayNumber, name: day.name),
            const SizedBox(height: AppSpacing.md),
            for (final exercise in day.exercises)
              _ExerciseRow(
                exercise: exercise,
                locale: locale,
                strings: strings,
              ),
            if (day.exercises.isEmpty)
              Text(strings.measurementsEmptySub, style: AppText.secondary),
            const SizedBox(height: AppSpacing.sm),
            OmrButton(
              label: strings.workoutStart,
              icon: AppIcons.play,
              variant: OmrButtonVariant.secondary,
              onPressed: day.exercises.isEmpty
                  ? null
                  : () {
                      SessionLogScreen.push(
                        context,
                        assignment: assignment,
                        day: day,
                      );
                    },
            ),
          ],
        ),
      ),
    );
  }
}

class _ExerciseRow extends StatelessWidget {
  const _ExerciseRow({
    required this.exercise,
    required this.locale,
    required this.strings,
  });

  final ProgramExercise exercise;
  final String locale;
  final AppStrings strings;

  @override
  Widget build(BuildContext context) {
    final tags = exerciseTargetTags(strings, locale, exercise);
    final instructions = exercise.exercise.instructions;
    return Container(
      margin: const EdgeInsets.only(bottom: AppSpacing.xs),
      padding: const EdgeInsets.all(AppSpacing.sm),
      decoration: BoxDecoration(
        color: AppColors.surfaceLight,
        borderRadius: BorderRadius.circular(AppRadii.sm),
        border: Border.all(color: AppColors.border),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Icon(
            AppIcons.workout,
            size: AppIconSizes.sm,
            color: AppColors.silver,
          ),
          const SizedBox(width: AppSpacing.sm),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(exercise.exercise.name, style: AppText.body),
                if (exercise.exercise.isRetired)
                  Padding(
                    padding: const EdgeInsets.only(top: AppSpacing.xxs),
                    child: OmrStatusChip(
                      label: strings.pbRetired,
                      color: AppColors.warning,
                    ),
                  ),
                const SizedBox(height: AppSpacing.xxs),
                Text(tags.join('  •  '), style: AppText.caption),
                if (instructions.isNotEmpty) ...[
                  const SizedBox(height: AppSpacing.xxs),
                  Text(
                    instructions,
                    style: AppText.secondary,
                    maxLines: 3,
                    overflow: TextOverflow.ellipsis,
                  ),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }
}
