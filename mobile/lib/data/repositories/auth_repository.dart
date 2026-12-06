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

  /// Requests a password-reset email with a 6-digit code. The backend answers
  /// generically.
  Future<void> forgotPassword({required String email});

  /// POST /auth/reset-password. Throws `ApiException` (422 on `code` or
  /// `password`, 429).
  Future<void> resetPassword({
    required String email,
    required String code,
    required String password,
    required String passwordConfirmation,
  });

  /// Sends a new verification code email. Returns the seconds before the next
  /// resend is allowed (0 when already verified). Throws `ApiException` 429
  /// `code_resend_cooldown` with `retryAfterSeconds`.
  Future<int> resendVerification();

  /// POST /auth/email/verify-code. Throws `ApiException` 422 with
  /// `fieldErrors['code']` on a wrong, expired or locked code.
  Future<void> verifyEmailCode(String code);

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
  Future<void> resetPassword({
    required String email,
    required String code,
    required String password,
    required String passwordConfirmation,
  }) async {
    await _client.post(
      '/auth/reset-password',
      body: {
        'email': email,
        'code': code,
        'password': password,
        'password_confirmation': passwordConfirmation,
      },
    );
  }

  @override
  Future<int> resendVerification() async {
    final body = await _client.post('/auth/email/verification-notification');
    final data = body is Map ? body['data'] : null;
    final wait = data is Map ? data['resend_available_in'] : null;
    return wait is num ? wait.toInt() : 60;
  }

  @override
  Future<void> verifyEmailCode(String code) async {
    await _client.post('/auth/email/verify-code', body: {'code': code});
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
