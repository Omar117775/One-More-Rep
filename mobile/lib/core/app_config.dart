import 'package:flutter/foundation.dart';

/// Compile-time API base URL: `--dart-define=API_BASE_URL=https://host/api/v1`.
const _definedBaseUrl = String.fromEnvironment('API_BASE_URL');

/// Debug-only convenience: `--dart-define=API_HOST=192.168.1.2` builds
/// `http://<host>:8000/api/v1` (a physical phone reaching the PC over Wi-Fi).
/// Ignored by release builds, which require an https `API_BASE_URL`.
const _definedApiHost = String.fromEnvironment('API_HOST');

/// Address a debug build uses when nothing is defined (Android emulator alias
/// of the host machine; unreachable from a physical device).
const emulatorApiBaseUrl = 'http://10.0.2.2:8000/api/v1';

/// Network timeouts, overridable per build:
/// `--dart-define=API_CONNECT_TIMEOUT_SECONDS=10 --dart-define=API_TIMEOUT_SECONDS=20`.
const _definedConnectTimeout = int.fromEnvironment(
  'API_CONNECT_TIMEOUT_SECONDS',
  defaultValue: 10,
);
const _definedRequestTimeout = int.fromEnvironment(
  'API_TIMEOUT_SECONDS',
  defaultValue: 20,
);

Duration get apiConnectTimeout =>
    Duration(seconds: _definedConnectTimeout.clamp(1, 120));
Duration get apiRequestTimeout =>
    Duration(seconds: _definedRequestTimeout.clamp(1, 300));

/// Legal links shown on the registration form:
/// `--dart-define=TERMS_URL=https://...  --dart-define=PRIVACY_URL=https://...`.
/// Empty by default: no legal URL is invented. While a value is empty the
/// matching text is shown without a link. See docs/ARCHITECTURE.md.
const termsUrl = String.fromEnvironment('TERMS_URL');
const privacyUrl = String.fromEnvironment('PRIVACY_URL');

/// Pause before the single automatic retry of an idempotent GET.
const apiRetryBackoff = Duration(milliseconds: 600);

/// Cold start (free-tier hosting sleeps; waking takes 30-60 s). ONE place for
/// every duration of the wake-up experience.
///
/// Budget of the health probe(s) and of the first API request(s) while the
/// server is still waking. Normal timeouts apply afterwards.
const apiWakeTimeout = Duration(seconds: 75);

/// Splash/loading shows the second "Waking up the server..." line after this.
const apiWakeHintAfter = Duration(seconds: 8);

/// Automatic retries run silently for this long; only then does the
/// connection-lost screen offer a manual Retry button.
const apiWakeGiveUpAfter = Duration(seconds: 90);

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
  String host = '',
}) {
  var url = normalizeApiBaseUrl(defined);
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
  final lanHost = host.trim();
  if (lanHost.isNotEmpty) {
    return normalizeApiBaseUrl('http://$lanHost:8000');
  }
  if (isWeb) return 'http://127.0.0.1:8000/api/v1';
  // Android emulator reaches the host loopback via 10.0.2.2.
  return emulatorApiBaseUrl;
}

/// Base URL for this build. Throws [ApiConfigException] in misconfigured
/// release builds.
String get defaultApiBaseUrl => resolveApiBaseUrl(
  defined: _definedBaseUrl,
  isRelease: !kDebugMode,
  isWeb: kIsWeb,
  host: _definedApiHost,
);

/// True when a debug build runs on the emulator fallback address (no
/// `API_BASE_URL` / `API_HOST`): shown as a developer hint when unreachable.
bool get usesEmulatorDefaultUrl =>
    kDebugMode &&
    !kIsWeb &&
    _definedBaseUrl.trim().isEmpty &&
    _definedApiHost.trim().isEmpty;

/// Trims whitespace and trailing slashes and guarantees the `/api/v1` prefix
/// (`http://host:8000` and `http://host:8000/` both become
/// `http://host:8000/api/v1`). An empty value stays empty.
String normalizeApiBaseUrl(String value) {
  var url = value.trim();
  while (url.endsWith('/')) {
    url = url.substring(0, url.length - 1);
  }
  if (url.isEmpty) return url;
  if (!url.endsWith('/api/v1')) url = '$url/api/v1';
  return url;
}

/// Feature visibility for the 1.0 release.
///
/// Features without backend support still ship local mock data. They are
/// visible in debug builds only and hidden in release builds. Features backed
/// by the real API (subscriptions, programs, schedule, personal records) ship
/// in every build.
class AppFeatures {
  const AppFeatures._();

  /// Mock-backed screens (notifications). Overridable in tests.
  static bool showMockFeatures = kDebugMode;

  /// Nutrition plans (real trainee API; coach plans are read-only).
  static const bool nutrition = true;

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
}
