import '../../core/api_client.dart';
import '../../core/parsing.dart';
import '../../data/repositories/pagination_helper.dart';
import 'exercise.dart';
import 'exercise_repository.dart';

/// Backend-backed exercise catalog (GET /api/v1/exercises, paginated).
class ApiExerciseRepository
    implements ExerciseRepository, CustomExerciseListing {
  ApiExerciseRepository(this._client);

  final ApiClient _client;

  @override
  Future<List<Exercise>> exercises({
    String? category,
    ExerciseDifficulty? difficulty,
    String? query,
  }) async {
    final entries = await fetchAllPageEntries(
      _client,
      '/exercises',
      query: exerciseQuery(
        category: category,
        difficulty: difficulty,
        query: query,
      ),
    );
    return entries.whereType<Map>().map(parseExercise).toList(growable: false);
  }

  @override
  Future<List<Exercise>> exercisesWithCustom({
    String? category,
    ExerciseDifficulty? difficulty,
    String? query,
  }) async {
    final entries = await fetchAllPageEntries(
      _client,
      '/exercises',
      query: {
        ...exerciseQuery(
          category: category,
          difficulty: difficulty,
          query: query,
        ),
        'include_custom': '1',
      },
    );
    return entries.whereType<Map>().map(parseExercise).toList(growable: false);
  }

  @override
  Future<Exercise> exercise(String id) async {
    final body = await _client.get('/exercises/$id');
    final data = body is Map && body['data'] is Map ? body['data'] : body;
    return parseExercise(data is Map ? data : const {});
  }

  @override
  Future<List<ExerciseCategory>> categories() async {
    final body = await _client.get('/exercise-categories');
    final entries = body is Map && body['data'] is List
        ? body['data'] as List
        : body is List
        ? body
        : const [];
    return entries
        .whereType<Map>()
        .map(parseExerciseCategory)
        .where((c) => c.slug.isNotEmpty)
        .toList(growable: false);
  }
}

ExerciseCategory parseExerciseCategory(Map raw) => ExerciseCategory(
  slug: raw['slug']?.toString() ?? '',
  name: raw['name']?.toString() ?? '',
  exercisesCount: parseInt(raw['exercises_count']) ?? 0,
);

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
    metricType: raw['metric_type']?.toString() ?? 'weight_reps',
    categorySlugs: raw['categories'] is List
        ? [
            for (final c in raw['categories'] as List)
              if (c is Map && c['slug'] != null) c['slug'].toString(),
          ]
        : const [],
    categoryNames: raw['categories'] is List
        ? [
            for (final c in raw['categories'] as List)
              if (c is Map && c['slug'] != null)
                (c['name']?.toString().isNotEmpty ?? false)
                    ? c['name'].toString()
                    : c['slug'].toString(),
          ]
        : const [],
    difficulty: switch (raw['difficulty']?.toString()) {
      'beginner' => ExerciseDifficulty.beginner,
      'intermediate' => ExerciseDifficulty.intermediate,
      'advanced' => ExerciseDifficulty.advanced,
      _ => null,
    },
    description: raw['description']?.toString().trim() ?? '',
    primaryMuscles: _stringList(raw['primary_muscles']),
    secondaryMuscles: _stringList(raw['secondary_muscles']),
    commonMistakes: _stringList(raw['common_mistakes']),
    safetyNotes: _stringList(raw['safety_notes']),
    imageUrl: _nonEmpty(raw['image_url']),
    imageCredit: _nonEmpty(raw['image_credit']),
    videoUrl: _httpsUrl(raw['video_url']),
    isCustom: raw['is_custom'] == true,
    isRetired: raw['is_retired'] == true,
    contentStatus: raw['content_status']?.toString() == 'reviewed'
        ? 'reviewed'
        : 'draft',
  );
}

/// Query parameters for GET /exercises: `q`, `category`, `difficulty`.
Map<String, String> exerciseQuery({
  String? category,
  ExerciseDifficulty? difficulty,
  String? query,
}) {
  final term = query?.trim() ?? '';
  return {
    if (term.isNotEmpty) 'q': term,
    if (category != null && category.isNotEmpty) 'category': category,
    if (difficulty != null) 'difficulty': difficulty.name,
  };
}

List<String> _stringList(Object? value) => value is List
    ? [
        for (final v in value)
          if (v != null && v.toString().trim().isNotEmpty) v.toString().trim(),
      ]
    : const [];

String? _nonEmpty(Object? value) {
  final text = value?.toString().trim() ?? '';
  return text.isEmpty ? null : text;
}

/// Only https links are surfaced (the backend validates; this is display
/// hygiene, not enforcement).
String? _httpsUrl(Object? value) {
  final text = _nonEmpty(value);
  return text != null && text.toLowerCase().startsWith('https://')
      ? text
      : null;
}

String _humanize(String? value) {
  if (value == null || value.isEmpty) return '';
  final spaced = value.replaceAll('_', ' ');
  return spaced[0].toUpperCase() + spaced.substring(1);
}
