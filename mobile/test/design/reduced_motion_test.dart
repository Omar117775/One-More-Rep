import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/components/spartan_companion.dart';
import 'package:mobile/components/states.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/design/motion/count_up_number.dart';
import 'package:mobile/design/motion/progress_ring_bar.dart';

final _theme = buildAppTheme();

Widget _host(Widget child, {required bool reduced}) => MediaQuery(
  data: MediaQueryData(disableAnimations: reduced),
  child: MaterialApp(
    theme: _theme,
    home: Scaffold(body: Center(child: child)),
  ),
);

void main() {
  group('spartan companion', () {
    testWidgets('training loop runs normally', (tester) async {
      await tester.pumpWidget(
        _host(
          const SpartanCompanion(state: SpartanState.training),
          reduced: false,
        ),
      );
      await tester.pump(const Duration(milliseconds: 200));
      expect(tester.hasRunningAnimations, isTrue);
    });

    testWidgets('training loop is static under reduced motion', (tester) async {
      await tester.pumpWidget(
        _host(
          const SpartanCompanion(state: SpartanState.training),
          reduced: true,
        ),
      );
      await tester.pump(const Duration(milliseconds: 200));
      expect(tester.hasRunningAnimations, isFalse);
    });
  });

  group('page transitions', () {
    Future<int> transitionAncestors(
      WidgetTester tester, {
      required bool reduced,
    }) async {
      await tester.pumpWidget(const SizedBox.shrink());
      await tester.pumpWidget(
        MediaQuery(
          data: MediaQueryData(disableAnimations: reduced),
          child: MaterialApp(
            theme: _theme,
            home: Builder(
              builder: (context) => TextButton(
                onPressed: () => Navigator.of(context).push(
                  MaterialPageRoute<void>(
                    builder: (_) => const Scaffold(body: Text('next')),
                  ),
                ),
                child: const Text('go'),
              ),
            ),
          ),
        ),
      );
      await tester.tap(find.text('go'));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 100));
      final count =
          find
              .ancestor(
                of: find.text('next'),
                matching: find.byType(ScaleTransition),
              )
              .evaluate()
              .length +
          find
              .ancestor(
                of: find.text('next'),
                matching: find.byType(SlideTransition),
              )
              .evaluate()
              .length;
      await tester.pumpAndSettle();
      expect(find.text('next'), findsOneWidget);
      return count;
    }

    testWidgets('reduced motion drops the slide and scale, keeps the fade', (
      tester,
    ) async {
      final normal = await transitionAncestors(tester, reduced: false);
      final reduced = await transitionAncestors(tester, reduced: true);
      expect(normal - reduced, 2);
    });
  });

  group('progress ring', () {
    Future<bool> animatesOnChange(WidgetTester tester, bool reduced) async {
      Widget build(double v) =>
          _host(ProgressRingBar(value: v, size: 80), reduced: reduced);
      await tester.pumpWidget(build(0.2));
      await tester.pump(const Duration(milliseconds: 300));
      await tester.pumpWidget(build(0.9));
      await tester.pump(const Duration(milliseconds: 50));
      return tester.hasRunningAnimations;
    }

    testWidgets('animates normally', (tester) async {
      expect(await animatesOnChange(tester, false), isTrue);
    });

    testWidgets('jumps to the final sweep under reduced motion', (
      tester,
    ) async {
      expect(await animatesOnChange(tester, true), isFalse);
    });
  });

  group('count-up number', () {
    Widget build(double v, bool reduced) => _host(
      CountUpNumber(value: v, format: (x) => x.round().toString()),
      reduced: reduced,
    );

    testWidgets('counts through intermediate values normally', (tester) async {
      await tester.pumpWidget(build(10, false));
      await tester.pumpWidget(build(90, false));
      await tester.pump(const Duration(milliseconds: 100));
      expect(find.text('90'), findsNothing);
      await tester.pumpAndSettle();
      expect(find.text('90'), findsOneWidget);
    });

    testWidgets('shows the final value at once under reduced motion', (
      tester,
    ) async {
      await tester.pumpWidget(build(10, true));
      await tester.pump(const Duration(milliseconds: 500));
      await tester.pumpWidget(build(90, true));
      await tester.pump(const Duration(milliseconds: 50));
      expect(find.text('90'), findsOneWidget);
      expect(tester.hasRunningAnimations, isFalse);
    });
  });

  group('skeleton', () {
    testWidgets('pulses normally', (tester) async {
      await tester.pumpWidget(
        _host(const OmrSkeleton(width: 80), reduced: false),
      );
      await tester.pump(const Duration(milliseconds: 200));
      expect(tester.hasRunningAnimations, isTrue);
    });

    testWidgets('is static under reduced motion', (tester) async {
      await tester.pumpWidget(
        _host(const OmrSkeleton(width: 80), reduced: true),
      );
      await tester.pump(const Duration(milliseconds: 200));
      expect(tester.hasRunningAnimations, isFalse);
    });
  });
}
