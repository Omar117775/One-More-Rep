import 'dart:async';

import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/overlays.dart';
import '../../components/progress_ring.dart';
import '../../components/states.dart';
import '../../components/subscription_required.dart';
import '../../components/rest_timer_widget.dart';
import '../../core/api_exception.dart';
import '../../core/app_controller.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../core/offline/outbox.dart';
import '../../core/parsing.dart';
import '../../core/uuid.dart';
import '../../design/tokens.dart';
import '../../data/models/assignment.dart';
import '../../data/models/last_performance.dart';
import '../../data/models/workout_session.dart';
import 'last_performance_logic.dart';
import 'pending_sessions.dart';
import '../../localization/app_strings.dart';
import '../../localization/offline_strings.dart';
import '../../localization/performance_strings.dart';
import '../programs/program_draft.dart' show metricUsesDuration, metricUsesReps;
import '../programs/program_ui.dart';
import 'rest_timer_controller.dart';
import 'session_draft_store.dart';
import '../../design/app_icons.dart';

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
    String? notes,
  }) : notesController = TextEditingController(text: notes ?? '');

  final Object? exerciseId;
  int setNumber;
  final String metricType;
  final TextEditingController repsController;

  /// weight_kg for weight_reps, added_load_kg for bodyweight_reps.
  final TextEditingController weightController;
  final TextEditingController durationController;
  final TextEditingController distanceController;

  /// Optional per-set note, edited only when correcting a past session.
  final TextEditingController notesController;
  bool completed;

  /// Called whenever the user edits any field (draft persistence).
  VoidCallback? onEdited;
  bool _attached = false;

  void _fire() => onEdited?.call();

  void attach(VoidCallback callback) {
    onEdited = callback;
    if (_attached) return;
    _attached = true;
    for (final c in [
      repsController,
      weightController,
      durationController,
      distanceController,
      notesController,
    ]) {
      c.addListener(_fire);
    }
  }

  void setCompleted(bool value) {
    completed = value;
    _fire();
  }

  DraftRow toDraft() => DraftRow(
    reps: repsController.text,
    weight: weightController.text,
    duration: durationController.text,
    distance: distanceController.text,
    completed: completed,
  );

  void dispose() {
    repsController.dispose();
    weightController.dispose();
    durationController.dispose();
    distanceController.dispose();
    notesController.dispose();
  }
}

String _metricOf(ProgramExercise planned) =>
    planned.exercise.metricType ?? 'weight_reps';

String _text(num? value) => value == null || value <= 0
    ? ''
    : value is double && value != value.roundToDouble()
    ? value.toString()
    : value.round().toString();

class _SessionLogScreenState extends State<SessionLogScreen>
    with WidgetsBindingObserver {
  late final TextEditingController _notesController;
  final _reasonController = TextEditingController();
  final Map<Object?, List<_LoggedRow>> _rowsPerExercise = {};
  late final List<ProgramExercise> _plannedExercises;
  bool _saving = false;
  // The ONE rest timer lives in AppController; this screen only binds sets to
  // it. The panel shows whenever that timer exists unless the user hid it.
  bool _restPanelHidden = false;
  late final RestTimerService _restTimer;
  late final RestTimerSettings _restSettings;
  String? _errorText;
  bool _subscriptionRequired = false;
  bool _featureRequired = false;
  String? _requiredFeature;
  bool _networkFailed = false;
  bool _lastFinish = false;

  // Unsent-workout draft: in-memory state lives in the controllers above; this
  // mirrors it to local storage (debounced) so nothing is lost.
  SessionDraftStore? _drafts;
  String? _draftKey;
  Timer? _draftTimer;
  // Idempotency key of a new session (null when editing); generated once per
  // draft, persisted with it and reused by every retry.
  String? _clientSessionId;
  // Start of a new workout (screen opened, or the restored draft's start).
  // Sent as started_at so the session keeps its real duration (QA-1117-04).
  DateTime? _startedAt;
  bool _dirty = false;
  bool _submitted = false;
  // In-progress server session of this day being continued (PATCHed on save
  // instead of creating a second session).
  WorkoutSessionModel? _resumed;
  // Last completed performance per exercise ("$exerciseId").
  Map<String, LastPerformance> _last = const {};
  // True while values are written programmatically (prefill, not user edits).
  bool _applying = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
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
              completed: false,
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
              notes: set.notes,
            ),
        ];
      }
    }
    for (final rows in _rowsPerExercise.values) {
      for (final row in rows) {
        row.attach(_onEdited);
      }
    }
    _notesController.addListener(_onEdited);
    WidgetsBinding.instance.addPostFrameCallback((_) => _bootstrap());
  }

  Future<void> _bootstrap() async {
    if (!mounted) return;
    if (!widget.isEditing) await _prefillFromHistory();
    if (!mounted) return;
    await _offerRestore();
  }

  /// Continues this day's in-progress server session when there is one, and
  /// pre-fills the other exercises from their last performance (the program
  /// targets stay the fallback). Network failures keep the target values.
  Future<void> _prefillFromHistory() async {
    final train = AppScope.of(context).train;
    final keys = {
      for (final p in _plannedExercises) '${p.exerciseId ?? p.exercise.id}',
    };
    WorkoutSessionModel? resumed;
    try {
      for (final s in await train.sessions()) {
        if (s.isCompleted || s.sets.isEmpty) continue;
        if ('${s.workoutAssignmentId}' != '${widget.assignment!.id}') continue;
        final belongsToDay = s.sets.every(
          (set) => keys.contains('${set.exerciseId ?? set.exercise.id}'),
        );
        if (!belongsToDay) continue;
        final newer =
            resumed == null ||
            (s.startedAt?.isAfter(
                  resumed.startedAt ?? DateTime.fromMillisecondsSinceEpoch(0),
                ) ??
                false);
        if (newer) resumed = s;
      }
    } catch (_) {}
    List<LastPerformance> last = const [];
    try {
      last = await train.lastPerformance([
        for (final p in _plannedExercises) p.exerciseId ?? p.exercise.id,
      ]);
    } catch (_) {}
    if (!mounted || _dirty) return;
    _applying = true;
    try {
      setState(() {
        _last = {for (final l in last) '${l.exerciseId}': l};
        if (resumed != null) {
          _resumed = resumed;
          _startedAt = resumed.startedAt ?? _startedAt;
          _notesController.text = resumed.notes ?? '';
        }
        for (final planned in _plannedExercises) {
          final key = planned.exerciseId ?? planned.exercise.id;
          final saved =
              resumed?.sets
                  .where((s) => '${s.exerciseId ?? s.exercise.id}' == '$key')
                  .toList() ??
              <SessionSet>[];
          saved.sort((a, b) => a.setNumber.compareTo(b.setNumber));
          if (saved.isNotEmpty) {
            // Disposed after the frame: the old fields are still mounted.
            final old = [...?_rowsPerExercise[key]];
            WidgetsBinding.instance.addPostFrameCallback((_) {
              for (final row in old) {
                row.dispose();
              }
            });
            _rowsPerExercise[key] = [
              for (final set in saved)
                _rowFrom(
                  planned,
                  set.setNumber,
                  resolvePrefill(
                    planned: planned,
                    setNumber: set.setNumber,
                    metricType: set.effectiveMetricType,
                    session: set,
                  ),
                  metricType: set.effectiveMetricType,
                  completed: set.isCompleted,
                  notes: set.notes,
                ),
            ];
          } else {
            final perf = _last['$key'];
            for (final row in _rowsPerExercise[key] ?? <_LoggedRow>[]) {
              final v = resolvePrefill(
                planned: planned,
                setNumber: row.setNumber,
                metricType: row.metricType,
                last: perf,
              );
              row.repsController.text = v.reps;
              row.weightController.text = v.weight;
              row.durationController.text = v.duration;
              row.distanceController.text = v.distance;
            }
          }
        }
        for (final rows in _rowsPerExercise.values) {
          for (final row in rows) {
            row.attach(_onEdited);
          }
        }
      });
    } finally {
      _applying = false;
    }
  }

  _LoggedRow _rowFrom(
    ProgramExercise planned,
    int setNumber,
    PrefillValues v, {
    required String metricType,
    required bool completed,
    String? notes,
  }) => _LoggedRow(
    exerciseId: planned.exerciseId ?? planned.exercise.id,
    setNumber: setNumber,
    metricType: metricType,
    repsController: TextEditingController(text: v.reps),
    weightController: TextEditingController(text: v.weight),
    durationController: TextEditingController(text: v.duration),
    distanceController: TextEditingController(text: v.distance),
    completed: completed,
    notes: notes,
  );

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_drafts != null) return;
    final controller = AppScope.of(context);
    _drafts = controller.sessionDrafts;
    if (widget.session == null) {
      _clientSessionId = generateUuidV4();
      _startedAt = DateTime.now();
    }
    _draftKey = sessionDraftKey(
      userId: controller.user?.id,
      assignmentId: widget.assignment?.id,
      dayKey: widget.day == null
          ? null
          : (widget.day!.id ?? 'day${widget.day!.dayNumber}'),
      sessionId: widget.session?.id,
    );
    _restTimer = controller.restTimer;
    _restSettings = controller.restSettings;
    _restSettings.load();
    _restTimer.restore();
  }

  SessionDraft _snapshot() => SessionDraft(
    notes: _notesController.text,
    clientSessionId: _clientSessionId,
    startedAt: _startedAt,
    exercises: {
      for (final entry in _rowsPerExercise.entries)
        '${entry.key}': [for (final row in entry.value) row.toDraft()],
    },
  );

  void _onEdited() {
    if (_applying) return;
    _dirty = true;
    _draftTimer?.cancel();
    _draftTimer = Timer(const Duration(milliseconds: 500), _flushDraft);
  }

  void _flushDraft() {
    _draftTimer?.cancel();
    final store = _drafts;
    final key = _draftKey;
    if (store == null || key == null || !_dirty || _submitted) return;
    _dirty = false;
    store.write(key, _snapshot());
  }

  Future<void> _offerRestore() async {
    final store = _drafts;
    final key = _draftKey;
    if (store == null || key == null) return;
    final draft = await store.read(key);
    if (draft == null || !mounted || _dirty) return;
    final strings = AppStrings.of(context);
    final restore = await showOmrDialog<bool>(
      context: context,
      builder: (context) => OmrDialog(
        title: strings.restoreWorkoutTitle,
        message: strings.restoreWorkoutBody,
        cancelLabel: strings.discardAction,
        onCancel: () => Navigator.of(context).pop(false),
        confirmLabel: strings.restoreAction,
        onConfirm: () => Navigator.of(context).pop(true),
      ),
    );
    if (!mounted) return;
    if (restore == true) {
      _applyDraft(draft);
    } else {
      await store.clear(key);
      // A discarded draft is a new draft: never reuse its key.
      if (widget.session == null) {
        _clientSessionId = generateUuidV4();
        _startedAt = DateTime.now();
      }
    }
  }

  void _applyDraft(SessionDraft draft) {
    if (widget.session == null && draft.clientSessionId != null) {
      _clientSessionId = draft.clientSessionId;
    }
    if (widget.session == null && draft.startedAt != null) {
      _startedAt = draft.startedAt!.toLocal();
    }
    setState(() {
      _notesController.text = draft.notes;
      for (final planned in _plannedExercises) {
        final key = planned.exerciseId ?? planned.exercise.id;
        final saved = draft.exercises['$key'];
        final rows = _rowsPerExercise[key];
        if (saved == null || rows == null) continue;
        while (rows.length > saved.length) {
          rows.removeLast().dispose();
        }
        while (rows.length < saved.length) {
          rows.add(_newRow(planned, rows.length + 1));
        }
        for (var i = 0; i < saved.length; i++) {
          rows[i]
            ..repsController.text = saved[i].reps
            ..weightController.text = saved[i].weight
            ..durationController.text = saved[i].duration
            ..distanceController.text = saved[i].distance
            ..completed = saved[i].completed
            ..attach(_onEdited);
        }
      }
    });
    _onEdited();
  }

  _LoggedRow _newRow(ProgramExercise planned, int number) => _LoggedRow(
    exerciseId: planned.exerciseId ?? planned.exercise.id,
    setNumber: number,
    metricType: _metricOf(planned),
    repsController: TextEditingController(),
    weightController: TextEditingController(),
    durationController: TextEditingController(),
    distanceController: TextEditingController(),
    completed: false,
  )..attach(_onEdited);

  /// A section added/removed rows or toggled a set.
  void _onRowsChanged() {
    setState(() {});
    for (final rows in _rowsPerExercise.values) {
      for (final row in rows) {
        row.attach(_onEdited);
      }
    }
    _onEdited();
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
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) _restTimer.onAppResumed();
  }

  /// Rest target of [planned], or the default when it has none.
  Duration _restFor(ProgramExercise planned) {
    final seconds = planned.restSeconds;
    return seconds != null && seconds > 0
        ? Duration(seconds: seconds)
        : kDefaultRestDuration;
  }

  /// A set was ticked or unticked. Completing one starts the rest timer when
  /// auto-start is on and more sets remain in the workout.
  RestBinding _bindingFor(ProgramExercise planned, int index) => RestBinding(
    sessionKey: _draftKey ?? 'session',
    exerciseKey: '${planned.exerciseId ?? planned.exercise.id}',
    setIndex: index,
  );

  /// A set was ticked or unticked. Completing one starts the rest timer when
  /// auto-start is on, more sets remain and NO timer is active app-wide (the
  /// service rejects a second one; the same set can never start twice).
  void _onSetToggled(ProgramExercise planned, int index, bool completed) {
    setState(() {});
    if (!completed || !_restSettings.autoStart) return;
    final remaining = _rowsPerExercise.values.any(
      (rows) => rows.any((row) => !row.completed),
    );
    if (!remaining) return;
    final started = _restTimer.start(
      _bindingFor(planned, index),
      _restFor(planned),
    );
    if (started) setState(() => _restPanelHidden = false);
  }

  bool get _restPanelVisible => _restTimer.isActive && !_restPanelHidden;

  void _toggleRestPanel() {
    if (_restPanelVisible) {
      _restTimer.skip();
      setState(() => _restPanelHidden = true);
    } else {
      if (!_restTimer.isActive) {
        _restTimer.prepare(
          RestBinding.manual(_draftKey ?? 'session'),
          kDefaultRestDuration,
        );
      }
      setState(() => _restPanelHidden = false);
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _flushDraft();
    _draftTimer?.cancel();
    _notesController.dispose();
    _reasonController.dispose();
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
    _lastFinish = finish;
    setState(() {
      _errorText = null;
      _subscriptionRequired = false;
      _featureRequired = false;
      _requiredFeature = null;
      _networkFailed = false;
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
            notes: widget.isEditing ? row.notesController.text : null,
          ),
        );
      }
    }
    if (sets.isEmpty) {
      setState(() => _errorText = strings.sessionIncompleteSets);
      return;
    }
    setState(() => _saving = true);
    // Known offline: save on the phone at once instead of waiting for a timeout.
    if (controller.isKnownOffline &&
        await _saveOnPhone(controller, finish: finish, sets: sets)) {
      return;
    }
    try {
      final now = DateTime.now();
      final start = _startedAt;
      final WorkoutSessionModel saved;
      if (widget.session == null && _resumed == null) {
        saved = await controller.train.createSession(
          assignmentId: widget.assignment!.id,
          // Never after the save time (device clock changes).
          startedAt: start == null || start.isAfter(now) ? now : start,
          completedAt: finish ? now : null,
          notes: _notesController.text,
          scheduleEntryId: widget.scheduleEntryId,
          clientSessionId: _clientSessionId,
          sets: sets,
        );
      } else {
        saved = await controller.train.updateSession(
          (widget.session ?? _resumed)!.id,
          notes: _notesController.text,
          reason: _reasonController.text,
          completedAt: finish ? now : null,
          sets: sets,
        );
      }
      _submitted = true;
      // A finished workout moves the "no workout in 3 days" nudge forward.
      if (finish) unawaited(controller.reminders.onWorkoutLogged());
      _draftTimer?.cancel();
      final store = _drafts;
      final key = _draftKey;
      if (store != null && key != null) await store.clear(key);
      if (key != null) _restTimer.endSession(key);
      if (mounted && context.mounted) {
        showOmrSuccess(
          ScaffoldMessenger.of(context),
          finish ? strings.completedBadge : strings.savedNote,
        );
        Navigator.of(context).pop(saved);
      }
    } catch (error) {
      // Entered sets stay in the form and in the local draft.
      _dirty = true;
      _flushDraft();
      // The connection dropped mid-save: keep the work on the phone and sync
      // later (create is idempotent on client_session_id).
      if (error is ApiException &&
          error.isNetwork &&
          await _saveOnPhone(controller, finish: finish, sets: sets)) {
        return;
      }
      if (!mounted) return;
      setState(() {
        _saving = false;
        _subscriptionRequired =
            error is ApiException && error.isSubscriptionExpired;
        _featureRequired =
            error is ApiException && error.isSubscriptionFeatureRequired;
        _requiredFeature = error is ApiException ? error.feature : null;
        _networkFailed = error is ApiException && error.isNetwork;
        _errorText = _networkFailed ? null : strings.saveSessionFailed;
      });
    }
  }

  /// Offline save. Finishing a new workout queues the create (same
  /// `client_session_id`); finishing a resumed server session queues the
  /// PATCH; "Save" without finishing keeps only the local draft. Editing a
  /// past session offline is not supported (returns false: normal error).
  Future<bool> _saveOnPhone(
    AppController controller, {
    required bool finish,
    required List<Map<String, dynamic>> sets,
  }) async {
    final offline = OfflineStrings.of(context);
    final isCreate = widget.session == null && _resumed == null;
    if (widget.session != null) return false;
    final now = DateTime.now();
    final start = _startedAt;
    final startedAt = start == null || start.isAfter(now) ? now : start;
    if (!finish) {
      _dirty = true;
      _flushDraft();
      if (!mounted) return true;
      setState(() => _saving = false);
      showOmrSuccess(ScaffoldMessenger.of(context), offline.draftSavedOnPhone);
      return true;
    }
    final WorkoutSessionModel local;
    try {
      if (isCreate) {
        final key = _clientSessionId ??= generateUuidV4();
        final payload = buildSessionPayload(
          clientSessionId: key,
          assignmentId: widget.assignment!.id,
          startedAt: startedAt,
          completedAt: now,
          notes: _notesController.text,
          scheduleEntryId: widget.scheduleEntryId,
          sets: sets,
        );
        final snapshot = pendingSessionSnapshot(
          payload: payload,
          exercisesById: {
            for (final p in _plannedExercises)
              '${p.exerciseId ?? p.exercise.id}': p.exercise,
          },
        );
        await controller.sync.enqueue(
          method: 'POST',
          path: '/trainee/sessions',
          body: payload,
          kind: OutboxKind.sessionCreate,
          meta: {'session': snapshot},
        );
        local = WorkoutSessionModel.fromJson(snapshot).asPending(key);
      } else {
        final resumed = _resumed!;
        await controller.sync.enqueue(
          method: 'PATCH',
          path: '/trainee/sessions/${resumed.id}',
          body: buildSessionUpdatePayload(
            notes: _notesController.text,
            reason: _reasonController.text,
            completedAt: now,
            sets: sets,
          ),
          kind: OutboxKind.sessionUpdate,
        );
        local = WorkoutSessionModel(
          id: resumed.id,
          workoutAssignmentId: resumed.workoutAssignmentId,
          traineeId: resumed.traineeId,
          startedAt: resumed.startedAt,
          completedAt: now,
          notes: _notesController.text,
          sets: resumed.sets,
        );
      }
    } catch (_) {
      // Could not even queue it: keep the draft and show the normal error.
      return false;
    }
    _submitted = true;
    unawaited(controller.reminders.onWorkoutLogged());
    _draftTimer?.cancel();
    final store = _drafts;
    final key = _draftKey;
    if (store != null && key != null) await store.clear(key);
    if (key != null) _restTimer.endSession(key);
    if (mounted && context.mounted) {
      showOmrSuccess(ScaffoldMessenger.of(context), offline.savedOnPhone);
      Navigator.of(context).pop(local);
    }
    return true;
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
          ListenableBuilder(
            listenable: _restTimer,
            builder: (context, _) => IconButton(
              icon: Icon(
                _restPanelVisible ? AppIcons.timerActive : AppIcons.timer,
                color: AppColors.silver,
              ),
              tooltip: strings.restTimerTitle,
              onPressed: _toggleRestPanel,
            ),
          ),
        ],
      ),
      bottomNavigationBar: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          ListenableBuilder(
            listenable: _restTimer,
            builder: (context, _) => _restPanelVisible
                ? RestTimerWidget(
                    controller: _restTimer,
                    settings: _restSettings,
                    onDismiss: () => setState(() => _restPanelHidden = true),
                  )
                : const SizedBox.shrink(),
          ),
          DecoratedBox(
            decoration: const BoxDecoration(
              color: AppColors.surface,
              border: Border(top: BorderSide(color: AppColors.border)),
            ),
            child: SafeArea(
              child: Padding(
                padding: const EdgeInsets.all(AppSpacing.md),
                child: Row(
                  children: [
                    Expanded(
                      child: OmrButton(
                        variant: OmrButtonVariant.secondary,
                        onPressed: _saving ? null : () => _save(finish: false),
                        label: widget.isEditing
                            ? strings.saveChanges
                            : strings.saveDraft,
                      ),
                    ),
                    const SizedBox(width: AppSpacing.md),
                    Expanded(
                      child: OmrButton(
                        label: strings.finishSession,
                        icon: AppIcons.check,
                        loading: _saving,
                        onPressed: () => _save(finish: true),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
      body: ListView(
        padding: const EdgeInsets.all(AppSpacing.lg),
        children: [
          _SessionProgress(rows: _rowsPerExercise),
          const SizedBox(height: AppSpacing.md),
          if (_networkFailed)
            OmrNetworkBanner(
              busy: _saving,
              onRetry: () => _save(finish: _lastFinish),
            ),
          if (_subscriptionRequired)
            const Padding(
              padding: EdgeInsets.only(bottom: AppSpacing.md),
              child: SubscriptionRequiredPanel(),
            )
          else if (_featureRequired)
            Padding(
              padding: const EdgeInsets.only(bottom: AppSpacing.md),
              child: SubscriptionFeatureRequiredPanel(
                feature: _requiredFeature,
              ),
            )
          else if (_errorText != null)
            Padding(
              padding: const EdgeInsets.only(bottom: AppSpacing.md),
              child: ErrorBanner(text: _errorText!),
            ),
          for (final planned in _plannedExercises)
            _ExerciseSection(
              planned: planned,
              last: _last['${planned.exerciseId ?? planned.exercise.id}'],
              rows: _rowsPerExercise,
              onChanged: _onRowsChanged,
              onSetToggled: _onSetToggled,
              showSetNotes: widget.isEditing,
            ),
          const SizedBox(height: AppSpacing.md),
          OmrTextField(
            label: strings.sessionNotes,
            controller: _notesController,
            hintText: strings.notesHint,
            autoValidate: AutovalidateMode.disabled,
          ),
          if (widget.isEditing) ...[
            const SizedBox(height: AppSpacing.md),
            OmrTextField(
              label: strings.correctionReasonLabel,
              controller: _reasonController,
              hintText: strings.correctionReasonHint,
              autoValidate: AutovalidateMode.disabled,
            ),
          ],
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
    required this.onSetToggled,
    this.last,
    this.showSetNotes = false,
  });

  final bool showSetNotes;
  final LastPerformance? last;
  final ProgramExercise planned;
  final Map<Object?, List<_LoggedRow>> rows;
  final VoidCallback onChanged;
  final void Function(ProgramExercise planned, int index, bool completed)
  onSetToggled;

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
          completed: false,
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

    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpacing.md),
      child: OmrCard(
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
                        widget.planned.exercise.name,
                        style: AppText.title,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                      ),
                      Text(
                        tags.join('  •  '),
                        style: AppText.caption,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                      ),
                      Text(
                        strings.setsDoneCount
                            .replaceAll(
                              '{done}',
                              formatInteger(
                                _rows.where((r) => r.completed).length,
                                locale: locale,
                              ),
                            )
                            .replaceAll(
                              '{total}',
                              formatInteger(_rows.length, locale: locale),
                            ),
                        key: Key('sets-done-$_key'),
                        style: AppText.caption.copyWith(
                          color: AppColors.silver,
                        ),
                      ),
                    ],
                  ),
                ),
                IconPill(
                  icon: AppIcons.add,
                  tooltip: strings.addSet,
                  onPressed: _addRow,
                ),
                const SizedBox(width: AppSpacing.xs),
                IconPill(
                  icon: AppIcons.remove,
                  tooltip: strings.removeSet,
                  onPressed: _removeRow,
                ),
              ],
            ),
            const SizedBox(height: AppSpacing.xs),
            for (var i = 0; i < _rows.length; i++)
              _RowWidget(
                index: i,
                row: _rows[i],
                planned: widget.planned,
                last: widget.last,
                showNotes: widget.showSetNotes,
                onToggled: (value) {
                  setState(() => _rows[i].setCompleted(value));
                  widget.onSetToggled(widget.planned, i, value);
                },
              ),
          ],
        ),
      ),
    );
  }
}

class _RowWidget extends StatelessWidget {
  const _RowWidget({
    required this.index,
    required this.row,
    required this.onToggled,
    this.planned,
    this.last,
    this.showNotes = false,
  });

  /// Shows the per-set note field (correcting a past session).
  final bool showNotes;

  /// Last completed performance of this exercise (null when unknown).
  final LastPerformance? last;

  final int index;
  final _LoggedRow row;
  final ValueChanged<bool> onToggled;

  /// Planned target for this exercise (null when editing a past session).
  final ProgramExercise? planned;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final number = formatInteger(row.setNumber, locale: locale);
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpacing.xs),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              SizedBox(
                width: AppSpacing.xl + AppSpacing.xs,
                child: Text('#$number', style: AppText.secondary),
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
              Semantics(
                label: strings.setCompletedSemantics.replaceAll('{n}', number),
                child: Checkbox(
                  value: row.completed,
                  onChanged: (value) => onToggled(value ?? false),
                ),
              ),
            ],
          ),
          if (showNotes)
            Padding(
              padding: const EdgeInsetsDirectional.only(
                start: AppSpacing.xl + AppSpacing.xs,
              ),
              child: TextField(
                key: Key('set-note-${row.setNumber}'),
                controller: row.notesController,
                maxLength: 500,
                decoration: InputDecoration(
                  hintText: strings.setNoteHint,
                  counterText: '',
                  isDense: true,
                ),
              ),
            ),
          if (last?.forSet(row.setNumber) != null)
            ListenableBuilder(
              listenable: Listenable.merge([
                row.repsController,
                row.weightController,
                row.durationController,
                row.distanceController,
              ]),
              builder: (context, _) {
                final set = last!.forSet(row.setNumber)!;
                final text = lastTimeText(
                  strings,
                  set,
                  last!.performedAt,
                  row.metricType,
                );
                if (text.isEmpty) return const SizedBox.shrink();
                final better = improvementText(
                  strings,
                  set,
                  row.metricType,
                  reps: parseInt(row.repsController.text),
                  load: parseDecimal(row.weightController.text),
                  duration: parseInt(row.durationController.text),
                  distance: parseDecimal(row.distanceController.text),
                );
                return Padding(
                  padding: const EdgeInsetsDirectional.only(
                    start: AppSpacing.xl + AppSpacing.xs,
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        text,
                        key: Key('set-last-${row.setNumber}'),
                        style: AppText.microLabel,
                      ),
                      if (better != null)
                        Text(
                          better,
                          key: Key('set-better-${row.setNumber}'),
                          style: AppText.microLabel.copyWith(
                            color: AppColors.success,
                          ),
                        ),
                    ],
                  ),
                );
              },
            ),
          if (planned != null)
            ListenableBuilder(
              listenable: Listenable.merge([
                row.repsController,
                row.weightController,
                row.durationController,
                row.distanceController,
              ]),
              builder: (context, _) {
                final target = _targetText(strings, locale, planned!);
                if (target == null || !_differsFromTarget(row, planned!)) {
                  return const SizedBox.shrink();
                }
                return Padding(
                  padding: const EdgeInsetsDirectional.only(
                    start: AppSpacing.xl + AppSpacing.xs,
                  ),
                  child: Text(
                    strings.setTargetLabel.replaceAll('{target}', target),
                    key: Key('set-target-${row.setNumber}'),
                    style: AppText.microLabel,
                  ),
                );
              },
            ),
        ],
      ),
    );
  }
}

/// True when the logged values of [row] differ from the planned target (the
/// target is then shown next to the actual values).
bool _differsFromTarget(_LoggedRow row, ProgramExercise p) {
  final reps = _text(p.targetRepsMin ?? p.targetRepsMax);
  switch (row.metricType) {
    case 'weight_reps':
      return row.repsController.text != reps ||
          row.weightController.text != _text(p.targetWeightKg);
    case 'bodyweight_reps':
      return row.repsController.text != reps;
    case 'distance_duration':
      return row.durationController.text != _text(p.targetDurationSeconds) ||
          row.distanceController.text != _text(p.targetDistanceKm);
    default:
      return row.durationController.text != _text(p.targetDurationSeconds);
  }
}

/// Planned target of one set ("60 kg x 8", "45 s"), or null when the
/// exercise has no usable target.
String? _targetText(AppStrings strings, String locale, ProgramExercise p) {
  String n(num v) => formatInteger(v, locale: locale);
  final parts = <String>[];
  final reps = p.targetRepsMin ?? p.targetRepsMax;
  final metric = _metricOf(p);
  if (metric == 'weight_reps' || metric == 'bodyweight_reps') {
    final weight = p.targetWeightKg;
    if (weight != null && weight > 0) {
      parts.add('${_text(weight)} ${strings.targetWeightShort}');
    }
    if (reps != null && reps > 0) {
      final max = p.targetRepsMax;
      final range = max != null && p.targetRepsMin != null && max != reps
          ? '${n(reps)}-${n(max)}'
          : n(reps);
      parts.add('$range ${strings.targetRepsShort}');
    }
  } else {
    final distance = p.targetDistanceKm;
    if (metric == 'distance_duration' && distance != null && distance > 0) {
      parts.add('${_text(distance)} ${strings.sessionKmShort}');
    }
    final seconds = p.targetDurationSeconds;
    if (seconds != null && seconds > 0) {
      parts.add('${n(seconds)} ${strings.sessionSecondsShort}');
    }
  }
  return parts.isEmpty ? null : parts.join(' x ');
}

/// Overall progress: completed / total sets with a ring.
class _SessionProgress extends StatelessWidget {
  const _SessionProgress({required this.rows});

  final Map<Object?, List<_LoggedRow>> rows;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    var total = 0;
    var done = 0;
    for (final list in rows.values) {
      total += list.length;
      done += list.where((r) => r.completed).length;
    }
    final doneText = formatInteger(done, locale: locale);
    final totalText = formatInteger(total, locale: locale);
    return Row(
      children: [
        OmrProgressRing(
          value: total == 0 ? 0 : done / total,
          centerLabel: '$doneText/$totalText',
          size: 48,
          strokeWidth: 5,
        ),
        const SizedBox(width: AppSpacing.md),
        Expanded(
          child: Text(
            strings.sessionSetsProgress,
            key: const Key('session-progress-label'),
            style: AppText.title,
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
          ),
        ),
      ],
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
