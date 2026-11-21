import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/spartan_ai/ai_models.dart';
import 'package:mobile/features/spartan_ai/ai_plan_widgets.dart';
import 'package:mobile/features/spartan_ai/ai_view_model.dart';
import 'package:mobile/localization/ai_strings.dart';
import 'package:mobile/localization/app_strings.dart';

/// D22: the AI plan day header read "Day 2 • Day 2" when the model named a
/// day generically. Generic names are hidden; real names are kept.
void main() {
  Future<void> pumpPlan(
    WidgetTester tester,
    AppStrings strings,
    List<AiWorkoutDay> days,
  ) async {
    await tester.pumpWidget(
      MaterialApp(
        theme: buildAppTheme(),
        home: Directionality(
          textDirection: strings == AppStrings.arabic
              ? TextDirection.rtl
              : TextDirection.ltr,
          child: AppStringsScope(
            strings: strings,
            child: Scaffold(
              body: SingleChildScrollView(
                child: AiWorkoutPlanCard(
                  plan: AiWorkoutPlan(name: 'Plan', days: days),
                  state: const AiAdoptionState(),
                  onChoose: () {},
                ),
              ),
            ),
          ),
        ),
      ),
    );
    await tester.pump();
  }

  for (final strings in [AppStrings.english, AppStrings.arabic]) {
    final lang = strings == AppStrings.arabic ? 'AR' : 'EN';

    testWidgets('$lang: generic "Day N" names are not repeated', (
      tester,
    ) async {
      await pumpPlan(tester, strings, const [
        AiWorkoutDay(dayNumber: 1, name: 'Day 1'),
        AiWorkoutDay(dayNumber: 2, name: 'day 2'),
        AiWorkoutDay(dayNumber: 3, name: ''),
      ]);
      for (final n in [1, 2, 3]) {
        expect(find.text(strings.aiDayLabel(n)), findsOneWidget);
      }
      expect(find.textContaining('•  Day'), findsNothing);
      expect(find.textContaining('•  day'), findsNothing);
    });

    testWidgets('$lang: a meaningful or mismatched name is kept', (
      tester,
    ) async {
      await pumpPlan(tester, strings, const [
        AiWorkoutDay(dayNumber: 1, name: 'Push'),
        AiWorkoutDay(dayNumber: 2, name: 'Day 5'),
      ]);
      expect(find.text('${strings.aiDayLabel(1)}  •  Push'), findsOneWidget);
      expect(find.text('${strings.aiDayLabel(2)}  •  Day 5'), findsOneWidget);
    });
  }
}
