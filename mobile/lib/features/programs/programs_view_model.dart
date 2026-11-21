import 'package:flutter/foundation.dart';

import '../../core/api_exception.dart';
import '../coach/coach_repository.dart';
import 'program_repository.dart';
import 'workout_program.dart';

enum ProgramsStatus { loading, error, ready }

/// Outcome of a write against the programs API, already classified so the UI
/// never inspects raw status codes.
class ProgramWriteFailure {
  const ProgramWriteFailure({
    this.subscriptionRequired = false,
    this.featureRequired = false,
    this.feature,
    this.message,
    this.fieldErrors = const {},
  });

  factory ProgramWriteFailure.from(Object error) {
    if (error is ApiException) {
      return ProgramWriteFailure(
        subscriptionRequired: error.isSubscriptionExpired,
        featureRequired: error.isSubscriptionFeatureRequired,
        feature: error.feature,
        message: error.isNetwork || !error.isValidation ? error.message : null,
        fieldErrors: error.isValidation ? error.fieldErrors : const {},
      );
    }
    return const ProgramWriteFailure();
  }

  final bool subscriptionRequired;

  /// 403 `subscription_feature_required`: the plan lacks [feature].
  final bool featureRequired;
  final String? feature;
  final String? message;

  /// 422 errors keyed by backend field path.
  final Map<String, List<String>> fieldErrors;
}

/// Loads the programs catalog and performs deactivate/reactivate. Whether an
/// action is allowed is decided by the backend; the screen only reports the
/// outcome.
class ProgramsViewModel extends ChangeNotifier {
  ProgramsViewModel({required this.repository, this.coaches});

  final ProgramRepository repository;

  /// Optional: only used to label coach groups with the coach's name.
  final CoachRepository? coaches;

  /// Coach name by coach id (best effort; groups fall back to a generic title).
  Map<String, String> coachNames = const {};

  ProgramsStatus status = ProgramsStatus.loading;
  String? errorMessage;
  ProgramCatalog catalog = const ProgramCatalog();
  bool busy = false;

  /// Failure of the last write action (cleared on the next attempt).
  ProgramWriteFailure? writeFailure;

  Future<void> load() async {
    final keepReady = status == ProgramsStatus.ready;
    if (!keepReady) {
      status = ProgramsStatus.loading;
      notifyListeners();
    }
    try {
      catalog = await repository.programs();
      await _loadCoachNames();
      errorMessage = null;
      status = ProgramsStatus.ready;
    } on ApiException catch (error) {
      errorMessage = error.message;
      if (!keepReady) status = ProgramsStatus.error;
    } catch (_) {
      errorMessage = null;
      if (!keepReady) status = ProgramsStatus.error;
    }
    notifyListeners();
  }

  Future<void> _loadCoachNames() async {
    if (coaches == null || catalog.coachPrograms.isEmpty) return;
    try {
      coachNames = {
        for (final r in await coaches!.relationships())
          if (r.label.isNotEmpty) '${r.coachId}': r.label,
      };
    } catch (_) {
      // Names only decorate the group headers.
    }
  }

  Future<bool> deactivate(WorkoutProgram program) =>
      _write(() => repository.deactivate(program.id));

  Future<bool> reactivate(WorkoutProgram program) =>
      _write(() => repository.setActive(program.id, active: true));

  Future<bool> _write(Future<WorkoutProgram> Function() action) async {
    if (busy) return false;
    busy = true;
    writeFailure = null;
    notifyListeners();
    var ok = false;
    try {
      await action();
      ok = true;
    } catch (error) {
      writeFailure = ProgramWriteFailure.from(error);
    }
    busy = false;
    notifyListeners();
    if (ok) await load();
    return ok;
  }
}
