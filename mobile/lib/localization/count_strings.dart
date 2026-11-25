import '../core/formatters.dart';
import 'app_strings.dart';

/// The five Arabic count forms (QA D14, 2026-11-11):
/// 1 → [one] ("يوم واحد"), 2 → [two] ("يومان"), 3–10 → n + [few] ("٣ أيام"),
/// 11–99 → n + [many] ("١١ يومًا"), 0 and 100+ → n + [other] ("١٠٠ يوم").
/// The 3–10 / 11–99 bands use n % 100, so 103 → "١٠٣ أيام", 111 → "١١١ يومًا".
class ArabicNoun {
  const ArabicNoun({
    required this.one,
    required this.two,
    required this.few,
    required this.many,
    required this.other,
  });

  final String one;
  final String two;
  final String few;
  final String many;
  final String other;
}

/// English singular / plural pair.
class EnglishNoun {
  const EnglishNoun(this.one, this.other);

  final String one;
  final String other;
}

/// Arabic count phrase for [n] with Arabic-Indic digits.
String arabicCount(int n, ArabicNoun noun) {
  final digits = localizedDigits(n, locale: 'ar');
  if (n == 1) return noun.one;
  if (n == 2) return noun.two;
  final rem = n % 100;
  if (rem >= 3 && rem <= 10) return '$digits ${noun.few}';
  if (rem >= 11 && rem <= 99) return '$digits ${noun.many}';
  return '$digits ${noun.other}';
}

const _arDay = ArabicNoun(
  one: 'يوم واحد',
  two: 'يومان',
  few: 'أيام',
  many: 'يومًا',
  other: 'يوم',
);
const _arExercise = ArabicNoun(
  one: 'تمرين واحد',
  two: 'تمرينان',
  few: 'تمارين',
  many: 'تمرينًا',
  other: 'تمرين',
);
const _arSet = ArabicNoun(
  one: 'مجموعة واحدة',
  two: 'مجموعتان',
  few: 'مجموعات',
  many: 'مجموعة',
  other: 'مجموعة',
);
const _arMeal = ArabicNoun(
  one: 'وجبة واحدة',
  two: 'وجبتان',
  few: 'وجبات',
  many: 'وجبة',
  other: 'وجبة',
);
const _arWeek = ArabicNoun(
  one: 'أسبوع واحد',
  two: 'أسبوعان',
  few: 'أسابيع',
  many: 'أسبوعًا',
  other: 'أسبوع',
);
const _arMonth = ArabicNoun(
  one: 'شهر واحد',
  two: 'شهران',
  few: 'أشهر',
  many: 'شهرًا',
  other: 'شهر',
);
const _arYear = ArabicNoun(
  one: 'سنة واحدة',
  two: 'سنتان',
  few: 'سنوات',
  many: 'سنة',
  other: 'سنة',
);
const _arCardioSession = ArabicNoun(
  one: 'جلسة كارديو واحدة',
  two: 'جلستا كارديو',
  few: 'جلسات كارديو',
  many: 'جلسة كارديو',
  other: 'جلسة كارديو',
);

/// Localized count labels with correct plural forms in both languages.
extension CountStrings on AppStrings {
  bool get _ar => localeName == 'ar';

  String _count(int n, EnglishNoun en, ArabicNoun ar) {
    if (_ar) return arabicCount(n, ar);
    final noun = n == 1 ? en.one : en.other;
    return '${formatInteger(n, locale: 'en')} $noun';
  }

  String countDays(int n) =>
      _count(n, const EnglishNoun('day', 'days'), _arDay);
  String countExercises(int n) =>
      _count(n, const EnglishNoun('exercise', 'exercises'), _arExercise);
  String countSets(int n) =>
      _count(n, const EnglishNoun('set', 'sets'), _arSet);
  String countMeals(int n) =>
      _count(n, const EnglishNoun('meal', 'meals'), _arMeal);
  String countWeeks(int n) =>
      _count(n, const EnglishNoun('week', 'weeks'), _arWeek);
  String countMonths(int n) =>
      _count(n, const EnglishNoun('month', 'months'), _arMonth);
  String countYears(int n) =>
      _count(n, const EnglishNoun('year', 'years'), _arYear);
  String countCardioSessions(int n) => _count(
    n,
    const EnglishNoun('cardio session', 'cardio sessions'),
    _arCardioSession,
  );

  /// Unit word shown NEXT TO a separately rendered number (stat tiles):
  /// English day/days; Arabic noun form for the count band (١ يوم, ٥ أيام,
  /// ١٥ يومًا, ١٠٠ يوم).
  String unitDaysFor(int n) {
    if (!_ar) return n == 1 ? 'day' : 'days';
    final rem = n % 100;
    if (rem >= 3 && rem <= 10) return 'أيام';
    if (rem >= 11 && rem <= 99) return 'يومًا';
    return 'يوم';
  }

  /// Caption under a separately rendered remaining-days number:
  /// "days remaining" / "١ يوم متبقٍ", "٥ أيام متبقية", "٣٦٥ يومًا متبقيًا".
  String daysRemainingFor(int n) {
    if (!_ar) return n == 1 ? 'day remaining' : 'days remaining';
    final rem = n % 100;
    if (rem >= 3 && rem <= 10) return 'أيام متبقية';
    if (rem >= 11 && rem <= 99) return 'يومًا متبقيًا';
    return 'يوم متبقٍ';
  }

  /// Weight / distance unit for [withUnit]: Latin in English, Arabic in Arabic
  /// (grams are "جم" everywhere in Arabic, matching this "كجم").
  String get unitKg => _ar ? 'كجم' : 'kg';
  String get unitKm => _ar ? 'كم' : 'km';
}
