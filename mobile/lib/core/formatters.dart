import 'package:intl/intl.dart';

/// Locale-aware formatting helpers: Latin digits under 'en', Arabic-Indic
/// digits (٠–٩, decimal ٫, grouping ٬) under 'ar'.
///
/// QA D14 (2026-11-11): intl's plain 'ar' number symbols use LATIN digits while
/// DateFormat('ar') uses Arabic-Indic ones, so Arabic screens mixed "1,200" with
/// "١١ نوفمبر". 'ar_EG' number symbols use Arabic-Indic digits, matching the
/// dates and the hand-written Arabic copy. Change [arabicNumberLocale] to 'ar'
/// to switch every Arabic number to Latin digits in one place.
const arabicNumberLocale = 'ar_EG';

NumberFormat _numberFormat(String locale, {int? digits, int minDigits = 0}) {
  return NumberFormat.decimalPatternDigits(
    locale: locale == 'ar' ? arabicNumberLocale : 'en',
    decimalDigits: digits,
  );
}

const _arabicIndicDigits = '٠١٢٣٤٥٦٧٨٩';

/// Converts Latin digits in [text] to Arabic-Indic ones (for counts embedded in
/// Arabic copy). Other characters are kept.
String toArabicIndicDigits(String text) {
  final out = StringBuffer();
  for (final unit in text.codeUnits) {
    out.write(
      unit >= 0x30 && unit <= 0x39
          ? _arabicIndicDigits[unit - 0x30]
          : String.fromCharCode(unit),
    );
  }
  return out.toString();
}

/// [value] as digits for [locale] (no grouping), e.g. "12" / "١٢".
String localizedDigits(Object value, {required String locale}) =>
    locale == 'ar' ? toArabicIndicDigits('$value') : '$value';

/// Formats a number with up to [maxDigits] decimals, trailing zeros trimmed.
String formatDecimal(
  double? value, {
  required String locale,
  int maxDigits = 1,
  String fallback = '—',
}) {
  if (value == null) return fallback;
  final format = _numberFormat(locale, digits: maxDigits, minDigits: 0);
  var text = format.format(value);
  // With no decimals there is nothing to trim (and a thousands separator
  // such as the one in "2,000" must not be mistaken for a decimal point).
  // Only trim when a decimal separator is present (Latin "." or Arabic "٫");
  // the grouping separator in "2,000" / "٢٬٠٠٠" must never be trimmed.
  if (maxDigits > 0 && text.contains(RegExp('[.٫]'))) {
    text = text
        .replaceFirst(RegExp(r'([0٠]+)$'), '')
        .replaceFirst(RegExp(r'[.٫]$'), '');
  }
  return text;
}

String formatInteger(
  num? value, {
  required String locale,
  String fallback = '0',
}) {
  if (value == null) return fallback;
  return _numberFormat(locale).format(value);
}

/// Applies the single Arabic digit policy ([arabicNumberLocale]) to text that
/// intl produced. intl's own digit choice for 'ar' dates differs between
/// environments (Latin in tests, Arabic-Indic on a device), so dates are
/// normalized explicitly to match the numbers (QA D14).
String applyArabicDigitPolicy(String text, {required String locale}) {
  if (locale != 'ar') return text;
  if (arabicNumberLocale == 'ar_EG') return toArabicIndicDigits(text);
  return normalizeArabicIndicToLatin(text);
}

/// Arabic-Indic digits back to Latin ones (used when the policy is Latin).
String normalizeArabicIndicToLatin(String text) {
  final out = StringBuffer();
  for (final unit in text.codeUnits) {
    final i = unit - 0x0660;
    out.write(i >= 0 && i <= 9 ? '$i' : String.fromCharCode(unit));
  }
  return out.toString();
}

String formatDate(DateTime? date, {required String locale}) {
  if (date == null) return '—';
  return applyArabicDigitPolicy(
    DateFormat.yMMMd(locale == 'ar' ? 'ar' : 'en').format(date),
    locale: locale,
  );
}

DateTime? _stripDate(DateTime d) {
  if (d.isUtc) {
    final local = d.toLocal();
    return local;
  }
  return d;
}

String formatDateTime(DateTime? date, {required String locale}) {
  if (date == null) return '—';
  final localDate = date.isUtc ? _stripDate(date) ?? date : date;
  final fmt = DateFormat.yMMMd(locale == 'ar' ? 'ar' : 'en');
  final time = DateFormat.Hm(locale == 'ar' ? 'ar' : 'en').format(localDate);
  return applyArabicDigitPolicy(
    '${fmt.format(localDate)} · $time',
    locale: locale,
  );
}

String formatWeekLabel(DateTime date, {required String locale}) =>
    applyArabicDigitPolicy(
      DateFormat.MMMd(locale == 'ar' ? 'ar' : 'en').format(date),
      locale: locale,
    );

final _fsi = String.fromCharCode(0x2068); // FIRST STRONG ISOLATE
final _pdi = String.fromCharCode(0x2069); // POP DIRECTIONAL ISOLATE

/// "82.5 kg" as one bidi isolate, so Arabic (RTL) text never renders it as
/// "kg 82.5" (QA D13/D18, 2026-11-11). Invisible in LTR.
String withUnit(String number, String unit) => '$_fsi$number $unit$_pdi';

/// [text] as one bidi isolate (for a number+noun run such as "٣ مجموعات").
String isolated(String text) => '$_fsi$text$_pdi';

/// Formats seconds as a short human duration: "12h 30m", "45m", "1m 30s",
/// "30s". Below one hour leftover seconds are kept, so a 90 s rest never
/// reads "1m" (QA D8, 2026-11-11).
///
/// Arabic uses Arabic-Indic digits and Arabic unit letters: س (hours),
/// د (minutes), ث (seconds), e.g. "١ د ٣٠ ث" (QA D14).
String formatSecondsCompact(int? seconds, {required String locale}) {
  final ar = locale == 'ar';
  String n(int v) => localizedDigits(v, locale: locale);
  final h = ar ? ' س' : 'h';
  final m = ar ? ' د' : 'm';
  final s = ar ? ' ث' : 's';
  if (seconds == null || seconds <= 0) return '${n(0)}$m';
  final hours = seconds ~/ 3600;
  final minutes = (seconds % 3600) ~/ 60;
  final secs = seconds % 60;
  if (hours > 0) {
    return minutes > 0 ? '${n(hours)}$h ${n(minutes)}$m' : '${n(hours)}$h';
  }
  if (minutes > 0) {
    return secs > 0 ? '${n(minutes)}$m ${n(secs)}$s' : '${n(minutes)}$m';
  }
  return '${n(seconds)}$s';
}

/// Formats an integer minor-unit amount (e.g. piastres) as `1,250.50 EGP`.
/// Pure integer arithmetic: it only displays a price, never derives one.
String formatMinorUnits(
  int? minor, {
  required String currency,
  required String locale,
  String fallback = '—',
}) {
  if (minor == null) return fallback;
  final abs = minor.abs();
  final major = abs ~/ 100;
  final cents = abs % 100;
  final zero = cents < 10 ? formatInteger(0, locale: locale) : '';
  final centsText = '$zero${formatInteger(cents, locale: locale)}';
  final separator = locale == 'ar' ? '٫' : '.';
  final sign = minor < 0 ? '-' : '';
  return '$sign${formatInteger(major, locale: locale)}$separator$centsText '
      '$currency';
}
