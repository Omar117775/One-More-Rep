import '../../core/api_client.dart';
import '../../data/repositories/pagination_helper.dart';
import 'exercise.dart';
import 'exercise_repository.dart';

/// Backend-backed exercise catalog (GET /api/v1/exercises, paginated).
class ApiExerciseRepository implements ExerciseRepository {
  ApiExerciseRepository(this._client);

  final ApiClient _client;

  @override
  Future<List<Exercise>> exercises() async {
    final entries = await fetchAllPageEntries(_client, '/exercises');
    return entries.whereType<Map>().map(parseExercise).toList(growable: false);
  }
}

/// Maps an `ExerciseResource` payload. Backend muscle groups without a
/// dedicated UI bucket fold into the nearest one (biceps/triceps -> arms,
/// glutes -> legs); `cardio` maps to a cardio-typed full-body entry.
Exercise parseExercise(Map raw) {
  final muscle = raw['muscle_group']?.toString() ?? '';
  final group = switch (muscle) {
    'chest' => ExerciseGroup.chest,
    'back' => ExerciseGroup.back,
    'shoulders' => ExerciseGroup.shoulders,
    'biceps' || 'triceps' => ExerciseGroup.arms,
    'legs' || 'glutes' => ExerciseGroup.legs,
    'core' => ExerciseGroup.core,
    _ => ExerciseGroup.fullBody,
  };
  return Exercise(
    id: raw['id']?.toString() ?? '',
    name: raw['name']?.toString() ?? '',
    group: group,
    equipment: _humanize(raw['equipment']?.toString()),
    isCardio: muscle == 'cardio',
    instructions: raw['instructions']?.toString() ?? '',
  );
}

String _humanize(String? value) {
  if (value == null || value.isEmpty) return '';
  final spaced = value.replaceAll('_', ' ');
  return spaced[0].toUpperCase() + spaced.substring(1);
}
