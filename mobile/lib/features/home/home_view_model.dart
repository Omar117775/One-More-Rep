import 'package:flutter/foundation.dart';

import '../../core/api_exception.dart';
import '../../core/parsing.dart';
import '../../data/models/analytics_summary.dart';
import '../../data/models/assignment.dart';
import '../../data/models/workout_session.dart';
import '../../data/repositories/analytics_repository.dart';
import '../../data/repositories/train_repository.dart';
import '../achievements/achievement.dart';
import '../achievements/achievement_seen_store.dart';
import '../achievements/achievements_repository.dart';
import '../programs/program_repository.dart';
import '../programs/workout_program.dart';
import '../records/personal_record.dart';
import '../records/personal_records_repository.dart';
import '../schedule/schedule_entry.dart';
import '../schedule/schedule_repository.dart';

enum HomeStatus { loading, ready, error }

/// Data bundle for the home dashboard.
class HomeData {
  const HomeData({
    required this.analytics,
    required this.assignments,
    required this.sessions,
    this.todayEntries,
    this.catalog = const ProgramCatalog(),
    this.latestRecord,
  });

  final AnalyticsSummary analytics;
  final List<Assignment> assignments;
  final List<WorkoutSessionModel> sessions;

  /// Today's schedule entries; null when the schedule could not be loaded
  /// (the dashboard then hides that section instead of guessing).
  final List<ScheduleEntry>? todayEntries;

  /// Programs used to resolve the Start action of today's entries.
  final ProgramCatalog catalog;

  /// Most recently achieved personal record, if any.
  final PersonalRecord? latestRecord;

  /// The program the dashboard features. Coach-managed programs always take
  /// priority over the trainee's own and Spartan AI programs (business rule):
  /// an own/AI program is featured only when no coach program is active or
  /// upcoming.
  Assignment? get activeAssignment {
    final active = assignments.where((a) => a.isActive).toList()
      ..sort(_byPriority);
    if (active.isNotEmpty) return active.first;
    final upcoming = assignments.where((a) => a.isUpcoming).toList()
      ..sort(_byPriority);
    return upcoming.isEmpty ? null : upcoming.first;
  }

  int _byPriority(Assignment a, Assignment b) {
    final aOwn = a.program.isOwn ? 1 : 0;
    final bOwn = b.program.isOwn ? 1 : 0;
    if (aOwn != bOwn) return aOwn - bOwn;
    return _byEndsOn(a, b);
  }

  int _byEndsOn(Assignment a, Assignment b) {
    final aEnds = a.endsOn;
    final bEnds = b.endsOn;
    if (aEnds != null && bEnds != null) return aEnds.compareTo(bEnds);
    if (aEnds != null) return -1;
    if (bEnds != null) return 1;
    return 0;
  }
}

/// View model for the home dashboard with explicit load/error states.
class HomeViewModel extends ChangeNotifier {
  HomeViewModel({
    required this.train,
    required this.analytics,
    required this.nowProvider,
    this.schedule,
    this.programs,
    this.records,
    this.achievements,
    this.seenStore,
  });

  final TrainRepository train;
  final AnalyticsRepository analytics;
  final ScheduleRepository? schedule;
  final ProgramRepository? programs;
  final PersonalRecordsRepository? records;
  final AchievementsRepository? achievements;
  final AchievementSeenStore? seenStore;
  final DateTime Function() nowProvider;

  HomeStatus status = HomeStatus.loading;
  String? errorMessage;
  HomeData? data;

  /// Companion hint from the API; null when achievements could not be loaded
  /// (the companion then stays neutral).
  WarriorState? warrior;

  /// Badge keys earned since the last view, awaiting a single celebration.
  /// Cleared by [dismissCelebration]; a refresh never stacks a second one.
  List<String> celebration = const [];

  void dismissCelebration() {
    if (celebration.isEmpty) return;
    celebration = const [];
    notifyListeners();
  }

  Future<void> load() async {
    status = status == HomeStatus.ready ? HomeStatus.ready : HomeStatus.loading;
    if (status != HomeStatus.ready) errorMessage = null;
    notifyListeners();
    try {
      final local = nowProvider();
      final today = DateTime(local.year, local.month, local.day);
      final results = await Future.wait([
        train.assignments(),
        train.sessions(),
        // No dates: the server returns the last 30 days ending on the
        // trainee's local "today" in their profile timezone. Sending the UTC
        // date (device QA 2026-11-22) was rejected every evening west of UTC
        // ("to must be before or equal to <local today>").
        analytics.fetch(),
        // Optional sections: a failure only hides that section.
        _optional(
          schedule
              ?.range(from: today, to: today)
              .then(
                (entries) => [
                  for (final e in entries)
                    if (e.dateKey == formatDateYdm(today)) e,
                ],
              ),
        ),
        _optional(programs?.programs()),
        _optional(records?.records()),
        _optional(achievements?.overview()),
      ]);
      final fetchedRecords = results[5] as List<PersonalRecord>?;
      data = HomeData(
        assignments: results[0] as List<Assignment>,
        sessions: results[1] as List<WorkoutSessionModel>,
        analytics: results[2] as AnalyticsSummary,
        todayEntries: results[3] as List<ScheduleEntry>?,
        catalog: results[4] as ProgramCatalog? ?? const ProgramCatalog(),
        latestRecord: fetchedRecords == null ? null : _latest(fetchedRecords),
      );
      final overview = results[6] as AchievementOverview?;
      warrior = overview?.warrior;
      if (overview != null && seenStore != null && celebration.isEmpty) {
        celebration = await consumeNewMilestones(overview, seenStore!);
      }
      status = HomeStatus.ready;
      errorMessage = null;
    } on ApiException catch (error) {
      if (data == null) {
        // Full-screen error only on first load; refresh failures keep stale UI.
        errorMessage = error.message;
        status = HomeStatus.error;
      } else {
        errorMessage = error.message;
      }
    } catch (e) {
      if (kDebugMode) debugPrint('unexpected error: ${e.runtimeType}');
      if (data == null) {
        errorMessage = null; // screen shows the localized generic error
        status = HomeStatus.error;
      } else {
        errorMessage = null; // screen shows the localized generic error
      }
    }
    notifyListeners();
  }

  static Future<T?> _optional<T>(Future<T>? future) async {
    if (future == null) return null;
    try {
      return await future;
    } catch (_) {
      return null;
    }
  }

  static PersonalRecord? _latest(List<PersonalRecord> records) {
    PersonalRecord? best;
    for (final record in records) {
      final at = record.achievedAt;
      if (at == null) continue;
      final bestAt = best?.achievedAt;
      if (bestAt == null || at.isAfter(bestAt)) best = record;
    }
    return best;
  }
}
