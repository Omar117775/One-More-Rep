import 'package:flutter/foundation.dart';

import '../../core/api_exception.dart';
import '../coach/coach_models.dart';
import '../coach/coach_repository.dart';
import 'nutrition.dart';
import 'nutrition_repository.dart';

enum NutritionStatus { loading, error, ready }

/// Why a nutrition write failed, in the shape the UI needs.
class NutritionWriteFailure {
  const NutritionWriteFailure({
    this.subscriptionRequired = false,
    this.featureRequired = false,
    this.feature,
    this.rateLimited = false,
    this.message,
    this.fieldErrors = const {},
  });

  factory NutritionWriteFailure.from(Object error) {
    if (error is ApiException) {
      return NutritionWriteFailure(
        subscriptionRequired: error.isSubscriptionExpired,
        featureRequired: error.isSubscriptionFeatureRequired,
        feature: error.feature,
        rateLimited: error.isRateLimited,
        message: error.isNetwork || !error.isValidation ? error.message : null,
        fieldErrors: error.isValidation ? error.fieldErrors : const {},
      );
    }
    return const NutritionWriteFailure();
  }

  final bool subscriptionRequired;

  /// 403 `subscription_feature_required`: the plan lacks [feature].
  final bool featureRequired;
  final String? feature;

  /// 429: too many nutrition writes. Input is kept; no automatic retry.
  final bool rateLimited;
  final String? message;

  /// 422 errors keyed by backend field path.
  final Map<String, List<String>> fieldErrors;
}

/// Plans of one coach.
class CoachPlanGroup {
  const CoachPlanGroup({
    required this.coachId,
    required this.plans,
    this.coachName,
    this.lapsed = false,
  });

  final Object? coachId;

  /// Best-effort display name; null falls back to a generic title.
  final String? coachName;
  final List<NutritionPlan> plans;

  /// True when that coach's nutrition service is no longer live: the plans
  /// are history, read only. (The backend decides liveness; the client only
  /// reflects the relationship data it returns.)
  final bool lapsed;
}

/// Splits [plans] into coach groups (first-appearance order, which keeps the
/// backend's active-first ordering) and the trainee's own plans.
({List<CoachPlanGroup> groups, List<NutritionPlan> own}) groupPlans(
  List<NutritionPlan> plans, {
  Map<String, String> coachNames = const {},
  Set<String> liveCoachIds = const {},
  bool livenessKnown = true,
}) {
  final byCoach = <String, List<NutritionPlan>>{};
  final own = <NutritionPlan>[];
  for (final plan in plans) {
    if (plan.isCoach) {
      byCoach.putIfAbsent('${plan.coachId}', () => []).add(plan);
    } else if (plan.isOwn) {
      own.add(plan);
    }
  }
  return (
    groups: [
      for (final entry in byCoach.entries)
        CoachPlanGroup(
          coachId: entry.value.first.coachId,
          coachName: coachNames[entry.key],
          plans: entry.value,
          lapsed: livenessKnown && !liveCoachIds.contains(entry.key),
        ),
    ],
    own: own,
  );
}

/// Loads the nutrition plans and the coach labels/liveness used to group and
/// badge them.
class NutritionViewModel extends ChangeNotifier {
  NutritionViewModel({required this.repository, this.coaches});

  final NutritionRepository repository;

  /// Optional: names the coach groups and tells which coaches still hold a
  /// live nutrition service.
  final CoachRepository? coaches;

  NutritionStatus status = NutritionStatus.loading;
  String? errorMessage;
  List<NutritionPlan> plans = const [];
  List<CoachPlanGroup> groups = const [];
  List<NutritionPlan> ownPlans = const [];

  Future<void> load() async {
    final keepReady = status == NutritionStatus.ready;
    if (!keepReady) {
      status = NutritionStatus.loading;
      notifyListeners();
    }
    try {
      plans = await repository.plans();
      var names = const <String, String>{};
      var live = const <String>{};
      var known = false;
      if (coaches != null && plans.any((p) => p.isCoach)) {
        try {
          final relationships = await coaches!.relationships();
          names = {
            for (final r in relationships)
              if (r.label.isNotEmpty) '${r.coachId}': r.label,
          };
          live = {
            for (final r in relationships)
              if (r.isActive && r.activeService(CoachService.nutrition) != null)
                '${r.coachId}',
          };
          known = true;
        } catch (_) {
          // Names and liveness only decorate; plans remain readable.
        }
      }
      final grouped = groupPlans(
        plans,
        coachNames: names,
        liveCoachIds: live,
        livenessKnown: known,
      );
      groups = grouped.groups;
      ownPlans = grouped.own;
      errorMessage = null;
      status = NutritionStatus.ready;
    } on ApiException catch (error) {
      errorMessage = error.message;
      if (!keepReady) status = NutritionStatus.error;
    } catch (_) {
      errorMessage = null;
      if (!keepReady) status = NutritionStatus.error;
    }
    notifyListeners();
  }

  bool get isEmpty => groups.isEmpty && ownPlans.isEmpty;
}
