/// Exercise library domain types (served by GET /api/v1/exercises; the local
/// [MockExerciseRepository] is used by tests only).
library;

/// Muscle group buckets used by the catalog and the filter chips.
enum ExerciseGroup { chest, back, legs, shoulders, arms, core, fullBody }

/// Difficulty ladder surfaced as a badge in the UI.
enum ExerciseDifficulty { beginner, intermediate, advanced }

class Exercise {
  const Exercise({
    required this.id,
    required this.name,
    required this.group,
    required this.equipment,
    required this.isCardio,
    required this.instructions,
    this.difficulty,
    this.metricType = 'weight_reps',
    this.categorySlugs = const [],
    this.categoryNames = const [],
    this.description = '',
    this.primaryMuscles = const [],
    this.secondaryMuscles = const [],
    this.commonMistakes = const [],
    this.safetyNotes = const [],
    this.imageUrl,
    this.imageCredit,
    this.videoUrl,
    this.contentStatus = 'draft',
    this.isCustom = false,
    this.isRetired = false,
  });

  final String id;
  final String name;
  final ExerciseGroup group;

  /// Equipment required, e.g. barbell / dumbbell / bodyweight.
  final String equipment;

  /// Type: strength (false) or cardio (true).
  final bool isCardio;
  final String instructions;

  /// Null (unknown or missing) hides the badge.
  final ExerciseDifficulty? difficulty;

  /// `weight_reps`, `bodyweight_reps`, `duration` or `distance_duration`;
  /// decides which targets/set fields apply (validated by the backend).
  final String metricType;

  /// Catalog category slugs this exercise belongs to.
  final List<String> categorySlugs;

  /// Display names matching [categorySlugs] (server-localized).
  final List<String> categoryNames;

  final String description;

  /// Backend `ExerciseMuscle` keys (e.g. `upper_back`); localized in the UI.
  final List<String> primaryMuscles;
  final List<String> secondaryMuscles;
  final List<String> commonMistakes;
  final List<String> safetyNotes;

  /// Absolute URL, or null when the exercise has no licensed image.
  final String? imageUrl;
  final String? imageCredit;

  /// https link, or null.
  final String? videoUrl;

  /// `draft` or `reviewed`; the backend owns the transition.
  final String contentStatus;

  /// Trainee-created exercise / retired from the trainee's library.
  final bool isCustom;
  final bool isRetired;

  bool get isReviewed => contentStatus == 'reviewed';

  /// True when there is no guidance content beyond the name.
  bool get hasGuidance =>
      description.isNotEmpty ||
      instructions.isNotEmpty ||
      primaryMuscles.isNotEmpty ||
      secondaryMuscles.isNotEmpty ||
      commonMistakes.isNotEmpty ||
      safetyNotes.isNotEmpty;
}

/// Catalog category served by GET /api/v1/exercise-categories.
class ExerciseCategory {
  const ExerciseCategory({
    required this.slug,
    required this.name,
    this.exercisesCount = 0,
  });

  final String slug;
  final String name;
  final int exercisesCount;
}
