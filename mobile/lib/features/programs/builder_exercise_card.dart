import 'package:flutter/material.dart';

import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/builder_strings.dart';
import 'builder_widgets.dart';
import 'program_builder_view_model.dart';
import 'program_draft.dart';

/// One exercise of a day: collapsed summary row with drag handle, and an
/// expandable inline editor (sets, reps, weight, rest, notes). Errors are
/// looked up by the backend path `days.<d>.exercises.<e>.<field>`.
class BuilderExerciseCard extends StatelessWidget {
  const BuilderExerciseCard({
    required this.dayIndex,
    required this.index,
    required this.exercise,
    required this.viewModel,
    required this.errorFor,
    required this.onRemove,
    super.key,
  });

  final int dayIndex;
  final int index;
  final DraftExercise exercise;
  final ProgramBuilderViewModel viewModel;
  final String? Function(String path) errorFor;
  final VoidCallback onRemove;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final hash = identityHashCode(exercise);
    final path = 'days.$dayIndex.exercises.$index';
    final problem = viewModel.rowHasProblem(dayIndex, index);

    return Container(
      margin: const EdgeInsets.only(bottom: AppSpacing.sm),
      decoration: BoxDecoration(
        color: AppColors.surfaceLight,
        borderRadius: BorderRadius.circular(AppRadii.md),
        border: Border.all(
          color: problem ? AppColors.danger : AppColors.border,
        ),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              ReorderableDragStartListener(
                index: index,
                child: Semantics(
                  label: strings.pbReorder,
                  child: SizedBox(
                    key: ValueKey('drag-$hash'),
                    width: AppSpacing.touchTarget,
                    height: AppSpacing.touchTarget,
                    child: const Icon(
                      AppIcons.dragHandle,
                      color: AppColors.silverMid,
                    ),
                  ),
                ),
              ),
              Expanded(
                child: InkWell(
                  key: ValueKey('toggle-$hash'),
                  onTap: () => viewModel.toggleExpanded(exercise),
                  child: Padding(
                    padding: const EdgeInsets.symmetric(
                      vertical: AppSpacing.sm,
                    ),
                    child: Row(
                      children: [
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                exercise.name,
                                style: AppText.body,
                                maxLines: 2,
                                overflow: TextOverflow.ellipsis,
                              ),
                              const SizedBox(height: AppSpacing.xxs),
                              ExerciseBadges(
                                metricType: exercise.metricType,
                                isCustom: exercise.isCustom,
                                isRetired: exercise.isRetired,
                              ),
                              const SizedBox(height: AppSpacing.xxs),
                              Text(
                                draftSummary(strings, exercise),
                                style: AppText.secondary,
                              ),
                            ],
                          ),
                        ),
                        Tooltip(
                          message: exercise.expanded
                              ? strings.pbCollapse
                              : strings.pbExpand,
                          child: Icon(
                            exercise.expanded
                                ? AppIcons.caretUp
                                : AppIcons.caretDown,
                            size: AppIconSizes.sm,
                            color: AppColors.silverMid,
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
              IconButton(
                key: ValueKey('remove-$hash'),
                tooltip: strings.builderRemove,
                icon: const Icon(AppIcons.trash, color: AppColors.danger),
                onPressed: onRemove,
              ),
            ],
          ),
          if (!exercise.expanded && problem)
            Padding(
              padding: const EdgeInsetsDirectional.only(
                start: AppSpacing.md,
                end: AppSpacing.md,
                bottom: AppSpacing.sm,
              ),
              child: Text(
                strings.builderFixErrors,
                style: AppText.secondary.copyWith(color: AppColors.danger),
              ),
            ),
          if (exercise.expanded)
            Padding(
              padding: const EdgeInsets.fromLTRB(
                AppSpacing.md,
                0,
                AppSpacing.md,
                AppSpacing.md,
              ),
              child: _Editor(
                exercise: exercise,
                hash: hash,
                path: path,
                viewModel: viewModel,
                errorFor: errorFor,
              ),
            ),
        ],
      ),
    );
  }
}

class _Editor extends StatelessWidget {
  const _Editor({
    required this.exercise,
    required this.hash,
    required this.path,
    required this.viewModel,
    required this.errorFor,
  });

  final DraftExercise exercise;
  final int hash;
  final String path;
  final ProgramBuilderViewModel viewModel;
  final String? Function(String path) errorFor;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final metric = exercise.metricType;

    void changed(VoidCallback apply) {
      apply();
      viewModel.revalidate();
      viewModel.touch();
    }

    Widget field(
      String label,
      String key,
      String initial,
      ValueChanged<String> onChanged, {
      bool decimal = false,
      String? error,
    }) {
      return SizedBox(
        width: builderFieldWidth,
        child: BuilderTextInput(
          key: ValueKey('$key-$hash'),
          label: label,
          initial: initial,
          errorText: error ?? errorFor('$path.$key'),
          numeric: true,
          decimal: decimal,
          onChanged: (v) {
            onChanged(v);
            viewModel.revalidate();
          },
        ),
      );
    }

    final repsError =
        errorFor('$path.target_reps') ??
        errorFor('$path.target_reps_min') ??
        errorFor('$path.target_reps_max');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (exercise.exerciseId == null) ...[
          BuilderTextInput(
            key: ValueKey('name-$hash'),
            label: strings.pbExerciseName,
            initial: exercise.name,
            errorText: errorFor('$path.custom_exercise.name'),
            onChanged: (v) {
              exercise.name = v;
              viewModel.revalidate();
            },
          ),
          const SizedBox(height: AppSpacing.sm),
        ],
        Wrap(
          spacing: AppSpacing.sm,
          runSpacing: AppSpacing.sm,
          children: [
            SizedBox(
              width: builderStepperWidth,
              child: BuilderStepper(
                stepKey: 'sets-$hash',
                label: strings.builderSetsLabel,
                value: exercise.sets,
                min: 1,
                max: ProgramLimits.maxSets,
                errorText: errorFor('$path.target_sets'),
                onChanged: (v) => changed(() => exercise.sets = v),
              ),
            ),
            SizedBox(
              width: builderStepperWidth,
              child: BuilderStepper(
                stepKey: 'rest-$hash',
                label: strings.builderRestLabel,
                value: exercise.restSeconds,
                min: 0,
                max: ProgramLimits.maxRestSeconds,
                step: ProgramLimits.restStep,
                errorText: errorFor('$path.rest_seconds'),
                onChanged: (v) => changed(() => exercise.restSeconds = v),
              ),
            ),
          ],
        ),
        if (metricUsesReps(metric)) ...[
          const SizedBox(height: AppSpacing.sm),
          Row(
            children: [
              Expanded(child: Text(strings.pbRepRange, style: AppText.body)),
              Switch(
                key: ValueKey('range-$hash'),
                value: !exercise.singleReps,
                onChanged: (range) => changed(() {
                  if (range) {
                    if (exercise.repsMin.isEmpty) {
                      exercise.repsMin = exercise.reps;
                    }
                    if (exercise.repsMax.isEmpty) {
                      exercise.repsMax = exercise.reps;
                    }
                  } else if (exercise.reps.isEmpty) {
                    exercise.reps = exercise.repsMax;
                  }
                  exercise.singleReps = !range;
                }),
              ),
            ],
          ),
        ],
        const SizedBox(height: AppSpacing.xs),
        Wrap(
          spacing: AppSpacing.sm,
          runSpacing: AppSpacing.sm,
          children: [
            if (metricUsesReps(metric) && exercise.singleReps)
              field(
                strings.pbRepsPerSet,
                'target_reps',
                exercise.reps,
                (v) => exercise.reps = v,
                error: repsError,
              ),
            if (metricUsesReps(metric) && !exercise.singleReps) ...[
              field(
                strings.builderRepsMinLabel,
                'target_reps_min',
                exercise.repsMin,
                (v) => exercise.repsMin = v,
              ),
              field(
                strings.builderRepsMaxLabel,
                'target_reps_max',
                exercise.repsMax,
                (v) => exercise.repsMax = v,
              ),
            ],
            if (metricUsesWeight(metric))
              field(
                strings.builderWeightLabel,
                'target_weight_kg',
                exercise.weightKg,
                (v) => exercise.weightKg = v,
                decimal: true,
              ),
            if (metricUsesDuration(metric))
              field(
                strings.builderDurationSecLabel,
                'target_duration_seconds',
                exercise.durationSeconds,
                (v) => exercise.durationSeconds = v,
              ),
            if (metricUsesDistance(metric))
              field(
                strings.builderDistanceLabel,
                'target_distance_km',
                exercise.distanceKm,
                (v) => exercise.distanceKm = v,
                decimal: true,
              ),
          ],
        ),
        const SizedBox(height: AppSpacing.sm),
        BuilderTextInput(
          key: ValueKey('notes-$hash'),
          label: strings.pbNotes,
          initial: exercise.notes,
          maxLines: 2,
          errorText: errorFor('$path.notes'),
          onChanged: (v) {
            exercise.notes = v;
            viewModel.revalidate();
          },
        ),
        if (errorFor(path) case final rowError?)
          Padding(
            padding: const EdgeInsets.only(top: AppSpacing.xs),
            child: Text(
              rowError,
              style: AppText.secondary.copyWith(color: AppColors.danger),
            ),
          ),
      ],
    );
  }
}
