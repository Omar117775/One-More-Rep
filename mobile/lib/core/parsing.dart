/// Safe parsing helpers for API payloads where decimals may arrive as
/// strings or numbers and dates as ISO strings or `Y-m-d` strings.
library;

/// Serializes an instant for the API as UTC with an explicit `Z`. A local
/// `DateTime.toIso8601String()` carries no offset, and the backend would read
/// the wall-clock time as UTC, shifting it by the device offset (QA D9).
String formatApiInstant(DateTime instant) => instant.toUtc().toIso8601String();

const _arabicIndic = '٠١٢٣٤٥٦٧٨٩';
const _persian = '۰۱۲۳۴۵۶۷۸۹';

/// Latin digits for user input typed on an Arabic or Persian keyboard:
/// "٨٢٫٥" → "82.5", "١٬٢٠٠" → "1200" (QA D14). Latin input is unchanged.
String normalizeInputDigits(String input) {
  final out = StringBuffer();
  for (final rune in input.runes) {
    final ch = String.fromCharCode(rune);
    final a = _arabicIndic.indexOf(ch);
    final p = _persian.indexOf(ch);
    if (a >= 0) {
      out.write(a);
    } else if (p >= 0) {
      out.write(p);
    } else if (ch == '٫') {
      out.write('.');
    } else if (ch == '٬') {
      // Arabic thousands separator: dropped.
    } else {
      out.write(ch);
    }
  }
  return out.toString();
}

/// Parses a decimal sent as a number or a (possibly quoted) string.
double? parseDecimal(Object? raw) {
  if (raw == null) return null;
  if (raw is num) return raw.toDouble();
  if (raw is String) {
    final cleaned = normalizeInputDigits(raw.trim());
    if (cleaned.isEmpty) return null;
    return double.tryParse(cleaned) ??
        double.tryParse(cleaned.replaceAll(',', '.'));
  }
  return null;
}

int? parseInt(Object? raw) {
  if (raw == null) return null;
  if (raw is num) return raw.toInt();
  if (raw is String) {
    final parsed = double.tryParse(normalizeInputDigits(raw.trim()));
    return parsed?.toInt();
  }
  return null;
}

bool parseBool(Object? raw) {
  if (raw is bool) return raw;
  if (raw is num) return raw != 0;
  if (raw is String) {
    final v = raw.trim().toLowerCase();
    if (v == 'true' || v == '1') return true;
  }
  return false;
}

/// Parses ISO-8601 datetimes as well as plain `Y-m-d` dates.
DateTime? parseDate(Object? raw) {
  if (raw == null) return null;
  if (raw is DateTime) return raw;
  if (raw is! String) return null;
  final value = raw.trim();
  if (value.isEmpty) return null;
  // Plain Y-m-d: parse in UTC to avoid TZ shifting the calendar date.
  if (value.length == 10 && RegExp(r'^\d{4}-\d{2}-\d{2}$').hasMatch(value)) {
    final parts = value.split('-').map(int.parse).toList();
    return DateTime.utc(parts[0], parts[1], parts[2]);
  }
  return DateTime.tryParse(value.replaceFirst(' ', 'T')) ??
      DateTime.tryParse(value);
}

String? formatDateYdm(DateTime? date) {
  if (date == null) return null;
  final y = date.year.toString().padLeft(4, '0');
  final m = date.month.toString().padLeft(2, '0');
  final d = date.day.toString().padLeft(2, '0');
  return '$y-$m-$d';
}

/// Safely maps a raw JSON array to typed models; skips malformed entries.
List<R> mapList<R>(dynamic raw, R Function(dynamic) mapper) {
  if (raw is! List) return [];
  final result = <R>[];
  for (final item in raw) {
    try {
      result.add(mapper(item));
    } on FormatException {
      // skip invalid entries rather than failing the whole list
    }
  }
  return result;
}
