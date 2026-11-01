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
}
