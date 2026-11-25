import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/core/formatters.dart';
import 'package:mobile/app.dart';
import 'package:mobile/core/api_client.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/core/app_config.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/coach/coach_models.dart';
import 'package:mobile/features/coach/coach_repository.dart';
import 'package:mobile/features/coach/coach_screen.dart';
import 'package:mobile/features/profile/api_profile_repository.dart';
import 'package:mobile/features/profile/profile.dart';
import 'package:mobile/features/profile/profile_edit_screen.dart';
import 'package:mobile/features/profile/profile_repository.dart';
import 'package:mobile/features/profile/profile_screen.dart';
import 'package:mobile/features/records/personal_record.dart';
import 'package:mobile/features/schedule/schedule_entry.dart';
import 'package:mobile/localization/app_strings.dart';

import 'fake_auth_repository.dart';
import 'fake_program_repository.dart';
import 'fakes.dart';

import 'package:mobile/design/app_icons.dart';

class FakeCoachRepository implements CoachRepository {
  FakeCoachRepository({
    this.items = const [],
    this.infos = const {},
    this.workspaces = const {},
  });

  List<CoachRelationship> items;
  Map<String, CoachInfo> infos;
  Map<String, CoachWorkspace> workspaces;
  final List<Object?> workspaceRequests = [];

  @override
  Future<List<CoachRelationship>> relationships() async => items;

  @override
  Future<CoachInfo> coach(Object? id) async {
    final info = infos['$id'];
    if (info == null) {
      throw const ApiException.server(message: 'nf', statusCode: 404);
    }
    return info;
  }

  @override
  Future<CoachWorkspace> workspace(Object? coachId) async {
    workspaceRequests.add(coachId);
    final workspace = workspaces['$coachId'];
    if (workspace == null) {
      throw const ApiException.server(message: 'nf', statusCode: 404);
    }
    return workspace;
  }
}

class FakeProfileRepository implements ProfileRepository {
  FakeProfileRepository({TraineeProfile? profile, this.updateError})
    : _profile =
          profile ??
          const TraineeProfile(
            displayName: 'Leonidas',
            handle: 'test@example.com',
            locale: 'en',
            timezone: 'Africa/Cairo',
            heightCmExact: 180,
          );

  TraineeProfile _profile;
  Object? updateError;
  Map<String, Object?>? lastFields;

  @override
  Future<TraineeProfile> profile() async => _profile;

  @override
  Future<TraineeProfile> update(Map<String, Object?> fields) async {
    lastFields = fields;
    if (updateError != null) throw updateError!;
    _profile = TraineeProfile(
      displayName: (fields['name'] as String?) ?? _profile.displayName,
      handle: _profile.handle,
      locale: (fields['locale'] as String?) ?? _profile.locale,
      timezone: (fields['timezone'] as String?) ?? _profile.timezone,
      heightCmExact: _profile.heightCmExact,
    );
    return _profile;
  }
}

http.Response _json(int status, Object body) => http.Response(
  jsonEncode(body),
  status,
  headers: {'content-type': 'application/json'},
);

AppController _controller({
  FakeCoachRepository? coaches,
  FakeProgramRepository? programs,
  FakeProfileRepository? profile,
  FakeScheduleRepository? schedule,
  FakePersonalRecordsRepository? records,
}) {
  final controller = AppController(
    initialLanguageCode: 'en',
    tokenStore: MemoryTokenStore(),
    auth: FakeAuthRepository(),
    train: FakeTrainRepository(),
    analytics: FakeAnalyticsRepository(),
    cardio: FakeCardioRepository(),
    progress: FakeProgressRepository(),
    coaches: coaches ?? FakeCoachRepository(),
    programs: programs ?? FakeProgramRepository(),
    profile: profile ?? FakeProfileRepository(),
    schedule: schedule ?? FakeScheduleRepository(),
    personalRecords: records ?? FakePersonalRecordsRepository(const []),
  );
  controller.api.authToken = 'test-token';
  controller.user = testUser();
  return controller;
}

/// Localized harness that follows the controller's language like the app.
Widget _harness(AppController controller, Widget home) => AppScope(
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
        child: AppStringsScope(strings: controller.strings, child: home),
      ),
    ),
  ),
);

Future<void> _tapSave(WidgetTester tester) async {
  final save = find.text('Save changes');
  await tester.scrollUntilVisible(
    save,
    200,
    scrollable: find
        .descendant(
          of: find.byType(ProfileEditScreen),
          matching: find.byType(Scrollable),
        )
        .first,
  );
  // Let the page transition finish so the button is hit-testable.
  await tester.pumpAndSettle();
  await tester.ensureVisible(save);
  await tester.pump();
  await tester.tap(save);
}

Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 100));
  await tester.pump(const Duration(milliseconds: 100));
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en', null);
    await initializeDateFormatting('ar', null);
  });

  tearDown(() => AppFeatures.showMockFeatures = false);

  group('parsing', () {
    test('relationship keeps status, type and the coach participant', () {
      final r = CoachRelationship.fromJson({
        'id': 3,
        'coach_id': 9,
        'trainee_id': 7,
        'relationship_type': 'primary',
        'status': 'active',
        'started_at': '2026-05-01T10:00:00.000000Z',
        'ended_at': null,
        'coach': {'id': 9, 'name': 'Coach C', 'display_name': 'Coach Chris'},
      });
      expect(r.isActive, isTrue);
      expect(r.type, RelationshipType.primary);
      expect(r.label, 'Coach Chris');
      expect(r.startedAt, isNotNull);
      expect(
        CoachRelationship.fromJson({'status': 'weird', 'coach': null}).status,
        RelationshipStatus.unknown,
      );
      expect(
        CoachRelationship.fromJson({
          'coach': {'name': 'Plain'},
        }).label,
        'Plain',
      );
      expect(
        () => CoachRelationship.fromJson('nope'),
        throwsA(isA<FormatException>()),
      );
    });

    test('coach directory entry reads name, display name and bio', () {
      final c = CoachInfo.fromJson({
        'data': {'id': 9, 'name': 'C', 'display_name': 'Chris', 'bio': 'Hi'},
      });
      expect(c.label, 'Chris');
      expect(c.bio, 'Hi');
    });

    test('profile exposes locale, timezone, birth date, sex and height', () {
      final p = parseProfile({
        'name': 'Leo',
        'email': 'l@x.test',
        'locale': 'ar',
        'timezone': 'Africa/Cairo',
        'trainee_profile': {
          'date_of_birth': '1999-03-02T00:00:00.000000Z',
          'sex': 'female',
          'height_cm': '171.50',
          'initial_weight_kg': '64.00',
        },
      }, now: DateTime.utc(2026, 11, 1));
      expect(p.locale, 'ar');
      expect(p.timezone, 'Africa/Cairo');
      expect(p.sex, 'female');
      expect(p.heightCmExact, 171.5);
      expect(p.weightKg, 64);
      expect(p.ageYears, 27);
    });

    test('API repositories hit the documented endpoints', () async {
      final seen = <String>[];
      final client = ApiClient(
        baseUrl: 'https://x.test/api/v1',
        client: MockClient((request) async {
          seen.add('${request.method} ${request.url.path}');
          if (request.url.path.endsWith('/trainee/relationships')) {
            return _json(200, {
              'data': [
                {'id': 1, 'coach_id': 9, 'status': 'ended'},
              ],
              'meta': {'last_page': 1},
            });
          }
          if (request.url.path.endsWith('/coaches/9')) {
            return _json(200, {
              'data': {'id': 9, 'name': 'C'},
            });
          }
          if (request.method == 'PATCH') {
            expect(jsonDecode(request.body), {'name': 'New'});
            return _json(200, {
              'data': {'name': 'New', 'email': 'e@x.test', 'locale': 'en'},
            });
          }
          return _json(404, {'message': 'nf'});
        }),
      );
      final coaches = ApiCoachRepository(client);
      expect((await coaches.relationships()).single.status.name, 'ended');
      expect((await coaches.coach(9)).name, 'C');
      final profile = await ApiProfileRepository(client)
          .update({'name': 'New'});
      expect(profile.displayName, 'New');
      expect(seen, contains('PATCH /api/v1/profile'));
    });
  });

  group('coach screen', () {
    testWidgets('shows active coach and history', (tester) async {
      final controller = _controller(
        coaches: FakeCoachRepository(
          items: const [
            CoachRelationship(
              id: 1,
              coachId: 9,
              status: RelationshipStatus.active,
              type: RelationshipType.primary,
              coachName: 'Coach C',
              coachDisplayName: 'Coach Chris',
            ),
            CoachRelationship(
              id: 2,
              coachId: 4,
              status: RelationshipStatus.ended,
              coachName: 'Old Coach',
            ),
          ],
          infos: const {
            '9': CoachInfo(
              id: 9,
              name: 'Coach C',
              displayName: 'Coach Chris',
              bio: 'Strength specialist',
            ),
          },
        ),
      );
      await tester.pumpWidget(_harness(controller, const CoachScreen()));
      await _settle(tester);

      expect(find.text('Coach Chris'), findsOneWidget);
      expect(find.text('Strength specialist'), findsOneWidget);
      expect(find.text('Primary coach'), findsOneWidget);
      expect(find.text('Coach Plan'), findsNothing);
      expect(find.text('Old Coach'), findsOneWidget);
      expect(find.text('Ended'), findsWidgets);
    });

    testWidgets('independent trainee sees an admin-assigned explanation', (
      tester,
    ) async {
      await tester.pumpWidget(_harness(_controller(), const CoachScreen()));
      await _settle(tester);
      expect(find.text('No coach assigned'), findsOneWidget);
      expect(find.textContaining('assigned by the administrator'), findsOne);
      expect(find.textContaining('request'), findsNothing);
    });

    testWidgets('load failure offers retry; Arabic renders under RTL', (
      tester,
    ) async {
      final controller = _controller();
      controller.setLocale(const Locale('ar'));
      await tester.pumpWidget(_harness(controller, const CoachScreen()));
      await _settle(tester);
      expect(find.text(AppStrings.arabic.coachEmptyTitle), findsOneWidget);
      expect(
        Directionality.of(tester.element(find.byType(CoachScreen))),
        TextDirection.rtl,
      );
    });
  });

  group('profile body stats digits', () {
    Future<void> show(WidgetTester tester, String locale) async {
      final repo = FakeProfileRepository(
        profile: const TraineeProfile(
          displayName: 'Leonidas',
          handle: 'test@example.com',
          locale: 'en',
          timezone: 'Africa/Cairo',
          heightCm: 175,
          ageYears: 31,
        ),
      );
      final controller = _controller(profile: repo);
      if (locale == 'ar') controller.setLocale(const Locale('ar'));
      await tester.pumpWidget(
        _harness(controller, ProfileScreen(repository: repo)),
      );
      await _settle(tester);
    }

    testWidgets('Arabic uses Arabic-Indic digits for height and age', (
      tester,
    ) async {
      await show(tester, 'ar');
      expect(find.textContaining('١٧٥'), findsOneWidget);
      expect(find.textContaining('٣١'), findsOneWidget);
      expect(find.textContaining('175'), findsNothing);
    });

    testWidgets('English keeps Latin digits', (tester) async {
      await show(tester, 'en');
      expect(find.textContaining('175'), findsOneWidget);
      expect(find.textContaining('31'), findsOneWidget);
    });
  });

  group('profile editing', () {
    Future<FakeProfileRepository> openEditor(
      WidgetTester tester,
      AppController controller,
      FakeProfileRepository repo,
    ) async {
      await tester.pumpWidget(
        _harness(controller, ProfileScreen(repository: repo)),
      );
      await _settle(tester);
      final edit = find.text('Edit profile');
      await tester.scrollUntilVisible(edit, 200);
      await tester.tap(edit);
      await _settle(tester);
      return repo;
    }

    testWidgets('saves only changed fields, switches language, shows success', (
      tester,
    ) async {
      final repo = FakeProfileRepository();
      final controller = _controller(profile: repo);
      await openEditor(tester, controller, repo);

      await tester.enterText(find.byType(TextFormField).first, 'Leonidas II');
      await tester.tap(find.byKey(const ValueKey('profile-locale')));
      await _settle(tester);
      await tester.tap(find.text('العربية').last);
      await _settle(tester);
      await _tapSave(tester);
      await _settle(tester);

      expect(repo.lastFields, {'name': 'Leonidas II', 'locale': 'ar'});
      expect(controller.isArabic, isTrue);
      expect(controller.user!.name, 'Leonidas II');
      expect(find.text(AppStrings.arabic.profileSaved), findsOneWidget);
      // Back on the profile screen.
      expect(find.text(AppStrings.arabic.profileEditCta), findsWidgets);
    });

    testWidgets('422 field errors are shown and the editor stays open', (
      tester,
    ) async {
      final repo = FakeProfileRepository(
        updateError: const ApiException.server(
          message: 'The given data was invalid.',
          statusCode: 422,
          fieldErrors: {
            'timezone': ['The selected timezone is invalid.'],
          },
        ),
      );
      final controller = _controller(profile: repo);
      await openEditor(tester, controller, repo);

      await tester.enterText(find.byType(TextFormField).first, 'Leonidas II');
      await _tapSave(tester);
      await _settle(tester);

      expect(find.text('The selected timezone is invalid.'), findsOneWidget);
      expect(find.text('Save changes'), findsOneWidget);
      expect(controller.user!.name, 'Leonidas');
      expect(controller.isArabic, isFalse);
    });

    testWidgets('network failure shows the banner; invalid name blocks save', (
      tester,
    ) async {
      final repo = FakeProfileRepository(
        updateError: const ApiException.network('No connection.'),
      );
      final controller = _controller(profile: repo);
      await openEditor(tester, controller, repo);

      await tester.enterText(find.byType(TextFormField).first, 'L');
      await _tapSave(tester);
      await _settle(tester);
      await tester.scrollUntilVisible(
        find.text('Name must be 2 to 120 characters.'),
        -200,
        scrollable: find
            .descendant(
              of: find.byType(ProfileEditScreen),
              matching: find.byType(Scrollable),
            )
            .first,
      );
      expect(find.text('Name must be 2 to 120 characters.'), findsOneWidget);
      expect(repo.lastFields, isNull);

      await tester.enterText(find.byType(TextFormField).first, 'Leo');
      await _tapSave(tester);
      await _settle(tester);
      expect(find.text('No connection.'), findsOneWidget);
    });
  });

  group('home dashboard', () {
    Future<void> pumpHome(WidgetTester tester, AppController controller) async {
      await tester.pumpWidget(OneMoreRepApp(controller: controller));
      await tester.pump(const Duration(milliseconds: 120));
      await tester.pump(const Duration(milliseconds: 700));
    }

    testWidgets("shows today's workout with Start and the latest record", (
      tester,
    ) async {
      final now = DateTime.now();
      final program = fakeProgram(id: 10, name: 'My Plan');
      final controller = _controller(
        programs: FakeProgramRepository(own: [program]),
        schedule: FakeScheduleRepository(
          entries: [
            ScheduleEntry(
              id: 1,
              date: DateTime.utc(now.year, now.month, now.day),
              status: ScheduleStatus.scheduled,
              assignmentId: 77,
              dayId: 1,
              dayNumber: 1,
              dayName: 'Push',
            ),
          ],
        ),
        records: FakePersonalRecordsRepository([
          PersonalRecord(
            id: 1,
            exerciseId: 5,
            exerciseName: 'Squat',
            type: PersonalRecordType.maxWeight,
            value: 140,
            achievedAt: DateTime.utc(2026, 10, 1),
          ),
          PersonalRecord(
            id: 2,
            exerciseId: 6,
            exerciseName: 'Deadlift',
            type: PersonalRecordType.maxWeight,
            value: 180,
            achievedAt: DateTime.utc(2026, 10, 20),
          ),
        ]),
      );
      await pumpHome(tester, controller);

      expect(find.text("Today's workout"), findsOneWidget);
      expect(find.text('Push'), findsOneWidget);
      expect(find.text('Start'), findsOneWidget);
      expect(find.text('Cancel workout'), findsNothing);
      await tester.scrollUntilVisible(
        find.text('Latest personal record'),
        200,
        scrollable: find.byType(Scrollable).first,
      );
      expect(find.text(withUnit('180', 'kg')), findsOneWidget);
      expect(find.textContaining('Deadlift'), findsOneWidget);
    });

    testWidgets('hides optional sections when their APIs fail or are empty', (
      tester,
    ) async {
      final controller = _controller();
      await pumpHome(tester, controller);
      // Empty schedule is a real answer: explain it. No record tile.
      expect(find.text('Nothing scheduled for today.'), findsOneWidget);
      expect(find.text('Latest personal record'), findsNothing);
    });
  });

  group('release gating (showMockFeatures = false)', () {
    testWidgets(
      'nutrition and achievements are visible; notifications and AI stay hidden',
      (tester) async {
        AppFeatures.showMockFeatures = false;
        final controller = _controller();
        await tester.pumpWidget(OneMoreRepApp(controller: controller));
        await tester.pump(const Duration(milliseconds: 120));
        await tester.pump(const Duration(milliseconds: 700));

        final en = AppStrings.english;
        final ar = AppStrings.arabic;
        void expectGone() {
          for (final label in [
            en.notificationsTitle,
            ar.notificationsTitle,
            'AI Coach',
            'Spartan AI Coach',
            'Notifications',
          ]) {
            expect(find.text(label), findsNothing, reason: label);
            expect(find.byTooltip(label), findsNothing, reason: label);
          }
          expect(find.byIcon(AppIcons.notifications), findsNothing);
          expect(find.byIcon(AppIcons.ai), findsNothing);
        }

        expectGone();
        // Nutrition is real-API backed and ships in release builds.
        expect(AppFeatures.nutrition, isTrue);
        expect(find.text(en.nutritionTitle, skipOffstage: false), findsWidgets);
        expect(
          find.byIcon(AppIcons.nutrition, skipOffstage: false),
          findsWidgets,
        );
        // Achievements is real-API backed and ships in release builds.
        expect(AppFeatures.achievements, isTrue);
        expect(
          find.byTooltip(en.achievementsTitle, skipOffstage: false),
          findsWidgets,
        );
        expect(find.byIcon(AppIcons.medal, skipOffstage: false), findsWidgets);
        // Settings destination (account section is where mock rows used to be).
        await tester.tap(find.text(en.navProfile));
        await tester.pump(const Duration(milliseconds: 700));
        expect(find.text(en.coachTitle), findsOneWidget);
        expectGone();
      },
    );

    test('AppController defaults construct no Mock* repository', () {
      final controller = AppController(
        initialLanguageCode: 'en',
        tokenStore: MemoryTokenStore(),
      );
      for (final repository in <Object>[
        controller.auth,
        controller.train,
        controller.cardio,
        controller.progress,
        controller.analytics,
        controller.exercises,
        controller.profile,
        controller.subscriptions,
        controller.programs,
        controller.schedule,
        controller.personalRecords,
        controller.coaches,
        controller.nutrition,
      ]) {
        expect(
          repository.runtimeType.toString(),
          isNot(startsWith('Mock')),
          reason: '${repository.runtimeType}',
        );
        expect(repository.runtimeType.toString(), startsWith('Api'));
      }
    });
  });
}
