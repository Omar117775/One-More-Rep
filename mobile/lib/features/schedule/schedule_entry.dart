import '../../core/parsing.dart';
import '../../data/models/assignment.dart';

/// Backend schedule statuses (`scheduled`, `completed`, `rest_day`, `missed`,
/// `canceled`). [unknown] guards against future values.
enum ScheduleStatus {
  scheduled,
  completed,
  restDay,
  missed,
  canceled,
  unknown;

  static ScheduleStatus parse(String? raw) => switch (raw) {
    'scheduled' => scheduled,
    'completed' => completed,
    'rest_day' => restDay,
    'missed' => missed,
    'canceled' => canceled,
    _ => unknown,
  };

  /// Entries the trainee can still cancel (the backend enforces this too).
  bool get cancelable => this == scheduled || this == restDay;
}

/// One calendar entry from `GET /trainee/schedule`. [date] is a calendar
/// date (UTC midnight of the `Y-m-d` value) in the trainee's timezone.
class ScheduleEntry {
  const ScheduleEntry({
    required this.id,
    required this.date,
    required this.status,
    this.assignmentId,
    this.dayId,
    this.dayNumber,
    this.dayName = '',
    this.sessionId,
    this.cardioItems = const [],
  });

  final Object? id;
  final DateTime date;
  final ScheduleStatus status;
  final Object? assignmentId;
  final Object? dayId;
  final int? dayNumber;
  final String dayName;
  final Object? sessionId;
  final List<ProgramCardioItem> cardioItems;

  /// `Y-m-d` key of [date].
  String get dateKey => formatDateYdm(date)!;

  factory ScheduleEntry.fromJson(dynamic raw) {
    if (raw is! Map) throw const FormatException('schedule entry');
    final date = parseDate(raw['scheduled_date']);
    if (date == null) throw const FormatException('schedule date');
    final day = raw['day'] is Map ? raw['day'] as Map : null;
    return ScheduleEntry(
      id: raw['id'],
      date: date,
      status: ScheduleStatus.parse(raw['status']?.toString()),
      assignmentId: raw['workout_assignment_id'],
      dayId: raw['workout_program_day_id'],
      dayNumber: parseInt(day?['day_number']),
      dayName: day?['name']?.toString() ?? '',
      sessionId: raw['workout_session_id'],
      cardioItems: mapList(day?['cardio_items'], ProgramCardioItem.fromJson),
    );
  }
}

/// Counts returned by `POST /trainee/schedule/generate`.
class ScheduleGenerateResult {
  const ScheduleGenerateResult({
    this.created = 0,
    this.restDays = 0,
    this.skipped = 0,
  });

  final int created;
  final int restDays;
  final int skipped;

  factory ScheduleGenerateResult.fromJson(dynamic raw) {
    final data = raw is Map && raw['data'] is Map ? raw['data'] as Map : raw;
    if (data is! Map) return const ScheduleGenerateResult();
    return ScheduleGenerateResult(
      created: parseInt(data['created']) ?? 0,
      restDays: parseInt(data['rest_days']) ?? 0,
      skipped: parseInt(data['skipped']) ?? 0,
    );
  }
}

/// Backend window limit for schedule ranges and generation (days). Used only
/// as a hint and to cap the date pickers; the backend validates.
const int scheduleMaxRangeDays = 92;
