import '../../core/parsing.dart';
import '../../data/models/assignment.dart';
import '../nutrition/nutrition.dart';
import '../programs/workout_program.dart';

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

/// Per-relationship services a coach can hold. Unknown values are dropped.
enum CoachService {
  workout,
  nutrition;

  static CoachService? parse(String? raw) => switch (raw) {
    'workout' => workout,
    'nutrition' => nutrition,
    _ => null,
  };
}

/// One service period (`ServiceEntitlementResource`). Whether it grants
/// access is decided by the backend ([isActive] is its verdict); the client
/// only displays it.
class ServiceEntitlement {
  const ServiceEntitlement({
    required this.service,
    this.id,
    this.startsAt,
    this.endsAt,
    this.isActive = true,
  });

  final CoachService service;
  final Object? id;
  final DateTime? startsAt;

  /// Null means open-ended.
  final DateTime? endsAt;
  final bool isActive;

  static ServiceEntitlement? tryParse(dynamic raw) {
    if (raw is! Map) return null;
    final service = CoachService.parse(raw['service']?.toString());
    if (service == null) return null;
    return ServiceEntitlement(
      service: service,
      id: raw['id'],
      startsAt: parseDate(raw['starts_at']),
      endsAt: parseDate(raw['ends_at']),
      isActive: raw.containsKey('is_active')
          ? parseBool(raw['is_active'])
          : raw['revoked_at'] == null,
    );
  }

  static List<ServiceEntitlement> parseList(dynamic raw) => [
    if (raw is List)
      for (final item in raw) ?tryParse(item),
  ];
}

/// The active period of [service] among [services], preferring the one that
/// ends last (open-ended wins); null when the service is not active.
ServiceEntitlement? activeEntitlementFor(
  List<ServiceEntitlement> services,
  CoachService service,
) {
  ServiceEntitlement? best;
  for (final entitlement in services) {
    if (entitlement.service != service || !entitlement.isActive) continue;
    if (best == null ||
        best.endsAt != null &&
            (entitlement.endsAt == null ||
                entitlement.endsAt!.isAfter(best.endsAt!))) {
      best = entitlement;
    }
  }
  return best;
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
    this.services = const [],
  });

  final Object? id;
  final Object? coachId;
  final RelationshipStatus status;
  final RelationshipType type;
  final DateTime? startedAt;
  final DateTime? endedAt;
  final String coachName;
  final String coachDisplayName;
  final List<ServiceEntitlement> services;

  ServiceEntitlement? activeService(CoachService service) =>
      activeEntitlementFor(services, service);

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
      services: ServiceEntitlement.parseList(raw['services']),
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

/// `GET /trainee/coaches/{coach}/workspace`: one coach's card, services and
/// assigned programs. Nothing from other coaches is ever merged in; programs
/// owned by a different coach are dropped defensively.
class CoachWorkspace {
  const CoachWorkspace({
    required this.coach,
    this.relationshipId,
    this.startedAt,
    this.services = const [],
    this.programs = const [],
    this.nutrition = WorkspaceNutrition.unavailable,
  });

  final CoachInfo coach;
  final Object? relationshipId;
  final DateTime? startedAt;
  final List<ServiceEntitlement> services;
  final List<WorkoutProgram> programs;

  /// `nutrition` section: plans only when the backend reports `available`.
  final WorkspaceNutrition nutrition;

  ServiceEntitlement? activeService(CoachService service) =>
      activeEntitlementFor(services, service);

  /// The Nutrition tab exists only while the backend reports the service.
  bool get hasNutrition => activeService(CoachService.nutrition) != null;

  factory CoachWorkspace.fromJson(dynamic raw) {
    final data = raw is Map && raw['data'] is Map ? raw['data'] as Map : raw;
    if (data is! Map) throw const FormatException('workspace');
    final coach = CoachInfo.fromJson(data['coach']);
    final programs = <WorkoutProgram>[];
    for (final assignment in mapList(data['programs'], Assignment.fromJson)) {
      final owner = assignment.program.coachId;
      if (owner != null && '$owner' != '${coach.id}') continue;
      programs.add(
        WorkoutProgram(summary: assignment.program, assignment: assignment),
      );
    }
    return CoachWorkspace(
      coach: coach,
      relationshipId: data['relationship_id'],
      startedAt: parseDate(data['started_at']),
      services: ServiceEntitlement.parseList(data['services']),
      programs: programs,
      nutrition: WorkspaceNutrition.fromJson(
        data['nutrition'],
        onlyCoachId: coach.id,
      ),
    );
  }
}
