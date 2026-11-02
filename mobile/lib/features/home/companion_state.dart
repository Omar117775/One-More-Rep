import '../../components/spartan_companion.dart' show SpartanState;
import '../achievements/achievement.dart';

/// Maps the backend `warrior_state` to the companion visual. The server
/// decides the state; this is a pure presentation mapping. A missing or
/// unrecognised state (request failed, new server value) is neutral.
SpartanState companionForWarrior(WarriorState? warrior) =>
    switch (warrior?.kind) {
      WarriorStateKind.milestoneEarned => SpartanState.milestone,
      WarriorStateKind.personalRecord => SpartanState.pr,
      WarriorStateKind.trainedToday => SpartanState.success,
      WarriorStateKind.ready => SpartanState.training,
      WarriorStateKind.restDay ||
      WarriorStateKind.inactive ||
      WarriorStateKind.unknown ||
      null => SpartanState.idle,
    };
