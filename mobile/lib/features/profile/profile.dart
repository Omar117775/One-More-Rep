/// Trainee profile domain. Served by GET /api/v1/profile; fields the backend
/// does not provide are null and their UI sections are hidden (never faked).
library;

class TraineeProfile {
  const TraineeProfile({
    required this.displayName,
    required this.handle,
    this.joinedOn,
    this.ageYears,
    this.heightCm,
    this.weightKg,
    this.isMale,
    this.sessionsCompleted,
    this.currentStreakDays,
    this.volume30dKg,
    this.weeklyGoalSessions,
    this.weeklyDoneSessions,
    this.goals = const [],
    this.locale,
    this.timezone,
    this.dateOfBirth,
    this.sex,
    this.heightCmExact,
  });

  final String displayName;
  final String handle;
  final DateTime? joinedOn;

  // Body stats — feed the Mifflin-St Jeor estimate on the Nutrition screen.
  final int? ageYears;
  final int? heightCm;
  final double? weightKg;
  final bool? isMale;

  // Headline training stats.
  final int? sessionsCompleted;
  final int? currentStreakDays;
  final double? volume30dKg;

  // Weekly goal ring.
  final int? weeklyGoalSessions;
  final int? weeklyDoneSessions;

  /// Mock goals summary copy (English-only catalog content, like the other
  /// mock data); the section header is localized via AppStrings.
  final List<String> goals;

  // Editable account/profile values (PATCH /profile). Raw backend values.
  final String? locale;
  final String? timezone;
  final DateTime? dateOfBirth;

  /// `male`, `female`, `other` or `prefer_not_to_say`.
  final String? sex;
  final double? heightCmExact;

  bool get hasStats =>
      sessionsCompleted != null &&
      currentStreakDays != null &&
      volume30dKg != null;
  bool get hasWeeklyGoal =>
      weeklyGoalSessions != null && weeklyDoneSessions != null;
  bool get hasBody => weightKg != null || heightCm != null || ageYears != null;
}
