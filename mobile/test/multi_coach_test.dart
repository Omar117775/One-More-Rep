import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/coach/coach_models.dart';
import 'package:mobile/features/coach/coach_repository.dart';
import 'package:mobile/features/coach/coach_screen.dart';
import 'package:mobile/features/coach/coach_workspace_screen.dart';
import 'package:mobile/features/programs/program_builder_view_model.dart';
import 'package:mobile/features/programs/program_draft.dart';
import 'package:mobile/features/programs/programs_screen.dart';
import 'package:mobile/features/train/session_draft_store.dart';
import 'package:mobile/localization/app_strings.dart';

import 'fake_auth_repository.dart';
import 'fake_program_repository.dart';
import 'fakes.dart';

class _FakeCoaches implements CoachRepository {
  _FakeCoaches({this.items = const [], this.workspaces = const {}});

  final List<CoachRelationship> items;
  final Map<String, CoachWorkspace> workspaces;
  final List<Object?> workspaceRequests = [];

  @override
  Future<List<CoachRelationship>> relationships() async => items;

  @override
  Future<CoachInfo> coach(Object? id) async =>
      throw const ApiException.server(message: 'nf', statusCode: 404);

  @override
  Future<CoachWorkspace> workspace(Object? coachId) async {
    workspaceRequests.add(coachId);
    return workspaces['$coachId'] ??
        (throw const ApiException.server(message: 'nf', statusCode: 404));
  }
}

Map<String, dynamic> _service(
  String service, {
  String? endsAt,
  bool active = true,
}) => {
  'id': 1,
  'service': service,
  'starts_at': '2026-01-01T00:00:00Z',
  'ends_at': endsAt,
  'is_active': active,
};

Map<String, dynamic> _programJson(int id, String name, Object? coachId) => {
  'id': 100 + id,
  'workout_program_id': id,
  'status': 'active',
  'program': {
    'id': id,
    'name': name,
    'owner_type': 'coach',
    'coach_id': coachId,
    'is_active': true,
    'days': <dynamic>[],
  },
};

AppController _controller({
  CoachRepository? coaches,
  FakeProgramRepository? programs,
  SessionDraftStore? drafts,
}) {
  final controller = AppController(
    initialLanguageCode: 'en',
    tokenStore: MemoryTokenStore(),
    auth: FakeAuthRepository(),
    coaches: coaches,
    programs: programs ?? FakeProgramRepository(),
    sessionDrafts: drafts ?? MemorySessionDraftStore(),
  );
  controller.api.authToken = 'test-token';
  controller.user = testUser();
  return controller;
}

Widget _harness(AppController controller, Widget home) => AppScope(
  controller: controller,
  child: MaterialApp(
    theme: buildAppTheme(),
    home: AppStringsScope(strings: AppStrings.english, child: home),
  ),
);

Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 100));
  await tester.pump(const Duration(milliseconds: 100));
}

CoachRelationship _relationship(
  int id,
  int coachId,
  String name,
  List<Map<String, dynamic>> services,
) => CoachRelationship.fromJson({
  'id': id,
  'coach_id': coachId,
  'status': 'active',
  'relationship_type': 'secondary',
  'coach': {'id': coachId, 'name': name, 'display_name': '$name Pro'},
  'services': services,
});

CoachWorkspace _workspace(
  int coachId,
  List<Map<String, dynamic>> services,
  List<Map<String, dynamic>> programs,
) => CoachWorkspace.fromJson({
  'data': {
    'coach': {'id': coachId, 'name': 'Coach $coachId'},
    'relationship_id': coachId,
    'services': services,
    'programs': programs,
    'nutrition': {'status': 'coming_soon', 'plan': null},
  },
});

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en', null);
  });

  test('parses services and periods; unknown services are dropped', () {
    final r = _relationship(1, 9, 'Ann', [
      _service('workout', endsAt: '2027-03-12T00:00:00Z'),
      _service('nutrition'),
      _service('mystery'),
      _service('nutrition', active: false),
    ]);
    expect(r.services.map((s) => s.service), [
      CoachService.workout,
      CoachService.nutrition,
      CoachService.nutrition,
    ]);
    expect(r.activeService(CoachService.workout)!.endsAt!.year, 2027);
    expect(r.activeService(CoachService.nutrition)!.endsAt, isNull);
    expect(CoachRelationship.fromJson({'status': 'active'}).services, isEmpty);
  });

  testWidgets('list shows two coaches with different services', (tester) async {
    final coaches = _FakeCoaches(
      items: [
        _relationship(1, 9, 'Ann', [
          _service('workout', endsAt: '2027-03-12T00:00:00Z'),
        ]),
        _relationship(2, 4, 'Bob', [
          _service('nutrition'),
          _service('workout', endsAt: '2027-05-01T00:00:00Z'),
        ]),
        const CoachRelationship(
          id: 3,
          coachId: 2,
          status: RelationshipStatus.ended,
          coachName: 'Old',
        ),
      ],
    );
    await tester.pumpWidget(
      _harness(_controller(coaches: coaches), const CoachScreen()),
    );
    await _settle(tester);

    expect(find.text('Ann Pro'), findsOneWidget);
    expect(find.text('Bob Pro'), findsOneWidget);
    expect(find.textContaining('Workout · until'), findsNWidgets(2));
    expect(find.textContaining('Nutrition · no end date'), findsOneWidget);
    expect(find.text('Old'), findsOneWidget);
  });

  testWidgets('workspace shows the Nutrition tab only with the service', (
    tester,
  ) async {
    final coaches = _FakeCoaches(
      workspaces: {
        '9': _workspace(
          9,
          [_service('workout')],
          [_programJson(1, 'A Plan', 9)],
        ),
        '4': _workspace(
          4,
          [_service('workout'), _service('nutrition')],
          [_programJson(2, 'B Plan', 4)],
        ),
      },
    );
    final controller = _controller(coaches: coaches);

    await tester.pumpWidget(
      _harness(
        controller,
        const CoachWorkspaceScreen(coachId: 9, title: 'Ann'),
      ),
    );
    await _settle(tester);
    expect(find.text('A Plan'), findsOneWidget);
    expect(find.byType(TabBar), findsNothing);
    expect(find.text('Nutrition'), findsNothing);

    await tester.pumpWidget(
      _harness(
        controller,
        const CoachWorkspaceScreen(
          key: ValueKey('bob'),
          coachId: 4,
          title: 'Bob',
        ),
      ),
    );
    await _settle(tester);
    expect(find.byType(TabBar), findsOneWidget);
    expect(find.text('B Plan'), findsOneWidget);
    await tester.tap(find.widgetWithText(Tab, 'Nutrition'));
    await _settle(tester);
    expect(
      find.text('Nutrition plan from your coach will appear here'),
      findsOneWidget,
    );
  });

  testWidgets('workspace never mixes in another coach data', (tester) async {
    final workspace = _workspace(
      9,
      [_service('workout')],
      [_programJson(1, 'Mine', 9), _programJson(2, 'Leaked', 4)],
    );
    expect(workspace.programs.map((p) => p.name), ['Mine']);

    final coaches = _FakeCoaches(workspaces: {'9': workspace});
    await tester.pumpWidget(
      _harness(
        _controller(coaches: coaches),
        const CoachWorkspaceScreen(coachId: 9, title: 'Ann'),
      ),
    );
    await _settle(tester);
    expect(find.text('Mine'), findsOneWidget);
    expect(find.text('Leaked'), findsNothing);
    expect(coaches.workspaceRequests, [9]);
  });

  testWidgets('programs are grouped by coach plus My programs', (tester) async {
    final repo = FakeProgramRepository(
      coach: [
        fakeProgram(id: 1, name: 'A1', ownerType: 'coach', coachId: 9),
        fakeProgram(id: 2, name: 'B1', ownerType: 'coach', coachId: 4),
        fakeProgram(id: 3, name: 'A2', ownerType: 'coach', coachId: 9),
      ],
      own: [fakeProgram(id: 10, name: 'Mine')],
    );
    final coaches = _FakeCoaches(
      items: [
        _relationship(1, 9, 'Ann', const []),
        _relationship(2, 4, 'Bob', const []),
      ],
    );
    expect(repo.catalog.coachGroups.map((g) => g.programs.length), [2, 1]);

    await tester.pumpWidget(
      _harness(
        _controller(coaches: coaches, programs: repo),
        ProgramsScreen(repository: repo, coaches: coaches),
      ),
    );
    await _settle(tester);
    expect(find.text('Ann Pro'), findsOneWidget);
    expect(find.text('Bob Pro'), findsOneWidget);
    expect(find.text('My programs'), findsOneWidget);
    expect(find.text('A1'), findsOneWidget);
    expect(find.text('B1'), findsOneWidget);
    expect(find.text('Mine'), findsOneWidget);
  });

  test('own program can be created while coaches exist', () async {
    final repo = FakeProgramRepository(
      coach: [fakeProgram(id: 1, ownerType: 'coach', coachId: 9)],
    );
    final draft = ProgramDraft(
      name: 'Plan',
      days: [
        DraftDay(
          dayNumber: 1,
          name: 'Day A',
          exercises: [
            DraftExercise(
              exerciseId: 1,
              name: 'Bench',
              repsMin: '8',
              repsMax: '12',
            ),
          ],
        ),
      ],
    );
    final vm = ProgramBuilderViewModel(repository: repo, draft: draft);
    expect(await vm.save(), isNotNull);
    expect(repo.createCalls, 1);
    expect(vm.failure, isNull);
  });

  group('session draft purge', () {
    SessionDraft draft() => const SessionDraft(notes: 'n', exercises: {});

    test('explicit sign-out clears only that user drafts', () async {
      final drafts = MemorySessionDraftStore();
      final mine = sessionDraftKey(userId: 7, assignmentId: 1, dayKey: 2);
      final edit = sessionDraftKey(userId: 7, sessionId: 5);
      final other = sessionDraftKey(userId: 70, assignmentId: 1, dayKey: 2);
      for (final key in [mine, edit, other]) {
        await drafts.write(key, draft());
      }
      final controller = _controller(drafts: drafts);

      await controller.signOut();

      expect(await drafts.read(mine), isNull);
      expect(await drafts.read(edit), isNull);
      expect(await drafts.read(other), isNotNull);
      expect(controller.user, isNull);
    });

    test('a 401 session expiry keeps the drafts', () async {
      final drafts = MemorySessionDraftStore();
      final key = sessionDraftKey(userId: 7, assignmentId: 1, dayKey: 2);
      await drafts.write(key, draft());
      final controller = _controller(drafts: drafts);

      controller.api.onUnauthorized!.call();
      await Future<void>.delayed(Duration.zero);

      expect(controller.sessionExpired, isTrue);
      expect(await drafts.read(key), isNotNull);
    });
  });
}
