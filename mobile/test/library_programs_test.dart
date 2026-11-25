import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/features/library/exercise_detail_screen.dart';
import 'package:mobile/features/library/library_screen.dart';
import 'package:mobile/features/library/mock_exercise_repository.dart';

import 'fake_auth_repository.dart';
import 'fakes.dart';

import 'package:mobile/design/app_icons.dart';

AppController _controller() => AppController(
  initialLanguageCode: 'en',
  tokenStore: MemoryTokenStore(),
  exercises: const MockExerciseRepository(),
  auth: FakeAuthRepository(),
  train: FakeTrainRepository(),
);

Future<void> _pump(WidgetTester tester, Widget child) async {
  tester.view.physicalSize = const Size(600, 1200);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(
    AppScope(
      controller: _controller(),
      child: MaterialApp(
        localizationsDelegates: const [
          GlobalMaterialLocalizations.delegate,
          GlobalWidgetsLocalizations.delegate,
        ],
        supportedLocales: const [Locale('en'), Locale('ar')],
        home: child,
      ),
    ),
  );
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 50));
}

void main() {
  testWidgets('exercise library renders catalog and opens detail', (
    tester,
  ) async {
    await _pump(tester, const LibraryScreen());

    // Header + search + filter chips render.
    expect(find.text('Exercise Library'), findsOneWidget);
    expect(find.byIcon(AppIcons.search), findsOneWidget);
    expect(find.byType(ChoiceChip), findsWidgets);

    // Mock catalog cards render; entries carry difficulty badges.
    expect(find.text('Barbell Bench Press'), findsOneWidget);
    expect(find.text('Beginner'), findsWidgets);

    // Opening a card pushes the detail screen with instructions.
    await tester.tap(find.text('Barbell Bench Press'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));
    expect(find.byType(ExerciseDetailScreen), findsOneWidget);
    expect(find.text('INSTRUCTIONS'), findsOneWidget);
    // The difficulty badge is also present (list cards behind remain in
    // the tree, hence findsWidgets rather than findsOneWidget).
    expect(find.text('Intermediate'), findsWidgets);

    // Back returns to the list.
    await tester.pageBack();
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));
    expect(find.byType(LibraryScreen), findsOneWidget);
  });

  testWidgets('exercise library filters by group chip', (tester) async {
    await _pump(tester, const LibraryScreen());

    // A chest exercise and a leg exercise both render initially.
    expect(find.text('Barbell Bench Press'), findsOneWidget);
    expect(find.text('Back Squat'), findsOneWidget);

    // Filter to Legs — chest entries leave the list.
    await tester.tap(find.text('Legs').first);
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 50));
    expect(find.text('Back Squat'), findsOneWidget);
    expect(find.text('Barbell Bench Press'), findsNothing);
  });
}
