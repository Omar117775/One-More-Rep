import 'package:flutter/widgets.dart';
import 'package:http/http.dart' as http;

import '../data/models/user.dart';
import '../data/repositories/analytics_repository.dart';
import '../data/repositories/auth_repository.dart';
import '../data/repositories/cardio_repository.dart';
import '../data/repositories/progress_repository.dart';
import '../data/repositories/train_repository.dart';
import '../features/achievements/achievement_seen_store.dart';
import '../features/achievements/achievements_repository.dart';
import '../features/coach/coach_repository.dart';
import '../features/library/api_exercise_repository.dart';
import '../features/library/exercise_repository.dart';
import '../features/profile/api_profile_repository.dart';
import '../features/profile/profile_repository.dart';
import '../features/programs/api_program_repository.dart';
import '../features/programs/program_repository.dart';
import '../features/records/personal_records_repository.dart';
import '../features/schedule/schedule_repository.dart';
import '../features/subscriptions/api_subscription_repository.dart';
import '../features/subscriptions/subscription_repository.dart';
import '../localization/app_strings.dart';
import 'api_client.dart';
import 'token_store.dart';

/// Application-wide controller: session state, API client and repositories.
///
/// Token is persisted in secure storage ([TokenStore]) so the session
/// survives app restarts. On cold start, call [tryRestoreSession] to rehydrate.
class AppController extends ChangeNotifier {
  AppController({
    http.Client? httpClient,
    AuthRepository? auth,
    TrainRepository? train,
    CardioRepository? cardio,
    ProgressRepository? progress,
    AnalyticsRepository? analytics,
    ExerciseRepository? exercises,
    ProfileRepository? profile,
    SubscriptionRepository? subscriptions,
    ProgramRepository? programs,
    ScheduleRepository? schedule,
    PersonalRecordsRepository? personalRecords,
    CoachRepository? coaches,
    AchievementsRepository? achievements,
    AchievementSeenStore? achievementSeen,
    TokenStore? tokenStore,
    String? baseUrl,
  }) : api = ApiClient(client: httpClient, baseUrl: baseUrl),
       _tokenStore = tokenStore ?? SecureTokenStore() {
    api.onUnauthorized = _handleUnauthorized;
    this.auth = auth ?? ApiAuthRepository(api);
    this.train = train ?? ApiTrainRepository(api);
    this.cardio = cardio ?? ApiCardioRepository(api);
    this.progress = progress ?? ApiProgressRepository(api);
    this.analytics = analytics ?? ApiAnalyticsRepository(api);
    this.exercises = exercises ?? ApiExerciseRepository(api);
    this.profile = profile ?? ApiProfileRepository(api);
    this.subscriptions = subscriptions ?? ApiSubscriptionRepository(api);
    this.programs = programs ?? ApiProgramRepository(api);
    this.schedule = schedule ?? ApiScheduleRepository(api);
    this.personalRecords = personalRecords ?? ApiPersonalRecordsRepository(api);
    this.coaches = coaches ?? ApiCoachRepository(api);
    this.achievements = achievements ?? ApiAchievementsRepository(api);
    this.achievementSeen = achievementSeen ?? PrefsAchievementSeenStore();
  }

  final TokenStore _tokenStore;
  bool _signingOut = false;

  final ApiClient api;
  late final AuthRepository auth;
  late final TrainRepository train;
  late final CardioRepository cardio;
  late final ProgressRepository progress;
  late final AnalyticsRepository analytics;
  late final ExerciseRepository exercises;
  late final ProfileRepository profile;
  late final SubscriptionRepository subscriptions;
  late final ProgramRepository programs;
  late final ScheduleRepository schedule;
  late final PersonalRecordsRepository personalRecords;
  late final CoachRepository coaches;
  late final AchievementsRepository achievements;
  late final AchievementSeenStore achievementSeen;

  User? user;

  /// True after the server rejected the token (HTTP 401); the sign-in screen
  /// explains why the user was signed out.
  bool sessionExpired = false;
  Locale _locale = supportedLocales.first;

  Locale get locale => _locale;

  bool get isSignedIn => user != null && api.hasToken;

  bool get isArabic => _locale.languageCode == 'ar';

  AppStrings get strings => isArabic ? AppStrings.arabic : AppStrings.english;

  void setLocale(Locale locale) {
    final next =
        supportedLocales.any((l) => l.languageCode == locale.languageCode)
        ? locale
        : supportedLocales.first;
    if (next == _locale) return;
    _locale = next;
    notifyListeners();
  }

  /// Reflects a saved profile name in the signed-in user (home greeting).
  void updateUserName(String name) {
    final current = user;
    if (current == null || current.name == name) return;
    user = current.withName(name);
    notifyListeners();
  }

  String get apiBaseUrl => api.baseUrl;

  // ---------------------------------------------------------------------------
  // Token persistence
  // ---------------------------------------------------------------------------

  /// Persists the current auth token to secure storage.
  Future<void> _persistToken(String? token) async {
    try {
      final op = (token != null && token.isNotEmpty)
          ? _tokenStore.write(token)
          : _tokenStore.clear();
      await op.timeout(const Duration(seconds: 2));
    } catch (_) {
      // Storage failures must not break auth flow.
    }
  }

  /// Attempts to restore a previous session from the stored token (migrating
  /// a legacy SharedPreferences token first). Returns `true` on success.
  Future<bool> tryRestoreSession() async {
    try {
      final token = await readTokenWithMigration(_tokenStore)
          .timeout(const Duration(seconds: 2));
      if (token == null) return false;

      api.authToken = token;
      final fresh = await auth.me();
      user = fresh;
      notifyListeners();
      return true;
    } catch (_) {
      // Token expired or invalid — clear it.
      api.authToken = null;
      return false;
    }
  }

  /// HTTP 401 on an authenticated request: drop the session and return the
  /// user to sign-in.
  void _handleUnauthorized() {
    if (_signingOut || (api.authToken == null && user == null)) return;
    api.authToken = null;
    user = null;
    sessionExpired = true;
    _persistToken(null);
    notifyListeners();
  }

  // ---------------------------------------------------------------------------
  // Authentication
  // ---------------------------------------------------------------------------

  /// Signs in and refreshes the profile via /auth/me (falls back to the
  /// login payload user if /auth/me fails).
  Future<User> signIn({required String email, required String password}) async {
    final result = await auth.login(email: email, password: password);
    api.authToken = result.token;
    sessionExpired = false;
    await _persistToken(result.token);
    User fresh;
    try {
      fresh = await auth.me();
    } catch (_) {
      fresh = result.user;
    }
    user = fresh;
    notifyListeners();
    return fresh;
  }

  Future<void> signOut() async {
    _signingOut = true;
    try {
      await auth.logout();
    } catch (_) {
      // Local session discard must succeed regardless of the network result.
    } finally {
      _signingOut = false;
    }
    sessionExpired = false;
    api.authToken = null;
    await _persistToken(null);
    user = null;
    notifyListeners();
  }
}
