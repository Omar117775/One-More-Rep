import '../../core/api_client.dart';
import '../../core/parsing.dart';
import '../../data/repositories/pagination_helper.dart';

/// Equipment codes the API accepts (`ExerciseEquipment` enum on the server).
const equipmentCodes = <String>[
  'barbell',
  'dumbbell',
  'machine',
  'cable',
  'bodyweight',
  'kettlebell',
  'resistance_band',
  'other',
];

/// A trainee-owned exercise (`/trainee/exercises/custom`). Retired ones were
/// "deleted" while still referenced by plans or sessions: they stay visible
/// there with a badge but cannot be picked again.
class CustomExercise {
  const CustomExercise({
    required this.id,
    required this.name,
    this.metricType = 'weight_reps',
    this.equipment = '',
    this.notes = '',
    this.isRetired = false,
  });

  final Object? id;
  final String name;
  final String metricType;
  final String equipment;
  final String notes;
  final bool isRetired;

  factory CustomExercise.fromJson(dynamic raw) {
    final map = raw is Map && raw['data'] is Map ? raw['data'] as Map : raw;
    if (map is! Map) throw const FormatException('custom exercise');
    return CustomExercise(
      id: map['id'],
      name: map['name']?.toString() ?? '',
      metricType: map['metric_type']?.toString() ?? 'weight_reps',
      equipment: map['equipment']?.toString() ?? '',
      notes: map['notes']?.toString() ?? '',
      isRetired: map['is_retired'] == true,
    );
  }
}

/// What the backend did on DELETE: removed it, or retired it because history
/// still references it.
enum CustomExerciseOutcome { deleted, retired }

abstract class CustomExerciseRepository {
  Future<List<CustomExercise>> list();

  Future<CustomExercise> create({
    required String name,
    String? metricType,
    String? equipment,
    String? notes,
  });

  Future<CustomExercise> update(
    Object? id, {
    required String name,
    String? metricType,
    String? equipment,
    String? notes,
  });

  Future<CustomExerciseOutcome> delete(Object? id);
}

class ApiCustomExerciseRepository implements CustomExerciseRepository {
  ApiCustomExerciseRepository(this._client);

  final ApiClient _client;

  @override
  Future<List<CustomExercise>> list() async => mapList(
    await fetchAllPageEntries(_client, '/trainee/exercises/custom'),
    CustomExercise.fromJson,
  );

  Map<String, dynamic> _body(
    String name,
    String? metricType,
    String? equipment,
    String? notes,
  ) => {
    'name': name.trim(),
    'metric_type': ?metricType,
    if (equipment != null) 'equipment': equipment.trim(),
    if (notes != null) 'notes': notes.trim(),
  };

  @override
  Future<CustomExercise> create({
    required String name,
    String? metricType,
    String? equipment,
    String? notes,
  }) async => CustomExercise.fromJson(
    await _client.post(
      '/trainee/exercises/custom',
      body: _body(name, metricType, equipment, notes),
    ),
  );

  @override
  Future<CustomExercise> update(
    Object? id, {
    required String name,
    String? metricType,
    String? equipment,
    String? notes,
  }) async => CustomExercise.fromJson(
    await _client.patch(
      '/trainee/exercises/custom/$id',
      body: _body(name, metricType, equipment, notes),
    ),
  );

  @override
  Future<CustomExerciseOutcome> delete(Object? id) async {
    final body = await _client.delete('/trainee/exercises/custom/$id');
    final data = body is Map && body['data'] is Map ? body['data'] as Map : {};
    return data['outcome'] == 'retired'
        ? CustomExerciseOutcome.retired
        : CustomExerciseOutcome.deleted;
  }
}
