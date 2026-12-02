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
    required this.wakeTitle,
    required this.wakeHint,
    required this.devEmulatorHint,
    required this.noInternet,
    required this.serverUnavailable,
    required this.serverUnreachable,
    required this.timeout,
    required this.invalidCredentials,
    required this.emailUnverified,
    required this.sessionExpired,
    required this.forbidden,
    required this.rateLimited,
    required this.serverError,
    required this.tls,
    required this.badResponse,
    required this.requestFailedTemplate,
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

  /// Cold-start (server waking) copy: friendly first line, and a second line
  /// shown after a few seconds.
  final String wakeTitle;
  final String wakeHint;
  final String devEmulatorHint;

  final String noInternet;
  final String serverUnavailable;

  /// The backend host could not be found while the network is up (expired
  /// or wrong API host, or broken DNS): never phrased as "no internet".
  final String serverUnreachable;
  final String timeout;
  final String invalidCredentials;
  final String emailUnverified;
  final String sessionExpired;
  final String forbidden;
  final String rateLimited;
  final String serverError;
  final String tls;
  final String badResponse;

  /// Generic fallback; `{code}` is replaced by the HTTP status (Latin digits).
  final String requestFailedTemplate;

  /// Status line of the gate for the current failure.
  String statusLine(ConnectivityState state, NetworkFailureKind? failure) {
    if (failure != null && failure.isTimeout) return statusTimeout;
    if (state == ConnectivityState.noNetwork ||
        failure == NetworkFailureKind.noNetwork) {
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
    wakeTitle: 'Getting your account ready...',
    wakeHint:
        'Waking up the server, this can take up to a minute the first time.',
    devEmulatorHint: 'Debug build is using the emulator address 10.0.2.2. Run with --dart-define=API_BASE_URL=http://<your-PC-LAN-IP>:8000/api/v1',
    noInternet: 'No internet connection. Turn on Wi-Fi or mobile data.',
    serverUnavailable: 'One More Rep server is unavailable. Try again shortly.',
    serverUnreachable: 'Unable to reach One More Rep servers. Check your connection and try again.',
    timeout: 'Connection timed out. Check your network and retry.',
    invalidCredentials: 'Incorrect email or password.',
    emailUnverified: 'Verify your email before continuing.',
    sessionExpired: 'Your session has expired. Please sign in again.',
    forbidden: 'You do not have permission to perform this action.',
    rateLimited: 'Too many attempts. Please wait before retrying.',
    serverError: 'Something went wrong on the server. Try again later.',
    tls: 'Secure connection failed.',
    badResponse: 'Unexpected server response.',
    requestFailedTemplate:
        'Something went wrong (error {code}). Please try again.',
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
    wakeTitle: 'بنجهّز حسابك...',
    wakeHint: 'بنصحّي السيرفر، وممكن ياخد لحد دقيقة أول مرة.',
    devEmulatorHint: 'نسخة التطوير تستخدم عنوان المحاكي 10.0.2.2. شغّل التطبيق مع --dart-define=API_BASE_URL=http://<your-PC-LAN-IP>:8000/api/v1',
    noInternet: 'لا يوجد اتصال بالإنترنت. فعّل الواي فاي أو بيانات الجوال.',
    serverUnavailable: 'خادم One More Rep غير متاح. حاول مرة أخرى بعد قليل.',
    serverUnreachable:
        'تعذّر الوصول إلى خوادم One More Rep. تحقق من اتصالك وحاول مرة أخرى.',
    timeout: 'انتهت مهلة الاتصال. تحقق من الشبكة وأعد المحاولة.',
    invalidCredentials: 'البريد الإلكتروني أو كلمة المرور غير صحيحة.',
    emailUnverified: 'أكّد بريدك الإلكتروني قبل المتابعة.',
    sessionExpired: 'انتهت جلستك. يرجى تسجيل الدخول مرة أخرى.',
    forbidden: 'ليست لديك صلاحية لتنفيذ هذا الإجراء.',
    rateLimited: 'محاولات كثيرة. يرجى الانتظار قبل إعادة المحاولة.',
    serverError: 'حدث خطأ في الخادم. حاول مرة أخرى لاحقًا.',
    tls: 'فشل الاتصال الآمن.',
    badResponse: 'استجابة غير متوقعة من الخادم.',
    requestFailedTemplate:
        'حدث خطأ (رمز الخطأ {code}). يرجى المحاولة مرة أخرى.',
  );

  static ConnectionStrings forLocale(String localeName) =>
      localeName == 'ar' ? arabic : english;

  static ConnectionStrings of(BuildContext context) =>
      forLocale(AppStrings.of(context).localeName);

  /// Copy for a bare transport failure kind.
  String forKind(NetworkFailureKind kind) => switch (kind) {
    NetworkFailureKind.noNetwork => noInternet,
    NetworkFailureKind.dnsFailure => serverUnreachable,
    NetworkFailureKind.connectionRefused => serverUnavailable,
    NetworkFailureKind.connectTimeout ||
    NetworkFailureKind.receiveTimeout => timeout,
    NetworkFailureKind.tls => tls,
    NetworkFailureKind.badResponse => badResponse,
  };

  /// Localized text for [message] when it is the client's `Request failed
  /// (NNN)` fallback, otherwise [message] unchanged.
  String localizeFallback(String message) {
    final code = requestFailedCodeOfMessage(message);
    return code == null
        ? message
        : requestFailedTemplate.replaceFirst('{code}', code);
  }

  /// The ONE mapper from [ApiException] to an actionable, localized message.
  /// Server validation messages are preserved; stack traces never appear.
  /// [login] marks the sign-in call, where a 422 means bad credentials.
  String messageFor(ApiException error, {bool login = false}) {
    if (error.isEmailUnverified) return emailUnverified;
    switch (error.type) {
      case ApiErrorType.noNetwork:
        return noInternet;
      case ApiErrorType.dnsFailure:
        return serverUnreachable;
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
        return localizeFallback(error.message);
    }
  }
}
