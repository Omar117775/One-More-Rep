import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/data/models/analytics_summary.dart';
import 'package:mobile/data/models/assignment.dart';
import 'package:mobile/features/home/home_view_model.dart';

/// Business rule: coach-managed programs take priority over the trainee's own
/// and Spartan AI programs on the dashboard.
void main() {
  Assignment assignment(
    int id, {
    required String owner,
    String status = 'active',
    String? origin,
    DateTime? endsOn,
  }) => Assignment(
    id: id,
    workoutProgramId: id,
    status: status,
    endsOn: endsOn,
    program: ProgramSummary(
      id: id,
      name: 'Program $id',
      ownerType: owner,
      origin: origin,
      days: const [],
    ),
  );

  HomeData data(List<Assignment> assignments) => HomeData(
    analytics: AnalyticsSummary.fromJson(const <String, dynamic>{}),
    assignments: assignments,
    sessions: const [],
  );

  test('an active coach program beats an AI program that ends sooner', () {
    final ai = assignment(
      1,
      owner: 'trainee',
      origin: 'ai',
      endsOn: DateTime(2026, 11, 20),
    );
    final coach = assignment(2, owner: 'coach', endsOn: DateTime(2027, 1, 1));

    expect(data([ai, coach]).activeAssignment?.id, 2);
    expect(data([coach, ai]).activeAssignment?.id, 2);
  });

  test('an own program is featured only when no coach program is active', () {
    final own = assignment(1, owner: 'trainee');
    final coachUpcoming = assignment(2, owner: 'coach', status: 'upcoming');

    expect(data([own, coachUpcoming]).activeAssignment?.id, 1);
    expect(data([own]).activeAssignment?.id, 1);
  });

  test('among upcoming programs a coach program is preferred', () {
    final aiUpcoming = assignment(
      1,
      owner: 'trainee',
      origin: 'ai',
      status: 'upcoming',
      endsOn: DateTime(2026, 11, 15),
    );
    final coachUpcoming = assignment(2, owner: 'coach', status: 'upcoming');

    expect(data([aiUpcoming, coachUpcoming]).activeAssignment?.id, 2);
  });

  test('among coach programs the one ending first is featured', () {
    final later = assignment(1, owner: 'coach', endsOn: DateTime(2027, 2, 1));
    final sooner = assignment(2, owner: 'coach', endsOn: DateTime(2026, 12, 1));

    expect(data([later, sooner]).activeAssignment?.id, 2);
  });
}
