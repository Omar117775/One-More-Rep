import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/components/states.dart';
import 'package:mobile/core/api_client.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/nutrition/nutrition.dart';
import 'package:mobile/features/nutrition/nutrition_builder_screen.dart';
import 'package:mobile/features/nutrition/nutrition_builder_view_model.dart';
import 'package:mobile/features/nutrition/nutrition_draft.dart';
import 'package:mobile/features/nutrition/nutrition_repository.dart';
import 'package:mobile/features/nutrition/picker/food_picker_models.dart';
import 'package:mobile/features/nutrition/picker/food_picker_repository.dart';
import 'package:mobile/features/nutrition/picker/food_picker_screen.dart';
import 'package:mobile/features/train/session_draft_store.dart';
import 'package:mobile/localization/app_strings.dart';

import 'fake_auth_repository.dart';
import 'fakes.dart';

const _riceJson = {
  'id': 12,
  'name_en': 'Rice cooked',
  'name_ar': 'أرز مطبوخ',
  'per_100g': {
    'kcal': 200,
    'protein_g': 10,
    'carbs_g': 20,
    'fat_g': 5,
    'fiber_g': 2,
    'sodium_mg': 50,
    'sugars_g': null,
    'sat_fat_g': null,
  },
  'portions': [
    {
      'id': 3,
      'name_en': 'Cup',
      'name_ar': null,
      'grams': 50,
      'is_default': true,
    },
    {
      'id': 4,
      'name_en': 'Bowl',
      'name_ar': 'وعاء',
      'grams': 200,
      'is_default': false,
    },
  ],
  'recently_used': true,
};

PickerFood _rice() => PickerFood.tryParse(_riceJson)!;

class _FakePicker implements FoodPickerRepository {
  _FakePicker({this.foods, this.error});

  List<PickerFood>? foods;
  Object? error;
  final List<String?> queries = [];

  @override
  Future<PickerPage> search({
    String? query,
    required String locale,
    int page = 1,
    int perPage = 15,
  }) async {
    queries.add(query);
    if (error != null) throw error!;
    return PickerPage(foods: foods ?? [_rice()]);
  }
}

class _FakeNutrition implements NutritionRepository {
  _FakeNutrition({this.writeError});

  Object? writeError;
  final List<Map<String, dynamic>> saved = [];

  @override
  Future<List<NutritionPlan>> plans() async => const [];

  @override
  Future<NutritionPlan> plan(Object? id) async => _planWith(const []);

  @override
  Future<NutritionPlan> create(NutritionPlanDraft draft) async {
    if (writeError != null) throw writeError!;
    saved.add(draft.toJson());
    return _planWith(const []);
  }

  @override
  Future<NutritionPlan> update(Object? id, NutritionPlanDraft draft) async {
    if (writeError != null) throw writeError!;
    saved.add(draft.toJson());
    return _planWith(const []);
  }

  @override
  Future<void> delete(Object? id) async {}
}

NutritionPlan _planWith(List<Map<String, dynamic>> items) =>
    NutritionPlan.fromJson({
      'id': 1,
      'source': 'trainee',
      'title': 'My plan',
      'is_active': true,
      'totals': {'kcal': 0, 'protein_g': 0, 'carbs_g': 0, 'fat_g': 0},
      'days': [
        {
          'id': 1,
          'day_of_week': null,
          'meals': [
            {'id': 1, 'name': 'Lunch', 'sort_order': 0, 'items': items},
          ],
        },
      ],
    });

Map<String, dynamic> _serverLinkedItem({bool grams = false}) => {
  'id': 9,
  'food_id': 12,
  'food_portion_id': grams ? null : 3,
  'grams': grams ? 250.5 : 150,
  'food_name': 'Rice cooked',
  'quantity': grams ? 250.5 : 3,
  'unit': 'g',
  'kcal': 300,
  'protein_g': 15,
  'carbs_g': 30,
  'fat_g': 7.5,
  'sort_order': 0,
};

AppController _controller() {
  final controller = AppController(
    initialLanguageCode: 'en',
    tokenStore: MemoryTokenStore(),
    auth: FakeAuthRepository(),
    sessionDrafts: MemorySessionDraftStore(),
  );
  controller.api.authToken = 'test-token';
  controller.user = testUser();
  return controller;
}

Widget _harness(
  Widget home, {
  AppStrings strings = AppStrings.english,
  bool rtl = false,
}) => AppScope(
  controller: _controller(),
  child: MaterialApp(
    theme: buildAppTheme(),
    builder: (context, child) => AppStringsScope(
      strings: strings,
      child: Directionality(
        textDirection: rtl ? TextDirection.rtl : TextDirection.ltr,
        child: child!,
      ),
    ),
    home: home,
  ),
);

void _tall(WidgetTester tester) {
  tester.view.physicalSize = const Size(800, 4000);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
}

Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 100));
  await tester.pump(const Duration(milliseconds: 100));
  await tester.pump(const Duration(milliseconds: 700));
}

DraftFoodItem _pickedItem({PickerPortion? portion, double amount = 3}) {
  final food = _rice();
  final estimate = portion == null
      ? food.estimateForGrams(amount)
      : food.estimateForPortion(portion, amount);
  return DraftFoodItem.fromPicker(
    FoodPickerResult(
      food: food,
      portion: portion,
      amount: amount,
      estimate: estimate,
    ),
    'en',
  );
}

NutritionBuilderViewModel _vm(_FakeNutrition repo, {Object? editingId}) =>
    NutritionBuilderViewModel(
      repository: repo,
      draft: NutritionPlanDraft(
        title: 'My plan',
        days: [
          DraftPlanDay(
            meals: [
              DraftMeal(name: 'Lunch', items: [DraftFoodItem()]),
            ],
          ),
        ],
      ),
      editingId: editingId,
    );

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en');
    await initializeDateFormatting('ar');
  });

  group('picker parsing', () {
    test('parses the contract payload', () {
      final page = PickerPage.fromJson({
        'data': [_riceJson],
        'meta': {'total': 1, 'current_page': 1, 'last_page': 3},
      });
      expect(page.foods, hasLength(1));
      expect(page.total, 1);
      expect(page.hasMore, isTrue);
      final food = page.foods.single;
      expect(food.id, 12);
      expect(food.kcalPer100g, 200);
      expect(food.recentlyUsed, isTrue);
      expect(food.defaultPortion!.id, 3);
      expect(food.portions[1].name('ar'), 'وعاء');
      expect(food.portions[0].name('ar'), 'Cup');
    });

    test('name falls back from Arabic to English', () {
      expect(_rice().name('ar'), 'أرز مطبوخ');
      expect(_rice().name('en'), 'Rice cooked');
      const noAr = PickerFood(id: 1, nameEn: 'Egg', kcalPer100g: 1);
      expect(noAr.name('ar'), 'Egg');
    });

    test('repository sends q, locale and paging to /foods/picker', () async {
      http.Request? sent;
      final api = ApiClient(
        client: MockClient((request) async {
          sent = request;
          return http.Response.bytes(
            utf8.encode(
              jsonEncode({
                "data": [_riceJson],
                "meta": {"total": 1},
              }),
            ),
            200,
            headers: {"content-type": "application/json; charset=utf-8"},
          );
        }),
      )..authToken = 't';
      final repo = ApiFoodPickerRepository(api);
      final page = await repo.search(query: 'ric', locale: 'ar', page: 2);
      expect(sent!.url.path.endsWith('/foods/picker'), isTrue);
      expect(sent!.url.queryParameters['q'], 'ric');
      expect(sent!.url.queryParameters['locale'], 'ar');
      expect(sent!.url.queryParameters['page'], '2');
      expect(page.foods.single.name('en'), 'Rice cooked');
      await repo.search(locale: 'en');
      expect(sent!.url.queryParameters.containsKey('q'), isFalse);
    });

    test('plan items parse food_id, portion and grams', () {
      final plan = _planWith([_serverLinkedItem()]);
      final item = plan.days.first.meals.first.items.first;
      expect(item.foodId, 12);
      expect(item.foodPortionId, 3);
      expect(item.grams, 150);
      final free = _planWith([
        {'food_name': 'Egg', 'quantity': 1, 'unit': 'piece', 'kcal': 70},
      ]).days.first.meals.first.items.first;
      expect(free.foodId, isNull);
      expect(free.grams, isNull);
    });
  });

  group('estimate', () {
    test('portion count multiplies portion grams', () {
      final e = _rice().estimateForPortion(_rice().portions.first, 3);
      expect(e.grams, 150);
      expect(e.kcal, 300);
      expect(e.proteinG, 15);
      expect(e.carbsG, 30);
      expect(e.fatG, 7.5);
    });

    test('grams mode scales per 100 g', () {
      final e = _rice().estimateForGrams(250);
      expect(e.kcal, 500);
    });
  });

  group('payloads', () {
    test('portion item sends food_id/portion/quantity and no macros', () async {
      final repo = _FakeNutrition();
      final vm = _vm(repo);
      vm.addPickedItem(0, 0, _pickedItem(portion: _rice().portions.first));
      expect(await vm.save(), isNotNull);
      final items =
          ((repo.saved.single['days'] as List).first['meals'] as List)
                  .first['items']
              as List;
      expect(items, hasLength(1)); // blank placeholder replaced
      expect(items.first, {
        'food_id': 12,
        'food_portion_id': 3,
        'quantity': 3.0,
        'sort_order': 0,
      });
    });

    test('grams item sends food_id and grams only', () async {
      final repo = _FakeNutrition();
      final vm = _vm(repo);
      vm.addPickedItem(0, 0, _pickedItem(amount: 250.5));
      await vm.save();
      final items =
          ((repo.saved.single['days'] as List).first['meals'] as List)
                  .first['items']
              as List;
      expect(items.first, {'food_id': 12, 'grams': 250.5, 'sort_order': 0});
    });

    test('free text still sends name, unit and macros', () async {
      final repo = _FakeNutrition();
      final vm = NutritionBuilderViewModel(
        repository: repo,
        draft: NutritionPlanDraft(
          title: 'My plan',
          days: [
            DraftPlanDay(
              meals: [
                DraftMeal(
                  name: 'Lunch',
                  items: [
                    DraftFoodItem(
                      food: 'Salad',
                      quantity: '1',
                      kcal: '90',
                      protein: '3',
                    ),
                  ],
                ),
              ],
            ),
          ],
        ),
      );
      await vm.save();
      final item =
          ((repo.saved.single['days'] as List).first['meals'] as List)
                  .first['items'][0]
              as Map;
      expect(item['food_name'], 'Salad');
      expect(item['kcal'], 90.0);
      expect(item['protein_g'], 3.0);
      expect(item.containsKey('food_id'), isFalse);
    });

    test('edit round-trips food_id, portion and grams', () async {
      for (final grams in [false, true]) {
        final repo = _FakeNutrition();
        final plan = _planWith([_serverLinkedItem(grams: grams)]);
        final vm = NutritionBuilderViewModel(
          repository: repo,
          draft: NutritionPlanDraft.fromPlan(plan),
          editingId: 1,
        );
        await vm.save();
        final item =
            ((repo.saved.single['days'] as List).first['meals'] as List)
                    .first['items'][0]
                as Map;
        expect(item['food_id'], 12);
        expect(item.containsKey('kcal'), isFalse);
        expect(item.containsKey('food_name'), isFalse);
        if (grams) {
          expect(item['grams'], 250.5);
          expect(item.containsKey('food_portion_id'), isFalse);
        } else {
          expect(item['food_portion_id'], 3);
          expect(item['quantity'], 3.0);
        }
      }
    });

    test('linked item with a zero amount fails local validation', () {
      final item = _pickedItem(portion: _rice().portions.first)..quantity = '0';
      final draft = NutritionPlanDraft(
        title: 'My plan',
        days: [
          DraftPlanDay(
            meals: [
              DraftMeal(name: 'Lunch', items: [item]),
            ],
          ),
        ],
      );
      expect(
        draft.validate()['days.0.meals.0.items.0.quantity'],
        NutritionIssue.number,
      );
    });
  });

  group('422 mapping', () {
    test('food_id/portion/quantity/grams errors attach to fields', () async {
      final repo = _FakeNutrition(
        writeError: const ApiException.server(
          message: 'invalid',
          statusCode: 422,
          fieldErrors: {
            'days.0.meals.0.items.0.food_id': ['Food missing.'],
            'days.0.meals.0.items.0.food_portion_id': ['Bad portion.'],
            'days.0.meals.0.items.0.quantity': ['Too much.'],
            'days.0.meals.0.items.0.grams': ['Too heavy.'],
          },
        ),
      );
      final vm = _vm(repo);
      vm.addPickedItem(0, 0, _pickedItem(portion: _rice().portions.first));
      await vm.save();
      expect(vm.unattachedServerErrors, isEmpty);
      expect(vm.serverError('days.0.meals.0.items.0.quantity'), 'Too much.');
      expect(vm.serverError('days.0.meals.0.items.0.food_id'), 'Food missing.');
    });

    testWidgets('quantity error is shown under the amount field', (
      tester,
    ) async {
      _tall(tester);
      final repo = _FakeNutrition(
        writeError: const ApiException.server(
          message: 'invalid',
          statusCode: 422,
          fieldErrors: {
            'days.0.meals.0.items.0.quantity': ['Quantity too large.'],
            'days.0.meals.0.items.0.food_portion_id': ['Portion mismatch.'],
          },
        ),
      );
      final plan = _planWith([_serverLinkedItem()]);
      await tester.pumpWidget(
        _harness(NutritionBuilderScreen(repository: repo, existing: plan)),
      );
      await _settle(tester);
      await tester.tap(find.text('Save plan'));
      await _settle(tester);
      expect(find.text('Quantity too large.'), findsOneWidget);
      expect(find.text('Portion mismatch.'), findsOneWidget);
    });
  });

  group('picker screen', () {
    testWidgets('empty query shows recents with the badge; no q sent', (
      tester,
    ) async {
      final picker = _FakePicker();
      await tester.pumpWidget(_harness(FoodPickerScreen(repository: picker)));
      await _settle(tester);
      expect(picker.queries, [null]);
      expect(find.text('Rice cooked'), findsOneWidget);
      expect(find.text('Recently used'), findsOneWidget);
      expect(find.textContaining('200'), findsWidgets);
    });

    testWidgets('typing is debounced into one request', (tester) async {
      final picker = _FakePicker();
      await tester.pumpWidget(_harness(FoodPickerScreen(repository: picker)));
      await _settle(tester);
      final field = find.byType(TextField);
      await tester.enterText(field, 'ri');
      await tester.pump(const Duration(milliseconds: 100));
      await tester.enterText(field, 'ric');
      await tester.pump(const Duration(milliseconds: 100));
      expect(picker.queries, [null]);
      await tester.pump(foodPickerDebounce);
      await tester.pump();
      expect(picker.queries, [null, 'ric']);
    });

    testWidgets('empty and error states', (tester) async {
      final empty = _FakePicker(foods: const []);
      await tester.pumpWidget(_harness(FoodPickerScreen(repository: empty)));
      await _settle(tester);
      expect(find.text('No foods found'), findsOneWidget);

      final failing = _FakePicker(
        error: ApiException.failure(NetworkFailureKind.noNetwork),
      );
      await tester.pumpWidget(
        _harness(
          FoodPickerScreen(key: UniqueKey(), repository: failing),
          strings: AppStrings.english,
        ),
      );
      await _settle(tester);
      expect(find.byType(OmrErrorPanel), findsOneWidget);
    });

    testWidgets('portion selection updates the labelled estimate', (
      tester,
    ) async {
      final picker = _FakePicker();
      await tester.pumpWidget(_harness(FoodPickerScreen(repository: picker)));
      await _settle(tester);
      await tester.tap(find.text('Rice cooked'));
      await _settle(tester);
      // Default portion (Cup, 50 g) preselected with 1 serving: 100 kcal.
      expect(find.text('Estimate (not final)'), findsOneWidget);
      expect(
        tester
            .widget<Text>(find.byKey(const ValueKey('picker-estimate-kcal')))
            .data,
        contains('100'),
      );
      await tester.enterText(find.byKey(const ValueKey('picker-amount')), '3');
      await tester.pump();
      expect(
        tester
            .widget<Text>(find.byKey(const ValueKey('picker-estimate-kcal')))
            .data,
        contains('300'),
      );
      await tester.tap(find.byKey(const ValueKey('portion-4')));
      await tester.pump();
      // Switching portion resets to 1 serving: 1 bowl (200 g) = 400 kcal.
      expect(
        tester
            .widget<Text>(find.byKey(const ValueKey('picker-estimate-kcal')))
            .data,
        contains('400'),
      );
      await tester.tap(find.byKey(const ValueKey('portion-grams')));
      await tester.pump();
      expect(
        tester
            .widget<Text>(find.byKey(const ValueKey('picker-estimate-kcal')))
            .data,
        contains('200'), // default 100 g
      );
    });
  });

  group('builder integration', () {
    testWidgets('pick adds a linked item; saving sends food_id only', (
      tester,
    ) async {
      _tall(tester);
      final repo = _FakeNutrition();
      final picker = _FakePicker();
      await tester.pumpWidget(
        _harness(
          NutritionBuilderScreen(repository: repo, pickerRepository: picker),
        ),
      );
      await _settle(tester);
      await tester.tap(find.text('Add from available meals'));
      await _settle(tester);
      await tester.tap(find.text('Rice cooked'));
      await _settle(tester);
      await tester.tap(find.text('Add to meal'));
      await _settle(tester);
      expect(find.text('Rice cooked'), findsOneWidget);
      expect(find.text('Estimate (not final)'), findsOneWidget);
      expect(find.text('Add food'), findsOneWidget); // free-text fallback

      await tester.enterText(find.byType(TextFormField).first, 'My plan');
      await tester.enterText(
        find.byWidgetPredicate(
          (w) =>
              w.key is ValueKey &&
              '${(w.key! as ValueKey).value}'.startsWith('meal-name-'),
        ),
        'Lunch',
      );
      await tester.tap(find.text('Save plan'));
      await _settle(tester);
      final item =
          ((repo.saved.single['days'] as List).first['meals'] as List)
                  .first['items'][0]
              as Map;
      expect(item['food_id'], 12);
      expect(item['food_portion_id'], 3);
      expect(item['quantity'], 1.0);
      expect(item.containsKey('kcal'), isFalse);
      expect(item.containsKey('protein_g'), isFalse);
    });

    testWidgets('Arabic RTL labels render', (tester) async {
      final picker = _FakePicker();
      await tester.pumpWidget(
        _harness(
          FoodPickerScreen(repository: picker),
          strings: AppStrings.arabic,
          rtl: true,
        ),
      );
      await _settle(tester);
      expect(tester.takeException(), isNull);
      expect(find.text('الوجبات المتاحة'), findsOneWidget);
      expect(find.text('أرز مطبوخ'), findsOneWidget);
      expect(find.text('استخدمته مؤخرًا'), findsOneWidget);
      expect(
        Directionality.of(tester.element(find.text('أرز مطبوخ'))),
        TextDirection.rtl,
      );
      await tester.tap(find.text('أرز مطبوخ'));
      await _settle(tester);
      expect(find.text('تقدير (غير نهائي)'), findsOneWidget);
      expect(find.text('إضافة إلى الوجبة'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  });
}
