import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/localization/app_strings.dart';

/// QA D6 (2026-11-11): the empty-program card was shown to an independent
/// trainee (no coach) promising "Your coach will assign one soon".
void main() {
  test('D6: the no-program copy never promises a coach (EN and AR)', () {
    final en = AppStrings.english.homeNoProgramSub;
    expect(en, isNot(contains('Your coach will')));
    expect(en, contains('build your own'));

    final ar = AppStrings.arabic.homeNoProgramSub;
    expect(ar, isNot(contains('سيعين لك مدربك')));
    expect(ar, contains('أنشئ برنامجك'));
  });
}
