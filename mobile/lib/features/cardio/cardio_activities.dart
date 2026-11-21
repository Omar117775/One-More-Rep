import 'package:flutter/material.dart';

import '../../localization/app_strings.dart';
import '../../design/app_icons.dart';

/// Canonical cardio activity values sent to the API, with display labels
/// resolved through the centralized strings.
class CardioActivityOption {
  const CardioActivityOption(this.value);

  final String value;

  String label(AppStrings strings) => switch (value) {
    'running' => strings.activityRun,
    'walking' => strings.activityWalk,
    'cycling' => strings.activityCycling,
    'swimming' => strings.activitySwimming,
    'rowing' => strings.activityRowing,
    _ => strings.activityOther,
  };

  IconData get icon => switch (value) {
    'running' => AppIcons.run,
    'walking' => AppIcons.walk,
    'cycling' => AppIcons.bike,
    'swimming' => AppIcons.swim,
    'rowing' => AppIcons.rowing,
    _ => AppIcons.more,
  };

  static const List<CardioActivityOption> options = [
    CardioActivityOption('running'),
    CardioActivityOption('walking'),
    CardioActivityOption('cycling'),
    CardioActivityOption('swimming'),
    CardioActivityOption('rowing'),
    CardioActivityOption('other'),
  ];

  /// Resolves any activity type value (canonical or free-text) to an option;
  /// unrecognized types fall back to "other".
  static CardioActivityOption resolve(String type) {
    final value = type.trim().toLowerCase();
    for (final option in options) {
      if (value == option.value) return option;
    }
    switch (value) {
      case 'run':
        return options[0];
      case 'walk':
        return options[1];
      case 'cycle' || 'bike' || 'biking':
        return options[2];
      case 'swim':
        return options[3];
      case 'row':
        return options[4];
    }
    return CardioActivityOption('other');
  }
}
