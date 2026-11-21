import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/core/formatters.dart';
import 'package:mobile/core/parsing.dart';
import 'package:mobile/features/programs/program_ui.dart';
import 'package:mobile/features/records/personal_record.dart';
import 'package:mobile/features/records/personal_records_screen.dart';
import 'package:mobile/features/subscriptions/subscription_labels.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:mobile/localization/count_strings.dart';

import 'fake_program_repository.dart';

/// QA D14 (2026-11-11): Arabic screens mixed Latin counters ("1 أيام", "1,200")
/// with Arabic-Indic dates, and used one plural form for every count.
void main() {
  setUpAll(() async {
    await initializeDateFormatting('en');
    await initializeDateFormatting('ar');
  });

  const ar = AppStrings.arabic;
  const en = AppStrings.english;

  group('Arabic plural bands', () {
    test('days: 1, 2, 3-10, 11-99, 0 and 100+', () {
      expect(ar.countDays(1), 'يوم واحد');
      expect(ar.countDays(2), 'يومان');
      expect(ar.countDays(3), '٣ أيام');
      expect(ar.countDays(10), '١٠ أيام');
      expect(ar.countDays(11), '١١ يومًا');
      expect(ar.countDays(99), '٩٩ يومًا');
      expect(ar.countDays(100), '١٠٠ يوم');
      expect(ar.countDays(101), '١٠١ يوم');
      expect(ar.countDays(103), '١٠٣ أيام');
      expect(ar.countDays(111), '١١١ يومًا');
      expect(ar.countDays(0), '٠ يوم');
    });

    test('other nouns use their own forms', () {
      expect(ar.countSets(1), 'مجموعة واحدة');
      expect(ar.countSets(2), 'مجموعتان');
      expect(ar.countSets(3), '٣ مجموعات');
      expect(ar.countExercises(12), '١٢ تمرينًا');
      expect(ar.countMeals(2), 'وجبتان');
      expect(ar.countYears(1), 'سنة واحدة');
      expect(ar.countMonths(3), '٣ أشهر');
      expect(ar.countWeeks(2), 'أسبوعان');
    });

    test('stat-tile unit word follows the count band', () {
      expect(ar.unitDaysFor(1), 'يوم');
      expect(ar.unitDaysFor(5), 'أيام');
      expect(ar.unitDaysFor(15), 'يومًا');
      expect(en.unitDaysFor(1), 'day');
      expect(en.unitDaysFor(4), 'days');
    });
  });

  test('English singular / plural (the UI showed "1 days")', () {
    expect(en.countDays(1), '1 day');
    expect(en.countDays(3), '3 days');
    expect(en.countSets(1), '1 set');
    expect(en.countExercises(12), '12 exercises');
    expect(en.countYears(1), '1 year');
  });

  test('subscription durations are plural-correct in both languages', () {
    expect(durationLabel(en, 'year', 1), '1 year');
    expect(durationLabel(en, 'month', 3), '3 months');
    expect(durationLabel(ar, 'year', 1), 'سنة واحدة');
    expect(durationLabel(ar, 'month', 3), '٣ أشهر');
  });

  group('Arabic-Indic number formatting', () {
    test('integers, decimals and grouping', () {
      expect(formatInteger(1200, locale: 'ar'), '١٬٢٠٠');
      expect(formatDecimal(82.5, locale: 'ar'), '٨٢٫٥');
      expect(formatDecimal(82.0, locale: 'ar'), '٨٢');
      expect(formatDecimal(2000, locale: 'ar', maxDigits: 0), '٢٬٠٠٠');
      expect(formatInteger(1200, locale: 'en'), '1,200');
      expect(formatDecimal(82.5, locale: 'en'), '82.5');
    });

    test('dates and numbers now use the same digits', () {
      final date = formatDate(DateTime(2026, 11, 11), locale: 'ar');
      expect(date, contains('١١'));
      expect(RegExp('[0-9]').hasMatch(date), isFalse);
      expect(
        RegExp('[0-9]').hasMatch(formatInteger(30, locale: 'ar')),
        isFalse,
      );
    });

    test('durations use Arabic digits and unit letters', () {
      expect(formatSecondsCompact(90, locale: 'ar'), '١ د ٣٠ ث');
      expect(formatSecondsCompact(2700, locale: 'ar'), '٤٥ د');
      expect(formatSecondsCompact(3600, locale: 'ar'), '١ س');
      expect(formatSecondsCompact(90, locale: 'en'), '1m 30s');
    });

    test('money keeps one digit system', () {
      expect(
        formatMinorUnits(125050, currency: 'EGP', locale: 'ar'),
        '١٬٢٥٠٫٥٠ EGP',
      );
    });
  });

  group('Arabic-keyboard input is accepted', () {
    test(
      'parseDecimal / parseInt normalize Arabic-Indic and Persian digits',
      () {
        expect(parseDecimal('٨٢٫٥'), 82.5);
        expect(parseDecimal('١٬٢٠٠'), 1200);
        expect(parseDecimal('۸۲.۵'), 82.5);
        expect(parseInt('١٢'), 12);
        expect(parseDecimal('82.5'), 82.5);
        expect(parseInt('abc'), isNull);
      },
    );
  });

  group('device findings after D14 (2026-11-12)', () {
    String visible(String s) => s.replaceAll(RegExp('[\u2066-\u2069]'), '');

    test('cardio count uses the plural bands', () {
      expect(ar.countCardioSessions(1), 'جلسة كارديو واحدة');
      expect(ar.countCardioSessions(2), 'جلستا كارديو');
      expect(ar.countCardioSessions(4), '٤ جلسات كارديو');
      expect(ar.countCardioSessions(12), '١٢ جلسة كارديو');
      expect(en.countCardioSessions(1), '1 cardio session');
      expect(en.countCardioSessions(3), '3 cardio sessions');
    });

    test('personal record value uses the localized, isolated unit', () {
      const record = PersonalRecord(
        id: 1,
        exerciseId: 5,
        exerciseName: 'Barbell Bench Press',
        type: PersonalRecordType.maxWeight,
        value: 53.333,
      );
      final arText = recordValueText(ar, 'ar', record);
      expect(visible(arText), '٥٣٫٣٣ كجم');
      expect(arText, isNot(contains('kg')));
      expect(visible(recordValueText(en, 'en', record)), '53.33 kg');
    });

    test('Arabic weight unit is one spelling', () {
      expect(ar.unitKg, 'كجم');
      expect(ar.targetWeightShort, 'كجم');
      expect(ar.foodUnitKg, 'كجم');
    });

    test('program reps tag uses Arabic digits and the reps word', () {
      final exercise = fakeProgramExercise(repsMin: 8, repsMax: 12);
      final tags = exerciseTargetTags(ar, 'ar', exercise);
      expect(tags, contains('٨-١٢ تكرار'));
      expect(tags.join(' '), isNot(matches(RegExp('[0-9]'))));
      expect(exerciseTargetTags(en, 'en', exercise), contains('8-12 Reps'));
    });

    test('remaining-days caption agrees with the number', () {
      expect(ar.daysRemainingFor(365), 'يومًا متبقيًا');
      expect(ar.daysRemainingFor(5), 'أيام متبقية');
      expect(ar.daysRemainingFor(100), 'يوم متبقٍ');
      expect(en.daysRemainingFor(1), 'day remaining');
      expect(en.daysRemainingFor(30), 'days remaining');
    });
  });
}
