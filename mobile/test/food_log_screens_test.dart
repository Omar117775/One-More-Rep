import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/components/buttons.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/food_log/food_ai_screen.dart';
import 'package:mobile/features/food_log/food_amount_sheet.dart';
import 'package:mobile/features/food_log/food_log_models.dart';
import 'package:mobile/features/food_log/food_log_repository.dart';
import 'package:mobile/features/food_log/food_log_screen.dart';
import 'package:mobile/features/food_log/food_search_screen.dart';
import 'package:mobile/localization/app_strings.dart';

import 'food_log_repository_test.dart' show entryJson, foodJson;

class AddCall {
  AddCall(this.foodId, this.meal, this.amount, this.clientEntryId, this.date);
  final Object? foodId;
  final FoodMeal meal;
  final FoodAmount amount;
  final String clientEntryId;
  final DateTime? date;
}

class FakeFoodLogRepository implements FoodLogRepository {
  FoodTotals totals = const FoodTotals(kcal: 0, fiberG: 0, sodiumMg: 0);
  FoodSummary? summaryResult;
  Object? dayError;
  final List<FoodLogEntry> entries = [];
  final List<DateTime> dayRequests = [];
  final List<String> searches = [];
  final List<AddCall> addCalls = [];
  final List<({Object? parseId, List<ConfirmLine> items, FoodMeal? meal})>
  confirmCalls = [];
  final List<String> parseTexts = [];
  final List<Object> addErrors = [];
  final List<Object> parseErrors = [];
  Object? confirmError;
  List<Food> foods = [Food.fromJson(foodJson())];
  FoodParse? parseResult;

  @override
  Future<List<Food>> searchFoods(String query, {String locale = 'en'}) async {
    searches.add(query);
    return foods;
  }

  @override
  Future<FoodLogDay> day(DateTime date) async {
    dayRequests.add(date);
    if (dayError != null) throw dayError!;
    return FoodLogDay(
      date: '2026-11-09',
      entries: List.of(entries),
      totals: totals,
    );
  }

  @override
  Future<FoodSummary> summary(DateTime date) async {
    final s = summaryResult;
    if (s == null) {
      return const FoodSummary(entryCount: 0, totals: FoodTotals());
    }
    return s;
  }

  @override
  Future<FoodLogEntry> add({
    required Object? foodId,
    required FoodMeal meal,
    required FoodAmount amount,
    required String clientEntryId,
    DateTime? date,
  }) async {
    addCalls.add(AddCall(foodId, meal, amount, clientEntryId, date));
    if (addErrors.isNotEmpty) throw addErrors.removeAt(0);
    // The server answer has values the client could not have computed.
    final entry = FoodLogEntry.fromJson(entryJson(id: 50 + addCalls.length));
    entries.add(entry);
    totals = const FoodTotals(kcal: 412.4, proteinG: 8.5);
    return entry;
  }

  @override
  Future<FoodLogEntry> update(
    Object? id, {
    FoodMeal? meal,
    DateTime? date,
    FoodAmount? amount,
  }) async => entries.first;

  @override
  Future<void> delete(Object? id) async {
    entries.removeWhere((e) => e.id == id);
  }

  @override
  Future<FoodParse> parse(String text, {FoodMeal? meal, DateTime? date}) async {
    parseTexts.add(text);
    if (parseErrors.isNotEmpty) throw parseErrors.removeAt(0);
    return parseResult!;
  }

  @override
  Future<FoodLogDay> confirm(
    Object? parseId, {
    required List<ConfirmLine> items,
    FoodMeal? meal,
    DateTime? date,
  }) async {
    confirmCalls.add((parseId: parseId, items: items, meal: meal));
    if (confirmError != null) throw confirmError!;
    entries.add(FoodLogEntry.fromJson(entryJson(id: 90)));
    return FoodLogDay(date: null, entries: entries, totals: totals);
  }
}

Map<String, dynamic> aiLine({
  required String id,
  required String text,
  Map<String, dynamic>? match,
  List<Map<String, dynamic>> candidates = const [],
  Map<String, dynamic>? portion,
  Object? quantity,
  String? unit,
  Object? grams,
  List<String> needs = const [],
  Map<String, dynamic>? preview,
}) => {
  'line_id': id,
  'food_text': text,
  'quantity': quantity,
  'unit': unit,
  'preparation': null,
  'size': null,
  'match': match,
  'candidates': candidates,
  'portion': portion,
  'grams': grams,
  'needs': needs,
  'preview': preview,
};

FoodParse twoLineParse() => FoodParse.fromJson({
  'data': {
    'parse_id': 'p1',
    'status': 'needs_clarification',
    'meal': 'breakfast',
    'date': '2026-11-09',
    'items': [
      aiLine(
        id: 'lA',
        text: 'eggs',
        match: {
          'food_id': 5,
          'name_en': 'Egg',
          'name_ar': 'بيض',
          'data_quality': 'measured',
          'reviewed': true,
        },
        portion: {'id': 9, 'name_en': 'large', 'name_ar': 'كبيرة', 'grams': 50},
        needs: ['quantity'],
      ),
      aiLine(
        id: 'lB',
        text: 'bread',
        match: {
          'food_id': 6,
          'name_en': 'Bread',
          'name_ar': 'خبز',
          'data_quality': 'estimated',
          'reviewed': false,
        },
        quantity: 100,
        unit: 'g',
        grams: 100,
        preview: {
          'kcal': 265,
          'protein_g': 9,
          'carbs_g': 49,
          'fat_g': 3.2,
          'fiber_g': null,
          'sodium_mg': null,
        },
      ),
    ],
    'questions': ['How many eggs?'],
    'totals_preview': null,
  },
  'meta': {
    'ai_generated': true,
    'model': 'm',
    'disclaimer': 'Values come from the food database.',
  },
});

FoodSummary summaryWithTargets() => FoodSummary.fromJson({
  'data': {
    'entry_count': 1,
    'totals': {'kcal': 500},
    'plan': {'id': 1, 'source': 'coach', 'title': 'Cut plan'},
    'targets': {'kcal': 2000, 'protein_g': 150, 'carbs_g': 200, 'fat_g': 60},
    'remaining': {'kcal': 1500, 'protein_g': 120, 'carbs_g': 150, 'fat_g': 50},
  },
});

Widget harness(
  Widget home, {
  AppStrings strings = AppStrings.english,
  bool rtl = false,
}) => MaterialApp(
  theme: buildAppTheme(),
  builder: (context, child) => Directionality(
    textDirection: rtl ? TextDirection.rtl : TextDirection.ltr,
    child: child!,
  ),
  home: AppStringsScope(strings: strings, child: home),
);

Future<void> settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 100));
  await tester.pump(const Duration(milliseconds: 100));
  await tester.pump(const Duration(milliseconds: 700));
}

void tallSurface(WidgetTester tester) {
  tester.view.physicalSize = const Size(800, 2600);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
}

Future<FakeFoodLogRepository> openLog(
  WidgetTester tester, {
  FakeFoodLogRepository? repo,
  AppStrings strings = AppStrings.english,
  bool rtl = false,
}) async {
  tallSurface(tester);
  final fake = repo ?? FakeFoodLogRepository();
  await tester.pumpWidget(
    harness(
      FoodLogScreen(repository: fake, today: DateTime(2026, 11, 9)),
      strings: strings,
      rtl: rtl,
    ),
  );
  await settle(tester);
  return fake;
}

Future<void> tapText(WidgetTester tester, String text) async {
  final finder = find.text(text);
  await tester.ensureVisible(finder.first);
  await tester.tap(finder.first);
  await settle(tester);
}

bool enabled(WidgetTester tester, String label) =>
    tester.widget<OmrButton>(find.widgetWithText(OmrButton, label)).onPressed !=
    null;

ApiException apiError(int status, String code, {int? retry, String? feature}) =>
    ApiException.server(
      message: 'server says no',
      statusCode: status,
      code: code,
      retryAfterSeconds: retry,
      feature: feature,
    );

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en');
    await initializeDateFormatting('ar');
  });

  group('day log', () {
    testWidgets('shows totals without targets and never invents them', (
      tester,
    ) async {
      final repo = FakeFoodLogRepository()
        ..totals = const FoodTotals(
          kcal: 640,
          proteinG: 40,
          carbsG: 70,
          fatG: 20,
          fiberG: 8,
          sodiumMg: 900,
        );
      await openLog(tester, repo: repo);
      expect(find.byKey(const ValueKey('food-totals-card')), findsOneWidget);
      expect(find.text('640'), findsOneWidget);
      expect(find.textContaining('Target'), findsNothing);
      expect(find.textContaining('Remaining'), findsNothing);
      expect(find.text('Unknown'), findsNothing);
      expect(find.text('Nothing logged yet'), findsOneWidget);
    });

    testWidgets('shows targets and remaining when the backend sends them', (
      tester,
    ) async {
      final repo = FakeFoodLogRepository()
        ..totals = const FoodTotals(kcal: 500, fiberG: 5, sodiumMg: 100)
        ..summaryResult = summaryWithTargets();
      await openLog(tester, repo: repo);
      // Calories ring: target and remaining beside it.
      expect(find.text('2,000 kcal'), findsOneWidget);
      expect(find.text('1,500 kcal'), findsOneWidget);
      // Macro rows: "eaten / target unit".
      expect(find.text('0 / 150 g'), findsOneWidget);
      expect(find.text('Targets from Cut plan'), findsOneWidget);
    });

    testWidgets('fiber and sodium show Unknown when listed in totals.unknown', (
      tester,
    ) async {
      final repo = FakeFoodLogRepository()
        ..totals = const FoodTotals(
          kcal: 300,
          fiberG: 0,
          sodiumMg: 0,
          unknown: {'fiber_g', 'sodium_mg'},
        );
      await openLog(tester, repo: repo);
      expect(find.text('Unknown'), findsNWidgets(2));
      expect(find.textContaining('totals are unknown'), findsOneWidget);
    });

    testWidgets('groups entries by meal and changing day reloads', (
      tester,
    ) async {
      final repo = FakeFoodLogRepository();
      repo.entries.add(FoodLogEntry.fromJson(entryJson()));
      await openLog(tester, repo: repo);
      expect(find.text('Lunch'), findsOneWidget);
      expect(find.text('Rice, cooked'), findsOneWidget);
      await tester.tap(find.byTooltip('Next day'));
      await settle(tester);
      expect(repo.dayRequests.last, DateTime(2026, 11, 10));
    });

    testWidgets('delete asks for confirmation then removes the entry', (
      tester,
    ) async {
      final repo = FakeFoodLogRepository();
      repo.entries.add(FoodLogEntry.fromJson(entryJson()));
      await openLog(tester, repo: repo);
      await tester.tap(find.byTooltip('Delete this entry?'));
      await settle(tester);
      expect(repo.entries, hasLength(1));
      await tester.tap(find.widgetWithText(OmrButton, 'Delete'));
      await settle(tester);
      expect(repo.entries, isEmpty);
      expect(find.text('Entry deleted'), findsOneWidget);
    });

    testWidgets('403 subscription_feature_required shows the plan panel', (
      tester,
    ) async {
      final repo = FakeFoodLogRepository()
        ..dayError = apiError(
          403,
          'subscription_feature_required',
          feature: 'nutrition',
        );
      await openLog(tester, repo: repo);
      expect(
        find.byKey(const ValueKey('feature-required-panel')),
        findsOneWidget,
      );
      expect(find.text('View plans'), findsOneWidget);
    });
  });

  group('manual add', () {
    testWidgets(
      'debounced search, sends client_entry_id, shows server values',
      (tester) async {
        final repo = await openLog(tester);
        await tapText(tester, 'Add food');
        expect(find.byType(FoodSearchScreen), findsOneWidget);

        // One character: no request.
        await tester.enterText(find.byType(TextField), 'r');
        await tester.pump(foodSearchDebounce * 2);
        expect(repo.searches, isEmpty);

        // Typing quickly yields a single debounced request.
        await tester.enterText(find.byType(TextField), 'ri');
        await tester.pump(const Duration(milliseconds: 100));
        await tester.enterText(find.byType(TextField), 'ric');
        await tester.pump(
          foodSearchDebounce + const Duration(milliseconds: 50),
        );
        await settle(tester);
        expect(repo.searches, ['ric']);

        expect(find.text('Rice, cooked'), findsOneWidget);
        expect(find.textContaining('per 100 g'), findsOneWidget);
        expect(find.text('Reviewed'), findsNothing);
        expect(find.text('Measured'), findsOneWidget);
        expect(find.textContaining('USDA FoodData Central'), findsOneWidget);
        expect(find.textContaining('usda'), findsNothing);

        await tester.tap(find.text('Rice, cooked'));
        await settle(tester);
        expect(find.byType(FoodAmountSheet), findsOneWidget);
        // Display-only estimate, labelled as such (default portion 1 x 158 g).
        expect(find.textContaining('Estimate from per-100 g'), findsOneWidget);

        await tester.tap(find.widgetWithText(OmrButton, 'Save'));
        await settle(tester);

        expect(repo.addCalls, hasLength(1));
        final call = repo.addCalls.single;
        expect(call.clientEntryId, isNotEmpty);
        expect(call.foodId, 7);
        expect(call.amount.portionId, 3);
        expect(call.amount.count, 1);
        expect(call.date, DateTime(2026, 11, 9));

        // Back on the log: server values (412 kcal) and success feedback.
        expect(find.byType(FoodLogScreen), findsOneWidget);
        expect(find.text('412'), findsOneWidget);
        expect(find.text('Food added'), findsOneWidget);
      },
    );

    testWidgets('retry of an unchanged add reuses the client_entry_id', (
      tester,
    ) async {
      final repo = await openLog(tester);
      repo.addErrors.add(
        const ApiException.network(
          'Connection timed out. Check your network and retry.',
        ),
      );
      await tapText(tester, 'Add food');
      await tester.enterText(find.byType(TextField), 'ric');
      await tester.pump(foodSearchDebounce + const Duration(milliseconds: 50));
      await settle(tester);
      await tester.tap(find.text('Rice, cooked'));
      await settle(tester);
      await tester.tap(find.widgetWithText(OmrButton, 'Save'));
      await settle(tester);
      expect(repo.addCalls, hasLength(1));
      expect(find.byType(FoodAmountSheet), findsOneWidget);
      await tester.tap(find.widgetWithText(OmrButton, 'Save'));
      await settle(tester);
      expect(repo.addCalls, hasLength(2));
      expect(repo.addCalls[1].clientEntryId, repo.addCalls[0].clientEntryId);
    });
  });

  group('describe with Spartan AI', () {
    Future<FakeFoodLogRepository> openAi(
      WidgetTester tester, {
      FakeFoodLogRepository? repo,
    }) async {
      final fake = await openLog(tester, repo: repo);
      await tapText(tester, 'Describe with Spartan AI');
      expect(find.byType(FoodAiScreen), findsOneWidget);
      return fake;
    }

    Future<void> analyze(WidgetTester tester) async {
      await tester.enterText(find.byType(TextField), 'two eggs and bread');
      await tester.pump();
      await tester.tap(find.widgetWithText(OmrButton, 'Analyze'));
      await settle(tester);
    }

    testWidgets('preview blocks confirm until quantity; saves only on confirm '
        'and only included lines', (tester) async {
      final repo = FakeFoodLogRepository()..parseResult = twoLineParse();
      await openAi(tester, repo: repo);
      await analyze(tester);

      // Preview: nothing saved yet, disclaimer + question + engine preview.
      expect(repo.addCalls, isEmpty);
      expect(repo.confirmCalls, isEmpty);
      expect(
        find.textContaining('Nutrition values come from the food database'),
        findsOneWidget,
      );
      expect(find.text('Values come from the food database.'), findsOneWidget);
      expect(find.text('How many eggs?'), findsOneWidget);
      expect(find.textContaining('265'), findsOneWidget);
      expect(find.text('Enter an amount'), findsOneWidget);
      expect(enabled(tester, 'Confirm and save'), isFalse);

      // Remove the bread line, choose the portion and a count for the eggs.
      await tester.tap(find.byTooltip('Remove this item').at(1));
      await settle(tester);
      await tester.tap(find.text('large'));
      await settle(tester);
      await tester.enterText(find.byType(TextField).first, '2');
      await tester.pump();
      expect(enabled(tester, 'Confirm and save'), isTrue);
      expect(repo.confirmCalls, isEmpty);

      await tester.tap(find.widgetWithText(OmrButton, 'Confirm and save'));
      await settle(tester);

      expect(repo.confirmCalls, hasLength(1));
      final call = repo.confirmCalls.single;
      expect(call.parseId, 'p1');
      expect(call.items, hasLength(1));
      expect(call.items.single.lineId, 'lA');
      expect(call.items.single.foodId, 5);
      expect(call.items.single.amount.portionId, 9);
      expect(call.items.single.amount.count, 2);
      expect(call.items.single.clientEntryId, isNotEmpty);
      expect(repo.addCalls, isEmpty);

      // Day log refreshed from the server and success shown.
      expect(find.byType(FoodLogScreen), findsOneWidget);
      expect(find.text('Meal saved'), findsOneWidget);
      expect(find.text('Rice, cooked'), findsOneWidget);
    });

    Map<String, dynamic> totalsParse({required bool withUnresolved}) => {
      'data': {
        'parse_id': 'pT',
        'status': withUnresolved ? 'needs_clarification' : 'ready',
        'meal': 'snack',
        'date': '2026-11-09',
        'items': [
          aiLine(
            id: 'lB',
            text: 'banana',
            match: {
              'food_id': 6,
              'name_en': 'Banana',
              'name_ar': 'موز',
              'data_quality': 'measured',
              'reviewed': true,
            },
            quantity: 150,
            unit: 'g',
            grams: 150,
            preview: {
              'kcal': 146,
              'protein_g': 1.1,
              'carbs_g': 34.5,
              'fat_g': 0.4,
            },
          ),
          if (withUnresolved)
            aiLine(
              id: 'lY',
              text: 'greek yogurt',
              candidates: [
                {
                  'food_id': 21,
                  'name_en': 'Yogurt, Greek, nonfat',
                  'name_ar': null,
                },
                {
                  'food_id': 22,
                  'name_en': 'Yogurt, Greek, whole',
                  'name_ar': null,
                },
              ],
              quantity: 200,
              unit: 'g',
              grams: 200,
              needs: ['food'],
            ),
        ],
        'questions': [],
        // The server total covers only the resolved line (the banana).
        'totals_preview': {
          'kcal': 146,
          'protein_g': 1.1,
          'carbs_g': 34.5,
          'fat_g': 0.4,
        },
      },
      'meta': {'disclaimer': null},
    };

    testWidgets('D31: the meal total is hidden while a line is unresolved, so '
        'it cannot read as the values of that line', (tester) async {
      final repo = FakeFoodLogRepository()
        ..parseResult = FoodParse.fromJson(totalsParse(withUnresolved: true));
      await openAi(tester, repo: repo);
      await analyze(tester);
      expect(find.byKey(const ValueKey('food-ai-meal-total')), findsNothing);
      // Only the banana's own line preview is shown.
      expect(find.byKey(const ValueKey('food-preview')), findsOneWidget);
    });

    testWidgets('D31: with every line resolved the meal total has a heading', (
      tester,
    ) async {
      final repo = FakeFoodLogRepository()
        ..parseResult = FoodParse.fromJson(totalsParse(withUnresolved: false));
      await openAi(tester, repo: repo);
      await analyze(tester);
      expect(find.byKey(const ValueKey('food-ai-meal-total')), findsOneWidget);
      expect(find.text('Meal total'), findsOneWidget);
    });

    testWidgets('a line that needs the food offers candidates and blocks '
        'confirm until one is chosen', (tester) async {
      final repo = FakeFoodLogRepository()
        ..parseResult = FoodParse.fromJson({
          'data': {
            'parse_id': 'p2',
            'status': 'needs_clarification',
            'meal': 'lunch',
            'date': '2026-11-09',
            'items': [
              aiLine(
                id: 'lX',
                text: 'rice',
                candidates: [
                  {
                    'food_id': 11,
                    'name_en': 'White rice',
                    'name_ar': 'أرز أبيض',
                  },
                  {
                    'food_id': 12,
                    'name_en': 'Brown rice',
                    'name_ar': 'أرز بني',
                  },
                ],
                quantity: 150,
                unit: 'g',
                grams: 150,
                needs: ['food'],
              ),
            ],
            'questions': [],
            'totals_preview': null,
          },
          'meta': {'disclaimer': null},
        });
      await openAi(tester, repo: repo);
      await analyze(tester);
      expect(find.text('Choose the food'), findsOneWidget);
      expect(enabled(tester, 'Confirm and save'), isFalse);
      await tester.tap(find.text('Brown rice'));
      await settle(tester);
      // O11: the chosen candidate is marked with a checkmark.
      final chosen = tester.widget<ChoiceChip>(
        find.widgetWithText(ChoiceChip, 'Brown rice'),
      );
      expect(chosen.selected, isTrue);
      expect(chosen.showCheckmark, isTrue);
      expect(enabled(tester, 'Confirm and save'), isTrue);
      await tester.tap(find.widgetWithText(OmrButton, 'Confirm and save'));
      await settle(tester);
      expect(repo.confirmCalls.single.items.single.foodId, 12);
      expect(repo.confirmCalls.single.items.single.amount.grams, 150);
    });

    for (final c in [
      (
        'ai_unavailable',
        503,
        'Spartan AI is not available right now. Add food manually.',
        false,
      ),
      (
        'ai_timeout',
        504,
        'Spartan AI took too long to answer. Try again or add food manually.',
        true,
      ),
      (
        'ai_busy',
        429,
        'Spartan AI is busy. Try again shortly or add food manually.',
        true,
      ),
      (
        'ai_invalid_output',
        502,
        'Spartan AI could not read that. Try again or add food manually.',
        true,
      ),
    ]) {
      testWidgets('${c.$1}: shows message, manual fallback'
          '${c.$4 ? ' and retry' : ', no retry'}', (tester) async {
        final repo = FakeFoodLogRepository()
          ..parseResult = twoLineParse()
          ..parseErrors.add(apiError(c.$2, c.$1));
        await openAi(tester, repo: repo);
        await analyze(tester);
        expect(find.text(c.$3), findsOneWidget);
        expect(find.text('Search food manually'), findsOneWidget);
        expect(find.text('Retry'), c.$4 ? findsOneWidget : findsNothing);
        // Never a fabricated result.
        expect(find.text('Confirm and save'), findsNothing);
        expect(repo.confirmCalls, isEmpty);

        if (c.$4) {
          await tester.tap(find.text('Retry'));
          await settle(tester);
          expect(repo.parseTexts, hasLength(2));
          expect(find.text('Confirm and save'), findsOneWidget);
        } else {
          await tester.tap(find.text('Search food manually'));
          await settle(tester);
          expect(find.byType(FoodSearchScreen), findsOneWidget);
        }
      });
    }

    testWidgets('Retry-After disables retry until the wait elapses', (
      tester,
    ) async {
      final repo = FakeFoodLogRepository()
        ..parseResult = twoLineParse()
        ..parseErrors.add(apiError(429, 'too_many_requests', retry: 3));
      await openAi(tester, repo: repo);
      await analyze(tester);
      expect(find.text('Retry in 3 s'), findsOneWidget);
      expect(enabled(tester, 'Retry in 3 s'), isFalse);
      await tester.pump(const Duration(seconds: 1));
      expect(find.text('Retry in 2 s'), findsOneWidget);
      await tester.pump(const Duration(seconds: 3));
      expect(find.text('Retry'), findsOneWidget);
      expect(enabled(tester, 'Retry'), isTrue);
    });

    testWidgets('manual fallback from an AI error opens search', (
      tester,
    ) async {
      final repo = FakeFoodLogRepository()
        ..parseErrors.add(apiError(503, 'ai_unavailable'));
      await openAi(tester, repo: repo);
      await analyze(tester);
      await tester.tap(find.text('Search food manually'));
      await settle(tester);
      expect(find.byType(FoodSearchScreen), findsOneWidget);
      expect(find.byType(FoodAiScreen), findsNothing);
    });

    testWidgets('expired parse (404) on confirm asks to describe again', (
      tester,
    ) async {
      final repo = FakeFoodLogRepository()
        ..parseResult = twoLineParse()
        ..confirmError = apiError(404, 'not_found');
      await openAi(tester, repo: repo);
      await analyze(tester);
      await tester.enterText(find.byType(TextField).first, '2');
      await tester.pump();
      await tester.tap(find.widgetWithText(OmrButton, 'Confirm and save'));
      await settle(tester);
      expect(
        find.text('This description expired. Describe your meal again.'),
        findsOneWidget,
      );
      expect(find.widgetWithText(OmrButton, 'Analyze'), findsOneWidget);
      expect(repo.entries, isEmpty);
    });

    testWidgets('403 feature required on describe shows the plan panel', (
      tester,
    ) async {
      final repo = FakeFoodLogRepository()
        ..parseErrors.add(
          apiError(403, 'subscription_feature_required', feature: 'nutrition'),
        );
      await openAi(tester, repo: repo);
      await analyze(tester);
      expect(
        find.byKey(const ValueKey('feature-required-panel')),
        findsOneWidget,
      );
    });
  });

  group('RTL', () {
    testWidgets('Arabic log renders with targets and unknown nutrients', (
      tester,
    ) async {
      final repo = FakeFoodLogRepository()
        ..totals = const FoodTotals(
          kcal: 500,
          fiberG: 0,
          sodiumMg: 0,
          unknown: {'fiber_g'},
        )
        ..summaryResult = summaryWithTargets();
      repo.entries.add(FoodLogEntry.fromJson(entryJson()));
      await openLog(tester, repo: repo, strings: AppStrings.arabic, rtl: true);
      expect(tester.takeException(), isNull);
      expect(find.text('سجل الطعام'), findsOneWidget);
      expect(find.text('غير معروف'), findsWidgets);
      expect(find.text('الغداء'), findsOneWidget);
      expect(
        Directionality.of(tester.element(find.byType(FoodTotalsCard))),
        TextDirection.rtl,
      );
    });

    testWidgets('Arabic AI preview renders without overflow', (tester) async {
      final repo = FakeFoodLogRepository()..parseResult = twoLineParse();
      tallSurface(tester);
      await tester.pumpWidget(
        harness(
          FoodAiScreen(date: DateTime(2026, 11, 9), repository: repo),
          strings: AppStrings.arabic,
          rtl: true,
        ),
      );
      await settle(tester);
      await tester.enterText(find.byType(TextField), 'بيضتان وخبز');
      await tester.pump();
      await tester.tap(find.widgetWithText(OmrButton, 'تحليل'));
      await settle(tester);
      expect(tester.takeException(), isNull);
      expect(find.text('بيض'), findsOneWidget);
    });
  });
}
