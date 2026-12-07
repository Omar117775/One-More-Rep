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

  /// Arabic UI: prefer the server's `*_ar` fields where they are filled.
  bool get _arabic => _client.languageCode?.call() == 'ar';

  Exercise _parse(Map raw) => parseExercise(raw, arabic: _arabic);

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
    return entries.whereType<Map>().map(_parse).toList(growable: false);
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
    return entries.whereType<Map>().map(_parse).toList(growable: false);
  }

  @override
  Future<Exercise> exercise(String id) async {
    final body = await _client.get('/exercises/$id');
    final data = body is Map && body['data'] is Map ? body['data'] : body;
    return _parse(data is Map ? data : const {});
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
        .map((raw) => parseExerciseCategory(raw, arabic: _arabic))
        .where((c) => c.slug.isNotEmpty)
        .toList(growable: false);
  }
}

ExerciseCategory parseExerciseCategory(Map raw, {bool arabic = false}) =>
    ExerciseCategory(
      slug: raw['slug']?.toString() ?? '',
      name: _localized(raw, 'name', arabic) ?? '',
      exercisesCount: parseInt(raw['exercises_count']) ?? 0,
    );

/// Maps an `ExerciseResource` payload. Backend muscle groups without a
/// dedicated UI bucket fold into the nearest one (biceps/triceps -> arms,
/// glutes -> legs); `cardio` maps to a cardio-typed full-body entry.
///
/// With [arabic], each text field uses its `*_ar` twin when that is filled
/// (falling back to English per field), and [Exercise.contentStatus] follows
/// `content_ar_status`, so draft Arabic text keeps its draft badge.
Exercise parseExercise(Map raw, {bool arabic = false}) {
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
  final showsArabic =
      arabic && (raw['name_ar']?.toString().trim().isNotEmpty ?? false);
  return Exercise(
    id: raw['id']?.toString() ?? '',
    name: _localized(raw, 'name', arabic) ?? '',
    group: group,
    equipment: _humanize(raw['equipment']?.toString()),
    isCardio: muscle == 'cardio',
    instructions: _localized(raw, 'instructions', arabic) ?? '',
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
                _localized(c, 'name', arabic) ?? c['slug'].toString(),
          ]
        : const [],
    difficulty: switch (raw['difficulty']?.toString()) {
      'beginner' => ExerciseDifficulty.beginner,
      'intermediate' => ExerciseDifficulty.intermediate,
      'advanced' => ExerciseDifficulty.advanced,
      _ => null,
    },
    description: _localized(raw, 'description', arabic) ?? '',
    primaryMuscles: _stringList(raw['primary_muscles']),
    secondaryMuscles: _stringList(raw['secondary_muscles']),
    commonMistakes: _localizedList(raw, 'common_mistakes', arabic),
    safetyNotes: _localizedList(raw, 'safety_notes', arabic),
    imageUrl: _nonEmpty(raw['image_url']),
    imageCredit: _nonEmpty(raw['image_credit']),
    videoUrl: _httpsUrl(raw['video_url']),
    isCustom: raw['is_custom'] == true,
    isRetired: raw['is_retired'] == true,
    contentStatus:
        raw[showsArabic ? 'content_ar_status' : 'content_status']?.toString() ==
            'reviewed'
        ? 'reviewed'
        : 'draft',
  );
}

/// `raw[key_ar]` when [arabic] and it is non-blank, else `raw[key]`; trimmed,
/// null when both are blank.
String? _localized(Map raw, String key, bool arabic) {
  if (arabic) {
    final ar = raw['${key}_ar']?.toString().trim() ?? '';
    if (ar.isNotEmpty) return ar;
  }
  final en = raw[key]?.toString().trim() ?? '';
  return en.isEmpty ? null : en;
}

List<String> _localizedList(Map raw, String key, bool arabic) {
  if (arabic) {
    final ar = _stringList(raw['${key}_ar']);
    if (ar.isNotEmpty) return ar;
  }
  return _stringList(raw[key]);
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
