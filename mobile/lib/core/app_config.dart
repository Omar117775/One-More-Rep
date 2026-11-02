import 'package:flutter/foundation.dart';

/// Compile-time API base URL: `--dart-define=API_BASE_URL=https://host/api/v1`.
const _definedBaseUrl = String.fromEnvironment('API_BASE_URL');

/// Thrown when the build configuration is unusable (e.g. a release build
/// without an https API base URL).
class ApiConfigException implements Exception {
  const ApiConfigException(this.message);

  final String message;

  @override
  String toString() => 'ApiConfigException: $message';
}

/// Pure resolution of the API base URL.
///
/// - A defined URL always wins; trailing slashes are removed.
/// - Release builds REQUIRE an `https://` URL, otherwise
///   [ApiConfigException] is thrown.
/// - Debug builds fall back to local dev URLs when nothing is defined
///   (profile builds are treated like release).
String resolveApiBaseUrl({
  required String defined,
  required bool isRelease,
  required bool isWeb,
}) {
  var url = defined.trim();
  while (url.endsWith('/')) {
    url = url.substring(0, url.length - 1);
  }
  if (isRelease) {
    final uri = Uri.tryParse(url);
    final valid =
        uri != null &&
        uri.scheme == 'https' &&
        uri.host.isNotEmpty &&
        uri.userInfo.isEmpty &&
        !uri.hasQuery &&
        !uri.hasFragment;
    if (!valid) {
      throw const ApiConfigException(
        'Release builds require --dart-define=API_BASE_URL=https://… '
        '(an https URL).',
      );
    }
    return url;
  }
  if (url.isNotEmpty) return url;
  if (isWeb) return 'http://127.0.0.1:8000/api/v1';
  // Android emulator reaches the host loopback via 10.0.2.2.
  return 'http://10.0.2.2:8000/api/v1';
}

/// Base URL for this build. Throws [ApiConfigException] in misconfigured
/// release builds.
String get defaultApiBaseUrl => resolveApiBaseUrl(
  defined: _definedBaseUrl,
  isRelease: !kDebugMode,
  isWeb: kIsWeb,
);

/// Feature visibility for the 1.0 release.
///
/// Features without backend support still ship local mock data. They are
/// visible in debug builds only and hidden in release builds. Features backed
/// by the real API (subscriptions, programs, schedule, personal records) ship
/// in every build.
class AppFeatures {
  const AppFeatures._();

  /// Mock-backed screens (nutrition, notifications).
  /// Overridable in tests.
  static bool showMockFeatures = kDebugMode;

  /// Subscriptions, payments, receipts and activation codes (real backend).
  static const bool subscriptions = true;

  /// Programs (coach-assigned + own), schedule and personal records, all
  /// served by the real trainee API.
  static const bool programs = true;
  static const bool schedule = true;
  static const bool personalRecords = true;

  /// Achievements, weekly streak and the companion hint (real trainee API).
  static const bool achievements = true;

  /// Coach relationships and coach-assigned programs (real trainee API).
  static const bool coach = true;

  /// AI Trainer is out of scope for Release 1.0.
  static const bool aiTrainer = false;
}
