import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// Localization completeness guard. The strings classes are plain Dart (no
/// reflection), so this reads their source: every Arabic value must be
/// non-empty, translated (not identical to English, not Latin-only) and every
/// English key must have an Arabic counterpart.
///
/// Values that legitimately stay Latin (brand and technical tokens) are listed
/// in [_allowedUntranslated], keyed by the English value.

const _allowedUntranslated = <String>{
  'One More Rep',
  'ONE MORE REP',
  'Spartan AI',
  'UTC',
  'Paymob',
  'OK',
  'PDF',
  'AI',
};

/// `AppStrings` keys whose Arabic value intentionally equals the English one
/// (a language is named in its own script/spelling in the picker).
const _allowedKeys = <String>{'languageEnglish'};

final _arabic = RegExp(r'[؀-ۿ]');
final _latin = RegExp(r'[A-Za-z]');

/// One decoded string literal (interpolations replaced by NUL).
class _Lit {
  _Lit(this.value, this.end);
  final String value;
  final int end;
}

/// Reads a Dart string literal starting at [i]; null when [i] does not start
/// one.
_Lit? _literal(String s, int i) {
  var raw = false;
  if (s.startsWith('r', i) && i + 1 < s.length && '\'"'.contains(s[i + 1])) {
    raw = true;
    i++;
  }
  if (i >= s.length || !'\'"'.contains(s[i])) return null;
  final q = s[i];
  final triple = s.startsWith(q * 3, i);
  i += triple ? 3 : 1;
  final out = StringBuffer();
  while (i < s.length) {
    final c = s[i];
    if (triple ? s.startsWith(q * 3, i) : c == q) {
      return _Lit(out.toString(), i + (triple ? 3 : 1));
    }
    if (!raw && c == r'\') {
      final n = s[i + 1];
      if (n == 'u') {
        if (s[i + 2] == '{') {
          final close = s.indexOf('}', i);
          out.writeCharCode(int.parse(s.substring(i + 3, close), radix: 16));
          i = close + 1;
        } else {
          out.writeCharCode(int.parse(s.substring(i + 2, i + 6), radix: 16));
          i += 6;
        }
        continue;
      }
      out.write(switch (n) {
        'n' => '\n',
        't' => '\t',
        _ => n,
      });
      i += 2;
      continue;
    }
    if (!raw && c == r'$') {
      if (s[i + 1] == '{') {
        var depth = 1;
        i += 2;
        while (i < s.length && depth > 0) {
          final lit = _literal(s, i);
          if (lit != null) {
            i = lit.end;
            continue;
          }
          if (s[i] == '{') depth++;
          if (s[i] == '}') depth--;
          i++;
        }
        out.write('\u0000');
        continue;
      }
      out.write('\u0000');
      i++;
      while (i < s.length && RegExp(r'\w').hasMatch(s[i])) {
        i++;
      }
      continue;
    }
    out.write(c);
    i++;
  }
  return null;
}

int _skipSpace(String s, int i) {
  while (i < s.length) {
    if (s[i].trim().isEmpty) {
      i++;
    } else if (s.startsWith('//', i)) {
      final nl = s.indexOf('\n', i);
      i = nl < 0 ? s.length : nl + 1;
    } else {
      break;
    }
  }
  return i;
}

/// Adjacent literals (implicit concatenation) from [i]; null if none.
({String value, int end})? _concat(String s, int i) {
  final buf = StringBuffer();
  var any = false;
  var pos = _skipSpace(s, i);
  while (true) {
    final lit = _literal(s, pos);
    if (lit == null) break;
    any = true;
    buf.write(lit.value);
    pos = _skipSpace(s, lit.end);
  }
  return any ? (value: buf.toString(), end: pos) : null;
}

/// All literals anywhere in [text] (code skipped).
List<String> _allLiterals(String text) {
  final out = <String>[];
  var i = 0;
  while (i < text.length) {
    if (text.startsWith('//', i)) {
      final nl = text.indexOf('\n', i);
      i = nl < 0 ? text.length : nl + 1;
      continue;
    }
    final lit = _literal(text, i);
    if (lit != null) {
      out.add(lit.value);
      i = lit.end;
    } else {
      i++;
    }
  }
  return out;
}

String _plain(String v) => v.replaceAll('\u0000', '');

/// Problem description for one EN/AR pair, or null when fine.
String? _check(String en, String ar) {
  final enPlain = _plain(en).trim();
  final arPlain = _plain(ar).trim();
  if (enPlain.isEmpty && arPlain.isEmpty) return null;
  if (arPlain.isEmpty) return 'Arabic is empty';
  if (_allowedUntranslated.contains(enPlain)) return null;
  if (!_latin.hasMatch(enPlain)) return null; // symbols / numbers only
  if (en == ar) return 'Arabic identical to English';
  if (!_arabic.hasMatch(arPlain) && _latin.hasMatch(arPlain)) {
    return 'Arabic is Latin-only';
  }
  return null;
}

/// `_t(en, ar)` pairs of an extension strings file.
List<({String en, String ar})> _pairs(String source) {
  final out = <({String en, String ar})>[];
  for (final m in RegExp(r'\b_t\(').allMatches(source)) {
    final first = _concat(source, m.end);
    if (first == null) continue;
    final pos = _skipSpace(source, first.end);
    if (pos >= source.length || source[pos] != ',') continue;
    final second = _concat(source, pos + 1);
    if (second == null) continue;
    out.add((en: first.value, ar: second.value));
  }
  return out;
}

/// Named-argument table of a `const x = Strings(...)` block.
Map<String, String> _namedBlock(
  String source,
  String header, {
  int indent = 2,
}) {
  final start = source.indexOf(header);
  expect(start, greaterThanOrEqualTo(0), reason: header);
  final close = '\n${' ' * (indent - 2)});';
  final after = source.indexOf(close, start);
  final block = source.substring(start, after < 0 ? source.length : after);
  final keys = RegExp('\n${' ' * indent}(\\w+):\\s').allMatches(block).toList();
  final map = <String, String>{};
  for (var k = 0; k < keys.length; k++) {
    final end = k + 1 < keys.length ? keys[k + 1].start : block.length;
    map[keys[k].group(1)!] = block.substring(keys[k].end, end);
  }
  return map;
}

String _read(String name) => File('lib/localization/$name').readAsStringSync();

void main() {
  final extensionFiles = [
    'account_strings.dart',
    'activation_strings.dart',
    'ai_strings.dart',
    'builder_strings.dart',
    'checkout_strings.dart',
    'count_strings.dart',
    'food_log_strings.dart',
    'loader_strings.dart',
    'onboarding_strings.dart',
    'performance_strings.dart',
    'nutrition_picker_strings.dart',
    'plan_strings.dart',
    'reminder_strings.dart',
    'schedule_strings.dart',
    'nutrition_day_strings.dart',
  ];

  test('every strings file is covered by this guard', () {
    final found =
        Directory('lib/localization')
            .listSync()
            .map((e) => e.path.split(RegExp(r'[\\/]')).last)
            .where((n) => n.endsWith('_strings.dart'))
            .toSet()
          ..removeAll(extensionFiles)
          ..removeAll({
            'app_strings.dart',
            'connection_strings.dart',
            'offline_strings.dart',
          });
    expect(found, isEmpty, reason: 'add new strings files to the guard');
  });

  for (final file in extensionFiles) {
    test('$file: every Arabic value is present and translated', () {
      final pairs = _pairs(_read(file));
      final problems = <String>[];
      for (final p in pairs) {
        final issue = _check(p.en, p.ar);
        if (issue != null) problems.add('$issue: "${p.en}" / "${p.ar}"');
      }
      expect(problems, isEmpty);
      // Guard against the scanner silently matching nothing.
      if (file != 'count_strings.dart') expect(pairs, isNotEmpty);
    });
  }

  test('count_strings.dart: Arabic noun forms are non-empty Arabic', () {
    final source = _read('count_strings.dart');
    final forms = <String>[];
    for (final m in RegExp(r'const _ar\w+ = ArabicNoun\(').allMatches(source)) {
      final end = source.indexOf(');', m.start);
      forms.addAll(_allLiterals(source.substring(m.start, end)));
    }
    expect(forms, isNotEmpty);
    for (final f in forms) {
      expect(_arabic.hasMatch(f), isTrue, reason: 'Arabic noun form "$f"');
    }
  });

  test('app_strings.dart: _en/_ar key parity and translated values', () {
    final source = _read('app_strings.dart');
    final en = _namedBlock(source, 'const _en = AppStrings(');
    final ar = _namedBlock(source, 'const _ar = AppStrings(');
    // Some fields are optional and carry their English text as the
    // constructor default; `_en` then omits them.
    final ctorStart = source.indexOf('const AppStrings(');
    final ctor = source.substring(ctorStart, source.indexOf('\n  });'));
    final defaults = RegExp(r'\n    this\.(\w+) =\s').allMatches(ctor).toList();
    for (var k = 0; k < defaults.length; k++) {
      final end = k + 1 < defaults.length ? defaults[k + 1].start : ctor.length;
      en.putIfAbsent(
        defaults[k].group(1)!,
        () => ctor.substring(defaults[k].end, end),
      );
    }
    expect(ar.keys.toSet(), en.keys.toSet(), reason: 'EN/AR key parity');
    expect(en.length, greaterThan(300));

    final problems = <String>[];
    en.forEach((key, enText) {
      if (_allowedKeys.contains(key)) return;
      final enLits = _allLiterals(enText);
      final arLits = _allLiterals(ar[key]!);
      if (enLits.isEmpty && arLits.isEmpty) return; // non-text parameter
      final issue = _check(enLits.join('|'), arLits.join('|'));
      if (issue != null) problems.add('$key: $issue');
    });
    expect(problems, isEmpty);
  });

  test('connection_strings.dart: EN/AR parity and translated values', () {
    final source = _read('connection_strings.dart');
    final en = _namedBlock(
      source,
      'static const english = ConnectionStrings(',
      indent: 4,
    );
    final ar = _namedBlock(
      source,
      'static const arabic = ConnectionStrings(',
      indent: 4,
    );
    expect(ar.keys.toSet(), en.keys.toSet());
    expect(en, isNotEmpty);
    final problems = <String>[];
    en.forEach((key, enText) {
      final issue = _check(
        _allLiterals(enText).join('|'),
        _allLiterals(ar[key]!).join('|'),
      );
      if (issue != null) problems.add('$key: $issue');
    });
    expect(problems, isEmpty);
  });

  test('offline_strings.dart: EN/AR parity and translated values', () {
    final source = _read('offline_strings.dart');
    final en = _namedBlock(
      source,
      'static const english = OfflineStrings(',
      indent: 4,
    );
    final ar = _namedBlock(
      source,
      'static const arabic = OfflineStrings(',
      indent: 4,
    );
    expect(ar.keys.toSet(), en.keys.toSet());
    expect(en, isNotEmpty);
    final problems = <String>[];
    en.forEach((key, enText) {
      final issue = _check(
        _allLiterals(enText).join('|'),
        _allLiterals(ar[key]!).join('|'),
      );
      if (issue != null) problems.add('$key: $issue');
    });
    expect(problems, isEmpty);
  });
}
