import 'package:flutter/material.dart';

import '../../components/common.dart';
import '../../components/states.dart';
import '../../components/subscription_required.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../library/exercise.dart';
import 'exercise_picker_screen.dart';
import 'program_builder_view_model.dart';
import 'program_draft.dart';
import 'program_repository.dart';
import 'program_ui.dart';
import 'workout_program.dart';

/// Create or edit an own program: days (add/remove/reorder), exercises per
/// day picked from the shared catalog, metric-specific targets and cardio
/// items. Pops `true` after a successful save.
class ProgramBuilderScreen extends StatefulWidget {
  const ProgramBuilderScreen({
    required this.repository,
    this.existing,
    super.key,
  });

  final ProgramRepository repository;

  /// Program being edited; null creates a new one.
  final WorkoutProgram? existing;

  static Future<bool?> push(
    BuildContext context, {
    required ProgramRepository repository,
    WorkoutProgram? existing,
  }) {
    return Navigator.of(context).push(
      MaterialPageRoute<bool>(
        builder: (_) =>
            ProgramBuilderScreen(repository: repository, existing: existing),
      ),
    );
  }

  @override
  State<ProgramBuilderScreen> createState() => _ProgramBuilderScreenState();
}

class _ProgramBuilderScreenState extends State<ProgramBuilderScreen> {
  late final ProgramBuilderViewModel _viewModel;
  final _scroll = ScrollController();

  @override
  void initState() {
    super.initState();
    final existing = widget.existing;
    _viewModel = ProgramBuilderViewModel(
      repository: widget.repository,
      draft: existing == null
          ? ProgramDraft()
          : ProgramDraft.fromProgram(existing.summary),
      editingId: existing?.id,
    );
  }

  @override
  void dispose() {
    _viewModel.dispose();
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    final strings = AppStrings.of(context);
    final saved = await _viewModel.save();
    if (!mounted) return;
    if (saved != null) {
      showOmrSuccess(ScaffoldMessenger.of(context), strings.programsSaved);
      Navigator.of(context).pop(true);
      return;
    }
    // Banners live at the top of the list; jump there (no animation, so
    // reduced-motion settings are respected).
    if (_scroll.hasClients) _scroll.jumpTo(0);
  }

  Future<void> _pickExercise(int dayIndex) async {
    final exercise = await ExercisePickerScreen.push(context);
    if (exercise == null || !mounted) return;
    _viewModel.addExercise(dayIndex, _draftFor(exercise));
  }

  DraftExercise _draftFor(Exercise exercise) {
    final reps = metricUsesReps(exercise.metricType);
    return DraftExercise(
      exerciseId: int.tryParse(exercise.id) ?? exercise.id,
      name: exercise.name,
      metricType: exercise.metricType,
      sets: '3',
      repsMin: reps ? '8' : '',
      repsMax: reps ? '12' : '',
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Scaffold(
      appBar: AppBar(
        title: Text(
          widget.existing == null
              ? strings.builderCreateTitle
              : strings.builderEditTitle,
        ),
      ),
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.md),
          child: ListenableBuilder(
            listenable: _viewModel,
            builder: (context, _) => PrimaryButton(
              label: strings.builderSave,
              loading: _viewModel.saving,
              onPressed: _save,
            ),
          ),
        ),
      ),
      body: ListenableBuilder(
        listenable: _viewModel,
        builder: (context, _) {
          final vm = _viewModel;
          final draft = vm.draft;
          final failure = vm.failure;
          return Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(
                maxWidth: AppBreakpoints.contentMax,
              ),
              child: ListView(
                controller: _scroll,
                padding: const EdgeInsets.all(AppSpacing.lg),
                children: [
                  if (failure != null) ...[
                    if (failure.subscriptionRequired)
                      const SubscriptionRequiredPanel()
                    else if (_bannerText(strings) case final text?)
                      ErrorBanner(text: text),
                    const SizedBox(height: AppSpacing.md),
                  ],
                  if (vm.issues.isNotEmpty ||
                      (failure?.fieldErrors.isNotEmpty ?? false)) ...[
                    ErrorBanner(text: strings.builderFixErrors),
                    const SizedBox(height: AppSpacing.md),
                  ],
                  _TextInput(
                    key: const ValueKey('program-name'),
                    label: strings.builderNameLabel,
                    initial: draft.name,
                    errorText: _error(strings, 'name'),
                    onChanged: (v) {
                      draft.name = v;
                      vm.revalidate();
                    },
                  ),
                  const SizedBox(height: AppSpacing.md),
                  _TextInput(
                    key: const ValueKey('program-description'),
                    label: strings.builderDescriptionLabel,
                    initial: draft.description,
                    errorText: _error(strings, 'description'),
                    maxLines: 3,
                    onChanged: (v) => draft.description = v,
                  ),
                  const SizedBox(height: AppSpacing.lg),
                  SectionHeader(title: strings.builderDaysSection),
                  if (_error(strings, 'days') case final dayError?)
                    Padding(
                      padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                      child: Text(
                        dayError,
                        style: AppText.secondary.copyWith(
                          color: AppColors.danger,
                        ),
                      ),
                    ),
                  for (var d = 0; d < draft.days.length; d++)
                    _DayEditor(
                      key: ObjectKey(draft.days[d]),
                      index: d,
                      day: draft.days[d],
                      viewModel: vm,
                      errorFor: (path) => _error(strings, path),
                      onPickExercise: () => _pickExercise(d),
                    ),
                  const SizedBox(height: AppSpacing.md),
                  SizedBox(
                    height: AppSpacing.touchTarget,
                    child: OutlinedButton.icon(
                      onPressed: vm.canAddDay ? vm.addDay : null,
                      icon: const Icon(Icons.add_rounded, size: 20),
                      label: Text(strings.builderAddDay),
                    ),
                  ),
                  const SizedBox(height: AppSpacing.xl),
                ],
              ),
            ),
          );
        },
      ),
    );
  }

  /// Top banner for failures that are not attached to a visible field.
  String? _bannerText(AppStrings strings) {
    final failure = _viewModel.failure;
    if (failure == null) return null;
    if (failure.forbidden) return strings.programsCoachBlocked;
    if (failure.message != null) return failure.message;
    final extra = _viewModel.unattachedServerErrors;
    if (extra.isNotEmpty) return extra.join(' ');
    if (failure.fieldErrors.isEmpty) return strings.programsWriteFailed;
    return null;
  }

  /// Local issue first, otherwise the server's message for the same path.
  String? _error(AppStrings strings, String path) {
    final issue = _viewModel.issues[path];
    if (issue != null) return issueText(strings, issue);
    return _viewModel.serverError(path);
  }
}

class _DayEditor extends StatelessWidget {
  const _DayEditor({
    required this.index,
    required this.day,
    required this.viewModel,
    required this.errorFor,
    required this.onPickExercise,
    super.key,
  });

  final int index;
  final DraftDay day;
  final ProgramBuilderViewModel viewModel;
  final String? Function(String path) errorFor;
  final VoidCallback onPickExercise;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final days = viewModel.draft.days;
    final exercisesError = errorFor('days.$index.exercises');
    final cardioError = errorFor('days.$index.cardio_items');

    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpacing.md),
      child: OmrCard(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: DropdownButtonFormField<int>(
                    key: ValueKey(
                      'weekday-${identityHashCode(day)}-${day.dayNumber}',
                    ),
                    initialValue: day.dayNumber,
                    decoration: InputDecoration(
                      labelText: strings.builderWeekdayLabel,
                      errorText: errorFor('days.$index.day_number'),
                    ),
                    items: [
                      for (var n = 1; n <= ProgramLimits.maxDays; n++)
                        DropdownMenuItem(
                          value: n,
                          child: Text(weekdayName(locale, n)),
                        ),
                    ],
                    onChanged: (value) {
                      if (value != null) viewModel.setDayNumber(day, value);
                    },
                  ),
                ),
                IconButton(
                  tooltip: strings.builderMoveUp,
                  icon: const Icon(Icons.arrow_upward_rounded),
                  onPressed: index == 0
                      ? null
                      : () => viewModel.moveDay(index, -1),
                ),
                IconButton(
                  tooltip: strings.builderMoveDown,
                  icon: const Icon(Icons.arrow_downward_rounded),
                  onPressed: index >= days.length - 1
                      ? null
                      : () => viewModel.moveDay(index, 1),
                ),
                IconButton(
                  tooltip: strings.builderRemove,
                  icon: const Icon(
                    Icons.delete_outline_rounded,
                    color: AppColors.danger,
                  ),
                  onPressed: days.length <= 1
                      ? null
                      : () => viewModel.removeDay(index),
                ),
              ],
            ),
            _TextInput(
              key: ValueKey('day-name-${identityHashCode(day)}'),
              label: strings.builderDayNameLabel,
              hint: strings.builderDayNameHint,
              initial: day.name,
              errorText: errorFor('days.$index.name'),
              onChanged: (v) {
                day.name = v;
                viewModel.revalidate();
              },
            ),
            const SizedBox(height: AppSpacing.md),
            for (var e = 0; e < day.exercises.length; e++)
              _ExerciseEditor(
                key: ObjectKey(day.exercises[e]),
                dayIndex: index,
                index: e,
                exercise: day.exercises[e],
                count: day.exercises.length,
                viewModel: viewModel,
                errorFor: errorFor,
              ),
            if (exercisesError != null)
              Padding(
                padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                child: Text(
                  exercisesError,
                  style: AppText.secondary.copyWith(color: AppColors.danger),
                ),
              ),
            SizedBox(
              height: AppSpacing.touchTarget,
              child: OutlinedButton.icon(
                onPressed:
                    day.exercises.length >= ProgramLimits.maxExercisesPerDay
                    ? null
                    : onPickExercise,
                icon: const Icon(Icons.fitness_center, size: 18),
                label: Text(strings.builderAddExercise),
              ),
            ),
            if (day.cardio.isNotEmpty) ...[
              const SizedBox(height: AppSpacing.md),
              Text(strings.programsCardioPlan, style: AppText.caption),
              const SizedBox(height: AppSpacing.xs),
            ],
            for (var c = 0; c < day.cardio.length; c++)
              _CardioEditor(
                key: ObjectKey(day.cardio[c]),
                dayIndex: index,
                index: c,
                item: day.cardio[c],
                viewModel: viewModel,
                errorFor: errorFor,
              ),
            if (cardioError != null)
              Text(
                cardioError,
                style: AppText.secondary.copyWith(color: AppColors.danger),
              ),
            const SizedBox(height: AppSpacing.sm),
            SizedBox(
              height: AppSpacing.touchTarget,
              child: OutlinedButton.icon(
                onPressed:
                    day.cardio.length >= ProgramLimits.maxCardioItemsPerDay
                    ? null
                    : () => viewModel.addCardio(index),
                icon: const Icon(Icons.directions_run, size: 18),
                label: Text(strings.builderAddCardio),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _ExerciseEditor extends StatelessWidget {
  const _ExerciseEditor({
    required this.dayIndex,
    required this.index,
    required this.exercise,
    required this.count,
    required this.viewModel,
    required this.errorFor,
    super.key,
  });

  final int dayIndex;
  final int index;
  final DraftExercise exercise;
  final int count;
  final ProgramBuilderViewModel viewModel;
  final String? Function(String path) errorFor;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final path = 'days.$dayIndex.exercises.$index';
    final metric = exercise.metricType;

    Widget field(
      String label,
      String key,
      String initial,
      ValueChanged<String> onChanged, {
      bool decimal = false,
    }) {
      return SizedBox(
        width: _fieldWidth,
        child: _TextInput(
          key: ValueKey('$key-${identityHashCode(exercise)}'),
          label: label,
          initial: initial,
          errorText: errorFor('$path.$key'),
          numeric: true,
          decimal: decimal,
          onChanged: (v) {
            onChanged(v);
            viewModel.revalidate();
          },
        ),
      );
    }

    return Container(
      margin: const EdgeInsets.only(bottom: AppSpacing.sm),
      padding: const EdgeInsets.all(AppSpacing.sm),
      decoration: BoxDecoration(
        color: AppColors.surfaceLight,
        borderRadius: BorderRadius.circular(AppRadii.sm),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      exercise.name,
                      style: AppText.body,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                    Text(
                      metricLabel(strings, metric),
                      style: AppText.microLabel.copyWith(
                        fontSize: AppFontSizes.caption,
                      ),
                    ),
                  ],
                ),
              ),
              IconButton(
                tooltip: strings.builderMoveUp,
                icon: const Icon(Icons.arrow_upward_rounded, size: 20),
                onPressed: index == 0
                    ? null
                    : () => viewModel.moveExercise(dayIndex, index, -1),
              ),
              IconButton(
                tooltip: strings.builderMoveDown,
                icon: const Icon(Icons.arrow_downward_rounded, size: 20),
                onPressed: index >= count - 1
                    ? null
                    : () => viewModel.moveExercise(dayIndex, index, 1),
              ),
              IconButton(
                tooltip: strings.builderRemove,
                icon: const Icon(
                  Icons.close_rounded,
                  size: 20,
                  color: AppColors.danger,
                ),
                onPressed: () => viewModel.removeExercise(dayIndex, index),
              ),
            ],
          ),
          const SizedBox(height: AppSpacing.xs),
          Wrap(
            spacing: AppSpacing.sm,
            runSpacing: AppSpacing.sm,
            children: [
              field(
                strings.builderSetsLabel,
                'target_sets',
                exercise.sets,
                (v) => exercise.sets = v,
              ),
              if (metricUsesReps(metric)) ...[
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
              field(
                strings.builderRestLabel,
                'rest_seconds',
                exercise.restSeconds,
                (v) => exercise.restSeconds = v,
              ),
            ],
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
      ),
    );
  }
}

class _CardioEditor extends StatelessWidget {
  const _CardioEditor({
    required this.dayIndex,
    required this.index,
    required this.item,
    required this.viewModel,
    required this.errorFor,
    super.key,
  });

  final int dayIndex;
  final int index;
  final DraftCardio item;
  final ProgramBuilderViewModel viewModel;
  final String? Function(String path) errorFor;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final path = 'days.$dayIndex.cardio_items.$index';
    final hash = identityHashCode(item);

    return Container(
      margin: const EdgeInsets.only(bottom: AppSpacing.sm),
      padding: const EdgeInsets.all(AppSpacing.sm),
      decoration: BoxDecoration(
        color: AppColors.surfaceLight,
        borderRadius: BorderRadius.circular(AppRadii.sm),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  strings.builderCardioActivity,
                  style: AppText.caption,
                ),
              ),
              IconButton(
                tooltip: strings.builderRemove,
                icon: const Icon(
                  Icons.close_rounded,
                  size: 20,
                  color: AppColors.danger,
                ),
                onPressed: () => viewModel.removeCardio(dayIndex, index),
              ),
            ],
          ),
          DropdownButtonFormField<String>(
            initialValue: item.activityType,
            items: [
              for (final type in programCardioActivities)
                DropdownMenuItem(
                  value: type,
                  child: Text(cardioActivityLabel(strings, type)),
                ),
            ],
            onChanged: (value) {
              if (value != null) item.activityType = value;
            },
          ),
          const SizedBox(height: AppSpacing.sm),
          Wrap(
            spacing: AppSpacing.sm,
            runSpacing: AppSpacing.sm,
            children: [
              SizedBox(
                width: _fieldWidth,
                child: _TextInput(
                  key: ValueKey('cardio-duration-$hash'),
                  label: strings.builderDurationMinLabel,
                  initial: item.durationMinutes,
                  numeric: true,
                  decimal: true,
                  errorText: errorFor('$path.target_duration_seconds'),
                  onChanged: (v) {
                    item.durationMinutes = v;
                    viewModel.revalidate();
                  },
                ),
              ),
              SizedBox(
                width: _fieldWidth,
                child: _TextInput(
                  key: ValueKey('cardio-distance-$hash'),
                  label: strings.builderDistanceLabel,
                  initial: item.distanceKm,
                  numeric: true,
                  decimal: true,
                  errorText: errorFor('$path.target_distance_km'),
                  onChanged: (v) {
                    item.distanceKm = v;
                    viewModel.revalidate();
                  },
                ),
              ),
            ],
          ),
          const SizedBox(height: AppSpacing.sm),
          _TextInput(
            key: ValueKey('cardio-notes-$hash'),
            label: strings.builderCardioNotes,
            initial: item.notes,
            errorText: errorFor('$path.notes'),
            onChanged: (v) => item.notes = v,
          ),
        ],
      ),
    );
  }
}

/// Width of one numeric target input inside the wrapping field grid.
const double _fieldWidth = 104;

/// Labeled text input that reports changes and shows an external error.
class _TextInput extends StatelessWidget {
  const _TextInput({
    required this.label,
    required this.initial,
    required this.onChanged,
    this.hint,
    this.errorText,
    this.numeric = false,
    this.decimal = false,
    this.maxLines = 1,
    super.key,
  });

  final String label;
  final String initial;
  final ValueChanged<String> onChanged;
  final String? hint;
  final String? errorText;
  final bool numeric;
  final bool decimal;
  final int maxLines;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: AppText.caption),
        const SizedBox(height: AppSpacing.xs),
        TextFormField(
          initialValue: initial,
          maxLines: maxLines,
          keyboardType: numeric
              ? TextInputType.numberWithOptions(decimal: decimal)
              : TextInputType.text,
          onChanged: onChanged,
          decoration: InputDecoration(hintText: hint, errorText: errorText),
        ),
      ],
    );
  }
}
