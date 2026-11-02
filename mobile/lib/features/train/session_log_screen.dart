import 'package:flutter/material.dart';

import '../../components/common.dart';
import '../../components/states.dart';
import '../../components/subscription_required.dart';
import '../../components/rest_timer_widget.dart';
import '../../core/api_exception.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../core/parsing.dart';
import '../../design/tokens.dart';
import '../../data/models/assignment.dart';
import '../../data/models/workout_session.dart';
import '../../localization/app_strings.dart';
import '../programs/program_draft.dart' show metricUsesDuration, metricUsesReps;
import '../programs/program_ui.dart';

/// In-session logging form. Prefills every exercise of the chosen program day
/// with its target sets/reps/weights; sets can be toggled complete, edited and
/// added/removed, then saved in-progress or finished.
///
/// Pass [session] to edit an existing workout; otherwise [assignment] and
/// [day] start a new session.
class SessionLogScreen extends StatefulWidget {
  const SessionLogScreen({
    this.assignment,
    this.day,
    this.session,
    this.scheduleEntryId,
    super.key,
  }) : assert(session != null || (assignment != null && day != null)),
       assert(session == null || (assignment == null && day == null));

  final Assignment? assignment;
  final ProgramDay? day;
  final WorkoutSessionModel? session;

  /// Schedule entry this session fulfils (sent as `schedule_entry_id`; the
  /// backend verifies ownership and updates the entry).
  final Object? scheduleEntryId;

  bool get isEditing => session != null;

  static Future<WorkoutSessionModel?> push(
    BuildContext context, {
    required Assignment assignment,
    required ProgramDay day,
    Object? scheduleEntryId,
  }) {
    return Navigator.of(context).push(
      MaterialPageRoute<WorkoutSessionModel>(
        builder: (_) => SessionLogScreen(
          assignment: assignment,
          day: day,
          scheduleEntryId: scheduleEntryId,
        ),
      ),
    );
  }

  static Future<WorkoutSessionModel?> pushEdit(
    BuildContext context, {
    required WorkoutSessionModel session,
  }) {
    return Navigator.of(context).push(
      MaterialPageRoute<WorkoutSessionModel>(
        builder: (_) => SessionLogScreen(session: session),
      ),
    );
  }

  @override
  State<SessionLogScreen> createState() => _SessionLogScreenState();
}

class _LoggedRow {
  _LoggedRow({
    required this.exerciseId,
    required this.setNumber,
    required this.metricType,
    required this.repsController,
    required this.weightController,
    required this.durationController,
    required this.distanceController,
    required this.completed,
  });

  final Object? exerciseId;
  int setNumber;
  final String metricType;
  final TextEditingController repsController;

  /// weight_kg for weight_reps, added_load_kg for bodyweight_reps.
  final TextEditingController weightController;
  final TextEditingController durationController;
  final TextEditingController distanceController;
  bool completed;

  void dispose() {
    repsController.dispose();
    weightController.dispose();
    durationController.dispose();
    distanceController.dispose();
  }
}

String _metricOf(ProgramExercise planned) =>
    planned.exercise.metricType ?? 'weight_reps';

String _text(num? value) => value == null || value <= 0
    ? ''
    : value is double && value != value.roundToDouble()
    ? value.toString()
    : value.round().toString();

class _SessionLogScreenState extends State<SessionLogScreen> {
  late final TextEditingController _notesController;
  final Map<Object?, List<_LoggedRow>> _rowsPerExercise = {};
  late final List<ProgramExercise> _plannedExercises;
  bool _saving = false;
  bool _showRestTimer = false;
  String? _errorText;
  bool _subscriptionRequired = false;

  @override
  void initState() {
    super.initState();
    _notesController = TextEditingController(text: widget.session?.notes ?? '');
    _plannedExercises = widget.session == null
        ? widget.day!.exercises
        : _exercisesFromSession(widget.session!);
    if (widget.session == null) {
      for (final planned in _plannedExercises) {
        final rows = <_LoggedRow>[];
        final targetSets =
            (planned.targetSets != null && planned.targetSets! > 0)
            ? planned.targetSets!
            : 3;
        final reps = planned.targetRepsMin ?? planned.targetRepsMax;
        for (var i = 1; i <= targetSets; i++) {
          rows.add(
            _LoggedRow(
              exerciseId: planned.exerciseId,
              setNumber: i,
              metricType: _metricOf(planned),
              repsController: TextEditingController(text: _text(reps)),
              weightController: TextEditingController(
                text: _text(planned.targetWeightKg),
              ),
              durationController: TextEditingController(
                text: _text(planned.targetDurationSeconds),
              ),
              distanceController: TextEditingController(
                text: _text(planned.targetDistanceKm),
              ),
              completed: true,
            ),
          );
        }
        _rowsPerExercise[planned.exerciseId ?? planned.exercise.id] = rows;
      }
    } else {
      for (final planned in _plannedExercises) {
        final key = planned.exerciseId ?? planned.exercise.id;
        final sets =
            widget.session!.sets
                .where((set) => (set.exerciseId ?? set.exercise.id) == key)
                .toList()
              ..sort((a, b) => a.setNumber.compareTo(b.setNumber));
        _rowsPerExercise[key] = [
          for (final set in sets)
            _LoggedRow(
              exerciseId: key,
              setNumber: set.setNumber,
              metricType: set.effectiveMetricType,
              repsController: TextEditingController(text: _text(set.reps)),
              weightController: TextEditingController(
                text: _text(
                  set.effectiveMetricType == 'bodyweight_reps'
                      ? set.addedLoadKg
                      : set.weightKg,
                ),
              ),
              durationController: TextEditingController(
                text: _text(set.durationSeconds),
              ),
              distanceController: TextEditingController(
                text: _text(set.distanceKm),
              ),
              completed: set.isCompleted,
            ),
        ];
      }
    }
  }

  /// Reconstructs editable exercises from the sets already logged on a
  /// session. Keeps the order in which exercises first appear.
  List<ProgramExercise> _exercisesFromSession(WorkoutSessionModel session) {
    final grouped = <Object?, List<SessionSet>>{};
    for (final set in session.sets) {
      final key = set.exerciseId ?? set.exercise.id;
      grouped.putIfAbsent(key, () => []).add(set);
    }
    return [
      for (final entry in grouped.entries)
        ProgramExercise(
          id: null,
          exerciseId: entry.key,
          targetSets: entry.value.length,
          exercise: ExerciseInfo(
            id: entry.value.first.exercise.id,
            name: entry.value.first.exercise.name,
            muscleGroup: entry.value.first.exercise.muscleGroup,
            equipment: entry.value.first.exercise.equipment,
            instructions: entry.value.first.exercise.instructions,
            metricType: entry.value.first.effectiveMetricType,
          ),
        ),
    ];
  }

  @override
  void dispose() {
    _notesController.dispose();
    for (final rows in _rowsPerExercise.values) {
      for (final row in rows) {
        row.dispose();
      }
    }
    super.dispose();
  }

  Future<void> _save({required bool finish}) async {
    if (_saving) return;
    final controller = AppScope.of(context);
    final strings = AppStrings.of(context);
    setState(() {
      _errorText = null;
      _subscriptionRequired = false;
    });

    final sets = <Map<String, dynamic>>[];
    for (final rows in _rowsPerExercise.values) {
      var number = 0;
      for (final row in rows) {
        number += 1;
        final reps = parseInt(row.repsController.text);
        final load = parseDecimal(row.weightController.text);
        final duration = parseInt(row.durationController.text);
        final distance = parseDecimal(row.distanceController.text);
        // Rows without the metric type's required values are not logged.
        if (!isSetComplete(row.metricType, {
          'reps': reps,
          'duration_seconds': duration,
          'distance_km': distance,
        })) {
          continue;
        }
        sets.add(
          buildSetPayload(
            exerciseId: row.exerciseId,
            setNumber: number,
            metricType: row.metricType,
            reps: reps,
            weightKg: row.metricType == 'weight_reps' ? load : null,
            addedLoadKg: row.metricType == 'bodyweight_reps' ? load : null,
            durationSeconds: duration,
            distanceKm: distance,
            isCompleted: row.completed,
          ),
        );
      }
    }
    if (sets.isEmpty) {
      setState(() => _errorText = strings.sessionIncompleteSets);
      return;
    }
    setState(() => _saving = true);
    try {
      final now = DateTime.now();
      final WorkoutSessionModel saved;
      if (widget.session == null) {
        saved = await controller.train.createSession(
          assignmentId: widget.assignment!.id,
          startedAt: now,
          completedAt: finish ? now : null,
          notes: _notesController.text,
          scheduleEntryId: widget.scheduleEntryId,
          sets: sets,
        );
      } else {
        saved = await controller.train.updateSession(
          widget.session!.id,
          notes: _notesController.text,
          completedAt: finish ? now : null,
          sets: sets,
        );
      }
      if (mounted && context.mounted) {
        showOmrSuccess(
          ScaffoldMessenger.of(context),
          finish ? strings.completedBadge : strings.savedNote,
        );
        Navigator.of(context).pop(saved);
      }
    } catch (error) {
      setState(() {
        _saving = false;
        _subscriptionRequired =
            error is ApiException && error.isSubscriptionExpired;
        _errorText = strings.saveSessionFailed;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final controller = AppScope.of(context);
    final locale = controller.strings.localeName;

    return Scaffold(
      appBar: AppBar(
        title: Text(
          widget.isEditing
              ? strings.editSession
              : widget.day!.name.isEmpty
              ? '${strings.dayLabel} ${formatInteger(widget.day!.dayNumber, locale: locale)}'
              : widget.day!.name,
        ),
        actions: [
          IconButton(
            icon: Icon(
              _showRestTimer ? Icons.timer_off_outlined : Icons.timer_outlined,
              color: AppColors.metallicGold,
            ),
            tooltip: 'Spartan Rest Timer',
            onPressed: () => setState(() => _showRestTimer = !_showRestTimer),
          ),
        ],
      ),
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.md),
          child: Row(
            children: [
              Expanded(
                child: OutlinedButton(
                  onPressed: _saving ? null : () => _save(finish: false),
                  child: Text(
                    widget.isEditing ? strings.saveChanges : strings.saveDraft,
                  ),
                ),
              ),
              const SizedBox(width: AppSpacing.md),
              Expanded(
                child: PrimaryButton(
                  label: strings.finishSession,
                  loading: _saving,
                  onPressed: () => _save(finish: true),
                ),
              ),
            ],
          ),
        ),
      ),
      body: ListView(
        padding: const EdgeInsets.all(AppSpacing.lg),
        children: [
          if (_showRestTimer) ...[
            RestTimerWidget(
              initialSeconds: 60,
              onDismiss: () => setState(() => _showRestTimer = false),
            ),
            const SizedBox(height: AppSpacing.md),
          ],
          if (_subscriptionRequired)
            const Padding(
              padding: EdgeInsets.only(bottom: AppSpacing.md),
              child: SubscriptionRequiredPanel(),
            )
          else if (_errorText != null)
            Container(
              margin: const EdgeInsets.only(bottom: AppSpacing.md),
              padding: const EdgeInsets.all(AppSpacing.sm),
              decoration: BoxDecoration(
                color: AppColors.danger.withValues(alpha: 0.10),
                borderRadius: BorderRadius.circular(AppRadii.sm),
                border: Border.all(
                  color: AppColors.danger.withValues(alpha: 0.5),
                ),
              ),
              child: Text(
                _errorText!,
                style: AppText.secondary.copyWith(color: AppColors.danger),
              ),
            ),
          for (final planned in _plannedExercises)
            _ExerciseSection(
              planned: planned,
              rows: _rowsPerExercise,
              onChanged: () => setState(() {}),
            ),
          const SizedBox(height: AppSpacing.md),
          OmrTextField(
            label: strings.sessionNotes,
            controller: _notesController,
            hintText: strings.notesHint,
            autoValidate: AutovalidateMode.disabled,
          ),
          const SizedBox(height: AppSpacing.xl),
        ],
      ),
    );
  }
}

class _ExerciseSection extends StatefulWidget {
  const _ExerciseSection({
    required this.planned,
    required this.rows,
    required this.onChanged,
  });

  final ProgramExercise planned;
  final Map<Object?, List<_LoggedRow>> rows;
  final VoidCallback onChanged;

  @override
  State<_ExerciseSection> createState() => _ExerciseSectionState();
}

class _ExerciseSectionState extends State<_ExerciseSection> {
  Object? get _key => widget.planned.exerciseId ?? widget.planned.exercise.id;

  List<_LoggedRow> get _rows => widget.rows[_key] ?? <_LoggedRow>[];

  void _addRow() {
    final last = _rows.isNotEmpty ? _rows.last : null;
    final targetReps =
        widget.planned.targetRepsMin ?? widget.planned.targetRepsMax;
    setState(() {
      widget.rows[_key] = [
        ..._rows,
        _LoggedRow(
          exerciseId: _key,
          setNumber: _rows.length + 1,
          metricType: _metricOf(widget.planned),
          repsController: TextEditingController(
            text: last?.repsController.text ?? _text(targetReps),
          ),
          weightController: TextEditingController(
            text: last?.weightController.text ?? '',
          ),
          durationController: TextEditingController(
            text: last?.durationController.text ?? '',
          ),
          distanceController: TextEditingController(
            text: last?.distanceController.text ?? '',
          ),
          completed: true,
        ),
      ];
    });
    widget.onChanged();
  }

  void _removeRow() {
    if (_rows.length <= 1) return;
    final removed = _rows.removeLast();
    removed.dispose();
    setState(() {});
    widget.onChanged();
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final controller = AppScope.of(context);
    final locale = controller.strings.localeName;

    final tags = exerciseTargetTags(strings, locale, widget.planned);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    widget.planned.exercise.name,
                    style: AppText.title,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                  Text(
                    tags.join('  •  '),
                    style: AppText.microLabel.copyWith(
                      fontSize: AppFontSizes.caption,
                    ),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                ],
              ),
            ),
            IconPill(
              icon: Icons.add,
              tooltip: strings.addSet,
              onPressed: _addRow,
            ),
            const SizedBox(width: AppSpacing.xs),
            IconPill(
              icon: Icons.remove,
              tooltip: strings.removeSet,
              onPressed: _removeRow,
            ),
          ],
        ),
        const SizedBox(height: AppSpacing.xs),
        for (var i = 0; i < _rows.length; i++)
          _RowWidget(index: i, row: _rows[i]),
        const SizedBox(height: AppSpacing.md),
      ],
    );
  }
}

class _CompletedToggle extends StatefulWidget {
  const _CompletedToggle({required this.row});

  final _LoggedRow row;

  @override
  State<_CompletedToggle> createState() => _CompletedToggleState();
}

class _CompletedToggleState extends State<_CompletedToggle> {
  bool _value = true;

  @override
  void initState() {
    super.initState();
    _value = widget.row.completed;
  }

  @override
  Widget build(BuildContext context) {
    return Checkbox(
      value: _value,
      onChanged: (value) => setState(() {
        _value = value ?? false;
        widget.row.completed = _value;
      }),
    );
  }
}

class _RowWidget extends StatelessWidget {
  const _RowWidget({required this.index, required this.row});

  final int index;
  final _LoggedRow row;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpacing.xs),
      child: Row(
        children: [
          SizedBox(
            width: 64,
            child: Text('#${row.setNumber}', style: AppText.secondary),
          ),
          if (row.metricType == 'weight_reps')
            _RowField(
              controller: row.weightController,
              hint: strings.targetWeightShort,
              decimal: true,
              flex: 3,
            ),
          if (row.metricType == 'bodyweight_reps')
            _RowField(
              controller: row.weightController,
              hint: strings.sessionAddedLoadShort,
              decimal: true,
              flex: 3,
            ),
          if (row.metricType == 'distance_duration')
            _RowField(
              controller: row.distanceController,
              hint: strings.sessionKmShort,
              decimal: true,
              flex: 3,
            ),
          if (metricUsesDuration(row.metricType))
            _RowField(
              controller: row.durationController,
              hint: strings.sessionSecondsShort,
              flex: 2,
            ),
          if (metricUsesReps(row.metricType))
            _RowField(
              controller: row.repsController,
              hint: strings.targetRepsShort,
              flex: 2,
            ),
          _CompletedToggle(row: row),
        ],
      ),
    );
  }
}

class _RowField extends StatelessWidget {
  const _RowField({
    required this.controller,
    required this.hint,
    required this.flex,
    this.decimal = false,
  });

  final TextEditingController controller;
  final String hint;
  final int flex;
  final bool decimal;

  @override
  Widget build(BuildContext context) {
    return Expanded(
      flex: flex,
      child: Padding(
        padding: const EdgeInsetsDirectional.only(end: AppSpacing.xs),
        child: TextField(
          controller: controller,
          keyboardType: TextInputType.numberWithOptions(decimal: decimal),
          decoration: InputDecoration(hintText: hint),
          textAlign: TextAlign.center,
        ),
      ),
    );
  }
}
