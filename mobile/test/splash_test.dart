import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/splash/splash_screen.dart';
import 'package:mobile/localization/app_strings.dart';

Widget _host({required bool reduced, VoidCallback? onEnter}) => MediaQuery(
  data: MediaQueryData(disableAnimations: reduced),
  child: MaterialApp(
    theme: buildAppTheme(),
    home: AppStringsScope(
      strings: AppStrings.english,
      child: SplashScreen(onEnterArena: onEnter ?? () {}),
    ),
  ),
);

void main() {
  testWidgets('splash is fully static under reduced motion', (tester) async {
    var entered = false;
    await tester.pumpWidget(
      _host(reduced: true, onEnter: () => entered = true),
    );
    await tester.pump(const Duration(milliseconds: 50));
    expect(tester.hasRunningAnimations, isFalse);
    expect(find.text('ONE MORE REP'), findsOneWidget);
    expect(find.text(AppStrings.english.splashCta), findsOneWidget);
    // Final state is visible immediately.
    final opacity = tester.widget<Opacity>(
      find
          .ancestor(
            of: find.text('ONE MORE REP'),
            matching: find.byType(Opacity),
          )
          .first,
    );
    expect(opacity.opacity, 1.0);
    await tester.tap(find.text(AppStrings.english.splashCta));
    expect(entered, isTrue);
    expect(tester.takeException(), isNull);
  });

  testWidgets('splash plays a staged entrance when motion is allowed', (
    tester,
  ) async {
    await tester.pumpWidget(_host(reduced: false));
    await tester.pump(const Duration(milliseconds: 100));
    expect(tester.hasRunningAnimations, isTrue);
    await tester.pump(const Duration(seconds: 3));
    expect(find.text('ONE MORE REP'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
