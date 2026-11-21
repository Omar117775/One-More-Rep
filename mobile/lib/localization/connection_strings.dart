import 'package:flutter/widgets.dart';

import '../core/api_exception.dart';
import '../core/connectivity_service.dart';
import 'app_strings.dart';

/// English/Arabic copy for the Connection Lost gate and the actionable API
/// error messages. Kept apart from the (very large) [AppStrings] table.
class ConnectionStrings {
  const ConnectionStrings({
    required this.title,
    required this.description,
    required this.statusUnreachable,
    required this.statusNoInternet,
    required this.statusTimeout,
    required this.hint,
    required this.retry,
    required this.checking,
    required this.recovering,
    required this.devEmulatorHint,
    required this.noInternet,
    required this.serverUnavailable,
    required this.timeout,
    required this.invalidCredentials,
    required this.emailUnverified,
    required this.sessionExpired,
    required this.forbidden,
    required this.rateLimited,
    required this.serverError,
    required this.tls,
    required this.badResponse,
  });

  final String title;
  final String description;
  final String statusUnreachable;
  final String statusNoInternet;
  final String statusTimeout;
  final String hint;
  final String retry;
  final String checking;
  final String recovering;
  final String devEmulatorHint;

  final String noInternet;
  final String serverUnavailable;
  final String timeout;
  final String invalidCredentials;
  final String emailUnverified;
  final String sessionExpired;
  final String forbidden;
  final String rateLimited;
  final String serverError;
  final String tls;
  final String badResponse;

  /// Status line of the gate for the current failure.
  String statusLine(ConnectivityState state, NetworkFailureKind? failure) {
    if (failure != null && failure.isTimeout) return statusTimeout;
    if (state == ConnectivityState.noNetwork ||
        failure == NetworkFailureKind.noNetwork ||
        failure == NetworkFailureKind.dnsFailure) {
      return statusNoInternet;
    }
    return statusUnreachable;
  }

  static const english = ConnectionStrings(
    title: 'Connection Lost',
    description: 'One More Rep needs an active connection to continue. Check your internet connection and try again.',
    statusUnreachable: 'Unable to reach One More Rep servers.',
    statusNoInternet: 'No internet connection. Turn on Wi-Fi or mobile data.',
    statusTimeout: 'Connection timed out.',
    hint: 'Check your Wi-Fi or mobile data.',
    retry: 'Retry Connection',
    checking: 'Checking connection',
    recovering: 'Reconnecting',
    devEmulatorHint: 'Debug build is using the emulator address 10.0.2.2. Run with --dart-define=API_BASE_URL=http://<your-PC-LAN-IP>:8000/api/v1',
    noInternet: 'No internet connection. Turn on Wi-Fi or mobile data.',
    serverUnavailable: 'One More Rep server is unavailable. Try again shortly.',
    timeout: 'Connection timed out. Check your network and retry.',
    invalidCredentials: 'Incorrect email or password.',
    emailUnverified: 'Verify your email before continuing.',
    sessionExpired: 'Your session has expired. Please sign in again.',
    forbidden: 'You do not have permission to perform this action.',
    rateLimited: 'Too many attempts. Please wait before retrying.',
    serverError: 'Something went wrong on the server. Try again later.',
    tls: 'Secure connection failed.',
    badResponse: 'Unexpected server response.',
  );

  static const arabic = ConnectionStrings(
    title: 'انقطع الاتصال',
    description: 'يحتاج One More Rep إلى اتصال نشط للمتابعة. تحقق من اتصالك بالإنترنت وحاول مرة أخرى.',
    statusUnreachable: 'تعذّر الوصول إلى خوادم One More Rep.',
    statusNoInternet:
        'لا يوجد اتصال بالإنترنت. فعّل الواي فاي أو بيانات الجوال.',
    statusTimeout: 'انتهت مهلة الاتصال.',
    hint: 'تحقق من الواي فاي أو بيانات الجوال.',
    retry: 'إعادة محاولة الاتصال',
    checking: 'جارٍ فحص الاتصال',
    recovering: 'جارٍ إعادة الاتصال',
    devEmulatorHint: 'نسخة التطوير تستخدم عنوان المحاكي 10.0.2.2. شغّل التطبيق مع --dart-define=API_BASE_URL=http://<your-PC-LAN-IP>:8000/api/v1',
    noInternet: 'لا يوجد اتصال بالإنترنت. فعّل الواي فاي أو بيانات الجوال.',
    serverUnavailable: 'خادم One More Rep غير متاح. حاول مرة أخرى بعد قليل.',
    timeout: 'انتهت مهلة الاتصال. تحقق من الشبكة وأعد المحاولة.',
    invalidCredentials: 'البريد الإلكتروني أو كلمة المرور غير صحيحة.',
    emailUnverified: 'أكّد بريدك الإلكتروني قبل المتابعة.',
    sessionExpired: 'انتهت جلستك. يرجى تسجيل الدخول مرة أخرى.',
    forbidden: 'ليست لديك صلاحية لتنفيذ هذا الإجراء.',
    rateLimited: 'محاولات كثيرة. يرجى الانتظار قبل إعادة المحاولة.',
    serverError: 'حدث خطأ في الخادم. حاول مرة أخرى لاحقًا.',
    tls: 'فشل الاتصال الآمن.',
    badResponse: 'استجابة غير متوقعة من الخادم.',
  );

  static ConnectionStrings forLocale(String localeName) =>
      localeName == 'ar' ? arabic : english;

  static ConnectionStrings of(BuildContext context) =>
      forLocale(AppStrings.of(context).localeName);

  /// Copy for a bare transport failure kind.
  String forKind(NetworkFailureKind kind) => switch (kind) {
    NetworkFailureKind.noNetwork || NetworkFailureKind.dnsFailure => noInternet,
    NetworkFailureKind.connectionRefused => serverUnavailable,
    NetworkFailureKind.connectTimeout ||
    NetworkFailureKind.receiveTimeout => timeout,
    NetworkFailureKind.tls => tls,
    NetworkFailureKind.badResponse => badResponse,
  };

  /// The ONE mapper from [ApiException] to an actionable, localized message.
  /// Server validation messages are preserved; stack traces never appear.
  /// [login] marks the sign-in call, where a 422 means bad credentials.
  String messageFor(ApiException error, {bool login = false}) {
    if (error.isEmailUnverified) return emailUnverified;
    switch (error.type) {
      case ApiErrorType.noNetwork:
      case ApiErrorType.dnsFailure:
        return noInternet;
      case ApiErrorType.connectionRefused:
        return serverUnavailable;
      case ApiErrorType.connectTimeout:
      case ApiErrorType.receiveTimeout:
        return timeout;
      case ApiErrorType.tlsFailure:
        return tls;
      case ApiErrorType.badResponse:
        return badResponse;
      case ApiErrorType.unauthorized:
        return login ? invalidCredentials : sessionExpired;
      case ApiErrorType.forbidden:
        return forbidden;
      case ApiErrorType.validation:
        if (login) return invalidCredentials;
        return error.fieldErrors.isEmpty
            ? error.message
            : error.firstFieldError;
      case ApiErrorType.rateLimited:
        return rateLimited;
      case ApiErrorType.serverError:
        return serverError;
      case ApiErrorType.notFound:
      case ApiErrorType.conflict:
      case ApiErrorType.unknown:
        return error.message;
    }
  }
}
