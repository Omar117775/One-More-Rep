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
import 'package:mobile/features/coach/coach_workspace_screen.dart';
import 'package:mobile/features/nutrition/nutrition.dart';
import 'package:mobile/features/nutrition/nutrition_builder_screen.dart';
import 'package:mobile/features/nutrition/nutrition_builder_view_model.dart';
import 'package:mobile/features/nutrition/nutrition_detail_screen.dart';
import 'package:mobile/features/nutrition/nutrition_draft.dart';
import 'package:mobile/features/nutrition/nutrition_repository.dart';
import 'package:mobile/features/nutrition/nutrition_screen.dart';
import 'package:mobile/features/nutrition/nutrition_view_model.dart';
import 'package:mobile/features/train/session_draft_store.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:mobile/localization/nutrition_day_strings.dart';

import 'fake_auth_repository.dart';
import 'fakes.dart';

Map<String, dynamic> _itemJson({
  String name = 'Oats',
  Object quantity = '80.50',
  String unit = 'g',
  Object kcal = '300.25',
  Object protein = 10,
  Object carbs = '50.5',
  Object fat = 5,
}) => {
  'id': 1,
  'food_name': name,
  'quantity': quantity,
  'unit': unit,
  'kcal': kcal,
  'protein_g': protein,
  'carbs_g': carbs,
  'fat_g': fat,
  'sort_order': 0,
};

Map<String, dynamic> _planJson({
  int id = 1,
  String source = 'trainee',
  Object? coachId,
  String title = 'Cut plan',
  bool active = true,
  bool tree = true,
  int? dayOfWeek,
}) => {
  'id': id,
  'source': source,
  'coach_id': coachId,
  'title': title,
  'notes': null,
  'is_active': active,
  'starts_on': '2026-11-01',
  'ends_on': null,
  'totals': {
    'kcal': '300.25',
    'protein_g': 10,
    'carbs_g': '50.5',
    'fat_g': 5,
    'item_count': 1,
  },
  if (tree)
    'days': [
      {
        'id': 5,
        'day_of_week': dayOfWeek,
        'totals': {
          'kcal': 300.25,
          'protein_g': 10,
          'carbs_g': 50.5,
          'fat_g': 5,
          'item_count': 1,
        },
        'meals': [
          {
            'id': 7,
            'name': 'Breakfast',
            'meal_time': '08:30:00',
            'sort_order': 0,
            'notes': null,
            'totals': {
              'kcal': 300.25,
              'protein_g': 10,
              'carbs_g': 50.5,
              'fat_g': 5,
              'item_count': 1,
            },
            'items': [_itemJson()],
          },
        ],
      },
    ],
};

NutritionPlan _plan({
  int id = 1,
  String source = 'trainee',
  Object? coachId,
  String title = 'Cut plan',
  bool tree = true,
  int? dayOfWeek,
}) => NutritionPlan.fromJson(
  _planJson(
    id: id,
    source: source,
    coachId: coachId,
    title: title,
    tree: tree,
    dayOfWeek: dayOfWeek,
  ),
);

class FakeNutritionRepository implements NutritionRepository {
  FakeNutritionRepository({this.items = const [], this.writeError});

  List<NutritionPlan> items;
  Object? writeError;
  final List<Map<String, dynamic>> created = [];
  final List<Map<String, dynamic>> updated = [];
  final List<Object?> deleted = [];
  int writeCalls = 0;

  @override
  Future<List<NutritionPlan>> plans() async => items;

  @override
  Future<NutritionPlan> plan(Object? id) async =>
      items.firstWhere((p) => '${p.id}' == '$id');

  @override
  Future<NutritionPlan> create(NutritionPlanDraft draft) async {
    writeCalls++;
    if (writeError != null) throw writeError!;
    created.add(draft.toJson());
    return _plan(id: 99);
  }

  @override
  Future<NutritionPlan> update(Object? id, NutritionPlanDraft draft) async {
    writeCalls++;
    if (writeError != null) throw writeError!;
    updated.add(draft.toJson());
    return _plan(id: 1);
  }

  @override
  Future<void> delete(Object? id) async {
    writeCalls++;
    if (writeError != null) throw writeError!;
    deleted.add(id);
    items = [
      for (final p in items)
        if ('${p.id}' != '$id') p,
    ];
  }
}

class _FakeCoaches implements CoachRepository {
  _FakeCoaches({this.items = const [], this.workspaces = const {}});

  final List<CoachRelationship> items;
  final Map<String, CoachWorkspace> workspaces;

  @override
  Future<List<CoachRelationship>> relationships() async => items;

  @override
  Future<CoachInfo> coach(Object? id) async =>
      throw const ApiException.server(message: 'nf', statusCode: 404);

  @override
  Future<CoachWorkspace> workspace(Object? coachId) async =>
      workspaces['$coachId'] ??
      (throw const ApiException.server(message: 'nf', statusCode: 404));
}

CoachRelationship _relationship(
  int coachId,
  String name, {
  bool service = true,
}) => CoachRelationship.fromJson({
  'id': coachId,
  'coach_id': coachId,
  'status': 'active',
  'coach': {'id': coachId, 'name': name},
  'services': [
    if (service)
      {
        'id': 1,
        'service': 'nutrition',
        'starts_at': '2026-01-01T00:00:00Z',
        'ends_at': null,
        'is_active': true,
      },
  ],
});

AppController _controller({
  NutritionRepository? nutrition,
  CoachRepository? coaches,
}) {
  final controller = AppController(
    initialLanguageCode: 'en',
    tokenStore: MemoryTokenStore(),
    auth: FakeAuthRepository(),
    nutrition: nutrition,
    coaches: coaches,
    sessionDrafts: MemorySessionDraftStore(),
  );
  controller.api.authToken = 'test-token';
  controller.user = testUser();
  return controller;
}

Widget _harness(
  AppController controller,
  Widget home, {
  AppStrings strings = AppStrings.english,
  bool rtl = false,
}) => AppScope(
  controller: controller,
  child: MaterialApp(
    theme: buildAppTheme(),
    builder: (context, child) => Directionality(
      textDirection: rtl ? TextDirection.rtl : TextDirection.ltr,
      child: child!,
    ),
    home: AppStringsScope(strings: strings, child: home),
  ),
);

Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 100));
  await tester.pump(const Duration(milliseconds: 100));
  await tester.pump(const Duration(milliseconds: 700));
}

DraftFoodItem _validItem() => DraftFoodItem(
  food: 'Rice',
  quantity: '100',
  kcal: '130',
  protein: '2.5',
  carbs: '28',
  fat: '0.3',
);

NutritionPlanDraft _validDraft() => NutritionPlanDraft(
  title: 'My plan',
  days: [
    DraftPlanDay(
      meals: [
        DraftMeal(name: 'Lunch', time: '13:00', items: [_validItem()]),
      ],
    ),
  ],
);

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en', null);
    await initializeDateFormatting('ar', null);
  });

  group('parsing', () {
    test('parses the tree, decimals-as-strings and totals', () {
      final plan = _plan(dayOfWeek: null);
      expect(plan.source, NutritionSource.trainee);
      expect(plan.isOwn, isTrue);
      expect(plan.hasTree, isTrue);
      expect(plan.totals.kcal, 300.25);
      expect(plan.totals.carbsG, 50.5);
      expect(plan.totals.itemCount, 1);
      final day = plan.days.single;
      expect(day.isEveryDay, isTrue);
      expect(day.totals.kcal, 300.25);
      final meal = day.meals.single;
      expect(meal.mealTime, '08:30');
      expect(meal.totals.proteinG, 10);
      final item = meal.items.single;
      expect(item.quantity, 80.5);
      expect(item.unit, FoodUnit.g);
      expect(item.carbsG, 50.5);
    });

    test('list payload has no tree; ai plans are kept and junk is dropped', () {
      final plans = NutritionPlan.parseList({
        'data': [
          _planJson(id: 1, tree: false),
          _planJson(id: 2, source: 'ai', tree: false),
          'junk',
          _planJson(id: 3, source: 'coach', coachId: 9, tree: false),
        ],
        'meta': {'last_page': 1},
      });
      expect(plans.map((p) => p.id), [1, 2, 3]);
      expect(plans[1].isAi, isTrue);
      expect(plans[1].isOwn, isTrue);
      expect(plans.first.hasTree, isFalse);
      expect(plans.last.isCoach, isTrue);
    });

    test('totals are derived from items when the server omits them', () {
      final plan = NutritionPlan.fromJson({
        'id': 1,
        'source': 'trainee',
        'title': 'x',
        'days': [
          {
            'day_of_week': 2,
            'meals': [
              {
                'name': 'm',
                'items': [_itemJson(kcal: 100), _itemJson(kcal: '50.5')],
              },
            ],
          },
        ],
      });
      expect(plan.totals.kcal, 150.5);
      expect(plan.days.single.dayOfWeek, 2);
    });

    test('workspace nutrition: available vs not_included vs unknown', () {
      final ok = WorkspaceNutrition.fromJson({
        'status': 'available',
        'plans': [
          _planJson(source: 'coach', coachId: 9),
          _planJson(id: 2, source: 'coach', coachId: 4),
        ],
      }, onlyCoachId: 9);
      expect(ok.available, isTrue);
      expect(ok.plans.map((p) => p.id), [1]);
      expect(
        WorkspaceNutrition.fromJson({
          'status': 'not_included',
          'plans': [_planJson()],
        }).plans,
        isEmpty,
      );
      expect(
        WorkspaceNutrition.fromJson({'status': 'coming_soon'}).available,
        isFalse,
      );
      expect(WorkspaceNutrition.fromJson(null).available, isFalse);
    });
  });

  group('grouping', () {
    test('groups coach plans by coach; lapsed when not live', () {
      final plans = [
        _plan(id: 1, source: 'coach', coachId: 9),
        _plan(id: 2),
        _plan(id: 3, source: 'coach', coachId: 4),
        _plan(id: 4, source: 'coach', coachId: 9),
      ];
      final result = groupPlans(
        plans,
        coachNames: {'9': 'Ann'},
        liveCoachIds: {'9'},
      );
      expect(result.groups.map((g) => g.coachId), [9, 4]);
      expect(result.groups.first.plans.map((p) => p.id), [1, 4]);
      expect(result.groups.first.coachName, 'Ann');
      expect(result.groups.first.lapsed, isFalse);
      expect(result.groups.last.lapsed, isTrue);
      expect(result.own.map((p) => p.id), [2]);
    });

    test('unknown liveness never claims lapsed', () {
      final result = groupPlans([
        _plan(source: 'coach', coachId: 9),
      ], livenessKnown: false);
      expect(result.groups.single.lapsed, isFalse);
    });
  });

  group('draft validation', () {
    test('valid draft has no issues and a backend-shaped body', () {
      final draft = _validDraft();
      expect(draft.validate(), isEmpty);
      final json = draft.toJson();
      expect(json.containsKey('source'), isFalse);
      expect(json.containsKey('coach_id'), isFalse);
      final item =
          (((json['days'] as List).first['meals'] as List).first['items']
                      as List)
                  .first
              as Map;
      expect(item['unit'], 'g');
      expect(item['quantity'], 100);
      expect(item['protein_g'], 2.5);
    });

    test('mirrors backend rules', () {
      final draft = NutritionPlanDraft(
        title: 'x',
        startsOn: DateTime.utc(2026, 5, 2),
        endsOn: DateTime.utc(2026, 5, 1),
        days: [
          DraftPlanDay(
            meals: [
              DraftMeal(
                name: '',
                time: '25:00',
                items: [
                  DraftFoodItem(food: '', quantity: '-1', kcal: ''),
                  DraftFoodItem(
                    food: 'a',
                    quantity: '1',
                    kcal: '100000',
                    protein: '10000',
                  ),
                ],
              ),
              DraftMeal(items: []),
            ],
          ),
        ],
      );
      final issues = draft.validate();
      expect(issues['title'], NutritionIssue.titleLength);
      expect(issues['ends_on'], NutritionIssue.dateOrder);
      expect(issues['days.0.meals.0.name'], NutritionIssue.required);
      expect(issues['days.0.meals.0.meal_time'], NutritionIssue.time);
      expect(
        issues['days.0.meals.0.items.0.food_name'],
        NutritionIssue.required,
      );
      expect(issues['days.0.meals.0.items.0.quantity'], NutritionIssue.number);
      expect(issues['days.0.meals.0.items.0.kcal'], NutritionIssue.required);
      expect(issues['days.0.meals.0.items.1.kcal'], NutritionIssue.number);
      expect(issues['days.0.meals.0.items.1.protein_g'], NutritionIssue.number);
      expect(issues['days.0.meals.1.items'], NutritionIssue.noItems);
    });

    test('allows at most 2 decimals; accepts Arabic digits', () {
      expect(parseDraftNumber('1.25'), 1.25);
      expect(parseDraftNumber('1.255'), isNull);
      expect(parseDraftNumber('١٢٫٥'), 12.5);
      for (final field in ['quantity', 'kcal', 'protein', 'carbs', 'fat']) {
        final item = _validItem();
        switch (field) {
          case 'quantity':
            item.quantity = '1.234';
          case 'kcal':
            item.kcal = '1.234';
          case 'protein':
            item.protein = '1.234';
          case 'carbs':
            item.carbs = '1.234';
          default:
            item.fat = '1.234';
        }
        final draft = NutritionPlanDraft(
          title: 'ok title',
          days: [
            DraftPlanDay(
              meals: [
                DraftMeal(name: 'm', items: [item]),
              ],
            ),
          ],
        );
        expect(draft.validate(), isNotEmpty, reason: field);
      }
      expect(_validDraft().validate(), isEmpty);
    });

    test('enforces day and item limits', () {
      final tooManyItems = NutritionPlanDraft(
        title: 'ok title',
        days: [
          DraftPlanDay(
            meals: [
              DraftMeal(
                name: 'm',
                items: [for (var i = 0; i < 31; i++) _validItem()],
              ),
            ],
          ),
        ],
      );
      expect(
        tooManyItems.validate()['days.0.meals.0.items'],
        NutritionIssue.tooManyItems,
      );
      final noDays = NutritionPlanDraft(title: 'ok title', days: []);
      expect(noDays.validate()['days'], NutritionIssue.noDays);
    });
  });

  group('builder view model', () {
    test('local validation blocks the request', () async {
      final repo = FakeNutritionRepository();
      final vm = NutritionBuilderViewModel(
        repository: repo,
        draft: NutritionPlanDraft(),
      );
      expect(await vm.save(), isNull);
      expect(repo.writeCalls, 0);
      expect(vm.issues, isNotEmpty);
    });

    test('create, update and delete flows', () async {
      final repo = FakeNutritionRepository(items: [_plan(id: 1)]);
      final create = NutritionBuilderViewModel(
        repository: repo,
        draft: _validDraft(),
      );
      expect(await create.save(), isNotNull);
      expect(repo.created.single['title'], 'My plan');

      final edit = NutritionBuilderViewModel(
        repository: repo,
        draft: NutritionPlanDraft.fromPlan(_plan(id: 1)),
        editingId: 1,
      );
      edit.draft.title = 'Renamed';
      expect(await edit.save(), isNotNull);
      expect(repo.updated.single['title'], 'Renamed');
      expect(repo.updated.single['days'], isNotEmpty);

      await repo.delete(1);
      expect(repo.deleted, [1]);
      expect(await repo.plans(), isEmpty);
    });

    test('422 errors map to fields; plan and days go to the banner', () async {
      final repo = FakeNutritionRepository(
        writeError: const ApiException.server(
          message: 'invalid',
          statusCode: 422,
          fieldErrors: {
            'title': ['Title taken'],
            'days.0.meals.0.items.0.kcal': ['kcal bad'],
            'plan': ['You can keep at most 20 plans.'],
            'days': ['Too many items (300 max).'],
          },
        ),
      );
      final vm = NutritionBuilderViewModel(
        repository: repo,
        draft: _validDraft(),
      );
      expect(await vm.save(), isNull);
      expect(vm.serverError('title'), 'Title taken');
      expect(vm.serverError('days.0.meals.0.items.0.kcal'), 'kcal bad');
      expect(
        vm.unattachedServerErrors,
        containsAll([
          'You can keep at most 20 plans.',
          'Too many items (300 max).',
        ]),
      );
      expect(vm.unattachedServerErrors.contains('Title taken'), isFalse);
      // Input kept.
      expect(vm.draft.title, 'My plan');
    });

    test('429 keeps the input and is not retried automatically', () async {
      final repo = FakeNutritionRepository(
        writeError: const ApiException.server(
          message: 'Too Many Attempts.',
          statusCode: 429,
        ),
      );
      final vm = NutritionBuilderViewModel(
        repository: repo,
        draft: _validDraft(),
      );
      expect(await vm.save(), isNull);
      expect(vm.failure!.rateLimited, isTrue);
      expect(repo.writeCalls, 1);
      await Future<void>.delayed(const Duration(milliseconds: 50));
      expect(repo.writeCalls, 1);
      expect(vm.draft.title, 'My plan');
      expect(vm.saving, isFalse);
    });

    test('network failure keeps the input; 403 flags subscription', () async {
      final repo = FakeNutritionRepository(
        writeError: ApiException.failure(NetworkFailureKind.noNetwork),
      );
      final vm = NutritionBuilderViewModel(
        repository: repo,
        draft: _validDraft(),
      );
      await vm.save();
      expect(networkKindOfMessage(vm.failure!.message), isNotNull);
      expect(vm.draft.days.first.meals.first.name, 'Lunch');

      repo.writeError = const ApiException.server(
        message: 'expired',
        statusCode: 403,
        code: 'subscription_expired',
      );
      await vm.save();
      expect(vm.failure!.subscriptionRequired, isTrue);
    });

    test('day mode switching keeps one every-day row or weekdays', () {
      final vm = NutritionBuilderViewModel(
        repository: FakeNutritionRepository(),
        draft: _validDraft(),
      );
      expect(vm.draft.isEveryDay, isTrue);
      vm.setEveryDay(false);
      expect(vm.draft.days.single.dayOfWeek, 1);
      vm.toggleWeekday(3);
      vm.toggleWeekday(2);
      expect(vm.draft.days.map((d) => d.dayOfWeek), [1, 2, 3]);
      vm.toggleWeekday(2);
      expect(vm.draft.days.map((d) => d.dayOfWeek), [1, 3]);
      vm.setEveryDay(true);
      expect(vm.draft.isEveryDay, isTrue);
    });
  });

  group('screens', () {
    testWidgets('coach groups, lapsed badge and My plans tab', (tester) async {
      final repo = FakeNutritionRepository(
        items: [
          _plan(
            id: 1,
            source: 'coach',
            coachId: 9,
            title: 'Ann plan',
            tree: false,
          ),
          _plan(
            id: 2,
            source: 'coach',
            coachId: 4,
            title: 'Bob plan',
            tree: false,
          ),
          _plan(id: 3, title: 'Mine', tree: false),
        ],
      );
      final coaches = _FakeCoaches(
        items: [
          _relationship(9, 'Ann'),
          _relationship(4, 'Bob', service: false),
        ],
      );
      await tester.pumpWidget(
        _harness(
          _controller(nutrition: repo, coaches: coaches),
          const NutritionScreen(),
        ),
      );
      await _settle(tester);
      expect(find.text('Ann plan'), findsOneWidget);
      expect(find.text('Bob plan'), findsOneWidget);
      expect(find.text('History — read only'), findsOneWidget);
      expect(find.text('Read-only'), findsOneWidget);
      expect(find.text('Mine'), findsNothing);

      await tester.tap(find.widgetWithText(Tab, 'My plans'));
      await _settle(tester);
      expect(find.text('Mine'), findsOneWidget);
    });

    testWidgets('empty states', (tester) async {
      await tester.pumpWidget(
        _harness(
          _controller(nutrition: FakeNutritionRepository()),
          const NutritionScreen(),
        ),
      );
      await _settle(tester);
      expect(find.text('No nutrition plan yet'), findsOneWidget);
      await tester.tap(find.widgetWithText(Tab, 'My plans'));
      await _settle(tester);
      expect(find.text('No nutrition plan yet'), findsOneWidget);
      expect(find.text('Create your own plan'), findsOneWidget);
    });

    testWidgets(
      'empty coach tab can be pulled to refresh and shows a new coach plan',
      (tester) async {
        // QA 2026-11-23: a coach wrote a plan while the trainee's app was
        // open; the empty "From my coaches" tab could not be refreshed.
        final repo = FakeNutritionRepository();
        final coaches = _FakeCoaches(items: [_relationship(9, 'Ann')]);
        await tester.pumpWidget(
          _harness(
            _controller(nutrition: repo, coaches: coaches),
            const NutritionScreen(),
          ),
        );
        await _settle(tester);
        expect(find.text('No nutrition plan yet'), findsOneWidget);
        expect(find.byType(RefreshIndicator), findsWidgets);

        repo.items = [
          _plan(
            id: 7,
            source: 'coach',
            coachId: 9,
            title: 'Ann new plan',
            tree: false,
          ),
        ];
        await tester.fling(
          find.text('No nutrition plan yet'),
          const Offset(0, 400),
          1000,
        );
        await tester.pump();
        await tester.pump(const Duration(seconds: 1));
        await _settle(tester);
        expect(find.text('Ann new plan'), findsOneWidget);
        expect(tester.takeException(), isNull);
      },
    );

    testWidgets('network failure shows the retry panel', (tester) async {
      final repo = _FailingRepo();
      await tester.pumpWidget(
        _harness(_controller(nutrition: repo), const NutritionScreen()),
      );
      await _settle(tester);
      expect(find.text('Retry'), findsOneWidget);
    });

    testWidgets('detail: day picker, items, totals; own plan delete', (
      tester,
    ) async {
      final plan = _plan(id: 1, dayOfWeek: null);
      final repo = FakeNutritionRepository(items: [plan]);
      await tester.pumpWidget(
        _harness(
          _controller(nutrition: repo),
          NutritionPlanDetailScreen(plan: plan, repository: repo),
        ),
      );
      await _settle(tester);
      expect(find.text('Every day'), findsOneWidget);
      expect(find.text('Mon'), findsOneWidget);
      expect(find.text('Breakfast'), findsOneWidget);
      expect(find.text('08:30'), findsOneWidget);
      expect(find.text('Oats'), findsOneWidget);
      expect(find.text('80.5 g'), findsOneWidget);
      expect(find.text('Day total'), findsOneWidget);
      expect(find.text('Meal total'), findsOneWidget);

      await tester.tap(find.byTooltip('Delete plan'));
      await _settle(tester);
      expect(
        find.text('Delete this plan? It will be removed from your list.'),
        findsOneWidget,
      );
      await tester.tap(find.text('Delete'));
      await _settle(tester);
      expect(repo.deleted, [1]);
    });

    testWidgets('detail delete 429 shows the throttled message', (
      tester,
    ) async {
      final plan = _plan(id: 1);
      final repo = FakeNutritionRepository(
        items: [plan],
        writeError: const ApiException.server(
          message: 'Too Many Attempts.',
          statusCode: 429,
        ),
      );
      await tester.pumpWidget(
        _harness(
          _controller(nutrition: repo),
          NutritionPlanDetailScreen(plan: plan, repository: repo),
        ),
      );
      await _settle(tester);
      await tester.tap(find.byTooltip('Delete plan'));
      await _settle(tester);
      await tester.tap(find.text('Delete'));
      await _settle(tester);
      expect(find.text(AppStrings.english.paymentsThrottled), findsOneWidget);
      expect(repo.writeCalls, 1);
    });

    testWidgets('detail notes only unlinked items as not counted', (
      tester,
    ) async {
      final json = _planJson();
      final meal = ((json['days'] as List).first['meals'] as List).first
          as Map<String, dynamic>;
      meal['items'] = [
        {..._itemJson(name: 'Linked oats'), 'food_id': 12},
        _itemJson(name: 'Free text rice'),
      ];
      final plan = NutritionPlan.fromJson(json);
      final repo = FakeNutritionRepository(items: [plan]);
      await tester.pumpWidget(
        _harness(
          _controller(nutrition: repo),
          NutritionPlanDetailScreen(plan: plan, repository: repo),
        ),
      );
      await _settle(tester);
      expect(find.text('Linked oats'), findsOneWidget);
      expect(find.text('Free text rice'), findsOneWidget);
      expect(
        find.text(AppStrings.english.planItemNotCounted),
        findsOneWidget,
      );
    });

    testWidgets('coach plan detail has no edit or delete', (tester) async {
      final plan = _plan(source: 'coach', coachId: 9);
      final repo = FakeNutritionRepository(items: [plan]);
      await tester.pumpWidget(
        _harness(
          _controller(nutrition: repo),
          NutritionPlanDetailScreen(
            plan: plan,
            repository: repo,
            coachName: 'Ann',
            readOnlyHistory: true,
          ),
        ),
      );
      await _settle(tester);
      expect(find.byTooltip('Delete plan'), findsNothing);
      expect(find.byTooltip('Edit plan'), findsNothing);
      expect(find.text('History — read only'), findsOneWidget);
    });

    testWidgets('workspace Nutrition tab lists that coach plans', (
      tester,
    ) async {
      final workspace = CoachWorkspace.fromJson({
        'data': {
          'coach': {'id': 9, 'name': 'Ann'},
          'relationship_id': 1,
          'services': [
            {
              'id': 1,
              'service': 'nutrition',
              'starts_at': '2026-01-01T00:00:00Z',
              'ends_at': null,
              'is_active': true,
            },
          ],
          'programs': <dynamic>[],
          'nutrition': {
            'status': 'available',
            'plans': [_planJson(source: 'coach', coachId: 9, title: 'Ann cut')],
          },
        },
      });
      final coaches = _FakeCoaches(workspaces: {'9': workspace});
      await tester.pumpWidget(
        _harness(
          _controller(coaches: coaches, nutrition: FakeNutritionRepository()),
          const CoachWorkspaceScreen(coachId: 9, title: 'Ann'),
        ),
      );
      await _settle(tester);
      await tester.tap(find.widgetWithText(Tab, 'Nutrition'));
      await _settle(tester);
      expect(find.text('Ann cut'), findsOneWidget);
    });

    testWidgets('builder screen: validation blocks save', (tester) async {
      final repo = FakeNutritionRepository(
        writeError: const ApiException.server(
          message: 'invalid',
          statusCode: 422,
          fieldErrors: {
            'plan': ['You can keep at most 20 plans.'],
          },
        ),
      );
      await tester.pumpWidget(
        _harness(
          _controller(nutrition: repo),
          NutritionBuilderScreen(repository: repo),
        ),
      );
      await _settle(tester);
      await tester.tap(find.text('Save plan'));
      await _settle(tester);
      expect(find.text('Please fix the highlighted fields.'), findsOneWidget);
      expect(repo.writeCalls, 0);
    });

    testWidgets('RTL render in Arabic', (tester) async {
      final plan = _plan(id: 1, dayOfWeek: null);
      final repo = FakeNutritionRepository(items: [plan]);
      await tester.pumpWidget(
        _harness(
          _controller(nutrition: repo),
          NutritionPlanDetailScreen(plan: plan, repository: repo),
          strings: AppStrings.arabic,
          rtl: true,
        ),
      );
      await _settle(tester);
      expect(tester.takeException(), isNull);
      expect(
        Directionality.of(tester.element(find.text('Oats'))),
        TextDirection.rtl,
      );
      expect(find.text(AppStrings.arabic.nutritionEveryDay), findsOneWidget);
      expect(find.text(AppStrings.arabic.nutritionDayTotal), findsOneWidget);
    });
  });
}

class _FailingRepo extends FakeNutritionRepository {
  @override
  Future<List<NutritionPlan>> plans() async =>
      throw ApiException.failure(NetworkFailureKind.noNetwork);
}
