import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/formatters.dart';

void main() {
  group('formatSecondsCompact', () {
    test('D8: a 90 s rest reads "1m 30s", never "1m"', () {
      expect(formatSecondsCompact(90, locale: 'en'), '1m 30s');
      expect(formatSecondsCompact(150, locale: 'en'), '2m 30s');
    });

    test('whole minutes, seconds, hours and empty values are unchanged', () {
      expect(formatSecondsCompact(60, locale: 'en'), '1m');
      expect(formatSecondsCompact(2700, locale: 'en'), '45m');
      expect(formatSecondsCompact(30, locale: 'en'), '30s');
      expect(formatSecondsCompact(3600, locale: 'en'), '1h');
      expect(formatSecondsCompact(45000, locale: 'en'), '12h 30m');
      expect(formatSecondsCompact(null, locale: 'en'), '0m');
      expect(formatSecondsCompact(0, locale: 'en'), '0m');
    });
  });
}
