import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/spartan_ai/ai_failure.dart';
import 'package:mobile/features/spartan_ai/ai_models.dart';
import 'package:mobile/features/spartan_ai/ai_plan_widgets.dart';
import 'package:mobile/features/spartan_ai/ai_view_model.dart';
import 'package:mobile/localization/ai_strings.dart';
import 'package:mobile/localization/app_strings.dart';

/// D29: AI nutrition plans show values calculated from the food database,
/// list foods that are not in the database, and flag older AI-estimated plans.
void main() {
  Map<String, Object?> planJson({bool fromDatabase = true}) => {
    'name': 'Lean bulk',
    'daily_kcal': 2400,
    'protein_g': 150,
    'carbs_g': 280,
    'fat_g': 70,
    'notes': '',
    if (fromDatabase) 'nutrition_source': 'food_database',
    'days': [
      {
        'day_of_week': null,
        'meals': [
          {
            'name': 'Breakfast',
            'time': '08:00',
            'items': [
              {
                'food': 'Oats, rolled',
                'quantity': 80,
                'unit': 'g',
                'kcal': 300,
                'protein_g': 10,
                'carbs_g': 54,
                'fat_g': 5,
                'food_id': 12,
                'grams': 80,
                'nutrition_source': 'food_database',
              },
            ],
          },
        ],
      },
    ],
    if (fromDatabase)
      'unmatched_items': [
        {'food': 'Protein bar', 'quantity': 1, 'unit': 'piece'},
      ],
  };

  Future<void> pump(WidgetTester tester, AiNutritionPlan plan) async {
    tester.view.physicalSize = const Size(390, 2000);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    await tester.pumpWidget(
      MaterialApp(
        theme: buildAppTheme(),
        home: AppStringsScope(
          strings: AppStrings.english,
          child: Scaffold(
            body: SingleChildScrollView(
              child: AiNutritionPlanCard(
                plan: plan,
                state: const AiAdoptionState(),
                onAdd: () {},
              ),
            ),
          ),
        ),
      ),
    );
    await tester.pump();
  }

  final en = AppStrings.english;

  testWidgets('food-database plan: source label and unmatched foods listed', (
    tester,
  ) async {
    final plan = AiNutritionPlan.fromJson(planJson());
    expect(plan.fromFoodDatabase, isTrue);
    expect(plan.unmatchedItems.single.food, 'Protein bar');
    await pump(tester, plan);
    expect(find.text(en.aiNutritionFromDatabase), findsOneWidget);
    expect(find.text(en.aiLegacyNutritionPlan), findsNothing);
    expect(find.text(en.aiUnmatchedTitle), findsOneWidget);
    expect(find.textContaining('Protein bar'), findsOneWidget);
  });

  testWidgets(
    'older plan without nutrition_source is flagged as AI-estimated',
    (tester) async {
      final plan = AiNutritionPlan.fromJson(planJson(fromDatabase: false));
      expect(plan.fromFoodDatabase, isFalse);
      await pump(tester, plan);
      expect(find.text(en.aiLegacyNutritionPlan), findsOneWidget);
      expect(find.text(en.aiUnmatchedTitle), findsNothing);
    },
  );

  test('ai_plan_outdated maps to its own localized failure', () {
    final failure = AiFailure.from(
      ApiException.server(
        message: 'raw',
        statusCode: 409,
        code: 'ai_plan_outdated',
      ),
    );
    expect(failure.kind, AiFailureKind.planOutdated);
    expect(en.aiFailureText(failure), isNot(contains('raw')));
  });
}
