import 'package:mobile/core/api_client.dart';
import 'package:mobile/data/models/user.dart';

/// Abstraction so UI/tests can fake auth without live network.
abstract class AuthRepository {
  Future<LoginResult> login({
    required String email,
    required String password,
    String deviceName = 'One More Rep Trainee App',
  });

  /// Public trainee registration (POST /auth/register). The backend forces the
  /// role, validates every field and issues a token like login.
  Future<LoginResult> register({
    required String name,
    required String email,
    required String password,
    required String passwordConfirmation,
    required String locale,
    String? timezone,
    required bool acceptTerms,
    String deviceName = 'One More Rep Trainee App',
  });

  /// Requests a password-reset email. The backend answers generically.
  Future<void> forgotPassword({required String email});

  /// Resends the email verification message (needed before redeeming a code).
  Future<void> resendVerification();

  Future<User> me();

  Future<void> logout();

  /// Permanently deletes the signed-in account (POST /auth/account/delete).
  /// The backend verifies the password, checks blockers and revokes every
  /// token. Throws `ApiException` (422/409/403/429) on refusal.
  Future<void> deleteAccount({required String password});
}

/// Laravel-backed auth; stores the token in-memory on the ApiClient only.
class ApiAuthRepository implements AuthRepository {
  ApiAuthRepository(this._client);

  final ApiClient _client;

  @override
  Future<LoginResult> login({
    required String email,
    required String password,
    String deviceName = 'One More Rep Trainee App',
  }) async {
    final body = await _client.post(
      '/auth/login',
      body: {'email': email, 'password': password, 'device_name': deviceName},
    );
    final result = parseLoginResponse(body);
    _client.authToken = result.token;
    return result;
  }

  @override
  Future<LoginResult> register({
    required String name,
    required String email,
    required String password,
    required String passwordConfirmation,
    required String locale,
    String? timezone,
    required bool acceptTerms,
    String deviceName = 'One More Rep Trainee App',
  }) async {
    final body = await _client.post(
      '/auth/register',
      body: {
        'name': name,
        'email': email,
        'password': password,
        'password_confirmation': passwordConfirmation,
        'locale': locale,
        if (timezone != null && timezone.trim().isNotEmpty)
          'timezone': timezone.trim(),
        'accept_terms': acceptTerms,
        'device_name': deviceName,
      },
    );
    final result = parseLoginResponse(body);
    _client.authToken = result.token;
    return result;
  }

  @override
  Future<void> forgotPassword({required String email}) async {
    await _client.post('/auth/forgot-password', body: {'email': email});
  }

  @override
  Future<void> resendVerification() async {
    await _client.post('/auth/email/verification-notification');
  }

  @override
  Future<User> me() async {
    final body = await _client.get('/auth/me');
    final data = body is Map ? body['data'] : null;
    return User.fromJson(data);
  }

  @override
  Future<void> logout() async {
    try {
      await _client.post('/auth/logout');
    } finally {
      _client.authToken = null;
    }
  }

  @override
  Future<void> deleteAccount({required String password}) async {
    await _client.post(
      '/auth/account/delete',
      body: {'password': password, 'confirm': true},
    );
  }
}
