import 'dart:async';

import 'package:flutter/material.dart';

import '../../core/app_controller.dart';
import '../../core/app_scope.dart';

import '../../design/app_icons.dart';
import '../../design/motion/app_motion.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../food_log/food_log_screen.dart';
import '../home/home_screen.dart';
import '../nutrition/nutrition_screen.dart';
import '../offline/offline_banner.dart';
import '../progress/progress_screen.dart';
import '../reminders/reminder_service.dart';
import '../settings/settings_screen.dart';
import '../subscriptions/subscriptions_screen.dart';
import '../train/train_screen.dart';
import 'shell_tabs.dart';
import 'spartan_ai_screen.dart';

/// Root shell with exactly five destinations (see [AppTab]). Bottom bar on
/// phones, side rail from [AppBreakpoints.shell]. An IndexedStack keeps every
/// tab's state alive while switching. Active destination: gold indicator,
/// filled icon and silver label; inactive: silver-gray regular icon.
class AppShell extends StatefulWidget {
  const AppShell({super.key});

  @override
  State<AppShell> createState() => _AppShellState();
}

class _Destination {
  const _Destination(this.icon, this.activeIcon);
  final IconData icon;
  final IconData activeIcon;
}

class _AppShellState extends State<AppShell> with WidgetsBindingObserver {
  int _index = AppTab.home.index;
  ReminderService? _reminders;
  StreamSubscription<String>? _reminderTaps;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_reminders != null) return;
    final reminders = AppScope.of(context).reminders;
    _reminders = reminders;
    _reminderTaps = reminders.taps.listen((_) => _openReminderRoute());
    final app = AppScope.of(context);
    unawaited(
      reminders.init(AppStrings.of(context)).then((_) {
        _openReminderRoute();
        return _loadNutritionDay(app);
      }),
    );
  }

  /// One fetch of today's nutrition day at app start so plan meal reminders
  /// (on by default with a plan) do not depend on opening the food log.
  Future<void> _loadNutritionDay(AppController app) async {
    try {
      final today = DateTime.now();
      final date = DateTime(today.year, today.month, today.day);
      final day = await app.nutritionDay.day(date);
      await app.reminders.onNutritionDay(date, day);
    } catch (_) {
      // Offline or not a trainee: reminders keep what they have.
    }
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      unawaited(_reminders?.onResumed());
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _reminderTaps?.cancel();
    super.dispose();
  }

  /// Deep link of a tapped reminder: workout and food-log reminders switch
  /// tabs; weigh-in opens progress (measurements); subscription opens plans.
  void _openReminderRoute() {
    if (!mounted) return;
    final route = _reminders?.takePendingRoute();
    switch (route) {
      case 'workout':
        _goTo(AppTab.workout.index);
      case 'food_log':
        _goTo(AppTab.nutrition.index);
        // Close any open screen first (an older food log included) so the
        // reminder opens one fresh day tracker instead of stacking a second.
        Navigator.of(context).popUntil((route) => route.isFirst);
        FoodLogScreen.push(context);
      case 'measurements':
        ProgressScreen.pushStandalone(context);
      case 'plans':
        Navigator.of(context).push(
          MaterialPageRoute<void>(builder: (_) => const SubscriptionsScreen()),
        );
    }
  }

  static const List<_Destination> _destinations = [
    _Destination(AppIcons.home, AppIcons.homeActive),
    _Destination(AppIcons.workout, AppIcons.workoutActive),
    _Destination(AppIcons.nutrition, AppIcons.nutritionActive),
    _Destination(AppIcons.spartanAi, AppIcons.spartanAiActive),
    _Destination(AppIcons.profile, AppIcons.profileActive),
  ];

  void _goTo(int index) {
    if (index != _index) setState(() => _index = index);
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final wide = MediaQuery.sizeOf(context).width >= AppBreakpoints.shell;

    final labels = [
      strings.navHome,
      strings.navWorkout,
      strings.navNutrition,
      strings.navSpartanAi,
      strings.navProfile,
    ];
    // Spoken label for the AI tab is the longer call-to-action.
    final semanticLabels = [
      strings.navHome,
      strings.navWorkout,
      strings.navNutrition,
      strings.navSpartanAiFull,
      strings.navProfile,
    ];

    final items = [
      for (var i = 0; i < _destinations.length; i++)
        _NavItem(
          key: ValueKey('nav-${AppTab.values[i].name}'),
          destination: _destinations[i],
          label: labels[i],
          semanticLabel: semanticLabels[i],
          selected: i == _index,
          vertical: wide,
          onTap: () => _goTo(i),
        ),
    ];

    final tabs = IndexedStack(
      index: _index,
      children: [
        HomeScreen(onNavigate: _goTo),
        const TrainScreen(),
        const NutritionScreen(),
        SpartanAiScreen(
          active: _index == AppTab.spartanAi.index,
          onNavigate: _goTo,
        ),
        const SettingsScreen(),
      ],
    );
    // Offline mode: slim status strip under the tabs (never blocks the app).
    final body = Column(
      children: [
        Expanded(child: tabs),
        const OfflineBanner(),
      ],
    );

    if (wide) {
      return Scaffold(
        body: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Container(
              key: const ValueKey('shell-rail'),
              width: AppNav.railWidth,
              decoration: const BoxDecoration(
                color: AppColors.surface,
                border: BorderDirectional(
                  end: BorderSide(color: AppColors.border),
                ),
              ),
              child: SafeArea(
                child: SingleChildScrollView(
                  padding: const EdgeInsets.symmetric(vertical: AppSpacing.md),
                  child: Column(
                    children: [
                      for (final item in items) ...[
                        item,
                        const SizedBox(height: AppSpacing.xxs),
                      ],
                    ],
                  ),
                ),
              ),
            ),
            Expanded(child: body),
          ],
        ),
      );
    }

    return Scaffold(
      body: body,
      bottomNavigationBar: DecoratedBox(
        key: const ValueKey('shell-bottom-bar'),
        decoration: const BoxDecoration(
          color: AppColors.surface,
          border: Border(top: BorderSide(color: AppColors.border)),
        ),
        child: SafeArea(
          top: false,
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [for (final item in items) Expanded(child: item)],
          ),
        ),
      ),
    );
  }
}

/// One destination: icon over label, with a gold indicator line on the top
/// edge (bar) or the start edge (rail) when selected.
class _NavItem extends StatelessWidget {
  const _NavItem({
    required this.destination,
    required this.label,
    required this.semanticLabel,
    required this.selected,
    required this.vertical,
    required this.onTap,
    super.key,
  });

  final _Destination destination;
  final String label;
  final String semanticLabel;
  final bool selected;

  /// True in the rail layout.
  final bool vertical;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final color = selected ? AppColors.silver : AppColors.silverDim;
    final labelColor = selected ? AppColors.silver : AppColors.muted;
    final duration = AppMotion.resolve(context, AppDurations.fast);

    final indicator = AnimatedContainer(
      duration: duration,
      curve: AppMotion.easeOutCubic,
      width: vertical
          ? AppNav.indicatorThickness
          : (selected ? AppNav.indicatorWidth : 0),
      height: vertical
          ? (selected ? AppNav.indicatorWidth : 0)
          : AppNav.indicatorThickness,
      decoration: BoxDecoration(
        gradient: AppGradients.gold,
        borderRadius: BorderRadius.circular(AppRadii.xs),
      ),
    );

    final content = Padding(
      padding: const EdgeInsets.symmetric(
        horizontal: AppSpacing.xxs,
        vertical: AppSpacing.xs,
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Icon(
            selected ? destination.activeIcon : destination.icon,
            size: AppIconSizes.md,
            color: color,
          ),
          const SizedBox(height: AppSpacing.xxs),
          FittedBox(
            fit: BoxFit.scaleDown,
            child: Text(
              label,
              maxLines: 1,
              style: AppText.microLabel.copyWith(
                fontSize: AppFontSizes.caption,
                letterSpacing: 0.3,
                color: labelColor,
              ),
            ),
          ),
        ],
      ),
    );

    return Semantics(
      button: true,
      selected: selected,
      label: semanticLabel,
      excludeSemantics: true,
      onTap: onTap,
      child: Tooltip(
        message: semanticLabel,
        excludeFromSemantics: true,
        child: InkWell(
          onTap: onTap,
          child: vertical
              ? ConstrainedBox(
                  constraints: const BoxConstraints(
                    minHeight: AppSpacing.touchTarget + AppSpacing.md,
                  ),
                  child: Row(
                    children: [
                      indicator,
                      Expanded(child: content),
                    ],
                  ),
                )
              : ConstrainedBox(
                  constraints: const BoxConstraints(
                    minHeight: AppNav.barHeight,
                  ),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      indicator,
                      const SizedBox(height: AppSpacing.xxs),
                      content,
                    ],
                  ),
                ),
        ),
      ),
    );
  }
}
