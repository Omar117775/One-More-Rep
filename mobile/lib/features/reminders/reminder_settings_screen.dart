import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/reminder_strings.dart';
import 'reminder_service.dart';
import 'reminder_settings.dart';

/// Turns local reminders on/off and sets their times. Each change is saved
/// and re-scheduled immediately; the first reminder turned on asks for the
/// notification permission, and a denial shows an "Open settings" banner.
class ReminderSettingsScreen extends StatelessWidget {
  const ReminderSettingsScreen({required this.service, super.key});

  final ReminderService service;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(strings.remSettingsTitle)),
      body: ListenableBuilder(
        listenable: service,
        builder: (context, _) => Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(
              maxWidth: AppBreakpoints.contentMax,
            ),
            child: _ReminderList(service: service),
          ),
        ),
      ),
    );
  }
}

/// OmrCard paints a background, so tiles inside need their own Material
/// for ink splashes to show.
class _Card extends StatelessWidget {
  const _Card({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) => OmrCard(
    child: Material(type: MaterialType.transparency, child: child),
  );
}

class _ReminderList extends StatelessWidget {
  const _ReminderList({required this.service});

  final ReminderService service;

  ReminderSettings get s => service.settings;

  Future<void> _save(BuildContext context, ReminderSettings next) async {
    await service.update(next);
  }

  Future<void> _pickTime(
    BuildContext context,
    ReminderTime current,
    ReminderSettings Function(ReminderTime) apply,
  ) async {
    final picked = await showTimePicker(
      context: context,
      initialTime: TimeOfDay(hour: current.hour, minute: current.minute),
    );
    if (picked == null || !context.mounted) return;
    await _save(context, apply(ReminderTime(picked.hour, picked.minute)));
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final localizations = MaterialLocalizations.of(context);
    String time(ReminderTime t) => localizations.formatTimeOfDay(
      TimeOfDay(hour: t.hour, minute: t.minute),
    );

    Widget timeRow(
      String label,
      ReminderTime value,
      ReminderSettings Function(ReminderTime) apply, {
      Key? key,
    }) {
      return ListTile(
        key: key,
        contentPadding: EdgeInsets.zero,
        title: Text(label, style: AppText.body),
        trailing: Text(time(value), style: AppText.title),
        onTap: () => _pickTime(context, value, apply),
      );
    }

    Widget toggle(
      String key,
      String title,
      bool value,
      ValueChanged<bool> onChanged, {
      String? subtitle,
    }) {
      return SwitchListTile.adaptive(
        key: ValueKey('reminder-toggle-$key'),
        contentPadding: EdgeInsets.zero,
        title: Text(title, style: AppText.title),
        subtitle: subtitle == null
            ? null
            : Text(subtitle, style: AppText.secondary),
        value: value,
        onChanged: onChanged,
      );
    }

    final weekdays = strings.remWeekdaysShort;

    return ListView(
      padding: const EdgeInsets.all(AppSpacing.lg),
      children: [
        Text(strings.remSettingsIntro, style: AppText.secondary),
        if (service.permissionBlocked) ...[
          const SizedBox(height: AppSpacing.md),
          OmrCard(
            key: const ValueKey('reminder-permission-banner'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(strings.remPermissionDenied, style: AppText.body),
                const SizedBox(height: AppSpacing.sm),
                OmrButton(
                  label: strings.remOpenSettings,
                  variant: OmrButtonVariant.secondary,
                  onPressed: service.openSystemSettings,
                ),
              ],
            ),
          ),
        ],
        const SizedBox(height: AppSpacing.lg),

        // Workout.
        _Card(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              toggle(
                'workout',
                strings.remWorkoutLabel,
                s.workoutEnabled,
                (v) => _save(context, s.copyWith(workoutEnabled: v)),
              ),
              if (s.workoutEnabled) ...[
                Text(strings.remWorkoutDays, style: AppText.caption),
                const SizedBox(height: AppSpacing.xs),
                Wrap(
                  spacing: AppSpacing.xs,
                  runSpacing: AppSpacing.xs,
                  children: [
                    for (var day = 1; day <= 7; day++)
                      FilterChip(
                        key: ValueKey('reminder-day-$day'),
                        label: Text(weekdays[day - 1]),
                        selected: s.workoutDays.contains(day),
                        onSelected: (on) {
                          final days = {...s.workoutDays};
                          on ? days.add(day) : days.remove(day);
                          if (days.isEmpty) return;
                          _save(context, s.copyWith(workoutDays: days));
                        },
                      ),
                  ],
                ),
                timeRow(
                  strings.remTime,
                  s.workoutTime,
                  (t) => s.copyWith(workoutTime: t),
                ),
              ],
            ],
          ),
        ),
        const SizedBox(height: AppSpacing.md),

        // Meals.
        _Card(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              toggle(
                'meals',
                strings.remMealsLabel,
                s.mealsEnabled,
                (v) => _save(context, s.copyWith(mealsEnabled: v)),
              ),
              if (s.mealsEnabled)
                for (final (slot, label) in [
                  (MealSlot.breakfast, strings.remBreakfast),
                  (MealSlot.lunch, strings.remLunch),
                  (MealSlot.dinner, strings.remDinner),
                ])
                  timeRow(
                    label,
                    s.mealTimes[slot]!,
                    (t) => s.copyWith(mealTimes: {...s.mealTimes, slot: t}),
                  ),
            ],
          ),
        ),
        const SizedBox(height: AppSpacing.md),

        // Water.
        _Card(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              toggle(
                'water',
                strings.remWaterLabel,
                s.waterEnabled,
                (v) => _save(context, s.copyWith(waterEnabled: v)),
              ),
              if (s.waterEnabled) ...[
                Row(
                  children: [
                    Expanded(
                      child: Text(
                        strings.remWaterEvery(s.waterEveryHours),
                        style: AppText.body,
                      ),
                    ),
                    IconButton(
                      key: const ValueKey('reminder-water-less'),
                      onPressed: s.waterEveryHours > 1
                          ? () => _save(
                              context,
                              s.copyWith(
                                waterEveryHours: s.waterEveryHours - 1,
                              ),
                            )
                          : null,
                      icon: const Icon(AppIcons.remove),
                    ),
                    IconButton(
                      key: const ValueKey('reminder-water-more'),
                      onPressed: s.waterEveryHours < 6
                          ? () => _save(
                              context,
                              s.copyWith(
                                waterEveryHours: s.waterEveryHours + 1,
                              ),
                            )
                          : null,
                      icon: const Icon(AppIcons.add),
                    ),
                  ],
                ),
                timeRow(
                  strings.remWaterFrom,
                  s.waterStart,
                  (t) => s.copyWith(waterStart: t),
                ),
                timeRow(
                  strings.remWaterTo,
                  s.waterEnd,
                  (t) => s.copyWith(waterEnd: t),
                ),
              ],
            ],
          ),
        ),
        const SizedBox(height: AppSpacing.md),

        // Weekly weigh-in.
        _Card(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              toggle(
                'weighIn',
                strings.remWeighInLabel,
                s.weighInEnabled,
                (v) => _save(context, s.copyWith(weighInEnabled: v)),
              ),
              if (s.weighInEnabled) ...[
                Text(strings.remWeighInDayLabel, style: AppText.caption),
                const SizedBox(height: AppSpacing.xs),
                Wrap(
                  spacing: AppSpacing.xs,
                  runSpacing: AppSpacing.xs,
                  children: [
                    for (var day = 1; day <= 7; day++)
                      ChoiceChip(
                        key: ValueKey('reminder-weigh-day-$day'),
                        label: Text(weekdays[day - 1]),
                        selected: s.weighInDay == day,
                        onSelected: (_) =>
                            _save(context, s.copyWith(weighInDay: day)),
                      ),
                  ],
                ),
                timeRow(
                  strings.remTime,
                  s.weighInTime,
                  (t) => s.copyWith(weighInTime: t),
                ),
              ],
            ],
          ),
        ),
        const SizedBox(height: AppSpacing.md),

        _Card(
          child: Column(
            children: [
              toggle(
                'subscription',
                strings.remSubscriptionLabel,
                s.subscriptionEnabled,
                (v) => _save(context, s.copyWith(subscriptionEnabled: v)),
                subtitle: strings.remSubscriptionSub,
              ),
              toggle(
                'inactivity',
                strings.remInactivityLabel,
                s.inactivityEnabled,
                (v) => _save(context, s.copyWith(inactivityEnabled: v)),
                subtitle: strings.remInactivitySub,
              ),
            ],
          ),
        ),
      ],
    );
  }
}
