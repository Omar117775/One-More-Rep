import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/components/buttons.dart';
import 'package:mobile/components/common.dart';
import 'package:mobile/components/list_row.dart';
import 'package:mobile/components/overlays.dart';
import 'package:mobile/components/progress_ring.dart';
import 'package:mobile/components/segmented_control.dart';
import 'package:mobile/components/stat_tile.dart';
import 'package:mobile/design/app_icons.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/localization/app_strings.dart';

Widget _host(Widget child, {TextDirection dir = TextDirection.ltr}) =>
    MaterialApp(
      theme: buildAppTheme(),
      home: Directionality(
        textDirection: dir,
        child: AppStringsScope(
          strings: AppStrings.english,
          child: Scaffold(body: Center(child: child)),
        ),
      ),
    );

void main() {
  testWidgets('OmrButton renders all variants, loading disables taps', (
    tester,
  ) async {
    var taps = 0;
    await tester.pumpWidget(
      _host(
        SingleChildScrollView(
          child: Column(
            children: [
              for (final v in OmrButtonVariant.values)
                OmrButton(
                  label: v.name,
                  variant: v,
                  icon: AppIcons.add,
                  onPressed: () => taps++,
                ),
              OmrButton(label: 'busy', loading: true, onPressed: () => taps++),
            ],
          ),
        ),
      ),
    );
    await tester.tap(find.text('primary'));
    await tester.tap(find.text('destructive'));
    expect(taps, 2);
    await tester.tap(
      find.byType(CircularProgressIndicator),
      warnIfMissed: false,
    );
    expect(taps, 2);
  });

  testWidgets('cards, stat tiles, list rows, ring and segments render', (
    tester,
  ) async {
    var selected = 'a';
    await tester.pumpWidget(
      _host(
        StatefulBuilder(
          builder: (context, setState) => SingleChildScrollView(
            child: Column(
              children: [
                const OmrCard(metal: true, child: Text('metal')),
                const OmrStatTile(label: 'Volume', value: '12,400', unit: 'kg'),
                OmrListRow(
                  title: 'Row',
                  subtitle: 'sub',
                  leadingIcon: AppIcons.trophy,
                  onTap: () {},
                ),
                const OmrProgressRing(value: 0.6, centerLabel: '60%'),
                OmrSegmentedControl<String>(
                  segments: const [
                    OmrSegment(value: 'a', label: 'Week'),
                    OmrSegment(value: 'b', label: 'Month'),
                  ],
                  selected: selected,
                  onChanged: (v) => setState(() => selected = v),
                ),
              ],
            ),
          ),
        ),
      ),
    );
    expect(find.text('VOLUME'), findsOneWidget);
    await tester.tap(find.text('Month'));
    await tester.pump();
    expect(selected, 'b');
    expect(find.byIcon(AppIcons.chevronForward), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('bottom sheet and dialog use the brand frames', (tester) async {
    await tester.pumpWidget(
      _host(
        Builder(
          builder: (context) => Column(
            children: [
              TextButton(
                onPressed: () => showOmrBottomSheet<void>(
                  context: context,
                  title: 'Sheet title',
                  builder: (_) => const Text('sheet body'),
                ),
                child: const Text('sheet'),
              ),
              TextButton(
                onPressed: () => showOmrDialog<bool>(
                  context: context,
                  builder: (_) => const OmrDialog(
                    title: 'Delete?',
                    message: 'Cannot be undone',
                    confirmLabel: 'Delete',
                    cancelLabel: 'Cancel',
                    destructive: true,
                  ),
                ),
                child: const Text('dialog'),
              ),
            ],
          ),
        ),
      ),
    );
    await tester.tap(find.text('sheet'));
    await tester.pumpAndSettle();
    expect(find.text('Sheet title'), findsOneWidget);
    await tester.tapAt(const Offset(10, 10));
    await tester.pumpAndSettle();
    await tester.tap(find.text('dialog'));
    await tester.pumpAndSettle();
    expect(find.text('Cannot be undone'), findsOneWidget);
    expect(find.text('Delete'), findsOneWidget);
  });

  testWidgets('components lay out in RTL without overflow at 1.3 text', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(320, 640);
    tester.view.devicePixelRatio = 1.0;
    tester.platformDispatcher.textScaleFactorTestValue = 1.3;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
    await tester.pumpWidget(
      _host(
        dir: TextDirection.rtl,
        const SingleChildScrollView(
          child: Column(
            children: [
              OmrStatTile(label: 'Volume', value: '12,400', unit: 'kg'),
              OmrButton(label: 'A fairly long button label here'),
              OmrListRow(title: 'Row title that is quite long to wrap around'),
            ],
          ),
        ),
      ),
    );
    expect(tester.takeException(), isNull);
  });
}
