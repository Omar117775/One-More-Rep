import '../../core/parsing.dart';

/// Companion hint computed by the backend (`warrior_state.state`). The client
/// only maps it to a visual; it never derives it.
enum WarriorStateKind {
  milestoneEarned,
  personalRecord,
  trainedToday,
  restDay,
  inactive,
  ready,
  unknown;

  static WarriorStateKind parse(Object? raw) => switch (raw) {
    'milestone_earned' => milestoneEarned,
    'personal_record' => personalRecord,
    'trained_today' => trainedToday,
    'rest_day' => restDay,
    'inactive' => inactive,
    'ready' => ready,
    _ => unknown,
  };
}

class WarriorState {
  const WarriorState({
    this.kind = WarriorStateKind.unknown,
    this.milestonesLast24h = const [],
    this.daysSinceLastWorkout,
  });

  factory WarriorState.fromJson(Object? json) {
    if (json is! Map) return const WarriorState();
    final signals = json['signals'];
    final milestones = signals is Map ? signals['milestones_last_24h'] : null;
    return WarriorState(
      kind: WarriorStateKind.parse(json['state']),
      milestonesLast24h: milestones is List
          ? [for (final m in milestones) m.toString()]
          : const [],
      daysSinceLastWorkout: signals is Map
          ? parseInt(signals['days_since_last_workout'])
          : null,
    );
  }

  final WarriorStateKind kind;
  final List<String> milestonesLast24h;
  final int? daysSinceLastWorkout;
}

/// One badge: [earnedAt] is set for earned badges, [current] for locked ones.
class Achievement {
  const Achievement({
    required this.key,
    required this.type,
    required this.target,
    this.earnedAt,
    this.current = 0,
  });

  factory Achievement.fromJson(Map<String, dynamic> json) {
    final progress = json['progress'];
    final target = parseInt(json['target']) ?? 0;
    return Achievement(
      key: '${json['key']}',
      type: '${json['type'] ?? ''}',
      target: target,
      earnedAt: parseDate(json['earned_at']),
      current: progress is Map ? parseInt(progress['current']) ?? 0 : 0,
    );
  }

  final String key;
  final String type;
  final int target;
  final DateTime? earnedAt;
  final int current;

  bool get isEarned => earnedAt != null;

  /// 0..1 for progress bars.
  double get fraction =>
      target <= 0 ? 0 : (current / target).clamp(0, 1).toDouble();
}

class AchievementStreak {
  const AchievementStreak({
    this.currentWeeks = 0,
    this.bestWeeks = 0,
    this.targetWeeks = 4,
  });

  factory AchievementStreak.fromJson(Object? json) {
    if (json is! Map) return const AchievementStreak();
    return AchievementStreak(
      currentWeeks: parseInt(json['current_weeks']) ?? 0,
      bestWeeks: parseInt(json['best_weeks']) ?? 0,
      targetWeeks: parseInt(json['target_weeks']) ?? 4,
    );
  }

  final int currentWeeks;
  final int bestWeeks;
  final int targetWeeks;
}

/// `GET /trainee/achievements` payload.
class AchievementOverview {
  const AchievementOverview({
    this.earned = const [],
    this.locked = const [],
    this.streak = const AchievementStreak(),
    this.warrior = const WarriorState(),
  });

  factory AchievementOverview.fromJson(Map<String, dynamic> json) {
    List<Achievement> list(Object? raw) => raw is List
        ? [
            for (final item in raw)
              if (item is Map<String, dynamic>) Achievement.fromJson(item),
          ]
        : const [];
    return AchievementOverview(
      earned: list(json['earned']),
      locked: list(json['locked']),
      streak: AchievementStreak.fromJson(json['streak']),
      warrior: WarriorState.fromJson(json['warrior_state']),
    );
  }

  final List<Achievement> earned;
  final List<Achievement> locked;
  final AchievementStreak streak;
  final WarriorState warrior;

  bool get isEmpty => earned.isEmpty && locked.isEmpty;
  int get total => earned.length + locked.length;
  List<String> get earnedKeys => [for (final a in earned) a.key];
}
