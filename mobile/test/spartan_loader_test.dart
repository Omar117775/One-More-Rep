import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/components/spartan_loader.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/localization/app_strings.dart';

Widget _host(
  Widget child, {
  bool reduced = false,
  AppStrings strings = AppStrings.english,
}) {
  return MaterialApp(
    theme: buildAppTheme(),
    builder: (context, app) => MediaQuery(
      data: MediaQuery.of(context).copyWith(disableAnimations: reduced),
      child: AppStringsScope(
        strings: strings,
        child: Directionality(
          textDirection: strings.localeName == 'ar'
              ? TextDirection.rtl
              : TextDirection.ltr,
          child: app!,
        ),
      ),
    ),
    home: Scaffold(body: Center(child: child)),
  );
}

void main() {
  for (final size in SpartanLoaderSize.values) {
    testWidgets('renders the animated helmet at ${size.name}', (tester) async {
      await tester.pumpWidget(_host(SpartanLoader(size: size)));
      await tester.pump(const Duration(milliseconds: 600));

      expect(
        find.byKey(const ValueKey('spartan-loader-animated')),
        findsOneWidget,
      );
      final box = tester.getSize(
        find.byKey(const ValueKey('spartan-loader-animated')),
      );
      expect(box.width, size.extent);
      expect(
        find.byKey(const ValueKey('spartan-loader-progress')),
        findsNothing,
      );
      expect(tester.takeException(), isNull);
    });
  }

  testWidgets('reduced motion shows the static helmet and a progress bar', (
    tester,
  ) async {
    await tester.pumpWidget(_host(const SpartanLoader(), reduced: true));
    await tester.pump();

    expect(find.byKey(const ValueKey('spartan-loader-static')), findsOneWidget);
    expect(find.byKey(const ValueKey('spartan-loader-animated')), findsNothing);
    expect(
      find.byKey(const ValueKey('spartan-loader-progress')),
      findsOneWidget,
    );
  });

  testWidgets('reduced motion at the small size has no progress bar', (
    tester,
  ) async {
    await tester.pumpWidget(
      _host(const SpartanLoader(size: SpartanLoaderSize.small), reduced: true),
    );
    await tester.pump();

    expect(find.byKey(const ValueKey('spartan-loader-static')), findsOneWidget);
    expect(find.byKey(const ValueKey('spartan-loader-progress')), findsNothing);
  });

  testWidgets('exposes a localized semantics label', (tester) async {
    final handle = tester.ensureSemantics();
    await tester.pumpWidget(_host(const SpartanLoader()));
    await tester.pump();
    expect(find.bySemanticsLabel('Loading'), findsOneWidget);

    await tester.pumpWidget(
      _host(const SpartanLoader(), strings: AppStrings.arabic),
    );
    await tester.pump();
    expect(find.bySemanticsLabel('جارٍ التحميل'), findsOneWidget);
    handle.dispose();
  });

  testWidgets('warm-up loader cycles bilingual captions', (tester) async {
    await tester.pumpWidget(
      _host(
        const SpartanLoader.warmUp(
          captionInterval: Duration(milliseconds: 500),
        ),
        strings: AppStrings.arabic,
      ),
    );
    await tester.pump();
    expect(find.text('جاري تجهيز السيرفر…'), findsOneWidget);

    await tester.pump(const Duration(milliseconds: 500));
    await tester.pump(const Duration(milliseconds: 400));
    expect(find.text('نجهّز الرمح…'), findsOneWidget);
  });
}
