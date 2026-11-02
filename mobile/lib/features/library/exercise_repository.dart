import 'exercise.dart';

/// Source of truth for the exercise library (GET /api/v1/exercises). The
/// local [MockExerciseRepository] is used by tests only.
abstract class ExerciseRepository {
  /// All exercises, optionally narrowed server-side by a category slug.
  Future<List<Exercise>> exercises({String? category});

  Future<List<ExerciseCategory>> categories();
}
