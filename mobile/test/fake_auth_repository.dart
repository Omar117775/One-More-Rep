import 'package:mobile/core/api_exception.dart';
import 'package:mobile/data/contract/activation_progress_contract.dart';
import 'package:mobile/data/models/user.dart';
import 'package:mobile/data/repositories/auth_repository.dart';

import 'fakes.dart';

/// Fake auth repository; no network, tokens decided by the test.
class FakeAuthRepository implements AuthRepository {
  FakeAuthRepository({this.failLogin = false});

  bool failLogin;

  @override
  Future<LoginResult> login({
    required String email,
    required String password,
    String deviceName = 'One More Rep Trainee App',
  }) async {
    if (failLogin) {
      throw const ApiException(
        message: 'Invalid credentials.',
        kind: ApiExceptionKind.server,
        statusCode: 401,
      );
    }
    return LoginResult(
      token: 'test-token',
      tokenType: 'Bearer',
      user: User(
        id: 7,
        name: 'Leonidas',
        email: email,
        roles: const ['trainee'],
      ),
    );
  }

  /// Next [register] failure (e.g. a 422/429 `ApiException`), if any.
  ApiException? registerError;
  Map<String, Object?>? lastRegister;
  User? meUser;
  int resendCalls = 0;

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
    final error = registerError;
    if (error != null) throw error;
    lastRegister = {
      'name': name,
      'email': email,
      'password': password,
      'password_confirmation': passwordConfirmation,
      'locale': locale,
      'timezone': timezone,
      'accept_terms': acceptTerms,
    };
    return LoginResult(
      token: 'register-token',
      tokenType: 'Bearer',
      user: User(
        id: 8,
        name: name,
        email: email,
        roles: const ['trainee'],
        activation: ActivationInfo.none,
        emailVerified: false,
      ),
    );
  }

  /// Seconds the next [resendVerification] reports as the cooldown.
  int resendCooldown = 60;

  /// Next [resendVerification] failure (e.g. a 429 `ApiException`), if any.
  ApiException? resendError;

  @override
  Future<int> resendVerification() async {
    resendCalls++;
    final error = resendError;
    if (error != null) throw error;
    return resendCooldown;
  }

  /// Next [verifyEmailCode] failure (e.g. a 422 `ApiException`), if any.
  ApiException? verifyError;
  String? lastVerifyCode;
  int verifyCalls = 0;

  /// Runs after a successful [verifyEmailCode] (tests flip server state here).
  void Function()? onVerified;

  @override
  Future<void> verifyEmailCode(String code) async {
    verifyCalls++;
    lastVerifyCode = code;
    final error = verifyError;
    if (error != null) throw error;
    onVerified?.call();
  }

  String? lastForgotPasswordEmail;
  int forgotCalls = 0;
  ApiException? forgotError;

  @override
  Future<void> forgotPassword({required String email}) async {
    forgotCalls++;
    final error = forgotError;
    if (error != null) throw error;
    lastForgotPasswordEmail = email;
  }

  ApiException? resetError;
  Map<String, String>? lastReset;

  @override
  Future<void> resetPassword({
    required String email,
    required String code,
    required String password,
    required String passwordConfirmation,
  }) async {
    final error = resetError;
    if (error != null) throw error;
    lastReset = {
      'email': email,
      'code': code,
      'password': password,
      'password_confirmation': passwordConfirmation,
    };
  }

  @override
  Future<User> me() async => meUser ?? testUser();

  @override
  Future<void> logout() async {}

  /// Next [deleteAccount] failure (e.g. a 422/409/403 `ApiException`).
  ApiException? deleteError;
  String? deletedWithPassword;
  int deleteCalls = 0;

  @override
  Future<void> deleteAccount({required String password}) async {
    deleteCalls++;
    final error = deleteError;
    if (error != null) throw error;
    deletedWithPassword = password;
  }
}
