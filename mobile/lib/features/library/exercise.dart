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
  });

  final String id;
  final String name;
  final ExerciseGroup group;

  /// Equipment required, e.g. barbell / dumbbell / bodyweight.
  final String equipment;

  /// Type: strength (false) or cardio (true).
  final bool isCardio;
  final String instructions;

  /// Not provided by the backend catalog; null hides the badge.
  final ExerciseDifficulty? difficulty;

  /// `weight_reps`, `bodyweight_reps`, `duration` or `distance_duration`;
  /// decides which targets/set fields apply (validated by the backend).
  final String metricType;

  /// Catalog category slugs this exercise belongs to.
  final List<String> categorySlugs;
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
