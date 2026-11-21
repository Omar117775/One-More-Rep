import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/formatters.dart';
import 'package:mobile/features/home/home_screen.dart';

const _fsi = 0x2068; // FIRST STRONG ISOLATE
const _pdi = 0x2069; // POP DIRECTIONAL ISOLATE

String _visible(String s) =>
    String.fromCharCodes(s.runes.where((r) => r != _fsi && r != _pdi));

/// QA D13 / D18 (2026-11-11): number+unit runs must be bidi isolates so RTL
/// Arabic never renders "kg · 3 1,200 مجموعات" or "kg 82.5".
void main() {
  test('D18: withUnit isolates number+unit and is invisible in LTR', () {
    final value = withUnit('82.5', 'kg');
    expect(value.runes.first, _fsi);
    expect(value.runes.last, _pdi);
    expect(_visible(value), '82.5 kg');
  });

  test('D13: the volume caption is two isolated runs', () {
    final text = homeVolumeCaption(
      volume: '١٬٢٠٠',
      unit: 'كجم',
      setsText: '٣ مجموعات',
    );
    expect(_visible(text), '١٬٢٠٠ كجم · ٣ مجموعات');
    expect(text.runes.where((r) => r == _fsi).length, 2);
    expect(text.runes.where((r) => r == _pdi).length, 2);
  });

  testWidgets('D13: the caption renders in an RTL context', (tester) async {
    final text = homeVolumeCaption(
      volume: '1,200',
      unit: 'kg',
      setsText: '3 sets',
    );
    await tester.pumpWidget(
      Directionality(
        textDirection: TextDirection.rtl,
        child: Center(child: Text(text)),
      ),
    );
    expect(find.text(text), findsOneWidget);
    expect(_visible(text), '1,200 kg · 3 sets');
  });
}
