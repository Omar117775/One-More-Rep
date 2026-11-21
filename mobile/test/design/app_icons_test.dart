import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/design/app_icons.dart';

void main() {
  group('AppIcons mapping', () {
    // phosphor_flutter 2.1.0 cannot be imported on this SDK (its IconData
    // subclass is rejected because IconData is final), so only its bundled
    // fonts are used and the codepoints are verified against its source.
    String? packageRoot() {
      final config = File('.dart_tool/package_config.json').readAsStringSync();
      final match = RegExp(
        r'"name":\s*"phosphor_flutter",\s*"rootUri":\s*"([^"]+)"',
      ).firstMatch(config);
      return match == null ? null : Uri.parse(match.group(1)!).toFilePath();
    }

    int? codePointOf(String style, String name) {
      final root = packageRoot();
      if (root == null) return null;
      final source = File('$root/lib/src/phosphor_icons_$style.dart')
          .readAsStringSync();
      final m = RegExp(
        'static const $name = PhosphorFlatIconData'
        r'\(0x([0-9a-f]+),',
      ).firstMatch(source);
      return m == null ? null : int.parse(m.group(1)!, radix: 16);
    }

    test('codepoints match the phosphor_flutter package source', () {
      final table = <(IconData, String, String, String)>[
        (AppIcons.home, 'regular', 'house', 'home'),
        (AppIcons.homeActive, 'fill', 'house', 'homeActive'),
        (AppIcons.workout, 'regular', 'barbell', 'workout'),
        (AppIcons.workoutActive, 'fill', 'barbell', 'workoutActive'),
        (AppIcons.nutrition, 'regular', 'forkKnife', 'nutrition'),
        (AppIcons.nutritionActive, 'fill', 'forkKnife', 'nutritionActive'),
        (AppIcons.spartanAi, 'regular', 'sparkle', 'spartanAi'),
        (AppIcons.spartanAiActive, 'fill', 'sparkle', 'spartanAiActive'),
        (AppIcons.profile, 'regular', 'user', 'profile'),
        (AppIcons.profileActive, 'fill', 'user', 'profileActive'),
        (AppIcons.addActive, 'bold', 'plus', 'addActive'),
        (AppIcons.dragHandle, 'regular', 'dotsSixVertical', 'dragHandle'),
        (AppIcons.caretDown, 'regular', 'caretDown', 'caretDown'),
        (AppIcons.caretUp, 'regular', 'caretUp', 'caretUp'),
        (AppIcons.chevronForward, 'regular', 'caretRight', 'chevronForward'),
        (AppIcons.trophy, 'regular', 'trophy', 'trophy'),
      ];
      for (final (icon, style, name, label) in table) {
        final expected = codePointOf(style, name);
        expect(expected, isNotNull, reason: '$style/$name not found');
        expect(icon.codePoint, expected, reason: label);
      }
    });

    test('inactive is Regular, active is Fill or Bold', () {
      expect(AppIcons.home.fontFamily, 'PhosphorRegular');
      expect(AppIcons.homeActive.fontFamily, 'PhosphorFill');
      expect(AppIcons.addActive.fontFamily, 'PhosphorBold');
      expect(AppIcons.home.fontPackage, 'phosphor_flutter');
      // Same glyph, different weight family.
      expect(AppIcons.home.fontFamily, isNot(AppIcons.homeActive.fontFamily));
    });

    test('only directional icons mirror in RTL', () {
      for (final icon in [
        AppIcons.chevronForward,
        AppIcons.chevronBack,
        AppIcons.arrowForward,
        AppIcons.arrowBack,
        AppIcons.send,
        AppIcons.logout,
      ]) {
        expect(icon.matchTextDirection, isTrue);
      }
      for (final icon in [
        AppIcons.home,
        AppIcons.workout,
        AppIcons.play,
        AppIcons.check,
        AppIcons.trophy,
      ]) {
        expect(icon.matchTextDirection, isFalse);
      }
    });

    testWidgets('directional icon is flipped under RTL, others are not', (
      tester,
    ) async {
      Future<Matrix4?> flipOf(IconData icon, TextDirection dir) async {
        await tester.pumpWidget(
          Directionality(
            textDirection: dir,
            child: IconTheme(
              data: const IconThemeData(size: 24),
              child: Icon(icon),
            ),
          ),
        );
        final transform = find.descendant(
          of: find.byType(Icon),
          matching: find.byType(Transform),
        );
        if (transform.evaluate().isEmpty) return null;
        return tester.widget<Transform>(transform.first).transform;
      }

      expect(await flipOf(AppIcons.chevronForward, TextDirection.ltr), isNull);
      final flipped = await flipOf(AppIcons.chevronForward, TextDirection.rtl);
      expect(flipped, isNotNull);
      expect(flipped!.storage[0], -1.0);
      expect(await flipOf(AppIcons.home, TextDirection.rtl), isNull);
    });
  });
}
