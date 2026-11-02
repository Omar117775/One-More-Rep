import 'profile.dart';

/// Source of truth for the trainee profile (GET/PATCH /api/v1/profile).
abstract class ProfileRepository {
  Future<TraineeProfile> profile();

  /// PATCH /profile with only the given backend field names (`name`,
  /// `locale`, `timezone`, `date_of_birth`, `sex`, `height_cm`,
  /// `initial_weight_kg`). The backend validates; a 422 surfaces as an
  /// ApiException with field errors.
  Future<TraineeProfile> update(Map<String, Object?> fields);
}
