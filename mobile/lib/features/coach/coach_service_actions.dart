import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import 'coach_models.dart';
import '../../design/app_icons.dart';

/// A held service this close to its end also gets a "Get" action so the
/// trainee can renew. Display-only: the backend decides what a purchase does.
const Duration expiringServiceWindow = Duration(days: 7);

/// Services the trainee can buy for this coach: not currently held, or held
/// but ending within [expiringServiceWindow]. Open-ended services never show.
List<CoachService> purchasableServices(
  List<ServiceEntitlement> services, {
  DateTime? now,
}) {
  final at = now ?? DateTime.now();
  return [
    for (final service in CoachService.values)
      if (_canGet(activeEntitlementFor(services, service), at)) service,
  ];
}

bool _canGet(ServiceEntitlement? active, DateTime now) {
  if (active == null) return true;
  final end = active.endsAt;
  return end != null && end.difference(now) <= expiringServiceWindow;
}

/// "Get Workout coaching" / "Get Nutrition coaching" buttons.
class CoachServiceActions extends StatelessWidget {
  const CoachServiceActions({
    required this.services,
    required this.onGet,
    this.now,
    super.key,
  });

  final List<ServiceEntitlement> services;
  final void Function(CoachService service) onGet;

  /// Clock override for tests.
  final DateTime? now;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final options = purchasableServices(services, now: now);
    if (options.isEmpty) return const SizedBox.shrink();
    return Wrap(
      spacing: AppSpacing.sm,
      runSpacing: AppSpacing.xs,
      children: [
        for (final service in options)
          OmrButton(
            variant: OmrButtonVariant.secondary,
            expand: false,
            onPressed: () => onGet(service),
            icon: service == CoachService.workout
                ? AppIcons.workout
                : AppIcons.nutrition,
            label: service == CoachService.workout
                ? strings.coachGetWorkout
                : strings.coachGetNutrition,
          ),
      ],
    );
  }
}
