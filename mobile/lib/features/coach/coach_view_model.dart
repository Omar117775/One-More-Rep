import 'package:flutter/foundation.dart';

import '../../core/api_exception.dart';
import 'coach_models.dart';
import 'coach_repository.dart';

enum CoachLoadStatus { loading, error, ready }

/// Loads the trainee's coach relationships (with their services) and the
/// directory profile of each active coach. Relationships are required; the
/// profile bio only enriches the screen and never blocks it.
class CoachViewModel extends ChangeNotifier {
  CoachViewModel({required this.coaches});

  final CoachRepository coaches;

  CoachLoadStatus status = CoachLoadStatus.loading;
  String? errorMessage;
  List<CoachRelationship> active = const [];
  List<CoachRelationship> history = const [];
  Map<String, CoachInfo> coachInfo = const {};

  bool get hasCoach => active.isNotEmpty;
  bool get isEmpty => active.isEmpty && history.isEmpty;

  /// Directory display name when known, else the relationship's coach label.
  String labelFor(CoachRelationship relationship) {
    final info = coachInfo['${relationship.coachId}'];
    return info != null && info.label.isNotEmpty
        ? info.label
        : relationship.label;
  }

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
      await _loadCoachInfo();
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
}

/// One coach's workspace. Loaded from the single workspace endpoint, so the
/// Workout tab only ever holds that coach's programs.
class CoachWorkspaceViewModel extends ChangeNotifier {
  CoachWorkspaceViewModel({required this.coaches, required this.coachId});

  final CoachRepository coaches;
  final Object? coachId;

  CoachLoadStatus status = CoachLoadStatus.loading;
  String? errorMessage;
  CoachWorkspace? workspace;

  Future<void> load() async {
    final keepReady = status == CoachLoadStatus.ready;
    if (!keepReady) {
      status = CoachLoadStatus.loading;
      notifyListeners();
    }
    try {
      workspace = await coaches.workspace(coachId);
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
}
