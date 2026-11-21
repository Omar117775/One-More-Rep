import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/components/segmented_control.dart';

/// Regression (QA 2026-11-17): segments were announced as buttons but had no
/// semantic tap action (excludeSemantics dropped the InkWell's), so screen
/// reader users could not switch language or workspace.
void main() {
  testWidgets('each segment exposes a tap action that selects it', (
    tester,
  ) async {
    final semantics = tester.ensureSemantics();
    String? chosen;

    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: OmrSegmentedControl<String>(
            selected: 'en',
            onChanged: (value) => chosen = value,
            segments: const [
              OmrSegment(value: 'en', label: 'English'),
              OmrSegment(value: 'ar', label: 'Arabic'),
            ],
          ),
        ),
      ),
    );

    final arabic = find.bySemanticsLabel('Arabic');
    expect(
      tester.getSemantics(arabic),
      isSemantics(
        label: 'Arabic',
        isButton: true,
        isSelected: false,
        hasTapAction: true,
      ),
    );
    expect(
      tester.getSemantics(find.bySemanticsLabel('English')),
      isSemantics(isSelected: true, hasTapAction: true),
    );

    // Activate through the semantics tree, as TalkBack/VoiceOver would.
    tester.semantics.tap(find.semantics.byLabel('Arabic'));
    expect(chosen, 'ar');

    semantics.dispose();
  });
}
