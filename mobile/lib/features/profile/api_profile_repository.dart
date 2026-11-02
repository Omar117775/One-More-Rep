import '../../core/api_client.dart';
import '../../core/parsing.dart';
import 'profile.dart';
import 'profile_repository.dart';

/// Backend-backed profile (GET /api/v1/profile). Only fields the backend
/// provides are filled; training stats stay null (the Progress screen shows
/// the real, dated records).
class ApiProfileRepository implements ProfileRepository {
  ApiProfileRepository(this._client);

  final ApiClient _client;

  @override
  Future<TraineeProfile> profile() async {
    final body = await _client.get('/profile');
    final data = body is Map && body['data'] is Map ? body['data'] : body;
    return parseProfile(data, now: DateTime.now());
  }

  @override
  Future<TraineeProfile> update(Map<String, Object?> fields) async {
    final body = await _client.patch('/profile', body: fields);
    final data = body is Map && body['data'] is Map ? body['data'] : body;
    return parseProfile(data, now: DateTime.now());
  }
}

TraineeProfile parseProfile(dynamic raw, {required DateTime now}) {
  final map = raw is Map ? raw : const <String, dynamic>{};
  final trainee = map['trainee_profile'] is Map
      ? map['trainee_profile'] as Map
      : const <String, dynamic>{};
  final dob = parseDate(trainee['date_of_birth']);
  int? age;
  if (dob != null) {
    age = now.year - dob.year;
    if (now.month < dob.month ||
        (now.month == dob.month && now.day < dob.day)) {
      age -= 1;
    }
  }
  final sex = trainee['sex']?.toString();
  final height = parseDecimal(trainee['height_cm']);
  return TraineeProfile(
    displayName: map['name']?.toString() ?? '',
    handle: map['email']?.toString() ?? '',
    joinedOn: parseDate(map['created_at']),
    ageYears: age,
    heightCm: height?.round(),
    weightKg: parseDecimal(trainee['initial_weight_kg']),
    isMale: sex == null ? null : sex == 'male',
    locale: map['locale']?.toString(),
    timezone: map['timezone']?.toString(),
    dateOfBirth: dob,
    sex: sex,
    heightCmExact: height,
  );
}
