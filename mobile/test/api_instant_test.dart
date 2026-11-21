import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/parsing.dart';
import 'package:mobile/data/models/cardio_entry.dart';
import 'package:mobile/data/models/workout_session.dart';

/// QA D9 (2026-11-11): instants must reach the API as UTC with an explicit
/// offset. A local wall-clock string without one was stored 8 h off on a
/// UTC-8 device.
void main() {
  final local = DateTime(2026, 11, 11, 11, 55, 3);

  void expectSameInstantInUtc(Object? sent) {
    expect(sent, isA<String>());
    final text = sent! as String;
    expect(text.endsWith('Z'), isTrue, reason: text);
    expect(DateTime.parse(text).isAtSameMomentAs(local), isTrue);
  }

  test('formatApiInstant converts local time to UTC with Z', () {
    expectSameInstantInUtc(formatApiInstant(local));
    final utc = DateTime.utc(2026, 11, 11, 19, 55, 3);
    expect(formatApiInstant(utc), utc.toIso8601String());
  });

  test('workout session payload sends UTC instants', () {
    final payload = buildSessionPayload(
      assignmentId: 1,
      startedAt: local,
      completedAt: local,
      sets: const [],
    );
    expectSameInstantInUtc(payload['started_at']);
    expectSameInstantInUtc(payload['completed_at']);
  });

  test('cardio payload sends a UTC performed_at', () {
    final payload = buildCardioPayload(
      activityType: 'running',
      durationSeconds: 600,
      performedAt: local,
    );
    expectSameInstantInUtc(payload['performed_at']);
  });
}
