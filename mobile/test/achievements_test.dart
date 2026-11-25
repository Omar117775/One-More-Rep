import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/components/spartan_companion.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/achievements/achievement.dart';
import 'package:mobile/features/achievements/achievement_seen_store.dart';
import 'package:mobile/features/achievements/achievements_repository.dart';
import 'package:mobile/features/achievements/achievements_screen.dart';
import 'package:mobile/features/home/companion_state.dart';
import 'package:mobile/features/home/home_view_model.dart';
import 'package:mobile/localization/app_strings.dart';

import 'fake_auth_repository.dart';
import 'fakes.dart';

Map<String, dynamic> _payload({
  List<Map<String, dynamic>>? earned,
  List<Map<String, dynamic>>? locked,
  String state = 'ready',
  List<String> milestones = const [],
}) => {
  'earned':
      earned ??
      [
        {
          'key': 'first_workout',
          'type': 'completed_workouts',
          'target': 1,
          'earned_at': '2026-10-20T10:00:00+00:00',
          'source_type': 'workout_session',
          'source_id': 4,
        },
      ],
  'locked':
      locked ??
      [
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
    'state': state,
    'signals': {
      'trained_today': false,
      'milestones_last_24h': milestones,
      'days_since_last_workout': 1,
    },
    'timezone': 'UTC',
    'today': '2026-11-01',
  },
};

class _FakeAchievements implements AchievementsRepository {
  _FakeAchievements(this.result);

  Object result; // AchievementOverview or Exception
  int calls = 0;

  @override
  Future<AchievementOverview> overview() async {
    calls++;
    final r = result;
    if (r is AchievementOverview) return r;
    throw r;
  }
}

Widget _screen(AchievementsRepository repo, {Locale? locale}) {
  final controller = AppController(
    initialLanguageCode: 'en',
    tokenStore: MemoryTokenStore(),
    auth: FakeAuthRepository(),
    achievements: repo,
  );
  if (locale != null) controller.setLocale(locale);
  final strings = controller.isArabic ? AppStrings.arabic : AppStrings.english;
  return AppScope(
    controller: controller,
    child: MaterialApp(
      theme: buildAppTheme(),
      locale: controller.locale,
      supportedLocales: supportedLocales,
      localizationsDelegates: const [
        GlobalMaterialLocalizations.delegate,
        GlobalWidgetsLocalizations.delegate,
        GlobalCupertinoLocalizations.delegate,
      ],
      builder: (context, child) =>
          AppStringsScope(strings: strings, child: child!),
      home: AchievementsScreen(repository: repo),
    ),
  );
}

AchievementOverview _overview([Map<String, dynamic>? payload]) =>
    AchievementOverview.fromJson(payload ?? _payload());

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en', null);
    await initializeDateFormatting('ar', null);
  });

  group('parsing', () {
    test('earned, locked progress, streak and warrior_state', () {
      final o = _overview(
        _payload(state: 'milestone_earned', milestones: ['first_workout']),
      );
      expect(o.earned.single.key, 'first_workout');
      expect(o.earned.single.isEarned, isTrue);
      expect(o.locked.map((a) => a.key), ['workouts_10', 'streak_4_weeks']);
      expect(o.locked.first.current, 3);
      expect(o.locked.first.target, 10);
      expect(o.locked.first.fraction, closeTo(0.3, 1e-9));
      expect(o.streak.currentWeeks, 2);
      expect(o.streak.bestWeeks, 3);
      expect(o.streak.targetWeeks, 4);
      expect(o.warrior.kind, WarriorStateKind.milestoneEarned);
      expect(o.warrior.milestonesLast24h, ['first_workout']);
      expect(o.warrior.daysSinceLastWorkout, 1);
    });

    test('every backend warrior state parses; unknown is neutral', () {
      const names = {
        'milestone_earned': WarriorStateKind.milestoneEarned,
        'personal_record': WarriorStateKind.personalRecord,
        'trained_today': WarriorStateKind.trainedToday,
        'rest_day': WarriorStateKind.restDay,
        'inactive': WarriorStateKind.inactive,
        'ready': WarriorStateKind.ready,
        'something_new': WarriorStateKind.unknown,
      };
      names.forEach((raw, kind) {
        expect(WarriorState.fromJson({'state': raw}).kind, kind, reason: raw);
      });
      expect(WarriorState.fromJson(null).kind, WarriorStateKind.unknown);
    });

    test('every AchievementKey has an EN and AR title and description', () {
      const keys = [
        'first_workout',
        'workouts_10',
        'workouts_50',
        'workouts_100',
        'streak_4_weeks',
        'first_pr',
        'prs_10',
      ];
      for (final strings in [AppStrings.english, AppStrings.arabic]) {
        for (final k in keys) {
          expect(strings.achievementTitles.containsKey(k), isTrue, reason: k);
          expect(strings.achievementDescription(k), isNotNull, reason: k);
        }
      }
      expect(AppStrings.english.achievementTitle('future_key'), 'Future key');
    });
  });

  group('companion mapping', () {
    SpartanState map(String state) =>
        companionForWarrior(WarriorState.fromJson({'state': state}));

    test('each warrior state maps to a companion visual', () {
      expect(map('milestone_earned'), SpartanState.milestone);
      expect(map('personal_record'), SpartanState.pr);
      expect(map('trained_today'), SpartanState.success);
      expect(map('rest_day'), SpartanState.idle);
      expect(map('inactive'), SpartanState.idle);
      expect(map('ready'), SpartanState.training);
    });

    test('failure or unknown state falls back to neutral', () {
      expect(companionForWarrior(null), SpartanState.idle);
      expect(map('nope'), SpartanState.idle);
    });

    testWidgets('mapped states are static under reduced motion', (
      tester,
    ) async {
      for (final state in [
        'milestone_earned',
        'personal_record',
        'trained_today',
        'rest_day',
        'inactive',
        'ready',
      ]) {
        await tester.pumpWidget(
          MediaQuery(
            data: const MediaQueryData(disableAnimations: true),
            child: MaterialApp(
              home: Scaffold(body: SpartanCompanion(state: map(state))),
            ),
          ),
        );
        await tester.pump();
        expect(tester.hasRunningAnimations, isFalse, reason: state);
      }
    });

    testWidgets('ready state loops when motion is allowed', (tester) async {
      await tester.pumpWidget(
        MaterialApp(
          home: Scaffold(body: SpartanCompanion(state: map('ready'))),
        ),
      );
      await tester.pump();
      expect(tester.hasRunningAnimations, isTrue);
    });
  });

  group('celebration', () {
    test('first view celebrates only server-reported recent badges', () async {
      final store = MemoryAchievementSeenStore();
      final o = _overview(
        _payload(state: 'milestone_earned', milestones: ['first_workout']),
      );
      expect(await consumeNewMilestones(o, store), ['first_workout']);
      expect(store.keys, {'first_workout'});
    });

    test('first view with only old badges stays quiet', () async {
      final store = MemoryAchievementSeenStore();
      expect(await consumeNewMilestones(_overview(), store), isEmpty);
    });

    test('fires once for a new badge, never again', () async {
      final store = MemoryAchievementSeenStore({'first_workout'});
      final o = _overview(
        _payload(
          earned: [
            {
              'key': 'first_workout',
              'type': 'completed_workouts',
              'target': 1,
              'earned_at': '2026-10-20T10:00:00+00:00',
            },
            {
              'key': 'workouts_10',
              'type': 'completed_workouts',
              'target': 10,
              'earned_at': '2026-11-01T08:00:00+00:00',
            },
          ],
          locked: [],
        ),
      );
      expect(await consumeNewMilestones(o, store), ['workouts_10']);
      expect(await consumeNewMilestones(o, store), isEmpty);
    });

    test('home view model does not stack a second celebration', () async {
      final vm = HomeViewModel(
        train: FakeTrainRepository(),
        analytics: FakeAnalyticsRepository(),
        nowProvider: () => DateTime(2026, 11, 1),
        achievements: _FakeAchievements(
          _overview(
            _payload(state: 'milestone_earned', milestones: ['first_workout']),
          ),
        ),
        seenStore: MemoryAchievementSeenStore(),
      );
      await vm.load();
      expect(vm.celebration, ['first_workout']);
      expect(vm.warrior?.kind, WarriorStateKind.milestoneEarned);
      await vm.load();
      expect(vm.celebration, ['first_workout']); // same single banner
      vm.dismissCelebration();
      await vm.load();
      expect(vm.celebration, isEmpty); // already seen: fires once
    });

    test('achievements failure keeps the companion neutral', () async {
      final vm = HomeViewModel(
        train: FakeTrainRepository(),
        analytics: FakeAnalyticsRepository(),
        nowProvider: () => DateTime(2026, 11, 1),
        achievements: _FakeAchievements(const ApiException.network('down')),
        seenStore: MemoryAchievementSeenStore(),
      );
      await vm.load();
      expect(vm.status, HomeStatus.ready);
      expect(companionForWarrior(vm.warrior), SpartanState.idle);
      expect(vm.celebration, isEmpty);
    });
  });

  group('screen states', () {
    final en = AppStrings.english;

    testWidgets('loading shows skeletons, then earned and locked badges', (
      tester,
    ) async {
      await tester.pumpWidget(_screen(_FakeAchievements(_overview())));
      expect(find.byType(CircularProgressIndicator), findsNothing);
      expect(find.bySemanticsLabel(en.loadingLabel), findsOneWidget);
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 100));

      expect(find.text(en.achievementTitle('first_workout')), findsOneWidget);
      expect(find.textContaining(en.achievementsEarnedOn), findsOneWidget);
      expect(find.text(en.achievementTitle('workouts_10')), findsOneWidget);
      expect(find.text('3 / 10'), findsOneWidget);
      expect(find.byType(LinearProgressIndicator), findsNWidgets(2));
      expect(find.text('2 ${en.achievementsWeeks}'), findsOneWidget);
      expect(find.text('3 ${en.achievementsWeeks}'), findsOneWidget);
    });

    testWidgets('empty payload shows the empty state', (tester) async {
      final repo = _FakeAchievements(
        _overview(_payload(earned: [], locked: [])),
      );
      await tester.pumpWidget(_screen(repo));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 100));
      expect(find.text(en.achievementsEmptyTitle), findsOneWidget);
    });

    testWidgets('no earned badges explains how to earn the first', (
      tester,
    ) async {
      final repo = _FakeAchievements(_overview(_payload(earned: [])));
      await tester.pumpWidget(_screen(repo));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 100));
      expect(find.text(en.achievementsNoneEarned), findsOneWidget);
    });

    testWidgets('error shows retry which reloads', (tester) async {
      final repo = _FakeAchievements(const ApiException.network('Offline'));
      await tester.pumpWidget(_screen(repo));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 100));
      expect(find.text('Offline'), findsOneWidget);

      repo.result = _overview();
      await tester.tap(find.text(en.retry));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 100));
      expect(repo.calls, 2);
      expect(find.text(en.achievementTitle('first_workout')), findsOneWidget);
    });

    testWidgets('renders Arabic labels under RTL', (tester) async {
      await tester.pumpWidget(
        _screen(_FakeAchievements(_overview()), locale: const Locale('ar')),
      );
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 100));
      expect(
        find.text(AppStrings.arabic.achievementTitle('first_workout')),
        findsOneWidget,
      );
      // Device QA 2026-11-23: the earned header used Latin digits ("0/7").
      final header = find.textContaining(
        AppStrings.arabic.achievementsEarnedSection,
      );
      expect(header, findsOneWidget);
      final text = tester.widget<Text>(header).data!;
      expect(RegExp('[0-9]').hasMatch(text), isFalse, reason: text);
      expect(RegExp('[٠-٩]').hasMatch(text), isTrue, reason: text);
    });
  });
}
