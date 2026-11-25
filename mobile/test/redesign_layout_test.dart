import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/app.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/data/models/analytics_summary.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/data/models/cardio_entry.dart';
import 'package:mobile/data/models/progress_entry.dart';
import 'package:mobile/features/achievements/achievement.dart';
import 'package:mobile/features/achievements/achievements_repository.dart';
import 'package:mobile/features/achievements/achievements_screen.dart';
import 'package:mobile/features/achievements/new_badge_banner.dart';
import 'package:mobile/features/cardio/cardio_form_screen.dart';
import 'package:mobile/features/cardio/cardio_screen.dart';
import 'package:mobile/features/cardio/cardio_view_model.dart';
import 'package:mobile/features/coach/coach_repository.dart';
import 'package:mobile/features/coach/coach_screen.dart';
import 'package:mobile/features/coach/coach_workspace_screen.dart';
import 'package:mobile/features/library/api_exercise_repository.dart';
import 'package:mobile/features/library/exercise.dart';
import 'package:mobile/features/library/exercise_detail_screen.dart';
import 'package:mobile/features/library/exercise_repository.dart';
import 'package:mobile/features/library/library_screen.dart';
import 'package:mobile/features/nutrition/nutrition.dart';
import 'package:mobile/features/nutrition/nutrition_builder_screen.dart';
import 'package:mobile/features/nutrition/nutrition_detail_screen.dart';
import 'package:mobile/features/nutrition/nutrition_draft.dart';
import 'package:mobile/features/nutrition/nutrition_repository.dart';
import 'package:mobile/features/nutrition/nutrition_screen.dart';
import 'package:mobile/features/progress/progress_form_screen.dart';
import 'package:mobile/features/progress/progress_screen.dart';
import 'package:mobile/features/progress/progress_view_model.dart';
import 'package:mobile/features/records/personal_records_screen.dart';
import 'package:mobile/features/schedule/schedule_entry.dart';
import 'package:mobile/features/schedule/schedule_screen.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/auth/forgot_password_screen.dart';
import 'package:mobile/features/auth/onboarding_screen.dart';
import 'package:mobile/features/auth/sign_in_screen.dart';
import 'package:mobile/features/coach/coach_service_plans_screen.dart';
import 'package:mobile/features/coach/coach_models.dart';
import 'package:mobile/features/home/home_screen.dart';
import 'package:mobile/features/profile/profile.dart';
import 'package:mobile/features/profile/profile_edit_screen.dart';
import 'package:mobile/features/profile/profile_repository.dart';
import 'package:mobile/features/profile/profile_screen.dart';
import 'package:mobile/features/profile/profile_view_model.dart';
import 'package:mobile/features/records/personal_record.dart';
import 'package:mobile/features/settings/settings_screen.dart';
import 'package:mobile/features/shell/spartan_ai_screen.dart';
import 'package:mobile/features/spartan_ai/ai_models.dart';
import 'package:mobile/core/api_exception.dart' show ApiException;
import 'package:mobile/features/subscriptions/payments_screen.dart';
import 'package:mobile/features/subscriptions/receipts_screen.dart';
import 'package:mobile/features/subscriptions/subscription.dart';
import 'package:mobile/features/subscriptions/subscriptions_screen.dart';
import 'package:mobile/features/subscriptions/subscriptions_view_model.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fake_ai_repository.dart';
import 'fake_auth_repository.dart';
import 'fake_program_repository.dart';
import 'fake_subscription_repository.dart';
import 'fakes.dart';

import 'package:mobile/features/programs/custom_exercise_repository.dart';
import 'package:mobile/features/programs/my_exercises_screen.dart';
import 'package:mobile/features/programs/program_builder_screen.dart';
import 'package:mobile/features/programs/program_detail_screen.dart';
import 'package:mobile/features/programs/programs_screen.dart';
import 'package:mobile/features/programs/workout_program.dart';
import 'package:mobile/features/train/assignment_detail_screen.dart';
import 'package:mobile/features/train/session_history_screen.dart';
import 'package:mobile/features/train/session_log_screen.dart';
import 'package:mobile/features/train/train_screen.dart';
import 'package:mobile/features/train/workout_path.dart';
import 'package:mobile/features/train/workout_path_views.dart';

import 'workout_fixtures.dart';

/// Layout guard for the P3b redesigned screens: each renders without
/// overflow at 320x640 and text scale 1.3, in English (LTR) and Arabic (RTL).

class _Profile implements ProfileRepository {
  @override
  Future<TraineeProfile> profile() async => TraineeProfile(
    displayName: 'Leonidas of Sparta With A Long Name',
    handle: 'leonidas@example.com',
    joinedOn: DateTime.utc(2026, 1, 5),
    ageYears: 31,
    heightCm: 180,
    weightKg: 84.2,
    sessionsCompleted: 42,
    currentStreakDays: 5,
    volume30dKg: 12400,
    weeklyGoalSessions: 4,
    weeklyDoneSessions: 3,
    goals: const ['Squat 200 kg'],
    locale: 'en',
    timezone: 'Africa/Cairo',
    heightCmExact: 180,
  );

  @override
  Future<TraineeProfile> update(Map<String, Object?> fields) => profile();
}

final _summary = AnalyticsSummary.fromJson({
  'from': '2026-04-21',
  'to': '2026-05-21',
  'workouts': {
    'has_data': true,
    'sessions': 4,
    'completed_sessions': 3,
    'sets': 12,
    'reps': 110,
    'volume_kg': '1230.5',
    'weekly': [
      {'week_start': '2026-04-27', 'volume_kg': '600.0', 'sessions': 2},
      {'week_start': '2026-05-04', 'volume_kg': '630.5', 'sessions': 2},
    ],
  },
  'cardio': {
    'has_data': true,
    'sessions': 2,
    'duration_seconds': 5400,
    'weekly': [],
  },
  'body': {
    'has_data': true,
    'series': [
      {'id': 1, 'measured_on': '2026-05-01', 'weight_kg': '84.2'},
    ],
  },
});

// ---- P3b batch 2 fixtures ------------------------------------------------

Map<String, dynamic> _totals(num kcal) => {
  'kcal': kcal,
  'protein_g': 180,
  'carbs_g': '240.5',
  'fat_g': 70,
  'item_count': 2,
};

Map<String, dynamic> _planJson(
  int id,
  String source, {
  bool tree = true,
  Object? coachId,
}) => {
  'id': id,
  'source': source,
  'coach_id': coachId,
  'title': 'High protein cutting phase with a very long plan title',
  'notes': 'Eat slowly, hydrate, and keep the weekly average on target.',
  'is_active': true,
  'starts_on': '2026-11-01',
  'ends_on': null,
  'totals': _totals(2450),
  if (tree)
    'days': [
      for (final dow in <int?>[null, 1, 2])
        {
          'id': 5 + (dow ?? 0),
          'day_of_week': dow,
          'totals': _totals(2450),
          'meals': [
            {
              'id': 7,
              'name': 'Breakfast with a long descriptive meal name',
              'meal_time': '08:30:00',
              'sort_order': 0,
              'notes': null,
              'totals': _totals(650),
              'items': [
                for (final n in ['Rolled oats with skimmed milk', 'Eggs'])
                  {
                    'id': 1,
                    'food_name': n,
                    'quantity': '80.50',
                    'unit': 'g',
                    'kcal': '300.25',
                    'protein_g': 10,
                    'carbs_g': '50.5',
                    'fat_g': 5,
                    'sort_order': 0,
                  },
              ],
            },
          ],
        },
    ],
};

class _NutritionRepo implements NutritionRepository {
  _NutritionRepo({this.fail = false});

  final bool fail;
  final List<NutritionPlan> items = [
    NutritionPlan.fromJson(_planJson(1, 'trainee', tree: false)),
    NutritionPlan.fromJson(_planJson(2, 'coach', tree: false, coachId: 9)),
  ];

  @override
  Future<List<NutritionPlan>> plans() async {
    if (fail) throw const ApiException.server(message: 'boom');
    return items;
  }

  @override
  Future<NutritionPlan> plan(Object? id) async => NutritionPlan.fromJson(
    _planJson(int.parse('$id'), int.parse('$id') == 1 ? 'trainee' : 'coach'),
  );

  @override
  Future<NutritionPlan> create(NutritionPlanDraft draft) async => items.first;

  @override
  Future<NutritionPlan> update(Object? id, NutritionPlanDraft draft) async =>
      items.first;

  @override
  Future<void> delete(Object? id) async {}
}

class _Coaches implements CoachRepository {
  @override
  Future<List<CoachRelationship>> relationships() async => [
    CoachRelationship.fromJson({
      'id': 1,
      'coach_id': 9,
      'status': 'active',
      'relationship_type': 'primary',
      'coach': {
        'id': 9,
        'name': 'Coach Alexandros of Macedon',
        'display_name': 'Coach Alexandros of Macedon',
      },
      'services': [
        for (final svc in ['workout', 'nutrition'])
          {
            'id': 1,
            'service': svc,
            'starts_at': '2026-01-01T00:00:00Z',
            'ends_at': '2027-03-12T00:00:00Z',
            'is_active': true,
          },
      ],
    }),
    CoachRelationship.fromJson({
      'id': 2,
      'coach_id': 4,
      'status': 'ended',
      'coach': {'id': 4, 'name': 'Previous Coach'},
    }),
  ];

  @override
  Future<CoachInfo> coach(Object? id) async =>
      throw const ApiException.server(message: 'nf', statusCode: 404);

  @override
  Future<CoachWorkspace> workspace(Object? coachId) async =>
      CoachWorkspace.fromJson({
        'data': {
          'coach': {'id': 9, 'name': 'Coach Alexandros of Macedon'},
          'relationship_id': 1,
          'services': [
            for (final svc in ['workout', 'nutrition'])
              {
                'id': 1,
                'service': svc,
                'starts_at': '2026-01-01T00:00:00Z',
                'ends_at': null,
                'is_active': true,
              },
          ],
          'programs': [
            {
              'id': 101,
              'workout_program_id': 1,
              'status': 'active',
              'program': {
                'id': 1,
                'name': 'Hypertrophy block with a long program name',
                'owner_type': 'coach',
                'coach_id': 9,
                'is_active': true,
                'days': <dynamic>[],
              },
            },
          ],
          'nutrition': {'status': 'available', 'plan': _planJson(2, 'coach')},
        },
      });
}

class _Achievements implements AchievementsRepository {
  @override
  Future<AchievementOverview> overview() async => AchievementOverview.fromJson({
    'earned': [
      {
        'key': 'first_workout',
        'type': 'completed_workouts',
        'target': 1,
        'earned_at': '2026-10-20T10:00:00+00:00',
      },
    ],
    'locked': [
      {
        'key': 'workouts_10',
        'type': 'completed_workouts',
        'target': 10,
        'progress': {'current': 3, 'target': 10},
      },
      {
        'key': 'streak_4_weeks',
        'type': 'weekly_streak',
        'target': 4,
        'progress': {'current': 2, 'target': 4},
      },
    ],
    'streak': {'current_weeks': 2, 'best_weeks': 3, 'target_weeks': 4},
    'warrior_state': {
      'state': 'ready',
      'signals': {
        'trained_today': false,
        'milestones_last_24h': <String>[],
        'days_since_last_workout': 1,
      },
      'timezone': 'UTC',
      'today': '2026-11-01',
    },
  });
}

Exercise _exercise() => parseExercise({
  'id': 7,
  'name': 'Barbell Bent-Over Row With A Long Name',
  'muscle_group': 'back',
  'equipment': 'barbell',
  'metric_type': 'weight_reps',
  'description': 'A horizontal pull that builds the whole back.',
  'primary_muscles': ['lats', 'upper_back'],
  'secondary_muscles': ['biceps'],
  'difficulty': 'intermediate',
  'instructions': '1. Hinge at the hips.\n2. Row to the navel.',
  'common_mistakes': ['Rounding the back'],
  'safety_notes': ['Keep a neutral spine'],
  'image_url': null,
  'image_credit': 'CC-BY Studio',
  'video_url': 'https://example.com/row',
  'content_status': 'draft',
  'categories': [
    {'slug': 'back', 'name': 'Back'},
  ],
});

class _Exercises implements ExerciseRepository {
  @override
  Future<List<Exercise>> exercises({
    String? category,
    ExerciseDifficulty? difficulty,
    String? query,
  }) async => [_exercise()];

  @override
  Future<Exercise> exercise(String id) async => _exercise();

  @override
  Future<List<ExerciseCategory>> categories() async => const [
    ExerciseCategory(slug: 'back', name: 'Back'),
    ExerciseCategory(slug: 'legs', name: 'Legs'),
  ];
}

final _scheduleEntries = [
  ScheduleEntry(
    id: 1,
    date: DateTime.now(),
    status: ScheduleStatus.scheduled,
    assignmentId: 1,
    dayName: 'Push day with a long name',
  ),
  ScheduleEntry(
    id: 2,
    date: DateTime.now().add(const Duration(days: 1)),
    status: ScheduleStatus.restDay,
  ),
];

final _progressEntries = [
  for (var i = 0; i < 4; i++)
    ProgressEntry(
      id: i + 1,
      weightKg: 84.2 - i,
      bodyFatPercentage: 14.5,
      waistCm: 82,
      chestCm: 104,
      armCm: 38,
      measuredOn: DateTime.utc(2026, 10, 28 - i * 7),
    ),
];

final _cardioEntries = [
  CardioEntry(
    id: 1,
    activityType: 'running',
    durationSeconds: 1800,
    distanceKm: 5.2,
    averageHeartRate: 150,
    performedAt: DateTime.utc(2026, 10, 30, 7),
  ),
];

AppController _controller({
  required bool arabic,
  FakeSubscriptionRepository? subs,
  FakeAiRepository? ai,
}) {
  final controller = AppController(
    initialLanguageCode: 'en',
    ai: ai,
    tokenStore: MemoryTokenStore(),
    auth: FakeAuthRepository(),
    train: FakeTrainRepository(assignmentsToReturn: [testAssignment()]),
    analytics: FakeAnalyticsRepository(summary: _summary),
    cardio: FakeCardioRepository(entriesToReturn: _cardioEntries),
    progress: FakeProgressRepository(entriesToReturn: _progressEntries),
    profile: _Profile(),
    subscriptions: subs ?? FakeSubscriptionRepository(),
    nutrition: _NutritionRepo(),
    coaches: _Coaches(),
    achievements: _Achievements(),
    exercises: _Exercises(),
    schedule: FakeScheduleRepository(entries: _scheduleEntries),
    personalRecords: FakePersonalRecordsRepository([
      PersonalRecord(
        id: 1,
        exerciseId: 5,
        exerciseName: 'Barbell Back Squat',
        type: PersonalRecordType.maxWeight,
        value: 140,
        achievedAt: DateTime.utc(2026, 10, 1),
      ),
    ]),
  );
  controller.api.authToken = 'test-token';
  controller.user = testUser();
  if (arabic) controller.setLocale(const Locale('ar'));
  return controller;
}

/// Fails with the full Flutter diagnostics (offending widget included).
/// Drags the page list until [target] sits in the upper part of the viewport.
Future<void> _dragInto(WidgetTester tester, Finder target) async {
  for (var i = 0; i < 40; i++) {
    final dy = tester.getCenter(target).dy;
    if (dy > 90 && dy < 380) return;
    await tester.drag(
      find.byType(ListView).first,
      Offset(0, dy >= 380 ? -150 : 150),
    );
    await tester.pump(const Duration(milliseconds: 200));
  }
}

void _expectClean(WidgetTester tester) {
  final error = tester.takeException();
  expect(
    error,
    isNull,
    reason: error is FlutterError ? error.toStringDeep() : '$error',
  );
}

Widget _host(AppController controller, Widget child) => AppScope(
  controller: controller,
  child: ListenableBuilder(
    listenable: controller,
    builder: (context, _) => MaterialApp(
      theme: buildAppTheme(),
      locale: controller.locale,
      home: Directionality(
        textDirection: controller.isArabic
            ? TextDirection.rtl
            : TextDirection.ltr,
        child: AppStringsScope(strings: controller.strings, child: child),
      ),
    ),
  ),
);

Receipt _receipt() => Receipt.fromJson({
  'id': 9,
  'number': 'R-2026-0009',
  'payment_id': 2,
  'issued_at': '2026-10-31T09:00:00+00:00',
  'plan_name': 'Monthly premium coaching plan',
  'currency': 'EGP',
  'lines': [
    {'kind': 'price', 'description': 'Monthly', 'amount_minor': 65000},
    {'kind': 'discount', 'description': 'Discount', 'amount_minor': -5000},
  ],
  'total_minor': 60000,
});

WorkoutProgram _longCoachPlan() => fakeProgram(
  id: 20,
  name: 'Hypertrophy Block With A Very Long Coach Plan Name',
  ownerType: 'coach',
  coachId: 5,
  assignmentId: 201,
  exercises: [
    fakeProgramExercise(
      id: 1,
      name: 'Incline Dumbbell Bench Press With Slow Eccentric',
      weight: 22.5,
    ),
    fakeProgramExercise(id: 2, name: 'Cable Row', repsMax: 15),
  ],
);

WorkoutProgram _longPersonalPlan() => fakeProgram(
  id: 10,
  name: 'My Personal Strength And Conditioning Plan For The Season',
  assignmentId: 77,
  exercises: [
    fakeProgramExercise(
      id: 3,
      name: 'Barbell Back Squat With Pause At The Bottom',
      weight: 100,
    ),
  ],
);

WorkoutHarness _workoutHarness(bool arabic, WorkoutPath? stored) =>
    workoutHarness(
      coach: [_longCoachPlan()],
      own: [_longPersonalPlan()],
      relationships: [activeCoach(name: 'Coach Alexandros of Macedon')],
      storedPath: stored,
      arabic: arabic,
      sessions: [
        sessionFor(201, startedAt: '2026-05-21T10:00:00Z'),
        sessionFor(77, startedAt: '2026-05-22T10:00:00Z'),
        sessionFor(77, id: 'second', startedAt: '2026-05-23T10:00:00Z'),
      ],
      records: [
        PersonalRecord(
          id: 1,
          exerciseId: 5,
          exerciseName: 'Barbell Back Squat',
          type: PersonalRecordType.maxWeight,
          value: 140,
          sessionId: 'session-77',
        ),
      ],
    );

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en');
    await initializeDateFormatting('ar');
  });

  setUp(() => SharedPreferences.setMockInitialValues({}));

  final screens = <String, Widget Function(AppController controller)>{
    'onboarding': (_) => OnboardingScreen(onFinish: () {}),
    'sign in': (_) => const SignInScreen(),
    'forgot password': (_) => ForgotPasswordScreen(onBackToSignIn: () {}),
    'settings': (_) => const SettingsScreen(),
    'profile': (_) => const ProfileScreen(),
    'profile edit': (c) {
      final vm = ProfileViewModel(repository: c.profile);
      return _EditHost(viewModel: vm);
    },
    'subscriptions': (_) => const SubscriptionsScreen(),
    'payments': (c) => PaymentsScreen(
      viewModel: SubscriptionsViewModel(
        repository: c.subscriptions,
        coaches: c.coaches,
      )..load(),
    ),
    'receipt detail': (c) =>
        ReceiptDetailScreen(receipt: _receipt(), repository: c.subscriptions),
    'service plans': (_) => const _ServicePlansHost(),
    'nutrition plans': (c) =>
        NutritionScreen(repository: c.nutrition, coaches: c.coaches),
    'nutrition plans (error)': (c) => NutritionScreen(
      repository: _NutritionRepo(fail: true),
      coaches: c.coaches,
    ),
    'nutrition plan detail (own)': (c) => NutritionPlanDetailScreen(
      plan: NutritionPlan.fromJson(_planJson(1, 'trainee')),
      repository: c.nutrition,
    ),
    'nutrition plan detail (coach)': (c) => NutritionPlanDetailScreen(
      plan: NutritionPlan.fromJson(_planJson(2, 'coach', coachId: 9)),
      repository: c.nutrition,
      coachName: 'Coach Alexandros of Macedon',
    ),
    'nutrition builder (new)': (c) =>
        NutritionBuilderScreen(repository: c.nutrition),
    'nutrition builder (edit)': (c) => NutritionBuilderScreen(
      repository: c.nutrition,
      existing: NutritionPlan.fromJson(_planJson(1, 'trainee')),
    ),
    'library': (c) => LibraryScreen(repository: c.exercises),
    'exercise detail': (c) =>
        ExerciseDetailScreen(exercise: _exercise(), repository: c.exercises),
    'exercise detail (fetch)': (c) =>
        ExerciseDetailScreen(exerciseId: '7', repository: c.exercises),
    'my coaches': (c) => CoachScreen(coaches: c.coaches),
    'coach workspace': (c) => CoachWorkspaceScreen(
      coachId: 9,
      title: 'Coach Alexandros of Macedon',
      coaches: c.coaches,
    ),
    'achievements': (c) => AchievementsScreen(repository: c.achievements),
    'new badge banner': (_) => Scaffold(
      body: SafeArea(
        child: NewBadgeBanner(
          badgeKeys: const ['first_workout', 'workouts_10'],
          onDismiss: () {},
          onOpen: () {},
        ),
      ),
    ),
    'progress': (_) => const ProgressScreen(),
    'progress form': (c) => ProgressFormScreen(
      viewModel: ProgressViewModel(
        progressRepo: c.progress,
        analyticsRepo: c.analytics,
      ),
    ),
    'progress form (edit)': (c) => ProgressFormScreen(
      viewModel: ProgressViewModel(
        progressRepo: c.progress,
        analyticsRepo: c.analytics,
      ),
      entry: _progressEntries.first,
    ),
    'cardio': (_) => const CardioScreen(),
    'cardio form': (c) =>
        CardioFormScreen(viewModel: CardioViewModel(repo: c.cardio)),
    'cardio form (edit)': (c) => CardioFormScreen(
      viewModel: CardioViewModel(repo: c.cardio),
      entry: _cardioEntries.first,
    ),
    'personal records': (c) =>
        PersonalRecordsScreen(repository: c.personalRecords),
    'schedule': (c) => ScheduleScreen(repository: c.schedule),
  };

  for (final arabic in [false, true]) {
    final lang = arabic ? 'ar/RTL' : 'en/LTR';
    for (final entry in screens.entries) {
      testWidgets('${entry.key} fits 320x640 at 1.3 text ($lang)', (
        tester,
      ) async {
        tester.view.physicalSize = const Size(320, 640);
        tester.view.devicePixelRatio = 1.0;
        tester.platformDispatcher.textScaleFactorTestValue = 1.3;
        addTearDown(tester.view.resetPhysicalSize);
        addTearDown(tester.view.resetDevicePixelRatio);
        addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);

        final subs = FakeSubscriptionRepository(
          overview: sampleOverview(hasAccess: true, currentStatus: 'active'),
        )..receiptsToReturn = [_receipt()];
        final controller = _controller(arabic: arabic, subs: subs);
        await tester.pumpWidget(_host(controller, entry.value(controller)));
        await tester.pump();
        await tester.pump(const Duration(milliseconds: 800));
        await tester.pump(const Duration(milliseconds: 800));
        _expectClean(tester);
      });
    }

    // ---- P4: Workout tab and workout screens -------------------------------
    final workoutScreens = <String, (WorkoutHarness, Widget) Function(bool)>{
      'workout tab (coach path)': (ar) {
        final h = _workoutHarness(ar, WorkoutPath.coach);
        return (h, const TrainScreen());
      },
      'workout tab (personal path)': (ar) {
        final h = _workoutHarness(ar, WorkoutPath.personal);
        return (h, const TrainScreen());
      },
      'workout tab (no coach)': (ar) {
        final h = workoutHarness(
          own: [_longPersonalPlan()],
          storedPath: WorkoutPath.coach,
          arabic: ar,
        );
        return (h, const TrainScreen());
      },
      'workout tab (empty independent)': (ar) {
        final h = workoutHarness(storedPath: WorkoutPath.personal, arabic: ar);
        return (h, const TrainScreen());
      },
      'workout history (coach)': (ar) => (
        _workoutHarness(ar, null),
        const SessionHistoryScreen(path: WorkoutPath.coach),
      ),
      'workout history (personal)': (ar) => (
        _workoutHarness(ar, null),
        const SessionHistoryScreen(path: WorkoutPath.personal),
      ),
      'assignment detail': (ar) {
        final h = _workoutHarness(ar, null);
        return (
          h,
          AssignmentDetailScreen(assignment: _longCoachPlan().assignment!),
        );
      },
      'program detail (personal)': (ar) {
        final h = _workoutHarness(ar, null);
        return (
          h,
          ProgramDetailScreen(
            program: _longPersonalPlan(),
            repository: h.programs,
          ),
        );
      },
      'program detail (coach)': (ar) {
        final h = _workoutHarness(ar, null);
        return (
          h,
          ProgramDetailScreen(
            program: _longCoachPlan(),
            repository: h.programs,
          ),
        );
      },
      'programs': (ar) {
        final h = _workoutHarness(ar, null);
        return (
          h,
          ProgramsScreen(repository: h.programs, coaches: h.controller.coaches),
        );
      },
      'session log (new)': (ar) {
        final h = _workoutHarness(ar, null);
        final plan = _longPersonalPlan();
        return (
          h,
          SessionLogScreen(assignment: plan.assignment, day: plan.days.first),
        );
      },
    };

    for (final entry in workoutScreens.entries) {
      testWidgets('${entry.key} fits 320x640 at 1.3 text ($lang)', (
        tester,
      ) async {
        tester.view.physicalSize = const Size(320, 640);
        tester.view.devicePixelRatio = 1.0;
        tester.platformDispatcher.textScaleFactorTestValue = 1.3;
        addTearDown(tester.view.resetPhysicalSize);
        addTearDown(tester.view.resetDevicePixelRatio);
        addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);

        final (harness, screen) = entry.value(arabic);
        await tester.pumpWidget(_host(harness.controller, screen));
        await tester.pump();
        await tester.pump(const Duration(milliseconds: 800));
        await tester.pump(const Duration(milliseconds: 800));
        _expectClean(tester);

        // Scroll the page to the end so every section is laid out.
        final scrollables = find.byType(Scrollable);
        if (scrollables.evaluate().isNotEmpty) {
          for (var i = 0; i < 8; i++) {
            await tester.drag(scrollables.first, const Offset(0, -500));
            await tester.pump(const Duration(milliseconds: 300));
          }
          _expectClean(tester);
        }
      });
    }

    testWidgets('independent builder fits 320x640 at 1.3 text ($lang)', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(320, 640);
      tester.view.devicePixelRatio = 1.0;
      tester.platformDispatcher.textScaleFactorTestValue = 1.3;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);

      final h = _workoutHarness(arabic, null);
      final plan = fakeProgram(
        exercises: [
          fakeProgramExercise(
            id: 3,
            name: 'Barbell Back Squat With Pause At The Bottom',
            weight: 100,
            notes: 'Keep the chest up and brace before every single rep',
          ),
          fakeProgramExercise(
            id: 4,
            name: 'Retired Custom Cable Crossover Variation',
            retired: true,
            custom: true,
          ),
        ],
      );
      await tester.pumpWidget(
        _host(
          h.controller,
          ProgramBuilderScreen(
            repository: h.programs,
            existing: plan,
            exercises: _Exercises(),
          ),
        ),
      );
      await tester.pump(const Duration(milliseconds: 800));
      _expectClean(tester);

      // Open the first card's editor and scroll through the page.
      await _dragInto(tester, find.textContaining('Barbell Back Squat'));
      await tester.tap(find.textContaining('Barbell Back Squat'));
      await tester.pump(const Duration(milliseconds: 400));
      for (var i = 0; i < 6; i++) {
        await tester.drag(find.byType(Scrollable).first, const Offset(0, -300));
        await tester.pump(const Duration(milliseconds: 300));
      }
      _expectClean(tester);

      // The "+" sheet and the manual exercise form.
      await tester.ensureVisible(find.byKey(const ValueKey('add-exercise-0')));
      await tester.tap(find.byKey(const ValueKey('add-exercise-0')));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 600));
      _expectClean(tester);
      await tester.tap(find.byKey(const ValueKey('add-manual')));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 600));
      _expectClean(tester);
      await tester.ensureVisible(find.byKey(const ValueKey('manual-submit')));
      await tester.tap(find.byKey(const ValueKey('manual-submit')));
      await tester.pump(const Duration(milliseconds: 400));
      _expectClean(tester);
    });

    testWidgets('my exercises fits 320x640 at 1.3 text ($lang)', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(320, 640);
      tester.view.devicePixelRatio = 1.0;
      tester.platformDispatcher.textScaleFactorTestValue = 1.3;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);

      final h = _workoutHarness(arabic, null);
      await tester.pumpWidget(
        _host(
          h.controller,
          MyExercisesScreen(
            repository: FakeCustomExerciseRepository(const [
              CustomExercise(
                id: 1,
                name: 'Single Arm Landmine Press With A Long Name',
                metricType: 'distance_duration',
                equipment: 'Landmine attachment and a loaded barbell',
              ),
              CustomExercise(id: 2, name: 'Retired Move', isRetired: true),
            ]),
          ),
        ),
      );
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 800));
      _expectClean(tester);
      await tester.tap(find.byKey(const ValueKey('create-custom-exercise')));
      await tester.pump(const Duration(milliseconds: 600));
      _expectClean(tester);
    });

    testWidgets('workout tab path switch fits 320x640 at 1.3 text ($lang)', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(320, 640);
      tester.view.devicePixelRatio = 1.0;
      tester.platformDispatcher.textScaleFactorTestValue = 1.3;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);

      final h = _workoutHarness(arabic, WorkoutPath.coach);
      await tester.pumpWidget(_host(h.controller, const TrainScreen()));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 800));
      _expectClean(tester);
      await tester.tap(find.text(h.controller.strings.workoutPathPersonal));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 800));
      _expectClean(tester);
      expect(find.byType(PersonalPathView), findsOneWidget);
    });

    testWidgets('reduced motion renders the workout tab ($lang)', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(320, 640);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      final h = _workoutHarness(arabic, WorkoutPath.personal);
      await tester.pumpWidget(
        _host(
          h.controller,
          MediaQuery(
            data: MediaQueryData.fromView(tester.view)
                .copyWith(disableAnimations: true),
            child: const TrainScreen(),
          ),
        ),
      );
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 800));
      _expectClean(tester);
      expect(tester.hasRunningAnimations, isFalse);
    });

    testWidgets('home dashboard fits 320x640 at 1.3 text ($lang)', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(320, 640);
      tester.view.devicePixelRatio = 1.0;
      tester.platformDispatcher.textScaleFactorTestValue = 1.3;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);

      final controller = _controller(arabic: arabic);
      await tester.pumpWidget(OneMoreRepApp(controller: controller));
      await tester.pump(const Duration(milliseconds: 120));
      await tester.pump(const Duration(milliseconds: 700));
      await tester.pump(const Duration(milliseconds: 700));
      expect(tester.takeException(), isNull);
      expect(find.byType(HomeScreen), findsOneWidget);

      // Scroll the whole dashboard so every section is laid out.
      final scrollable = find.byType(Scrollable).first;
      await tester.scrollUntilVisible(
        find.textContaining('Barbell Back Squat'),
        200,
        scrollable: scrollable,
      );
      expect(tester.takeException(), isNull);
      for (var i = 0; i < 6; i++) {
        await tester.drag(scrollable, const Offset(0, -400));
        await tester.pump(const Duration(milliseconds: 300));
      }
      expect(tester.takeException(), isNull);
    });

    testWidgets('reduced motion renders sign in and home ($lang)', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(320, 640);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      final controller = _controller(arabic: arabic);
      await tester.pumpWidget(
        _host(
          controller,
          MediaQuery(
            data: MediaQueryData.fromView(tester.view)
                .copyWith(disableAnimations: true),
            child: const SignInScreen(),
          ),
        ),
      );
      await tester.pump();
      expect(tester.takeException(), isNull);
      expect(find.text(controller.strings.accountAccessTitle), findsOneWidget);
    });

    // ---- Spartan AI ------------------------------------------------------

    FakeAiRepository richAi() {
      final ai = FakeAiRepository()
        ..conversationList = const [
          AiConversation(
            id: 9,
            title: 'A very long conversation title about training splits',
          ),
        ];
      ai.details['9'] = AiConversationDetail(
        conversation: const AiConversation(id: 9, title: 'Rich'),
        messages: [
          AiMessage.fromJson({
            'id': 1,
            'role': 'user',
            'kind': 'text',
            'content': 'Plan a very long request about building muscle safely',
          }),
          aiTextReply(
            'Aim for progressive overload and sleep well. ' * 4,
            id: 2,
          ),
          aiRefusalReply(id: 3),
          aiPlanReply('workout_plan', id: 4),
          aiPlanReply('nutrition_plan', id: 5),
        ],
      );
      return ai;
    }

    testWidgets('spartan ai chat fits 320x640 at 1.3 text ($lang)', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(320, 640);
      tester.view.devicePixelRatio = 1.0;
      tester.platformDispatcher.textScaleFactorTestValue = 1.3;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);

      final controller = _controller(arabic: arabic, ai: richAi());
      await tester.pumpWidget(_host(controller, const SpartanAiScreen()));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 300));
      _expectClean(tester); // empty state with suggestions

      await tester.tap(find.byKey(const ValueKey('ai-history')));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 500));
      await tester.pump(const Duration(milliseconds: 500));
      _expectClean(tester); // history sheet
      await tester.tap(find.byKey(const ValueKey('ai-conversation-9')));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 600));
      await tester.pump(const Duration(milliseconds: 600));
      _expectClean(tester); // all message kinds

      for (final key in ['ai-day-1', 'ai-nutrition-day-0']) {
        final tile = find.byKey(ValueKey(key));
        await tester.dragUntilVisible(
          tile,
          find.byType(ListView).first,
          const Offset(0, -150),
        );
        await tester.pump();
        await tester.tap(tile);
        await tester.pump(const Duration(milliseconds: 400));
        _expectClean(tester);
      }
      _expectClean(tester);

      await tester.ensureVisible(find.byKey(const ValueKey('ai-context-chip')));
      await tester.pump();
      await tester.tap(find.byKey(const ValueKey('ai-context-chip')));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 500));
      await tester.pump(const Duration(milliseconds: 500));
      _expectClean(tester); // context sheet
    });

    testWidgets('spartan ai confirm sheet fits 320x640 at 1.3 ($lang)', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(320, 640);
      tester.view.devicePixelRatio = 1.0;
      tester.platformDispatcher.textScaleFactorTestValue = 1.3;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);

      final ai = FakeAiRepository()..replies.add(aiPlanReply('workout_plan'));
      final controller = _controller(arabic: arabic, ai: ai);
      await tester.pumpWidget(_host(controller, const SpartanAiScreen()));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 300));
      await tester.enterText(find.byKey(const ValueKey('ai-input')), 'plan');
      await tester.pump();
      await tester.tap(find.byKey(const ValueKey('ai-send')));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 600));
      _expectClean(tester);
      final action = find.byKey(const ValueKey('ai-plan-action'));
      await tester.dragUntilVisible(
        action,
        find.byType(ListView).first,
        const Offset(0, -150),
      );
      await tester.pump();
      await tester.tap(action);
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 500));
      await tester.pump(const Duration(milliseconds: 500));
      _expectClean(tester);
    });

    testWidgets('spartan ai not-connected and failure states fit ($lang)', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(320, 640);
      tester.view.devicePixelRatio = 1.0;
      tester.platformDispatcher.textScaleFactorTestValue = 1.3;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);

      final off = FakeAiRepository(
        suggestionsResult: const AiSuggestions(available: false),
      );
      await tester.pumpWidget(
        _host(_controller(arabic: arabic, ai: off), const SpartanAiScreen()),
      );
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 300));
      _expectClean(tester);

      final failing = FakeAiRepository()
        ..sendErrors.add(
          ApiException.server(
            message: 'slow down',
            statusCode: 429,
            code: 'too_many_requests',
          ),
        );
      await tester.pumpWidget(
        _host(
          _controller(arabic: arabic, ai: failing),
          const SpartanAiScreen(key: ValueKey('failing')),
        ),
      );
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 300));
      await tester.enterText(find.byKey(const ValueKey('ai-input')), 'hello');
      await tester.pump();
      await tester.tap(find.byKey(const ValueKey('ai-send')));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 600));
      _expectClean(tester);
    });

    testWidgets('reduced motion renders achievements and nutrition ($lang)', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(320, 640);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      final controller = _controller(arabic: arabic);
      for (final screen in <Widget>[
        AchievementsScreen(repository: controller.achievements),
        NutritionPlanDetailScreen(
          plan: NutritionPlan.fromJson(_planJson(1, 'trainee')),
          repository: controller.nutrition,
        ),
      ]) {
        await tester.pumpWidget(
          _host(
            controller,
            MediaQuery(
              data: MediaQueryData.fromView(tester.view)
                  .copyWith(disableAnimations: true),
              child: screen,
            ),
          ),
        );
        await tester.pump();
        await tester.pump(const Duration(milliseconds: 800));
        await tester.pump(const Duration(milliseconds: 800));
        _expectClean(tester);
        // Reduced motion: nothing keeps animating once settled.
        expect(tester.hasRunningAnimations, isFalse);
      }
    });
  }
}

/// Loads a profile, then shows the editor for it.
class _EditHost extends StatefulWidget {
  const _EditHost({required this.viewModel});

  final ProfileViewModel viewModel;

  @override
  State<_EditHost> createState() => _EditHostState();
}

class _EditHostState extends State<_EditHost> {
  bool _ready = false;

  @override
  void initState() {
    super.initState();
    widget.viewModel.load().then((_) {
      if (mounted) setState(() => _ready = true);
    });
  }

  @override
  Widget build(BuildContext context) => _ready
      ? ProfileEditScreen(viewModel: widget.viewModel)
      : const SizedBox.shrink();
}

class _ServicePlansHost extends StatelessWidget {
  const _ServicePlansHost();

  @override
  Widget build(BuildContext context) {
    final repo = FakeSubscriptionRepository()
      ..catalogToReturn = ServicePlanCatalog.fromJson({
        'data': [
          {
            'id': 21,
            'name': 'Workout monthly',
            'service': 'workout',
            'duration_unit': 'month',
            'duration_value': 1,
            'price_minor': 150000,
            'currency': 'EGP',
          },
        ],
        'meta': {
          'relationship_id': 31,
          'coach': {'id': 9, 'display_name': 'Coach Sam'},
        },
      });
    return CoachServicePlansScreen(
      coachId: 9,
      coachName: 'Coach Sam',
      service: CoachService.workout,
      repository: repo,
    );
  }
}
