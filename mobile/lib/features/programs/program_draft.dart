/// Editable program model used by the builder. Numeric fields are kept as the
/// raw strings typed by the user; [ProgramDraft.toJson] converts them and
/// [ProgramDraft.validate] performs fast, UX-only checks that mirror the
/// backend request rules. The backend remains the authority and its 422
/// field errors are surfaced through the same path keys.
library;

import '../../core/parsing.dart';
import '../../data/models/assignment.dart';

/// Backend limits mirrored for form UX only (never trusted for security).
abstract final class ProgramLimits {
  static const int maxDays = 7;
  static const int maxExercisesPerDay = 30;
  static const int maxCardioItemsPerDay = 5;
  static const int nameMin = 2;
  static const int nameMax = 120;
  static const int exerciseNameMin = 2;
  static const int exerciseNameMax = 80;
  static const int notesMax = 500;
  static const int restStep = 15;
  static const int dayNameMin = 2;
  static const int dayNameMax = 100;
  static const int maxSets = 20;
  static const int maxReps = 100;
  static const int maxRestSeconds = 3600;
  static const int maxDurationSeconds = 86400;
  static const double maxKg = 1000;
  static const double maxKm = 1000;
}

/// Cardio activity types accepted by program cardio items (backend enum).
const List<String> programCardioActivities = [
  'running',
  'walking',
  'cycling',
  'swimming',
  'rowing',
  'jump_rope',
  'elliptical',
  'hiit',
  'other',
];

bool metricUsesReps(String metricType) =>
    metricType == 'weight_reps' || metricType == 'bodyweight_reps';

bool metricUsesWeight(String metricType) => metricType == 'weight_reps';

bool metricUsesDuration(String metricType) =>
    metricType == 'duration' || metricType == 'distance_duration';

bool metricUsesDistance(String metricType) => metricType == 'distance_duration';

/// Machine-readable validation problem; the UI maps it to localized copy.
enum DraftIssue {
  required,
  nameLength,
  dayNameLength,
  tooManyDays,
  noExercises,
  tooManyExercises,
  tooManyCardio,
  setsRange,
  repsRange,
  repsOrder,
  weightRange,
  durationRange,
  distanceRange,
  restRange,
  needsTarget,
  dayNumberTaken,
  exerciseNameLength,
  notesLength,
}

class DraftExercise {
  DraftExercise({
    required this.exerciseId,
    required this.name,
    this.metricType = 'weight_reps',
    this.sets = '3',
    this.repsMin = '',
    this.repsMax = '',
    this.weightKg = '',
    this.durationSeconds = '',
    this.distanceKm = '',
    this.restSeconds = '',
    this.notes = '',
    this.singleReps = false,
    this.reps = '',
    this.isRetired = false,
    this.isCustom = false,
    this.expanded = false,
  });

  /// A manual exercise with no catalog id: sent as `custom_exercise`, so the
  /// backend creates it in the trainee's own library.
  factory DraftExercise.manual({
    required String name,
    String metricType = 'weight_reps',
    String sets = '3',
    String reps = '10',
    String restSeconds = '90',
    String notes = '',
    String durationSeconds = '',
    String distanceKm = '',
  }) => DraftExercise(
    exerciseId: null,
    name: name,
    metricType: metricType,
    sets: sets,
    singleReps: true,
    reps: reps,
    restSeconds: restSeconds,
    notes: notes,
    durationSeconds: durationSeconds,
    distanceKm: distanceKm,
    isCustom: true,
  );

  /// Null for a manual exercise that is not yet in the library.
  Object? exerciseId;
  String name;
  String metricType;
  String sets;
  String repsMin;
  String repsMax;
  String weightKg;
  String durationSeconds;
  String distanceKm;
  String restSeconds;
  String notes;

  /// One "reps per set" value ([reps], sent as `target_reps`) instead of the
  /// [repsMin]/[repsMax] range.
  bool singleReps;
  String reps;
  bool isRetired;
  bool isCustom;

  /// UI state only: the inline editor is open.
  bool expanded;

  factory DraftExercise.fromProgram(ProgramExercise source) {
    String text(num? v) => v == null
        ? ''
        : v is double && v == v.roundToDouble()
        ? v.toStringAsFixed(0)
        : '$v';
    return DraftExercise(
      exerciseId: source.exerciseId ?? source.exercise.id,
      name: source.exercise.name,
      metricType: source.exercise.metricType ?? 'weight_reps',
      sets: text(source.targetSets),
      repsMin: text(source.targetRepsMin),
      repsMax: text(source.targetRepsMax),
      weightKg: text(source.targetWeightKg),
      durationSeconds: text(source.targetDurationSeconds),
      distanceKm: text(source.targetDistanceKm),
      restSeconds: text(source.restSeconds),
      notes: source.notes,
      singleReps:
          source.targetRepsMin != null &&
          source.targetRepsMin == source.targetRepsMax,
      reps: text(source.targetRepsMax),
      isRetired: source.exercise.isRetired,
      isCustom: source.exercise.isCustom,
    );
  }
}

class DraftCardio {
  DraftCardio({
    this.activityType = 'running',
    this.durationMinutes = '',
    this.distanceKm = '',
    this.notes = '',
  });

  String activityType;
  String durationMinutes;
  String distanceKm;
  String notes;

  factory DraftCardio.fromProgram(ProgramCardioItem source) {
    final minutes = source.targetDurationSeconds == null
        ? ''
        : '${(source.targetDurationSeconds! / 60).round()}';
    final km = source.targetDistanceKm;
    return DraftCardio(
      activityType: programCardioActivities.contains(source.activityType)
          ? source.activityType
          : 'other',
      durationMinutes: minutes,
      distanceKm: km == null
          ? ''
          : km == km.roundToDouble()
          ? km.toStringAsFixed(0)
          : '$km',
      notes: source.notes,
    );
  }
}

class DraftDay {
  DraftDay({
    required this.dayNumber,
    this.name = '',
    List<DraftExercise>? exercises,
    List<DraftCardio>? cardio,
  }) : exercises = exercises ?? [],
       cardio = cardio ?? [];

  /// Weekday this day is scheduled on: 1 = Monday .. 7 = Sunday (the backend
  /// maps `day_number` to the ISO weekday when generating a schedule).
  int dayNumber;
  String name;
  final List<DraftExercise> exercises;
  final List<DraftCardio> cardio;

  factory DraftDay.fromProgram(ProgramDay source) => DraftDay(
    dayNumber: source.dayNumber.clamp(1, 7),
    name: source.name,
    exercises: [
      for (final e in [
        ...source.exercises,
      ]..sort((a, b) => a.sortOrder.compareTo(b.sortOrder)))
        DraftExercise.fromProgram(e),
    ],
    cardio: [
      for (final c in [
        ...source.cardioItems,
      ]..sort((a, b) => a.sortOrder.compareTo(b.sortOrder)))
        DraftCardio.fromProgram(c),
    ],
  );
}

class ProgramDraft {
  ProgramDraft({this.name = '', this.description = '', List<DraftDay>? days})
    : days = days ?? [DraftDay(dayNumber: 1)];

  String name;
  String description;
  final List<DraftDay> days;

  factory ProgramDraft.fromProgram(ProgramSummary source) => ProgramDraft(
    name: source.name,
    description: source.description,
    days: [
      for (final d in [
        ...source.days,
      ]..sort((a, b) => a.dayNumber.compareTo(b.dayNumber)))
        DraftDay.fromProgram(d),
    ],
  );

  /// First free weekday (1..7), or null when all seven are used.
  int? get nextFreeDayNumber {
    for (var n = 1; n <= ProgramLimits.maxDays; n++) {
      if (!days.any((d) => d.dayNumber == n)) return n;
    }
    return null;
  }

  /// Keeps days ordered by weekday.
  void sortDays() => days.sort((a, b) => a.dayNumber.compareTo(b.dayNumber));

  /// Request body for POST/PATCH `/trainee/programs`. Only fields that apply
  /// to each exercise's metric type are sent (the backend rejects others).
  Map<String, dynamic> toJson() {
    return {
      'name': name.trim(),
      'description': description.trim().isEmpty ? null : description.trim(),
      'days': [
        for (var d = 0; d < days.length; d++)
          {
            'day_number': days[d].dayNumber,
            'name': days[d].name.trim(),
            'exercises': [
              for (var e = 0; e < days[d].exercises.length; e++)
                _exerciseJson(days[d].exercises[e], e),
            ],
            'cardio_items': [
              for (var c = 0; c < days[d].cardio.length; c++)
                _cardioJson(days[d].cardio[c], c),
            ],
          },
      ],
    };
  }

  Map<String, dynamic> _exerciseJson(DraftExercise e, int order) {
    final json = <String, dynamic>{
      if (e.exerciseId != null)
        'exercise_id': e.exerciseId
      else
        'custom_exercise': {'name': e.name.trim(), 'metric_type': e.metricType},
      'sort_order': order,
      'target_sets': parseInt(e.sets),
    };
    if (metricUsesReps(e.metricType)) {
      if (e.singleReps) {
        json['target_reps'] = parseInt(e.reps);
      } else {
        json['target_reps_min'] = parseInt(e.repsMin);
        json['target_reps_max'] = parseInt(e.repsMax);
      }
    }
    if (e.notes.trim().isNotEmpty) json['notes'] = e.notes.trim();
    if (metricUsesWeight(e.metricType) && _filled(e.weightKg)) {
      json['target_weight_kg'] = parseDecimal(e.weightKg);
    }
    if (metricUsesDuration(e.metricType) && _filled(e.durationSeconds)) {
      json['target_duration_seconds'] = parseInt(e.durationSeconds);
    }
    if (metricUsesDistance(e.metricType) && _filled(e.distanceKm)) {
      json['target_distance_km'] = parseDecimal(e.distanceKm);
    }
    if (_filled(e.restSeconds)) json['rest_seconds'] = parseInt(e.restSeconds);
    return json;
  }

  Map<String, dynamic> _cardioJson(DraftCardio c, int order) {
    final minutes = parseDecimal(c.durationMinutes);
    return {
      'sort_order': order,
      'activity_type': c.activityType,
      if (_filled(c.durationMinutes) && minutes != null)
        'target_duration_seconds': (minutes * 60).round(),
      if (_filled(c.distanceKm))
        'target_distance_km': parseDecimal(c.distanceKm),
      if (c.notes.trim().isNotEmpty) 'notes': c.notes.trim(),
    };
  }

  /// UX-only validation. Keys use the backend's dotted path format
  /// (`name`, `days.0.name`, `days.0.exercises.1.target_sets`, ...), so
  /// local and server errors render in the same place.
  Map<String, DraftIssue> validate() {
    final issues = <String, DraftIssue>{};
    final trimmed = name.trim();
    if (trimmed.isEmpty) {
      issues['name'] = DraftIssue.required;
    } else if (trimmed.length < ProgramLimits.nameMin ||
        trimmed.length > ProgramLimits.nameMax) {
      issues['name'] = DraftIssue.nameLength;
    }
    if (days.isEmpty) {
      issues['days'] = DraftIssue.required;
    } else if (days.length > ProgramLimits.maxDays) {
      issues['days'] = DraftIssue.tooManyDays;
    }

    final seenDayNumbers = <int>{};
    for (var d = 0; d < days.length; d++) {
      final day = days[d];
      if (!seenDayNumbers.add(day.dayNumber)) {
        issues['days.$d.day_number'] = DraftIssue.dayNumberTaken;
      }
      final dayName = day.name.trim();
      if (dayName.isEmpty) {
        issues['days.$d.name'] = DraftIssue.required;
      } else if (dayName.length < ProgramLimits.dayNameMin ||
          dayName.length > ProgramLimits.dayNameMax) {
        issues['days.$d.name'] = DraftIssue.dayNameLength;
      }
      if (day.exercises.isEmpty) {
        issues['days.$d.exercises'] = DraftIssue.noExercises;
      } else if (day.exercises.length > ProgramLimits.maxExercisesPerDay) {
        issues['days.$d.exercises'] = DraftIssue.tooManyExercises;
      }
      if (day.cardio.length > ProgramLimits.maxCardioItemsPerDay) {
        issues['days.$d.cardio_items'] = DraftIssue.tooManyCardio;
      }
      for (var e = 0; e < day.exercises.length; e++) {
        validateExercise(day.exercises[e]).forEach((key, issue) {
          issues['days.$d.exercises.$e.$key'] = issue;
        });
      }
      for (var c = 0; c < day.cardio.length; c++) {
        final item = day.cardio[c];
        final path = 'days.$d.cardio_items.$c';
        final hasDuration = _filled(item.durationMinutes);
        final hasDistance = _filled(item.distanceKm);
        if (!hasDuration && !hasDistance) {
          issues['$path.target_duration_seconds'] = DraftIssue.needsTarget;
        }
        if (hasDuration) {
          final v = parseDecimal(item.durationMinutes);
          if (v == null ||
              v <= 0 ||
              v * 60 > ProgramLimits.maxDurationSeconds) {
            issues['$path.target_duration_seconds'] = DraftIssue.durationRange;
          }
        }
        if (hasDistance) {
          final v = parseDecimal(item.distanceKm);
          if (v == null || v <= 0 || v > ProgramLimits.maxKm) {
            issues['$path.target_distance_km'] = DraftIssue.distanceRange;
          }
        }
      }
    }
    return issues;
  }

  /// Validates one exercise row; keys are relative to the row
  /// (`target_sets`, `custom_exercise.name`, ...). Also used by the manual
  /// exercise form.
  static Map<String, DraftIssue> validateExercise(DraftExercise e) {
    final issues = <String, DraftIssue>{};
    final sets = parseInt(e.sets);
    if (sets == null || sets < 1 || sets > ProgramLimits.maxSets) {
      issues['target_sets'] = DraftIssue.setsRange;
    }
    if (e.exerciseId == null) {
      final n = e.name.trim();
      if (n.isEmpty) {
        issues['custom_exercise.name'] = DraftIssue.required;
      } else if (n.length < ProgramLimits.exerciseNameMin ||
          n.length > ProgramLimits.exerciseNameMax) {
        issues['custom_exercise.name'] = DraftIssue.exerciseNameLength;
      }
    }
    if (e.notes.trim().length > ProgramLimits.notesMax) {
      issues['notes'] = DraftIssue.notesLength;
    }
    if (metricUsesReps(e.metricType) && e.singleReps) {
      final v = parseInt(e.reps);
      if (v == null || v < 1 || v > ProgramLimits.maxReps) {
        issues['target_reps'] = DraftIssue.repsRange;
      }
    } else if (metricUsesReps(e.metricType)) {
      final min = parseInt(e.repsMin);
      final max = parseInt(e.repsMax);
      if (min == null || min < 1 || min > ProgramLimits.maxReps) {
        issues['target_reps_min'] = DraftIssue.repsRange;
      }
      if (max == null || max < 1 || max > ProgramLimits.maxReps) {
        issues['target_reps_max'] = DraftIssue.repsRange;
      } else if (min != null && min > max) {
        issues['target_reps_max'] = DraftIssue.repsOrder;
      }
    }
    if (metricUsesWeight(e.metricType) && _filled(e.weightKg)) {
      final v = parseDecimal(e.weightKg);
      if (v == null || v < 0 || v > ProgramLimits.maxKg) {
        issues['target_weight_kg'] = DraftIssue.weightRange;
      }
    }
    if (e.metricType == 'duration') {
      final v = parseInt(e.durationSeconds);
      if (v == null || v < 1 || v > ProgramLimits.maxDurationSeconds) {
        issues['target_duration_seconds'] = DraftIssue.durationRange;
      }
    } else if (e.metricType == 'distance_duration') {
      final hasDuration = _filled(e.durationSeconds);
      final hasDistance = _filled(e.distanceKm);
      if (!hasDuration && !hasDistance) {
        issues['target_duration_seconds'] = DraftIssue.needsTarget;
      }
      if (hasDuration) {
        final v = parseInt(e.durationSeconds);
        if (v == null || v < 1 || v > ProgramLimits.maxDurationSeconds) {
          issues['target_duration_seconds'] = DraftIssue.durationRange;
        }
      }
      if (hasDistance) {
        final v = parseDecimal(e.distanceKm);
        if (v == null || v < 0 || v > ProgramLimits.maxKm) {
          issues['target_distance_km'] = DraftIssue.distanceRange;
        }
      }
    }
    if (_filled(e.restSeconds)) {
      final v = parseInt(e.restSeconds);
      if (v == null || v < 0 || v > ProgramLimits.maxRestSeconds) {
        issues['rest_seconds'] = DraftIssue.restRange;
      }
    }
    return issues;
  }
}

bool _filled(String value) => value.trim().isNotEmpty;
