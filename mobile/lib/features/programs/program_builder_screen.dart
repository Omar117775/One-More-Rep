import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/states.dart';
import '../../components/subscription_required.dart';
import '../../core/api_exception.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/builder_strings.dart';
import '../library/exercise_repository.dart';
import '../train/workout_path_views.dart';
import 'add_exercise_sheet.dart';
import 'builder_exercise_card.dart';
import 'builder_widgets.dart';
import 'my_exercises_screen.dart';
import 'program_builder_view_model.dart';
import 'program_draft.dart';
import 'program_repository.dart';
import 'program_ui.dart';
import 'workout_program.dart';

/// Create or edit an own program: days (add/remove), exercise cards per day
/// (library or manual, expandable editor, drag to reorder, delete with undo),
/// metric-specific targets and cardio items. Pops `true` after a save.
/// Coach plans are read-only: [push] refuses to open them.
class ProgramBuilderScreen extends StatefulWidget {
  const ProgramBuilderScreen({
    required this.repository,
    this.existing,
    this.exercises,
    super.key,
  });

  final ProgramRepository repository;

  /// Program being edited; null creates a new one.
  final WorkoutProgram? existing;

  /// Optional catalog override for the library picker (tests).
  final ExerciseRepository? exercises;

  static Future<bool?> push(
    BuildContext context, {
    required ProgramRepository repository,
    WorkoutProgram? existing,
  }) {
    // Only own programs are editable; coach-assigned plans stay read-only.
    if (existing != null && !existing.isOwn) return Future.value();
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

  Future<void> _save({bool start = false}) async {
    final strings = AppStrings.of(context);
    final messenger = ScaffoldMessenger.of(context);
    final saved = await _viewModel.save();
    if (!mounted) return;
    if (saved == null) {
      // Banners live at the top of the list; jump there (no animation, so
      // reduced-motion settings are respected).
      if (_scroll.hasClients) _scroll.jumpTo(0);
      return;
    }
    showOmrSuccess(messenger, strings.programsSaved);
    if (start) await _startWorkout(saved.id);
    if (mounted) Navigator.of(context).pop(true);
  }

  /// Starts a session on the saved plan through the existing self-assignment
  /// flow. The backend owns the assignment; nothing is created client-side.
  Future<void> _startWorkout(Object? programId) async {
    try {
      final catalog = await widget.repository.programs();
      if (!mounted) return;
      for (final program in catalog.ownPrograms) {
        if ('${program.id}' == '$programId' && program.canStartSession) {
          await startPersonalWorkout(context, program);
          return;
        }
      }
    } catch (_) {
      // The plan is saved; starting is best effort and can be retried from
      // the workout hub.
    }
  }

  Future<void> _addExercise(int dayIndex) async {
    final exercise = await showAddExerciseFlow(
      context,
      exercises: widget.exercises,
    );
    if (exercise == null || !mounted) return;
    _viewModel.addExercise(dayIndex, exercise);
  }

  void _removeExercise(int dayIndex, int index) {
    final strings = AppStrings.of(context);
    final day = _viewModel.draft.days[dayIndex];
    final removed = _viewModel.removeExercise(dayIndex, index);
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          content: Text(strings.pbExerciseRemoved),
          action: SnackBarAction(
            label: strings.pbUndo,
            onPressed: () => _viewModel.restoreExercise(day, index, removed),
          ),
        ),
      );
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final existing = widget.existing;
    if (existing != null && !existing.isOwn) {
      return Scaffold(
        appBar: AppBar(title: Text(strings.builderEditTitle)),
        body: OmrEmptyPanel(
          icon: AppIcons.lock,
          title: strings.pbReadOnlyPlan,
          subtitle: '',
        ),
      );
    }
    return Scaffold(
      appBar: AppBar(
        title: Text(
          existing == null
              ? strings.builderCreateTitle
              : strings.builderEditTitle,
        ),
        actions: [
          IconButton(
            key: const ValueKey('open-my-exercises'),
            tooltip: strings.pbMyExercises,
            icon: const Icon(AppIcons.checklist),
            onPressed: () => MyExercisesScreen.push(context),
          ),
        ],
      ),
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.md),
          child: ListenableBuilder(
            listenable: _viewModel,
            builder: (context, _) => Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                OmrButton(
                  label: strings.builderSave,
                  loading: _viewModel.saving,
                  onPressed: _save,
                ),
                const SizedBox(height: AppSpacing.xs),
                OmrButton(
                  key: const ValueKey('save-and-start'),
                  label: strings.pbSaveAndStart,
                  variant: OmrButtonVariant.secondary,
                  icon: AppIcons.play,
                  onPressed: _viewModel.saving
                      ? null
                      : () => _save(start: true),
                ),
              ],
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
                    if (failure.featureRequired)
                      SubscriptionFeatureRequiredPanel(feature: failure.feature)
                    else if (failure.subscriptionRequired)
                      const SubscriptionRequiredPanel()
                    else if (networkKindOfMessage(failure.message) != null)
                      OmrNetworkBanner(busy: vm.saving, onRetry: _save)
                    else if (_bannerText(strings) case final text?)
                      ErrorBanner(text: text),
                    const SizedBox(height: AppSpacing.md),
                  ],
                  if (vm.issues.isNotEmpty ||
                      (failure?.fieldErrors.isNotEmpty ?? false)) ...[
                    ErrorBanner(text: strings.builderFixErrors),
                    const SizedBox(height: AppSpacing.md),
                  ],
                  BuilderTextInput(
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
                  BuilderTextInput(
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
                      onAddExercise: () => _addExercise(d),
                      onRemoveExercise: (e) => _removeExercise(d, e),
                    ),
                  const SizedBox(height: AppSpacing.md),
                  SizedBox(
                    height: AppSpacing.touchTarget,
                    child: OutlinedButton.icon(
                      onPressed: vm.canAddDay ? vm.addDay : null,
                      icon: const Icon(AppIcons.add, size: AppIconSizes.sm),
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
    if (failure.message != null) {
      return strings.localizedError(failure.message!);
    }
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
    required this.onAddExercise,
    required this.onRemoveExercise,
    super.key,
  });

  final int index;
  final DraftDay day;
  final ProgramBuilderViewModel viewModel;
  final String? Function(String path) errorFor;
  final VoidCallback onAddExercise;
  final ValueChanged<int> onRemoveExercise;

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
                    isExpanded: true,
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
                  icon: const Icon(AppIcons.arrowUp),
                  onPressed: index == 0
                      ? null
                      : () => viewModel.moveDay(index, -1),
                ),
                IconButton(
                  tooltip: strings.builderMoveDown,
                  icon: const Icon(AppIcons.arrowDown),
                  onPressed: index >= days.length - 1
                      ? null
                      : () => viewModel.moveDay(index, 1),
                ),
                IconButton(
                  tooltip: strings.builderRemove,
                  icon: const Icon(AppIcons.trash, color: AppColors.danger),
                  onPressed: days.length <= 1
                      ? null
                      : () => viewModel.removeDay(index),
                ),
              ],
            ),
            const SizedBox(height: AppSpacing.sm),
            BuilderTextInput(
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
            ReorderableListView(
              shrinkWrap: true,
              physics: const NeverScrollableScrollPhysics(),
              buildDefaultDragHandles: false,
              onReorderItem: (oldIndex, newIndex) =>
                  viewModel.reorderExercise(index, oldIndex, newIndex),
              children: [
                for (var e = 0; e < day.exercises.length; e++)
                  KeyedSubtree(
                    key: ObjectKey(day.exercises[e]),
                    child: BuilderExerciseCard(
                      dayIndex: index,
                      index: e,
                      exercise: day.exercises[e],
                      viewModel: viewModel,
                      errorFor: errorFor,
                      onRemove: () => onRemoveExercise(e),
                    ),
                  ),
              ],
            ),
            if (exercisesError != null)
              Padding(
                padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                child: Text(
                  exercisesError,
                  style: AppText.secondary.copyWith(color: AppColors.danger),
                ),
              ),
            OmrButton(
              key: ValueKey('add-exercise-$index'),
              label: strings.builderAddExercise,
              icon: AppIcons.add,
              variant: OmrButtonVariant.secondary,
              onPressed:
                  day.exercises.length >= ProgramLimits.maxExercisesPerDay
                  ? null
                  : onAddExercise,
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
                icon: const Icon(AppIcons.run, size: AppIconSizes.sm),
                label: Text(strings.builderAddCardio),
              ),
            ),
          ],
        ),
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
                  AppIcons.close,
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
                width: builderFieldWidth,
                child: BuilderTextInput(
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
                width: builderFieldWidth,
                child: BuilderTextInput(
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
          BuilderTextInput(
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
