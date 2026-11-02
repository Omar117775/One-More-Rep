import '../../core/parsing.dart';

/// Backend relationship statuses; [unknown] guards against future values.
enum RelationshipStatus {
  pending,
  active,
  rejected,
  cancelled,
  ended,
  unknown;

  static RelationshipStatus parse(String? raw) => switch (raw) {
    'pending' => pending,
    'active' => active,
    'rejected' => rejected,
    'cancelled' => cancelled,
    'ended' => ended,
    _ => unknown,
  };
}

enum RelationshipType {
  primary,
  secondary,
  unknown;

  static RelationshipType parse(String? raw) => switch (raw) {
    'primary' => primary,
    'secondary' => secondary,
    _ => unknown,
  };
}

/// One coach/trainee relationship from `GET /trainee/relationships`. The
/// embedded coach carries only `id`, `name`, `display_name`, `is_active`
/// (no email, no bio).
class CoachRelationship {
  const CoachRelationship({
    required this.id,
    required this.coachId,
    required this.status,
    this.type = RelationshipType.unknown,
    this.startedAt,
    this.endedAt,
    this.coachName = '',
    this.coachDisplayName = '',
  });

  final Object? id;
  final Object? coachId;
  final RelationshipStatus status;
  final RelationshipType type;
  final DateTime? startedAt;
  final DateTime? endedAt;
  final String coachName;
  final String coachDisplayName;

  bool get isActive => status == RelationshipStatus.active;

  /// Coach's public display name, falling back to the account name.
  String get label =>
      coachDisplayName.trim().isNotEmpty ? coachDisplayName.trim() : coachName;

  factory CoachRelationship.fromJson(dynamic raw) {
    if (raw is! Map) throw const FormatException('relationship');
    final coach = raw['coach'] is Map ? raw['coach'] as Map : const {};
    return CoachRelationship(
      id: raw['id'],
      coachId: raw['coach_id'] ?? coach['id'],
      status: RelationshipStatus.parse(raw['status']?.toString()),
      type: RelationshipType.parse(raw['relationship_type']?.toString()),
      startedAt: parseDate(raw['started_at']),
      endedAt: parseDate(raw['ended_at']),
      coachName: coach['name']?.toString() ?? '',
      coachDisplayName: coach['display_name']?.toString() ?? '',
    );
  }
}

/// Directory entry from `GET /coaches/{id}`: the only profile data a trainee
/// can see (name, display name, bio).
class CoachInfo {
  const CoachInfo({
    required this.id,
    this.name = '',
    this.displayName = '',
    this.bio = '',
  });

  final Object? id;
  final String name;
  final String displayName;
  final String bio;

  String get label => displayName.trim().isNotEmpty ? displayName.trim() : name;

  factory CoachInfo.fromJson(dynamic raw) {
    final data = raw is Map && raw['data'] is Map ? raw['data'] : raw;
    if (data is! Map) throw const FormatException('coach');
    return CoachInfo(
      id: data['id'],
      name: data['name']?.toString() ?? '',
      displayName: data['display_name']?.toString() ?? '',
      bio: data['bio']?.toString() ?? '',
    );
  }
}
