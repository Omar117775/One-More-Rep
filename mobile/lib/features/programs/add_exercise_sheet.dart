import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/list_row.dart';
import '../../components/overlays.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/builder_strings.dart';
import '../library/exercise.dart';
import '../library/exercise_repository.dart';
import 'builder_widgets.dart';
import 'exercise_picker_screen.dart';
import 'program_draft.dart';
import 'program_ui.dart';

enum AddExerciseChoice { library, manual }

/// Draft row for a catalog (or own library) exercise.
DraftExercise draftFromExercise(Exercise exercise) {
  final reps = metricUsesReps(exercise.metricType);
  return DraftExercise(
    exerciseId: int.tryParse(exercise.id) ?? exercise.id,
    name: exercise.name,
    metricType: exercise.metricType,
    sets: '3',
    singleReps: reps,
    reps: reps ? '10' : '',
    restSeconds: '90',
    isCustom: exercise.isCustom,
    isRetired: exercise.isRetired,
  );
}

/// The "+" flow: a bottom sheet with "Add from library" and "Create manual
/// exercise". Resolves to the new draft row, or null when dismissed.
Future<DraftExercise?> showAddExerciseFlow(
  BuildContext context, {
  ExerciseRepository? exercises,
}) async {
  final strings = AppStrings.of(context);
  final choice = await showOmrBottomSheet<AddExerciseChoice>(
    context: context,
    title: strings.pbAddSheetTitle,
    builder: (sheet) => OmrListGroup(
      children: [
        OmrListRow(
          key: const ValueKey('add-from-library'),
          leadingIcon: AppIcons.book,
          title: strings.pbFromLibrary,
          subtitle: strings.pbFromLibrarySub,
          onTap: () => Navigator.of(sheet).pop(AddExerciseChoice.library),
        ),
        OmrListRow(
          key: const ValueKey('add-manual'),
          leadingIcon: AppIcons.edit,
          title: strings.pbCreateManual,
          subtitle: strings.pbCreateManualSub,
          onTap: () => Navigator.of(sheet).pop(AddExerciseChoice.manual),
        ),
      ],
    ),
  );
  if (choice == null || !context.mounted) return null;
  switch (choice) {
    case AddExerciseChoice.library:
      final picked = await ExercisePickerScreen.push(
        context,
        repository: exercises,
      );
      return picked == null ? null : draftFromExercise(picked);
    case AddExerciseChoice.manual:
      return showOmrBottomSheet<DraftExercise>(
        context: context,
        title: strings.pbManualTitle,
        builder: (sheet) => const ManualExerciseForm(),
      );
  }
}

/// Name, metric type, sets, reps per set (or duration/distance), rest and
/// notes. Validates with the same rules as the builder before returning a
/// `custom_exercise` draft row.
class ManualExerciseForm extends StatefulWidget {
  const ManualExerciseForm({super.key});

  @override
  State<ManualExerciseForm> createState() => _ManualExerciseFormState();
}

class _ManualExerciseFormState extends State<ManualExerciseForm> {
  final DraftExercise _draft = DraftExercise.manual(name: '');
  Map<String, DraftIssue> _issues = const {};
  bool _attempted = false;

  void _revalidate() {
    if (_attempted) {
      setState(() => _issues = ProgramDraft.validateExercise(_draft));
    }
  }

  void _submit() {
    final issues = ProgramDraft.validateExercise(_draft);
    setState(() {
      _attempted = true;
      _issues = issues;
    });
    if (issues.isEmpty) {
      _draft.name = _draft.name.trim();
      Navigator.of(context).pop(_draft);
    }
  }

  String? _error(AppStrings strings, String key) {
    final issue = _issues[key];
    return issue == null ? null : issueText(strings, issue);
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final metric = _draft.metricType;

    Widget field(
      String label,
      String key,
      String initial,
      ValueChanged<String> onChanged, {
      bool decimal = false,
    }) {
      return SizedBox(
        width: builderFieldWidth,
        child: BuilderTextInput(
          key: ValueKey('manual-$key'),
          label: label,
          initial: initial,
          numeric: true,
          decimal: decimal,
          errorText: _error(strings, key),
          onChanged: (v) {
            onChanged(v);
            _revalidate();
          },
        ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        BuilderTextInput(
          key: const ValueKey('manual-name'),
          label: strings.pbExerciseName,
          initial: _draft.name,
          errorText: _error(strings, 'custom_exercise.name'),
          onChanged: (v) {
            _draft.name = v;
            _revalidate();
          },
        ),
        const SizedBox(height: AppSpacing.md),
        Wrap(
          spacing: AppSpacing.sm,
          runSpacing: AppSpacing.sm,
          children: [
            SizedBox(
              width: builderStepperWidth,
              child: BuilderStepper(
                stepKey: 'manual-sets',
                label: strings.builderSetsLabel,
                value: _draft.sets,
                min: 1,
                max: ProgramLimits.maxSets,
                errorText: _error(strings, 'target_sets'),
                onChanged: (v) => setState(() {
                  _draft.sets = v;
                  if (_attempted) {
                    _issues = ProgramDraft.validateExercise(_draft);
                  }
                }),
              ),
            ),
            SizedBox(
              width: builderStepperWidth,
              child: BuilderStepper(
                stepKey: 'manual-rest',
                label: strings.pbRestBetween,
                value: _draft.restSeconds,
                min: 0,
                max: ProgramLimits.maxRestSeconds,
                step: ProgramLimits.restStep,
                errorText: _error(strings, 'rest_seconds'),
                onChanged: (v) => setState(() {
                  _draft.restSeconds = v;
                  if (_attempted) {
                    _issues = ProgramDraft.validateExercise(_draft);
                  }
                }),
              ),
            ),
          ],
        ),
        const SizedBox(height: AppSpacing.md),
        Wrap(
          spacing: AppSpacing.sm,
          runSpacing: AppSpacing.sm,
          children: [
            if (metricUsesReps(metric))
              field(
                strings.pbRepsPerSet,
                'target_reps',
                _draft.reps,
                (v) => _draft.reps = v,
              ),
            if (metricUsesDuration(metric))
              field(
                strings.builderDurationSecLabel,
                'target_duration_seconds',
                _draft.durationSeconds,
                (v) => _draft.durationSeconds = v,
              ),
            if (metricUsesDistance(metric))
              field(
                strings.builderDistanceLabel,
                'target_distance_km',
                _draft.distanceKm,
                (v) => _draft.distanceKm = v,
                decimal: true,
              ),
          ],
        ),
        const SizedBox(height: AppSpacing.md),
        Text(strings.pbMetricType, style: AppText.caption),
        const SizedBox(height: AppSpacing.xs),
        DropdownButtonFormField<String>(
          key: const ValueKey('manual-metric'),
          initialValue: metric,
          isExpanded: true,
          items: [
            for (final type in const [
              'weight_reps',
              'bodyweight_reps',
              'duration',
              'distance_duration',
            ])
              DropdownMenuItem(
                value: type,
                child: Text(
                  metricLabel(strings, type),
                  overflow: TextOverflow.ellipsis,
                ),
              ),
          ],
          onChanged: (value) {
            if (value == null) return;
            setState(() {
              _draft.metricType = value;
              if (_attempted) {
                _issues = ProgramDraft.validateExercise(_draft);
              }
            });
          },
        ),
        const SizedBox(height: AppSpacing.md),
        BuilderTextInput(
          key: const ValueKey('manual-notes'),
          label: strings.pbNotes,
          initial: _draft.notes,
          maxLines: 2,
          errorText: _error(strings, 'notes'),
          onChanged: (v) {
            _draft.notes = v;
            _revalidate();
          },
        ),
        const SizedBox(height: AppSpacing.lg),
        OmrButton(
          key: const ValueKey('manual-submit'),
          label: strings.pbAddToPlan,
          icon: AppIcons.add,
          onPressed: _submit,
        ),
      ],
    );
  }
}
