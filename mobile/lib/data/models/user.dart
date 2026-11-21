import 'package:mobile/core/api_exception.dart';

import '../../core/parsing.dart';
import '../contract/activation_progress_contract.dart';

/// Authenticated trainee profile.
class User {
  const User({
    required this.id,
    this.name = '',
    required this.email,
    this.roles = const [],
    this.activation,
    this.emailVerified,
  });

  final Object? id;
  final String name;
  final String email;
  final List<String> roles;

  /// Server-reported activation state; null when the payload carried none
  /// (unknown: the backend still enforces the gate on every request).
  final ActivationInfo? activation;

  /// `email_verified_at` present: true/false; null when not reported.
  final bool? emailVerified;

  String get displayName {
    final n = name.trim();
    return n.isEmpty ? email : n;
  }

  User withName(String newName) => User(
    id: id,
    name: newName,
    email: email,
    roles: roles,
    activation: activation,
    emailVerified: emailVerified,
  );

  User withActivation(ActivationInfo? next) => User(
    id: id,
    name: name,
    email: email,
    roles: roles,
    activation: next,
    emailVerified: emailVerified,
  );

  User withEmailVerified(bool? verified) => User(
    id: id,
    name: name,
    email: email,
    roles: roles,
    activation: activation,
    emailVerified: verified,
  );

  bool get isTrainee => roles.any((r) => r == 'trainee');

  /// Coaches and super admins are exempt from the activation gate.
  bool get isActivationExempt =>
      roles.any((r) => r == 'coach' || r == 'super_admin');

  /// True when the server says this trainee is not activated yet. Missing
  /// activation data never blocks (the backend gate still answers 403).
  bool get needsActivation =>
      !isActivationExempt && (activation?.blocksAccess ?? false);

  factory User.fromJson(dynamic raw) {
    if (raw is! Map) return const User(id: null, email: '');
    final rolesRaw = raw['roles'];
    return User(
      id: raw['id'],
      name: raw['name']?.toString() ?? '',
      email: raw['email']?.toString() ?? '',
      roles: rolesRaw is List
          ? rolesRaw.map((r) => r.toString()).toList()
          : const [],
      activation: parseActivation(raw['activation']),
      emailVerified: raw.containsKey('email_verified_at')
          ? raw['email_verified_at'] != null
          : null,
    );
  }

  factory User.fromDynamic(dynamic raw) => User.fromJson(raw);
}

/// Login result: token + fresh user.
class LoginResult {
  const LoginResult({
    required this.token,
    required this.tokenType,
    this.expiresAt,
    required this.user,
  });

  final String token;
  final String tokenType;
  final DateTime? expiresAt;
  final User user;
}

/// Decodes a login payload of shape `{data:{token,token_type,expires_at,user}}`.
LoginResult parseLoginResponse(dynamic body) {
  if (body is! Map || body['data'] is! Map) {
    throw const ApiException(
      message: 'malformed',
      kind: ApiExceptionKind.server,
      statusCode: 500,
    );
  }
  final data = body['data'] as Map;
  final token = data['token'];
  if (token is! String || token.isEmpty) {
    throw const ApiException(
      message: 'missing token',
      kind: ApiExceptionKind.server,
      statusCode: 500,
    );
  }
  return LoginResult(
    token: token,
    tokenType: (data['token_type'] ?? 'Bearer').toString(),
    expiresAt: parseDate(data['expires_at']),
    user: _withTopLevelActivation(User.fromJson(data['user']), data),
  );
}

User _withTopLevelActivation(User user, Map data) {
  final activation = parseActivation(data['activation']);
  return activation == null ? user : user.withActivation(activation);
}
