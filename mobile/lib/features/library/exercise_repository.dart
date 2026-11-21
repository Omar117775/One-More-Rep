import 'exercise.dart';

/// Source of truth for the exercise library (GET /api/v1/exercises). The
/// local [MockExerciseRepository] is used by tests only.
abstract class ExerciseRepository {
  /// All exercises, optionally narrowed server-side by a category slug,
  /// a difficulty (`beginner|intermediate|advanced`) and a name search [query]
  /// (sent as `q`).
  Future<List<Exercise>> exercises({
    String? category,
    ExerciseDifficulty? difficulty,
    String? query,
  });

  /// One exercise (GET /api/v1/exercises/{id}).
  Future<Exercise> exercise(String id);

  Future<List<ExerciseCategory>> categories();
}

/// Implemented by repositories that can also list the trainee's own custom
/// exercises (`include_custom=1`); others fall back to the plain catalog.
abstract interface class CustomExerciseListing {
  Future<List<Exercise>> exercisesWithCustom({
    String? category,
    ExerciseDifficulty? difficulty,
    String? query,
  });
}
