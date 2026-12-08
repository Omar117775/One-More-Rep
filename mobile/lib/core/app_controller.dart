import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:http/http.dart' as http;

import '../data/contract/activation_progress_contract.dart';
import '../data/contract/plan_codes_contract.dart';
import '../data/models/user.dart';
import '../data/repositories/analytics_repository.dart';
import '../data/repositories/auth_repository.dart';
import '../data/repositories/cardio_repository.dart';
import '../data/repositories/progress_repository.dart';
import '../data/repositories/train_repository.dart';
import '../features/activation/activation_repository.dart';
import '../features/checkout/checkout_repository.dart';
import '../features/onboarding/onboarding_store.dart';
import '../features/performance/performance_repository.dart';
import '../features/train/rest_timer_controller.dart';
import '../features/train/session_draft_store.dart';
import '../features/train/workout_path.dart';
import '../features/achievements/achievement_seen_store.dart';
import '../features/achievements/achievements_repository.dart';
import '../features/coach/coach_repository.dart';
import '../features/library/api_exercise_repository.dart';
import '../features/library/exercise_repository.dart';
import '../features/profile/api_profile_repository.dart';
import '../features/profile/profile_repository.dart';
import '../features/food_log/food_log_repository.dart';
import '../features/food_log/offline_nutrition.dart';
import '../features/food_log/nutrition_day_repository.dart';
import '../features/nutrition/nutrition_repository.dart';
import '../features/spartan_ai/ai_models.dart';
import '../features/spartan_ai/ai_repository.dart';
import '../features/programs/api_program_repository.dart';
import '../features/programs/custom_exercise_repository.dart';
import '../features/programs/program_repository.dart';
import '../features/records/personal_records_repository.dart';
import '../features/schedule/schedule_repository.dart';
import '../features/subscriptions/api_subscription_repository.dart';
import '../features/subscriptions/subscription_repository.dart';
import '../features/reminders/notification_gateway.dart';
import '../features/reminders/reminder_service.dart';
import '../features/reminders/reminder_store.dart';
import '../localization/app_strings.dart';
import 'api_client.dart';
import 'api_exception.dart';
import 'connectivity_service.dart';
import 'device_timezone.dart';
import 'offline/offline_store.dart';
import 'offline/outbox.dart';
import 'offline/response_cache.dart';
import 'offline/sync_service.dart';
import 'transport_stub.dart' if (dart.library.io) 'transport_io.dart';
import 'app_config.dart';
import 'locale_store.dart';
import 'token_store.dart';

/// Application-wide controller: session state, API client and repositories.
///
/// Token is persisted in secure storage ([TokenStore]) so the session
/// survives app restarts. On cold start, call [tryRestoreSession] to rehydrate.
class AppController extends ChangeNotifier {
  AppController({
    http.Client? httpClient,
    AuthRepository? auth,
    ActivationRepository? activation,
    CheckoutRepository? checkout,
    PerformanceRepository? performance,
    TrainRepository? train,
    CardioRepository? cardio,
    ProgressRepository? progress,
    AnalyticsRepository? analytics,
    ExerciseRepository? exercises,
    CustomExerciseRepository? customExercises,
    ProfileRepository? profile,
    SubscriptionRepository? subscriptions,
    ReminderService? reminders,
    ProgramRepository? programs,
    ScheduleRepository? schedule,
    PersonalRecordsRepository? personalRecords,
    CoachRepository? coaches,
    NutritionRepository? nutrition,
    FoodLogRepository? foodLog,
    NutritionDayRepository? nutritionDay,
    AchievementsRepository? achievements,
    AiRepository? ai,
    AiContextStore? aiContext,
    AiPlanRequestStore? aiPlanRequests,
    AchievementSeenStore? achievementSeen,
    SessionDraftStore? sessionDrafts,
    WorkoutPathStore? workoutPathStore,
    OnboardingStore? onboardingStore,
    LocaleStore? localeStore,
    String? initialLanguageCode,
    RestTimerService? restTimer,
    RestTimerSettings? restSettings,
    TokenStore? tokenStore,
    DeviceTimezoneProvider? deviceTimezone,
    String? baseUrl,
    ConnectivityService? connectivity,
    OfflineStore? offlineStore,
  }) : _transport = httpClient ?? createTransportClient(apiConnectTimeout),
       _tokenStore = tokenStore ?? SecureTokenStore(),
       deviceTimezone =
           deviceTimezone ?? const PlatformDeviceTimezoneProvider() {
    if (initialLanguageCode != null) _applyLocale(Locale(initialLanguageCode));
    api = ApiClient(client: _transport, baseUrl: baseUrl);
    api.languageCode = () => _locale.languageCode;
    api.wakeTimeout = apiWakeTimeout;
    this.connectivity =
        connectivity ??
        ConnectivityService(
          client: _transport,
          baseUrl: () => api.baseUrl,
          monitor: PlatformInterfaceMonitor(),
          // Same patience as every API request of this build
          // (API_TIMEOUT_SECONDS). The fixed 5 s default declared a slow but
          // reachable backend "lost" and blocked the whole app (device QA
          // 2026-11-23: busy staging answered /health in 45 s while requests
          // allow 90 s). Dead hosts are still detected fast: DNS and refused
          // fail at once, connects are capped by apiConnectTimeout.
          healthTimeout: apiRequestTimeout,
          // Cold start of a sleeping free-tier host: the first probe(s) may
          // take up to a minute; retries are silent for apiWakeGiveUpAfter.
          wakeProbeTimeout: apiWakeTimeout,
          wakeWindow: apiWakeGiveUpAfter,
        );
    api.interfaceUp = () => this.connectivity.interfaceUp;
    api.onNetworkFailure = this.connectivity.reportFailure;
    api.onReachable = this.connectivity.reportReachable;
    this.connectivity.addListener(_onConnectivityChanged);
    api.onUnauthorized = _handleUnauthorized;
    api.onActivationRequired = _handleActivationRequired;
    this.offlineStore = offlineStore ?? const PrefsOfflineStore();
    responseCache = ResponseCache(this.offlineStore);
    outbox = Outbox(this.offlineStore);
    sync = SyncService(
      outbox: outbox,
      send: _sendQueued,
      userId: () => isSignedIn ? user?.id : null,
      isOnline: () => this.connectivity.isOnline,
      canSend: () => !_userFromCache,
      connectivity: this.connectivity,
      onSynced: workoutPlansChanged,
    );
    api.cache = responseCache;
    api.cacheOwner = () => user?.id ?? _restoreOwner;
    // Also while the first health check runs: a cached copy answers at once.
    api.knownOffline = () =>
        isKnownOffline || this.connectivity.state == ConnectivityState.checking;
    api.onServedFromCache = (savedAt) {
      _cacheServes++;
      sync.noteServedFromCache(savedAt);
    };
    this.activation = activation ?? ApiActivationRepository(api);
    this.checkout = checkout ?? ApiCheckoutRepository(api);
    this.performance = performance ?? ApiPerformanceRepository(api);
    this.auth = auth ?? ApiAuthRepository(api);
    this.train = train ?? ApiTrainRepository(api);
    this.cardio = cardio ?? ApiCardioRepository(api);
    this.progress = progress ?? ApiProgressRepository(api);
    this.analytics = analytics ?? ApiAnalyticsRepository(api);
    this.exercises = exercises ?? ApiExerciseRepository(api);
    this.customExercises = customExercises ?? ApiCustomExerciseRepository(api);
    this.profile = profile ?? ApiProfileRepository(api);
    this.subscriptions = subscriptions ?? ApiSubscriptionRepository(api);
    this.reminders =
        reminders ??
        ReminderService(
          gateway: LocalNotificationGateway(),
          store: const PrefsReminderStore(),
        );
    this.reminders.loadSubscriptionEnd ??= () async =>
        (await this.subscriptions.overview()).current?.endsAt;
    this.programs = programs ?? ApiProgramRepository(api);
    this.schedule = schedule ?? ApiScheduleRepository(api);
    this.personalRecords = personalRecords ?? ApiPersonalRecordsRepository(api);
    this.coaches = coaches ?? ApiCoachRepository(api);
    this.nutrition = nutrition ?? ApiNutritionRepository(api);
    this.foodLog =
        foodLog ??
        OfflineFoodLogRepository(
          ApiFoodLogRepository(api),
          sync,
          isOffline: () => isKnownOffline,
        );
    this.nutritionDay =
        nutritionDay ??
        OfflineNutritionDayRepository(
          ApiNutritionDayRepository(api),
          sync,
          isOffline: () => isKnownOffline,
        );
    this.achievements = achievements ?? ApiAchievementsRepository(api);
    this.ai = ai ?? ApiAiRepository(api);
    this.aiContext = aiContext ?? PrefsAiContextStore();
    this.aiPlanRequests = aiPlanRequests ?? PrefsAiPlanRequestStore();
    this.achievementSeen = achievementSeen ?? PrefsAchievementSeenStore();
    this.sessionDrafts = sessionDrafts ?? PrefsSessionDraftStore();
    this.workoutPathStore = workoutPathStore ?? PrefsWorkoutPathStore();
    this.onboardingStore = onboardingStore ?? PrefsOnboardingStore();
    this.localeStore = localeStore ?? PrefsLocaleStore();
    this.restSettings = restSettings ?? RestTimerSettings();
    this.restTimer = restTimer ?? RestTimerService();
    final feedback = RestTimerFeedback(this.restSettings);
    this.restTimer.onCompleted = () => feedback.completed();
  }

  final TokenStore _tokenStore;

  /// Source of the device IANA timezone sent on registration.
  final DeviceTimezoneProvider deviceTimezone;
  bool _signingOut = false;

  final http.Client _transport;
  late final ApiClient api;

  /// Single source of truth for backend reachability; drives the global
  /// Connection Lost gate. Call `connectivity.start()` once at app start.
  late final ConnectivityService connectivity;

  /// Offline mode: per-user read cache, outbox of pending writes and the
  /// service that sends them when the connection is back.
  late final OfflineStore offlineStore;
  late final ResponseCache responseCache;
  late final Outbox outbox;
  late final SyncService sync;
  Object? _restoreOwner;

  /// True while the signed-in profile came from the cache (cold start without
  /// network). Nothing is sent from the outbox until a LIVE /auth/me of this
  /// process confirmed who the token belongs to.
  bool _userFromCache = false;
  int _cacheServes = 0;

  /// `/auth/me` plus whether the answer was live (not served from the cache).
  Future<({User user, bool live})> _fetchMe() async {
    final before = _cacheServes;
    final fresh = await auth.me();
    return (user: fresh, live: _cacheServes == before);
  }

  /// /auth/me right after sign-in or registration. [user] is not set yet, so
  /// the signed-in user is the cache owner for this call: the answer is cached
  /// and a later cold start without network can restore the session.
  Future<User> _meCachedFor(User signedIn) async {
    _restoreOwner = signedIn.id;
    try {
      final fresh = await auth.me();
      final owner = signedIn.id;
      if (owner != null && '${fresh.id}' != '$owner') {
        // Never keep a profile cached under another user's id.
        await responseCache.clearUser(owner);
      }
      return fresh;
    } finally {
      _restoreOwner = null;
    }
  }

  /// True when the app already knows the backend cannot be reached (so
  /// screens save to the phone at once instead of waiting for a timeout).
  bool get isKnownOffline {
    if (connectivity.interfaceUp == false) return true;
    return switch (connectivity.state) {
      ConnectivityState.noNetwork ||
      ConnectivityState.backendUnreachable ||
      ConnectivityState.recovering => true,
      ConnectivityState.online || ConnectivityState.checking => false,
    };
  }

  Future<void> _sendQueued(OutboxItem item) async {
    // Never send one account's queued write with another account's token.
    if (!isSignedIn || '${user?.id}' != item.userId) {
      throw const OutboxRefused();
    }
    switch (item.method) {
      case 'POST':
        await api.postWithStatus(item.path, body: item.body);
      case 'PATCH':
        await api.patch(item.path, body: item.body);
      case 'PUT':
        await api.put(item.path, body: item.body);
      case 'DELETE':
        // Undo of a meal status: the date travels as a query parameter.
        await api.delete(item.path, query: {'date': '${item.body['date']}'});
      default:
        throw ArgumentError('Unsupported queued method ${item.method}');
    }
  }

  /// Binds the offline cache owner to the token: the record is
  /// `<user id>|<token fingerprint>`, so a token that is not the one that was
  /// signed in as that user never finds that user's cache. Written (and read
  /// back) BEFORE the token is persisted. If it cannot be stored, no owner
  /// record exists and a cold start has no cache-served session.
  /// Also deletes every other user's read cache.
  Future<void> _rememberUser(User? signedIn, String? token) async {
    final id = signedIn?.id;
    await offlineStore.remove(offlineLastUserKey);
    if (id == null || token == null) return;
    final record = ownerRecord(id, token);
    await offlineStore.write(offlineLastUserKey, record);
    if (await offlineStore.read(offlineLastUserKey) != record) {
      await offlineStore.remove(offlineLastUserKey);
      return;
    }
    await responseCache.clearExcept(id);
  }

  /// The stored owner record for [id] signed in with [token].
  @visibleForTesting
  static String ownerRecord(Object id, String token) =>
      '$id|${_fingerprint(token)}';

  /// Non-reversible short fingerprint of a token (never the token itself).
  static String _fingerprint(String token) {
    var a = 0x811c9dc5;
    var b = 5381;
    for (final unit in token.codeUnits) {
      a = ((a ^ unit) * 0x01000193) & 0xffffffff;
      b = ((b * 33) ^ unit) & 0xffffffff;
    }
    return '${a.toRadixString(16)}${b.toRadixString(16)}';
  }

  late final AuthRepository auth;
  late final ActivationRepository activation;
  late final CheckoutRepository checkout;
  late final PerformanceRepository performance;
  late final TrainRepository train;
  late final CardioRepository cardio;
  late final ProgressRepository progress;
  late final AnalyticsRepository analytics;
  late final ExerciseRepository exercises;
  late final CustomExerciseRepository customExercises;
  late final ProfileRepository profile;
  late final SubscriptionRepository subscriptions;
  late final ProgramRepository programs;
  late final ScheduleRepository schedule;
  late final PersonalRecordsRepository personalRecords;
  late final CoachRepository coaches;

  /// Bumped when coach entitlements change on the server (a service code was
  /// redeemed) so open My coaches / workspace screens re-fetch.
  final ValueNotifier<int> coachRevision = ValueNotifier<int>(0);
  void coachDataChanged() => coachRevision.value++;
  late final NutritionRepository nutrition;
  late final FoodLogRepository foodLog;
  late final NutritionDayRepository nutritionDay;
  late final AchievementsRepository achievements;
  late final AiRepository ai;

  /// Local reminders scheduled on this device (no server).
  late final ReminderService reminders;
  late final AiContextStore aiContext;
  late final AiPlanRequestStore aiPlanRequests;

  /// Bumped when a Spartan AI plan was saved as a nutrition plan so the
  /// Nutrition tab re-fetches and shows it under "My plans".
  final ValueNotifier<int> nutritionRevision = ValueNotifier<int>(0);
  void nutritionPlansChanged() => nutritionRevision.value++;

  /// Bumped when a Spartan AI plan was saved as an independent workout plan
  /// so the Workout tab re-fetches and shows the Independent path.
  final ValueNotifier<int> workoutRevision = ValueNotifier<int>(0);
  void workoutPlansChanged() => workoutRevision.value++;
  late final AchievementSeenStore achievementSeen;
  late final SessionDraftStore sessionDrafts;
  late final WorkoutPathStore workoutPathStore;

  /// The ONE rest timer of the app (see [RestTimerService]) and its settings.
  late final RestTimerService restTimer;
  late final RestTimerSettings restSettings;

  late final OnboardingStore onboardingStore;
  bool? _onboardingComplete;

  /// Whether the user already saw the onboarding; null until loaded.
  bool? get onboardingComplete => _onboardingComplete;

  Future<bool> loadOnboarding() async {
    final known = _onboardingComplete;
    if (known != null) return known;
    final done = await onboardingStore.isComplete();
    _onboardingComplete ??= done;
    notifyListeners();
    return _onboardingComplete!;
  }

  /// Records that the onboarding was seen (Skip or Get Started). This is NOT
  /// activation: access is still decided by the backend after sign-in.
  Future<void> completeOnboarding() async {
    if (_onboardingComplete != true) {
      _onboardingComplete = true;
      notifyListeners();
    }
    await onboardingStore.markComplete();
  }

  User? user;

  /// True after the server rejected the token (HTTP 401); the sign-in screen
  /// explains why the user was signed out.
  bool sessionExpired = false;

  /// True after the account was deleted in this run; the sign-in screen shows
  /// a confirmation. Cleared by the next sign-in, registration or sign-out.
  bool accountDeleted = false;
  Locale _locale = defaultLocale;

  Locale get locale => _locale;

  bool get isSignedIn => user != null && api.hasToken;

  bool get isArabic => _locale.languageCode == 'ar';

  AppStrings get strings => isArabic ? AppStrings.arabic : AppStrings.english;

  late final LocaleStore localeStore;
  bool _localeChosen = false;

  /// Applies the language saved on this device (QA D19). A choice made in
  /// this run before the read completes wins.
  Future<void> loadLocale() async {
    final saved = await localeStore.read();
    if (_localeChosen || saved == null) return;
    _applyLocale(Locale(saved));
  }

  void setLocale(Locale locale) {
    _localeChosen = true;
    if (_applyLocale(locale)) {
      localeStore.write(_locale.languageCode);
      // Scheduled reminder texts follow the app language.
      unawaited(reminders.onLocaleChanged(strings));
    }
  }

  bool _applyLocale(Locale locale) {
    final next =
        supportedLocales.any((l) => l.languageCode == locale.languageCode)
        ? locale
        : defaultLocale;
    if (next == _locale) return false;
    _locale = next;
    notifyListeners();
    return true;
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
  /// Budget for reading the stored token on cold start. The first Android
  /// Keystore decrypt can take several seconds (measured 4.2 s on the QA
  /// emulator); the old 2 s budget silently signed users out (QA D7). The
  /// welcome screen stays usable meanwhile and a late restore swaps in the shell.
  static const restoreStorageTimeout = Duration(seconds: 10);

  Future<bool> tryRestoreSession() async {
    final watch = Stopwatch()..start();
    try {
      final token = await readTokenWithMigration(_tokenStore)
          .timeout(restoreStorageTimeout);
      if (kDebugMode) {
        debugPrint(
          '[auth] restore: token ${token == null ? 'absent' : 'present'} '
          'after ${watch.elapsedMilliseconds} ms',
        );
      }
      if (token == null) return false;

      api.authToken = token;
      // Offline start: /auth/me may be answered from that user's cache.
      _restoreOwner = await _readLastUser(token);
      final me = await _fetchMe();
      final fresh = me.user;
      final previous = _restoreOwner;
      _restoreOwner = null;
      if (previous != null && '$previous' != '${fresh.id}') {
        // The cache owner is not who the server says: drop that cache.
        await responseCache.clearUser(previous);
      }
      _userFromCache = !me.live;
      user = fresh;
      if (me.live) await _rememberUser(fresh, token);
      _restorePending = false;
      notifyListeners();
      unawaited(sync.userChanged());
      return true;
    } catch (error) {
      if (kDebugMode) {
        debugPrint(
          '[auth] restore failed after ${watch.elapsedMilliseconds} ms: '
          '${error.runtimeType}',
        );
      }
      // Expired/invalid token (or an outage): drop the in-memory copy. The
      // stored token is kept on an outage and restored once reachable.
      api.authToken = null;
      _restoreOwner = null;
      _userFromCache = false;
      _restorePending = error is ApiException && error.feedsConnectivity;
      return false;
    }
  }

  bool _restorePending = false;

  /// Cache owner of [token]; null unless the stored record was written for
  /// exactly this token.
  Future<Object?> _readLastUser(String token) async {
    final raw = await offlineStore.read(offlineLastUserKey);
    if (raw == null) return null;
    final cut = raw.lastIndexOf('|');
    if (cut <= 0 || raw.substring(cut + 1) != _fingerprint(token)) return null;
    return raw.substring(0, cut);
  }

  void _onConnectivityChanged() {
    if (_userFromCache &&
        connectivity.state == ConnectivityState.online &&
        isSignedIn) {
      // The profile shown at start came from the cache: confirm it live.
      unawaited(refreshUser().then<void>((_) {}, onError: (_) {}));
    }
    if (_restorePending &&
        connectivity.state == ConnectivityState.online &&
        !isSignedIn) {
      _restorePending = false;
      unawaited(tryRestoreSession());
    }
  }

  // ---------------------------------------------------------------------------
  // Activation gate (owner decision H). The backend decides; this only routes.
  // ---------------------------------------------------------------------------

  bool _activationCelebrating = false;

  /// True while a signed-in trainee must be kept on the activation screen:
  /// not activated yet, or just activated and seeing the success moment.
  bool get showsActivation =>
      isSignedIn &&
      ((user?.needsActivation ?? false) || _activationCelebrating);

  /// True right after a successful redemption until the user continues.
  bool get activationCelebrating => _activationCelebrating;

  /// The ONE handler for any 403 `activation_required` (see
  /// [ApiClient.onActivationRequired]): marks the user as not activated so the
  /// root gate swaps the shell for the activation screen.
  void _handleActivationRequired(dynamic body) {
    final current = user;
    if (current == null || current.isActivationExempt) return;
    final reported = parseActivationRequiredBody(body);
    final existing = current.activation;
    final next =
        reported ??
        (existing != null && existing.blocksAccess
            ? existing
            : ActivationInfo.none);
    user = current.withActivation(next);
    _activationCelebrating = false;
    notifyListeners();
  }

  /// Public entry for flows that detect the same condition (e.g. the Spartan
  /// AI panel): routes to the activation screen through the central path.
  void requireActivation() => _handleActivationRequired(null);

  /// Stores a fresher activation block (after a request or status fetch).
  void updateActivation(ActivationInfo info) {
    final current = user;
    if (current == null) return;
    user = current.withActivation(info);
    notifyListeners();
  }

  /// Re-reads /auth/me (e.g. after the email was verified).
  Future<User> refreshUser() async {
    final previous = user?.id;
    final me = await _fetchMe();
    final fresh = me.user;
    if (previous != null && '$previous' != '${fresh.id}') {
      // The token belongs to someone else than the cache owner: drop the old
      // owner's read cache (their queued writes stay but are never sent now).
      await responseCache.clearUser(previous);
      await _rememberUser(fresh, api.authToken);
    }
    user = fresh;
    if (me.live) {
      _userFromCache = false;
      notifyListeners();
      // A live answer confirmed the user: the queue may flush now.
      unawaited(sync.userChanged());
    } else {
      notifyListeners();
    }
    return fresh;
  }

  /// Plan details of the last successful plan-code redemption (for the
  /// success state); null for other code types.
  PlanRedeemResult? lastPlanRedeem;

  /// Redeems an activation code, sending [planId] when the user chose a plan.
  /// On success refreshes /auth/me; with [celebrate] (not yet activated) it
  /// also holds the activation screen for the success moment until
  /// [acknowledgeActivation]. Throws `ApiException` on 403/422/429.
  Future<void> redeemActivationCode(
    String code, {
    Object? planId,
    bool celebrate = true,
  }) async {
    final response = await activation.redeem(code, planId: planId);
    final reported = response.activation;
    User fresh;
    try {
      fresh = await auth.me();
    } catch (_) {
      fresh = (user ?? const User(id: null, email: '')).withActivation(
        reported ?? ActivationInfo.active,
      );
    }
    lastPlanRedeem = response.plan;
    _activationCelebrating = celebrate;
    user = fresh;
    notifyListeners();
  }

  /// The server confirmed a checkout (activated / paid): refreshes /auth/me so
  /// the backend's verdict drives access, like a code redemption. With
  /// [celebrate] (not yet activated) the activation screen holds its success
  /// moment until [acknowledgeActivation]. [serviceChanged] (a coach service
  /// purchase) makes the coach screens re-fetch. Never throws.
  Future<void> completeCheckout({
    bool celebrate = true,
    bool serviceChanged = false,
    PlanRedeemResult? result,
  }) async {
    User? fresh;
    try {
      fresh = await auth.me();
    } catch (_) {
      // Access is re-evaluated on the next request; the purchase stands.
    }
    if (serviceChanged) coachDataChanged();
    if (fresh == null) return;
    lastPlanRedeem = result;
    _activationCelebrating = celebrate && !fresh.isActivationExempt;
    user = fresh;
    notifyListeners();
  }

  /// Leaves the success moment and enters the app.
  void acknowledgeActivation() {
    if (!_activationCelebrating) return;
    _activationCelebrating = false;
    notifyListeners();
  }

  /// HTTP 401 on an authenticated request: drop the session and return the
  /// user to sign-in.
  void _handleUnauthorized() {
    if (_signingOut || (api.authToken == null && user == null)) return;
    // During a restore `user` is still null: the cache owner is the restored one.
    final expiredUser = user?.id ?? _restoreOwner;
    api.authToken = null;
    user = null;
    _userFromCache = false;
    _activationCelebrating = false;
    sessionExpired = true;
    _persistToken(null);
    // The next sign-in must never find this user's cache or owner record;
    // their queued writes stay on the phone.
    unawaited(offlineStore.remove(offlineLastUserKey));
    if (expiredUser != null) unawaited(responseCache.clearUser(expiredUser));
    notifyListeners();
    // Queued writes stay on the phone; they are not sent without a session.
    unawaited(sync.userChanged());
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
    accountDeleted = false;
    _userFromCache = false;
    await _rememberUser(result.user, result.token);
    await _persistToken(result.token);
    User fresh;
    try {
      fresh = await _meCachedFor(result.user);
    } catch (_) {
      fresh = result.user;
    }
    user = fresh;
    notifyListeners();
    unawaited(sync.userChanged());
    return fresh;
  }

  /// Public trainee registration. The server issues a token like login and
  /// reports `activation: {status: none}`; the user then lands on the
  /// activation screen through the gate.
  Future<User> register({
    required String name,
    required String email,
    required String password,
    required String passwordConfirmation,
    String? timezone,
    required bool acceptTerms,
  }) async {
    final LoginResult result;
    try {
      result = await auth.register(
        name: name,
        email: email,
        password: password,
        passwordConfirmation: passwordConfirmation,
        locale: _locale.languageCode,
        timezone: timezone,
        acceptTerms: acceptTerms,
      );
    } on ApiException catch (error) {
      // QA D2: a receive timeout means the request reached the server, which
      // may have created the account after the app gave up. Retrying the
      // registration would fail with "email taken", so try signing in once
      // with the credentials just entered; otherwise report the original error.
      if (error.networkKind != NetworkFailureKind.receiveTimeout) rethrow;
      try {
        return await signIn(email: email, password: password);
      } catch (_) {
        throw error;
      }
    }
    api.authToken = result.token;
    sessionExpired = false;
    accountDeleted = false;
    _userFromCache = false;
    await _rememberUser(result.user, result.token);
    await _persistToken(result.token);
    var fresh = result.user.activation == null
        ? result.user.withActivation(ActivationInfo.none)
        : result.user;
    try {
      fresh = await _meCachedFor(result.user);
    } catch (_) {
      // Keep the registration payload user (activation: none).
    }
    user = fresh;
    notifyListeners();
    unawaited(sync.userChanged());
    return fresh;
  }

  @override
  void dispose() {
    sync.dispose();
    connectivity
      ..removeListener(_onConnectivityChanged)
      ..dispose();
    super.dispose();
  }

  /// Signs out. Unsynced queued entries stay on the phone unless
  /// [discardUnsynced] (the user confirmed deleting them).
  Future<void> signOut({bool discardUnsynced = false}) async {
    final userId = user?.id;
    if (discardUnsynced && userId != null) await outbox.clearUser(userId);
    _signingOut = true;
    try {
      await auth.logout();
    } catch (_) {
      // Local session discard must succeed regardless of the network result.
    } finally {
      _signingOut = false;
    }
    await _discardLocalSession(userId);
  }

  /// Permanently deletes the account on the server, then clears the local
  /// session exactly like [signOut] (the server already revoked every token,
  /// so no logout call and no "session expired" message). Throws
  /// `ApiException` when the backend refuses; the session is left untouched.
  Future<void> deleteAccount({required String password}) async {
    final userId = user?.id;
    await auth.deleteAccount(password: password);
    _signingOut = true;
    try {
      await _discardLocalSession(userId, accountDeleted: true);
    } finally {
      _signingOut = false;
    }
  }

  Future<void> _discardLocalSession(
    Object? userId, {
    bool accountDeleted = false,
  }) async {
    sessionExpired = false;
    api.authToken = null;
    await _persistToken(null);
    // Explicit sign-out only: unsent drafts of this user are purged. The 401
    // path (_handleUnauthorized) deliberately keeps them.
    if (userId != null) await sessionDrafts.clearForUser(userId);
    // Privacy: this user's read cache goes with the session. Unsynced queued
    // writes stay on the phone (sent after the next sign-in) unless the
    // account itself was deleted.
    if (userId != null) {
      await responseCache.clearUser(userId);
      if (accountDeleted) await outbox.clearUser(userId);
    }
    await offlineStore.remove(offlineLastUserKey);
    _userFromCache = false;
    restTimer.clear();
    _activationCelebrating = false;
    await aiContext.write(AiChatContext.empty);
    // Nothing keeps firing for a signed-out or deleted account.
    await reminders.onSignedOut();
    await aiPlanRequests.clearAll();
    user = null;
    this.accountDeleted = accountDeleted;
    notifyListeners();
    unawaited(sync.userChanged());
  }
}
