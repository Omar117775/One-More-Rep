import 'package:flutter/material.dart';

import '../../components/common.dart';
import '../../components/overlays.dart';
import '../../components/states.dart';
import '../../components/status_chip.dart';
import '../../core/app_config.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../design/tokens.dart';
import '../../data/models/workout_session.dart';
import '../../localization/app_strings.dart';
import '../../localization/count_strings.dart';
import '../../localization/builder_strings.dart';
import '../../localization/offline_strings.dart';
import 'pending_sessions.dart';
import '../programs/program_ui.dart';
import '../records/personal_records_screen.dart';
import 'session_log_screen.dart';
import 'workout_path.dart';
import 'workout_widgets.dart';
import '../../design/app_icons.dart';

/// Session history with edit, delete and detail (slides-up sheet per session).
/// With a [path] only that path's sessions are listed (decided by the
/// ownership of the assignment each session was logged against).
class SessionHistoryScreen extends StatefulWidget {
  const SessionHistoryScreen({this.path, super.key});

  final WorkoutPath? path;

  static Future<void> push(BuildContext context, {WorkoutPath? path}) =>
      Navigator.of(context).push(
        MaterialPageRoute<void>(
          builder: (_) => SessionHistoryScreen(path: path),
        ),
      );

  @override
  State<SessionHistoryScreen> createState() => _SessionHistoryScreenState();
}

class _SessionHistoryScreenState extends State<SessionHistoryScreen> {
  SessionLoadStatus _status = SessionLoadStatus.loading;
  String? _error;
  List<WorkoutSessionModel> _sessions = [];
  bool _busyDelete = false;
  bool _loadedOnce = false;
  ValueNotifier<int>? _syncRevision;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    // AppScope is an inherited widget, so the first read must happen here
    // rather than in initState.
    if (_loadedOnce) return;
    _loadedOnce = true;
    // After the outbox delivered something, re-read the list from the server.
    _syncRevision = AppScope.of(context).sync.syncRevision
      ..addListener(_onSynced);
    _load();
  }

  void _onSynced() {
    if (mounted) _load();
  }

  @override
  void dispose() {
    _syncRevision?.removeListener(_onSynced);
    super.dispose();
  }

  Future<void> _load() async {
    setState(() {
      _status = SessionLoadStatus.loading;
      _error = null;
    });
    try {
      final controller = AppScope.of(context);
      // Finished offline, still waiting to sync (never in the server list).
      final pending = pendingSessionsFrom(controller.sync.items);
      var server = <WorkoutSessionModel>[];
      try {
        server = await controller.train.sessions();
      } catch (_) {
        // Offline without a cached list: the phone's own entries still show.
        if (pending.isEmpty) rethrow;
      }
      var sessions = [...pending, ...server];
      final path = widget.path;
      if (path != null) {
        final assignments = await controller.train.assignments();
        final catalog = await controller.programs.programs();
        sessions = WorkoutPathScope(
          assignments: assignments,
          catalog: catalog,
        ).sessionsFor(path, sessions);
      }
      if (!mounted) return;
      setState(() {
        _sessions = sessions;
        _status = SessionLoadStatus.ready;
      });
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _error = error.toString();
        _status = SessionLoadStatus.error;
      });
    }
  }

  Future<void> _delete(WorkoutSessionModel session) async {
    final strings = AppStrings.of(context);
    final controller = AppScope.of(context);
    final confirmed = await showOmrDialog<bool>(
      context: context,
      builder: (context) => OmrDialog(
        title: strings.deleteSession,
        message: strings.deleteSessionConfirm,
        cancelLabel: strings.cancel,
        onCancel: () => Navigator.of(context).pop(false),
        confirmLabel: strings.delete,
        onConfirm: () => Navigator.of(context).pop(true),
        destructive: true,
      ),
    );
    if (confirmed == true) {
      setState(() {
        _busyDelete = true;
      });
      final ok = await controller.train.deleteSession(session.id);
      if (!mounted) return;
      setState(() {
        _busyDelete = false;
      });
      if (ok) {
        setState(() {
          _sessions.removeWhere((s) => s.id == session.id);
        });
      } else {
        await _load();
      }
    }
  }

  Future<void> _edit(WorkoutSessionModel session) async {
    final updated = await SessionLogScreen.pushEdit(context, session: session);
    if (updated == null || !mounted) return;
    await _load();
  }

  void _openDetail(WorkoutSessionModel session) {
    showOmrBottomSheet<void>(
      context: context,
      builder: (_) => _SessionDetailSheet(session: session),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final controller = AppScope.of(context);
    final locale = controller.strings.localeName;
    final path = widget.path;

    return Scaffold(
      appBar: AppBar(
        title: Text(
          path == null ? strings.sessionHistory : strings.workoutHistory,
        ),
        actions: [
          if (AppFeatures.personalRecords)
            IconButton(
              tooltip: strings.recordsTitle,
              icon: const Icon(AppIcons.trophy),
              onPressed: () => PersonalRecordsScreen.push(
                context,
                sessionIds: path == null
                    ? null
                    : {for (final s in _sessions) '${s.id}'},
              ),
            ),
        ],
      ),
      body: switch (_status) {
        SessionLoadStatus.loading => const OmrSkeletonPage(),
        SessionLoadStatus.error => OmrErrorPanel(
          message: _error ?? strings.errorGeneric,
          onRetry: _load,
        ),
        SessionLoadStatus.ready =>
          _sessions.isEmpty
              ? OmrEmptyPanel(
                  icon: AppIcons.checklist,
                  title: strings.sessionsEmpty,
                  subtitle: strings.sessionsEmptySub,
                )
              : RefreshIndicator(
                  onRefresh: _load,
                  child: Center(
                    child: ConstrainedBox(
                      constraints: const BoxConstraints(
                        maxWidth: AppBreakpoints.contentMax,
                      ),
                      child: ListView.separated(
                        physics: const AlwaysScrollableScrollPhysics(),
                        padding: const EdgeInsets.all(AppSpacing.lg),
                        itemCount: _sessions.length,
                        separatorBuilder: (_, _) =>
                            const SizedBox(height: AppSpacing.md),
                        itemBuilder: (context, index) {
                          final session = _sessions[index];
                          return _SessionCard(
                            session: session,
                            locale: locale,
                            strings: strings,
                            path: path,
                            busy: _busyDelete,
                            onOpen: () => _openDetail(session),
                            onEdit: session.isPending
                                ? null
                                : () => _edit(session),
                            onDelete: session.isPending
                                ? null
                                : () => _delete(session),
                          );
                        },
                      ),
                    ),
                  ),
                ),
      },
    );
  }
}

class _SessionCard extends StatelessWidget {
  const _SessionCard({
    required this.session,
    required this.locale,
    required this.strings,
    required this.path,
    required this.busy,
    required this.onOpen,
    required this.onEdit,
    required this.onDelete,
  });

  final WorkoutSessionModel session;
  final String locale;
  final AppStrings strings;
  final WorkoutPath? path;
  final bool busy;
  final VoidCallback onOpen;
  final VoidCallback? onEdit;
  final VoidCallback? onDelete;

  @override
  Widget build(BuildContext context) {
    final offline = OfflineStrings.of(context);
    return OmrCard(
      onTap: onOpen,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  formatDateTime(session.startedAt, locale: locale),
                  style: AppText.title,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                ),
              ),
              const SizedBox(width: AppSpacing.sm),
              if (session.isPending) ...[
                OmrStatusChip(
                  key: const ValueKey('session-pending-badge'),
                  label: offline.waitingToSync,
                  color: AppColors.warning,
                ),
                const SizedBox(width: AppSpacing.xs),
              ],
              // Gold = finished session, bronze = still open.
              OmrStatusChip(
                label: session.isCompleted
                    ? strings.completedBadge
                    : strings.pendingBadge,
                color: session.isCompleted
                    ? AppColors.silver
                    : AppColors.silverMid,
              ),
            ],
          ),
          const SizedBox(height: AppSpacing.xs),
          Text(
            '${strings.countSets(session.totalSets)} • '
            '${formatInteger(session.completedSets, locale: locale)} ${strings.completedBadge} • '
            '${withUnit(formatDecimal(session.volume, locale: locale), strings.unitKg)}',
            style: AppText.secondary,
          ),
          const SizedBox(height: AppSpacing.sm),
          Row(
            children: [
              if (path != null) Flexible(child: WorkoutPathBadge(path: path!)),
              const Spacer(),
              // A pending session is read-only until the server assigns its id.
              if (!session.isPending) ...[
                IconPill(
                  icon: AppIcons.edit,
                  tooltip: strings.editSession,
                  onPressed: busy ? null : onEdit,
                ),
                const SizedBox(width: AppSpacing.xs),
                IconPill(
                  icon: AppIcons.trash,
                  tooltip: strings.deleteSession,
                  onPressed: busy ? null : onDelete,
                ),
              ],
            ],
          ),
        ],
      ),
    );
  }
}

enum SessionLoadStatus { loading, ready, error }

class _SessionDetailSheet extends StatelessWidget {
  const _SessionDetailSheet({required this.session});

  final WorkoutSessionModel session;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final controller = AppScope.of(context);
    final locale = controller.strings.localeName;

    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          formatDateTime(session.startedAt, locale: locale),
          style: AppText.headline.copyWith(fontSize: AppFontSizes.heading),
        ),
        const SizedBox(height: AppSpacing.xs),
        Text(
          '${strings.sessionStartedAt}: ${formatDateTime(session.startedAt, locale: locale)}'
          '${session.completedAt != null ? '\n${strings.sessionCompletedAt}: ${formatDateTime(session.completedAt, locale: locale)}' : ''}',
          style: AppText.secondary,
        ),
        if (session.notes != null && session.notes!.isNotEmpty) ...[
          const SizedBox(height: AppSpacing.sm),
          Text(session.notes!, style: AppText.body),
        ],
        const SizedBox(height: AppSpacing.md),
        for (final group in _groupedByExercise(session.sets).entries)
          _ExerciseSetGroup(
            name: group.key,
            sets: group.value,
            locale: locale,
            strings: strings,
          ),
      ],
    );
  }
}

class _ExerciseSetGroup extends StatelessWidget {
  const _ExerciseSetGroup({
    required this.name,
    required this.sets,
    required this.locale,
    required this.strings,
  });

  final String name;
  final List<SessionSet> sets;
  final String locale;
  final AppStrings strings;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpacing.sm),
      child: OmrCard(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(name, style: AppText.title),
            if (sets.any((s) => s.exercise.isRetired))
              Padding(
                padding: const EdgeInsets.only(top: AppSpacing.xxs),
                child: OmrStatusChip(
                  label: strings.pbRetired,
                  color: AppColors.warning,
                ),
              ),
            const SizedBox(height: AppSpacing.xs),
            for (final set in sets)
              Padding(
                padding: const EdgeInsets.only(bottom: AppSpacing.xxs),
                child: Row(
                  children: [
                    SizedBox(
                      width: 56,
                      child: Text(
                        '#${formatInteger(set.setNumber, locale: locale)}',
                        style: AppText.secondary,
                      ),
                    ),
                    Expanded(
                      child: Text(
                        '${set.isCompleted ? '✓' : '•'} '
                        '${setSummary(strings, locale, set)}',
                        style: AppText.secondary,
                      ),
                    ),
                  ],
                ),
              ),
          ],
        ),
      ),
    );
  }
}

Map<String, List<SessionSet>> _groupedByExercise(List<SessionSet> sets) {
  final groups = <String, List<SessionSet>>{};
  for (final set in sets) {
    final key = set.exercise.name.isNotEmpty
        ? set.exercise.name
        : (set.exerciseId?.toString() ?? '—');
    groups[key] = [...groups[key] ?? const [], set];
  }
  return groups;
}
