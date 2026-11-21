import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// Also forbids Material `Icons.*` anywhere in lib/ (icons come from AppIcons).
///
/// Fails when feature or component code introduces raw `Color(0x...)` or
/// `Colors.<name>` literals. Colors must come from `lib/design/tokens.dart`.
///
/// Justified exceptions live in `test/design/token_allowlist.txt`, one per
/// line as `relative/path.dart | reason`. Lines starting with `#` are ignored.
void main() {
  final colorLiteral = RegExp(r'\bColor\(\s*0x[0-9A-Fa-f]+');
  final materialColor = RegExp(r'(?<![A-Za-z0-9_])Colors\.[a-zA-Z]');

  Set<String> loadAllowList() {
    final file = File('test/design/token_allowlist.txt');
    if (!file.existsSync()) return {};
    return file
        .readAsLinesSync()
        .map((l) => l.trim())
        .where((l) => l.isNotEmpty && !l.startsWith('#'))
        .map((l) => l.split('|').first.trim())
        .toSet();
  }

  Iterable<File> dartFiles(String dir) =>
      Directory(dir)
          .listSync(recursive: true)
          .whereType<File>()
          .where((f) => f.path.endsWith('.dart'));

  test('no hardcoded Color(0x...) or Colors.* outside lib/design', () {
    final allowed = loadAllowList();
    final violations = <String>[];
    for (final dir in ['lib/features', 'lib/components']) {
      for (final file in dartFiles(dir)) {
        final path = file.path.replaceAll(r'\', '/');
        if (allowed.contains(path)) continue;
        final lines = file.readAsLinesSync();
        for (var i = 0; i < lines.length; i++) {
          final line = lines[i];
          if (line.trimLeft().startsWith('//')) continue;
          if (colorLiteral.hasMatch(line) || materialColor.hasMatch(line)) {
            violations.add('$path:${i + 1}: ${line.trim()}');
          }
        }
      }
    }
    expect(
      violations,
      isEmpty,
      reason:
          'Use AppColors tokens (lib/design/tokens.dart), or add a justified '
          'entry to test/design/token_allowlist.txt.\n${violations.join('\n')}',
    );
  });

  test('no Material Icons.* outside tests; use AppIcons', () {
    final materialIcon = RegExp(r'(?<![A-Za-z0-9_])Icons\.[a-z]');
    final violations = <String>[];
    for (final file in dartFiles('lib')) {
      final path = file.path.replaceAll(r'\', '/');
      final lines = file.readAsLinesSync();
      for (var i = 0; i < lines.length; i++) {
        final line = lines[i];
        if (line.trimLeft().startsWith('//')) continue;
        if (materialIcon.hasMatch(line)) {
          violations.add('$path:${i + 1}: ${line.trim()}');
        }
      }
    }
    expect(
      violations,
      isEmpty,
      reason:
          'Use AppIcons (lib/design/app_icons.dart).'
          '\n${violations.join('\n')}',
    );
  });

  test('allow-list entries point at existing files', () {
    for (final path in loadAllowList()) {
      expect(File(path).existsSync(), isTrue, reason: 'stale entry: $path');
    }
  });
}
