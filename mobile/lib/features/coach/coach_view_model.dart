import 'package:flutter/foundation.dart';

import '../../core/api_exception.dart';
import '../programs/program_repository.dart';
import '../programs/workout_program.dart';
import 'coach_models.dart';
import 'coach_repository.dart';

enum CoachLoadStatus { loading, error, ready }

/// Loads the trainee's coach relationships, the directory profile of each
/// active coach and the coach-assigned programs. Relationships are required;
/// the profile bio and programs only enrich the screen and never block it.
class CoachViewModel extends ChangeNotifier {
  CoachViewModel({required this.coaches, required this.programs});

  final CoachRepository coaches;
  final ProgramRepository programs;

  CoachLoadStatus status = CoachLoadStatus.loading;
  String? errorMessage;
  List<CoachRelationship> active = const [];
  List<CoachRelationship> history = const [];
  Map<String, CoachInfo> coachInfo = const {};
  List<WorkoutProgram> coachPrograms = const [];

  bool get hasCoach => active.isNotEmpty;
  bool get isEmpty =>
      active.isEmpty && history.isEmpty && coachPrograms.isEmpty;

  Future<void> load() async {
    final keepReady = status == CoachLoadStatus.ready;
    if (!keepReady) {
      status = CoachLoadStatus.loading;
      notifyListeners();
    }
    try {
      final all = await coaches.relationships();
      final nowActive = [
        for (final r in all)
          if (r.isActive) r,
      ]..sort((a, b) => a.type.index.compareTo(b.type.index));
      active = nowActive;
      history = [
        for (final r in all)
          if (!r.isActive) r,
      ];
      // Enrichment never fails the load (errors are swallowed inside).
      await Future.wait([_loadCoachInfo(), _loadPrograms()]);
      errorMessage = null;
      status = CoachLoadStatus.ready;
    } on ApiException catch (error) {
      errorMessage = error.message;
      if (!keepReady) status = CoachLoadStatus.error;
    } catch (_) {
      errorMessage = null;
      if (!keepReady) status = CoachLoadStatus.error;
    }
    notifyListeners();
  }

  Future<void> _loadCoachInfo() async {
    final infos = <String, CoachInfo>{};
    await Future.wait([
      for (final relationship in active)
        () async {
          try {
            infos['${relationship.coachId}'] = await coaches.coach(
              relationship.coachId,
            );
          } catch (_) {
            // Directory entry unavailable: the relationship data suffices.
          }
        }(),
    ]);
    coachInfo = infos;
  }

  Future<void> _loadPrograms() async {
    try {
      coachPrograms = (await programs.programs()).coachPrograms;
    } catch (_) {
      // Programs remain available from the Programs screen.
    }
  }
}
