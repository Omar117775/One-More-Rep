import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/components/common.dart';
import 'package:mobile/localization/app_strings.dart';

/// Regression (QA 2026-11-17): the password show/hide buttons on sign-in,
/// register and delete-account had no tooltip, so TalkBack announced an
/// unlabeled button.
void main() {
  Widget host(
    AppStrings strings, {
    required bool obscured,
    VoidCallback? onPressed,
  }) {
    return MaterialApp(
      home: AppStringsScope(
        strings: strings,
        child: Scaffold(
          body: Center(
            child: PasswordVisibilityToggle(
              obscured: obscured,
              onPressed: onPressed ?? () {},
            ),
          ),
        ),
      ),
    );
  }

  testWidgets('labels the toggle for screen readers in English', (
    tester,
  ) async {
    final semantics = tester.ensureSemantics();

    await tester.pumpWidget(host(AppStrings.fallback, obscured: true));
    expect(
      tester.getSemantics(find.byType(IconButton)),
      isSemantics(tooltip: 'Show password', isButton: true),
    );

    await tester.pumpWidget(host(AppStrings.fallback, obscured: false));
    expect(
      tester.getSemantics(find.byType(IconButton)),
      isSemantics(tooltip: 'Hide password', isButton: true),
    );

    semantics.dispose();
  });

  testWidgets('labels the toggle in Arabic', (tester) async {
    final semantics = tester.ensureSemantics();

    await tester.pumpWidget(host(AppStrings.arabic, obscured: true));
    expect(
      tester.getSemantics(find.byType(IconButton)),
      isSemantics(tooltip: 'إظهار كلمة المرور', isButton: true),
    );

    semantics.dispose();
  });

  testWidgets('invokes the callback when tapped', (tester) async {
    var taps = 0;
    await tester.pumpWidget(
      host(AppStrings.fallback, obscured: true, onPressed: () => taps++),
    );
    await tester.tap(find.byType(PasswordVisibilityToggle));
    expect(taps, 1);
  });
}
