import 'package:flutter/material.dart';

import '../../components/charts.dart';
import '../../components/common.dart';
import '../../components/buttons.dart';
import '../../components/meta_chip.dart';
import '../../components/metal_text.dart';
import '../../components/progress_ring.dart';
import '../../components/spartan_companion.dart';
import '../../components/states.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../data/models/analytics_summary.dart';
import '../../data/models/assignment.dart';
import '../../design/motion/pressable_scale.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/count_strings.dart';
import '../achievements/achievements_screen.dart';
import '../achievements/new_badge_banner.dart';
import '../../core/app_config.dart';
import '../coach/coach_screen.dart';
import '../library/library_screen.dart';
import '../notifications/notifications_screen.dart';
import '../cardio/cardio_screen.dart';
import '../progress/progress_screen.dart';
import '../shell/shell_tabs.dart';
import '../programs/programs_screen.dart';
import '../schedule/schedule_view_model.dart';
import '../records/personal_record.dart';
import '../records/personal_records_screen.dart';
import '../schedule/schedule_entry.dart';
import '../schedule/schedule_screen.dart';
import '../train/session_log_screen.dart';
import 'companion_state.dart';
import 'home_view_model.dart';
import '../../design/app_icons.dart';

/// "1,200 kg · 3 Sets". Each number+unit run is wrapped in Unicode first-strong
/// isolates (FSI … PDI) so RTL text keeps the runs intact; without them Arabic
/// rendered "kg · 3 1,200 مجموعات" (QA D13, 2026-11-11).
///
/// [setsText] is the full plural-correct phrase ("3 sets", "مجموعتان"; QA D14).
String homeVolumeCaption({
  required String volume,
  required String unit,
  required String setsText,
}) => '${withUnit(volume, unit)} · ${isolated(setsText)}';

/// Home dashboard: premium hero header, companion, weekly chart, 30-day
/// summaries, active program card, quick actions. Pull-to-refresh;
/// distinct loading/empty/error states. Presentation-only redesign of the
/// M2 system — data sources/view models unchanged.
class HomeScreen extends StatefulWidget {
  const HomeScreen({required this.onNavigate, super.key});

  final ValueChanged<int> onNavigate;

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  HomeViewModel? _viewModel;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final controller = AppScope.of(context);
    _viewModel ??= HomeViewModel(
      train: controller.train,
      analytics: controller.analytics,
      nowProvider: () => DateTime.now(),
      schedule: AppFeatures.schedule ? controller.schedule : null,
      programs: AppFeatures.programs ? controller.programs : null,
      records: AppFeatures.personalRecords ? controller.personalRecords : null,
      achievements: AppFeatures.achievements ? controller.achievements : null,
      seenStore: controller.achievementSeen,
    )..load();
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final viewModel = _viewModel!;
    return Scaffold(
      appBar: AppBar(
        title: OmrMetalText(
          'ONE MORE REP',
          style: AppText.title.copyWith(
            fontSize: AppFontSizes.bodyLarge,
            letterSpacing: 1.6,
          ),
        ),
        actions: [
          if (AppFeatures.achievements)
            IconButton(
              icon: const Icon(AppIcons.trophy, color: AppColors.silver),
              tooltip: strings.achievementsTitle,
              onPressed: () => AchievementsScreen.push(context),
            ),
          if (AppFeatures.showMockFeatures) ...[
            IconButton(
              icon: const Icon(AppIcons.notifications),
              tooltip: strings.notificationsTitle,
              onPressed: () => Navigator.of(context).push(
                MaterialPageRoute<void>(
                  builder: (_) => const NotificationsScreen(),
                ),
              ),
            ),
          ],
        ],
      ),
      body: ListenableBuilder(
        listenable: viewModel,
        builder: (context, _) {
          final status = viewModel.status;
          if (status == HomeStatus.loading) {
            return const _HomeSkeleton();
          }
          if (status == HomeStatus.error) {
            return OmrErrorPanel(
              message: viewModel.errorMessage ?? strings.errorGeneric,
              onRetry: viewModel.load,
            );
          }
          return RefreshIndicator(
            onRefresh: viewModel.load,
            child: CustomScrollView(
              physics: const AlwaysScrollableScrollPhysics(),
              slivers: [
                SliverPadding(
                  padding: const EdgeInsets.all(AppSpacing.lg),
                  sliver: SliverList(
                    delegate: SliverChildListDelegate([
                      _HomeContent(
                        viewModel: viewModel,
                        onNavigate: widget.onNavigate,
                      ),
                    ]),
                  ),
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}

class _HomeContent extends StatelessWidget {
  const _HomeContent({required this.viewModel, required this.onNavigate});

  final HomeViewModel viewModel;
  final ValueChanged<int> onNavigate;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final controller = AppScope.of(context);
    final locale = controller.strings.localeName;
    final data = viewModel.data!;

    final companion = companionForWarrior(viewModel.warrior);

    final workouts = data.analytics.workouts;
    final cardio = data.analytics.cardio;
    final body = data.analytics.body;
    final latestWeight = _latestWeight(body);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _HeroPanel(greeting: _greeting(strings), companion: companion),
        if (viewModel.celebration.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(top: AppSpacing.md),
            child: Center(
              child: NewBadgeBanner(
                badgeKeys: viewModel.celebration,
                onDismiss: viewModel.dismissCelebration,
                onOpen: () {
                  viewModel.dismissCelebration();
                  AchievementsScreen.push(context);
                },
              ),
            ),
          ),
        const SizedBox(height: AppSpacing.lg),
        PressableScale(
          onTap: data.activeAssignment != null
              ? () => onNavigate(AppTab.workout.index)
              : null,
          child: _TrainingCard(
            assignment: data.activeAssignment,
            onNavigate: onNavigate,
          ),
        ),
        if (data.todayEntries != null) ...[
          const SizedBox(height: AppSpacing.lg),
          SectionHeader(title: strings.homeTodayTitle),
          _TodaySection(viewModel: viewModel),
        ],
        const SizedBox(height: AppSpacing.lg),
        SectionHeader(title: strings.last30Days),
        _StatsPanel(
          workouts: workouts,
          cardio: cardio,
          body: body,
          latestWeight: latestWeight,
          locale: locale,
        ),
        if (data.latestRecord != null) ...[
          const SizedBox(height: AppSpacing.md),
          _RecordHighlight(
            record: data.latestRecord!,
            locale: locale,
            onTap: () => PersonalRecordsScreen.push(context),
          ),
        ],
        const SizedBox(height: AppSpacing.lg),
        SectionHeader(title: strings.homeQuickActions),
        _ActionGrid(
          actions: [
            _Action(
              AppIcons.workout,
              strings.homeQuickWorkout,
              () => onNavigate(AppTab.workout.index),
            ),
            _Action(
              AppIcons.book,
              strings.homeQuickLibrary,
              () => LibraryScreen.push(context),
            ),
            if (AppFeatures.programs)
              _Action(
                AppIcons.assignment,
                strings.homeQuickPrograms,
                () => ProgramsScreen.push(context),
              ),
            if (AppFeatures.schedule)
              _Action(
                AppIcons.calendarNote,
                strings.scheduleTitle,
                () => ScheduleScreen.push(context),
              ),
            if (AppFeatures.personalRecords)
              _Action(
                AppIcons.trophy,
                strings.recordsTitle,
                () => PersonalRecordsScreen.push(context),
              ),
            _Action(
              AppIcons.run,
              strings.homeQuickCardio,
              () => CardioScreen.push(context),
            ),
            _Action(
              AppIcons.stats,
              strings.homeQuickProgress,
              () => ProgressScreen.pushStandalone(context),
            ),
            _Action(
              AppIcons.history,
              strings.sessionHistory,
              () => onNavigate(AppTab.workout.index),
            ),
            if (AppFeatures.coach)
              _Action(
                AppIcons.groups,
                strings.coachTitle,
                () => CoachScreen.push(context),
              ),
            if (AppFeatures.achievements)
              _Action(
                AppIcons.medal,
                strings.achievementsTitle,
                () => AchievementsScreen.push(context),
              ),
            if (AppFeatures.nutrition)
              _Action(
                AppIcons.nutrition,
                strings.nutritionTitle,
                () => onNavigate(AppTab.nutrition.index),
              ),
          ],
        ),
        if (workouts.hasData) ...[
          const SizedBox(height: AppSpacing.lg),
          _WeeklyVolumeCard(workouts: workouts, locale: locale),
        ],
      ],
    );
  }

  double? _latestWeight(BodyAnalytics body) {
    if (!body.hasData) return null;
    for (final point in body.series.reversed) {
      if (point.weightKg != null) return point.weightKg;
    }
    return null;
  }

  String _greeting(AppStrings strings) {
    final hour = DateTime.now().hour;
    if (hour >= 5 && hour < 12) return strings.greetingMorning;
    if (hour >= 12 && hour < 17) return strings.greetingAfternoon;
    if (hour >= 17 && hour < 22) return strings.greetingEvening;
    return strings.greetingNight;
  }
}

/// Initial-load placeholder shaped like the dashboard (hero, training card,
/// stats panel, action grid) so the page does not jump when data arrives.
class _HomeSkeleton extends StatelessWidget {
  const _HomeSkeleton();

  @override
  Widget build(BuildContext context) {
    return Semantics(
      label: AppStrings.of(context).loadingLabel,
      child: SingleChildScrollView(
        physics: const NeverScrollableScrollPhysics(),
        padding: const EdgeInsets.all(AppSpacing.lg),
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(
              maxWidth: AppBreakpoints.contentMax,
            ),
            child: const Column(
              children: [
                OmrSkeleton(height: AppSpacing.xxl * 3, radius: AppRadii.md),
                SizedBox(height: AppSpacing.lg),
                OmrSkeleton(height: AppSpacing.xxl * 3, radius: AppRadii.md),
                SizedBox(height: AppSpacing.lg),
                OmrSkeleton(height: AppSpacing.xxl * 4, radius: AppRadii.md),
                SizedBox(height: AppSpacing.lg),
                Row(
                  children: [
                    Expanded(
                      child: OmrSkeleton(
                        height: AppSpacing.xxl,
                        radius: AppRadii.md,
                      ),
                    ),
                    SizedBox(width: AppSpacing.sm),
                    Expanded(
                      child: OmrSkeleton(
                        height: AppSpacing.xxl,
                        radius: AppRadii.md,
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// Greeting hero: metallic name, date and the Spartan companion on the end
/// side, on a metal card with the ember wash.
class _HeroPanel extends StatelessWidget {
  const _HeroPanel({required this.greeting, required this.companion});

  final String greeting;
  final SpartanState companion;

  @override
  Widget build(BuildContext context) {
    final controller = AppScope.of(context);
    final locale = controller.strings.localeName;
    final name = controller.user?.displayName ?? '';

    return OmrCard(
      metal: true,
      padding: const EdgeInsets.symmetric(
        horizontal: AppSpacing.md,
        vertical: AppSpacing.lg,
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  greeting.toUpperCase(),
                  style: AppText.microLabel.copyWith(color: AppColors.silver),
                ),
                const SizedBox(height: AppSpacing.xs),
                OmrMetalText(name, style: AppText.headline, maxLines: 2),
                const SizedBox(height: AppSpacing.xs),
                Container(
                  width: AppSpacing.xl,
                  height: AppNav.indicatorThickness,
                  decoration: BoxDecoration(
                    gradient: AppGradients.silver,
                    borderRadius: BorderRadius.circular(AppRadii.xs),
                  ),
                ),
                const SizedBox(height: AppSpacing.sm),
                Text(
                  formatDate(DateTime.now(), locale: locale),
                  style: AppText.secondary,
                ),
              ],
            ),
          ),
          const SizedBox(width: AppSpacing.sm),
          AnimatedCompanion(state: companion),
        ],
      ),
    );
  }
}

/// Today's schedule entries with the same Start action as the schedule
/// screen. Read-only here: canceling happens on the schedule screen.
class _TodaySection extends StatelessWidget {
  const _TodaySection({required this.viewModel});

  final HomeViewModel viewModel;

  Future<void> _start(BuildContext context, ScheduleEntry entry) async {
    final data = viewModel.data!;
    final target = resolveScheduleStart(data.catalog, entry);
    final assignment = target?.program.assignment;
    if (target == null || assignment == null) return;
    final saved = await SessionLogScreen.push(
      context,
      assignment: assignment,
      day: target.day,
      scheduleEntryId: entry.id,
    );
    if (saved != null) await viewModel.load();
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final data = viewModel.data!;
    final entries = data.todayEntries!;
    if (entries.isEmpty) {
      return OmrCard(
        onTap: () => ScheduleScreen.push(context),
        child: Row(
          children: [
            const Icon(AppIcons.calendarNote, color: AppColors.silver),
            const SizedBox(width: AppSpacing.sm),
            Expanded(
              child: Text(strings.homeTodayNone, style: AppText.secondary),
            ),
          ],
        ),
      );
    }
    return Column(
      children: [
        for (final entry in entries)
          Padding(
            padding: const EdgeInsets.only(bottom: AppSpacing.sm),
            child: ScheduleEntryCard(
              entry: entry,
              busy: false,
              allowCancel: false,
              canStart: resolveScheduleStart(data.catalog, entry) != null,
              onStart: () => _start(context, entry),
              onCancel: () {},
            ),
          ),
      ],
    );
  }
}

class AnimatedCompanion extends StatelessWidget {
  const AnimatedCompanion({required this.state, super.key});

  final SpartanState state;

  @override
  Widget build(BuildContext context) {
    return SpartanCompanion(state: state, size: 92);
  }
}

class _TrainingCard extends StatelessWidget {
  const _TrainingCard({required this.assignment, required this.onNavigate});

  final Assignment? assignment;
  final ValueChanged<int> onNavigate;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final controller = AppScope.of(context);
    final locale = controller.strings.localeName;

    // Signature card: metal surface, gold edge and the single permitted glow.
    return DecoratedBox(
      decoration: BoxDecoration(
        gradient: AppGradients.metal,
        borderRadius: BorderRadius.circular(AppRadii.md),
        border: Border.all(color: AppColors.silverDim),
        boxShadow: AppShadows.goldGlow,
      ),
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.md),
        child: assignment == null
            ? Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Icon(
                    AppIcons.premium,
                    color: AppColors.silver,
                    size: AppIconSizes.lg,
                  ),
                  const SizedBox(width: AppSpacing.md),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(strings.homeNoProgram, style: AppText.title),
                        const SizedBox(height: AppSpacing.xs),
                        Text(
                          strings.homeNoProgramSub,
                          style: AppText.secondary,
                        ),
                      ],
                    ),
                  ),
                ],
              )
            : Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    strings.homeActiveProgram.toUpperCase(),
                    style: AppText.microLabel.copyWith(color: AppColors.silver),
                  ),
                  const SizedBox(height: AppSpacing.xs),
                  Text(
                    assignment!.program.name,
                    style: AppText.headline,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                  ),
                  if (assignment!.program.description.isNotEmpty) ...[
                    const SizedBox(height: AppSpacing.xs),
                    Text(
                      assignment!.program.description,
                      style: AppText.secondary,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ],
                  const SizedBox(height: AppSpacing.sm),
                  Wrap(
                    spacing: AppSpacing.sm,
                    runSpacing: AppSpacing.xs,
                    children: [
                      OmrMetaChip(
                        text: strings.countDays(
                          assignment!.program.days.length,
                        ),
                      ),
                      OmrMetaChip(
                        text: assignment!.startsOn != null
                            ? '${strings.trainStarts}: ${formatDate(assignment!.startsOn, locale: locale)}'
                            : strings.trainActive,
                      ),
                      if (assignment!.endsOn != null)
                        OmrMetaChip(
                          text:
                              '${strings.trainEnds}: ${formatDate(assignment!.endsOn, locale: locale)}',
                        ),
                    ],
                  ),
                  const SizedBox(height: AppSpacing.md),
                  OmrButton(
                    label: strings.homeBeginSession,
                    icon: AppIcons.play,
                    onPressed: () => onNavigate(AppTab.workout.index),
                  ),
                ],
              ),
      ),
    );
  }
}

/// Last-30-days panel: completion ring beside the workouts figure, then
/// cardio and body weight as tabular cells.
class _StatsPanel extends StatelessWidget {
  const _StatsPanel({
    required this.workouts,
    required this.cardio,
    required this.body,
    required this.latestWeight,
    required this.locale,
  });

  final WorkoutAnalytics workouts;
  final CardioAnalytics cardio;
  final BodyAnalytics body;
  final double? latestWeight;
  final String locale;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final ratio = workouts.sessions > 0
        ? (workouts.completedSessions / workouts.sessions).clamp(0.0, 1.0)
        : 0.0;

    return OmrCard(
      metal: true,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              OmrProgressRing(
                value: ratio,
                centerLabel:
                    '${formatInteger((ratio * 100).round(), locale: locale)}%',
                caption: strings.homeCompletion,
                size: 104,
              ),
              const SizedBox(width: AppSpacing.md),
              Expanded(
                child: _Metric(
                  label: strings.homeWorkoutsSummary,
                  value: workouts.hasData
                      ? '${formatInteger(workouts.completedSessions, locale: locale)} / ${formatInteger(workouts.sessions, locale: locale)}'
                      : '—',
                  caption: workouts.hasData
                      ? homeVolumeCaption(
                          volume: formatDecimal(
                            workouts.volumeKg,
                            locale: locale,
                          ),
                          unit: strings.unitKg,
                          setsText: strings.countSets(workouts.sets),
                        )
                      : strings.homeNoWorkouts30,
                ),
              ),
            ],
          ),
          const Divider(height: AppSpacing.lg),
          IntrinsicHeight(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: _Metric(
                    label: strings.homeCardioSummary,
                    value: cardio.hasData
                        ? formatSecondsCompact(
                            cardio.durationSeconds,
                            locale: locale,
                          )
                        : '—',
                    caption: cardio.hasData
                        ? strings.countCardioSessions(cardio.sessions)
                        : strings.homeNoCardio30,
                  ),
                ),
                const VerticalDivider(width: AppSpacing.lg),
                Expanded(
                  child: _Metric(
                    label: strings.homeBodySummary,
                    value: latestWeight != null
                        ? withUnit(
                            formatDecimal(latestWeight, locale: locale),
                            strings.unitKg,
                          )
                        : '—',
                    caption: body.hasData
                        ? formatDate(
                            body.series.last.measuredOn,
                            locale: locale,
                          )
                        : strings.homeNoBody30,
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// Label, large tabular value and a wrapping caption.
class _Metric extends StatelessWidget {
  const _Metric({
    required this.label,
    required this.value,
    required this.caption,
  });

  final String label;
  final String value;
  final String caption;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(
          label.toUpperCase(),
          style: AppText.caption,
          maxLines: 2,
          overflow: TextOverflow.ellipsis,
        ),
        const SizedBox(height: AppSpacing.xxs),
        FittedBox(
          fit: BoxFit.scaleDown,
          alignment: AlignmentDirectional.centerStart,
          child: Text(value, style: AppText.stat),
        ),
        const SizedBox(height: AppSpacing.xxs),
        Text(
          caption,
          style: AppText.secondary,
          maxLines: 2,
          overflow: TextOverflow.ellipsis,
        ),
      ],
    );
  }
}

/// Latest personal record: gold-edged highlight with a metallic figure.
class _RecordHighlight extends StatelessWidget {
  const _RecordHighlight({
    required this.record,
    required this.locale,
    required this.onTap,
  });

  final PersonalRecord record;
  final String locale;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final caption = [
      record.exerciseName,
      formatDate(record.achievedAt, locale: locale),
    ].where((part) => part.isNotEmpty).join('  •  ');
    return PressableScale(
      onTap: onTap,
      child: DecoratedBox(
        decoration: BoxDecoration(
          gradient: AppGradients.metal,
          borderRadius: BorderRadius.circular(AppRadii.md),
          border: Border.all(color: AppColors.silverDim),
        ),
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.md),
          child: Row(
            children: [
              const Icon(
                AppIcons.trophy,
                color: AppColors.silver,
                size: AppIconSizes.xl,
              ),
              const SizedBox(width: AppSpacing.md),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      strings.homeLatestRecord,
                      style: AppText.microLabel.copyWith(
                        color: AppColors.silver,
                      ),
                    ),
                    const SizedBox(height: AppSpacing.xxs),
                    OmrMetalText(
                      recordValueText(strings, locale, record),
                      style: AppText.stat,
                      gradient: AppGradients.gold,
                      maxLines: 1,
                    ),
                    Text(
                      caption,
                      style: AppText.secondary,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ],
                ),
              ),
              const Icon(
                AppIcons.chevronForward,
                color: AppColors.silverDim,
                size: AppIconSizes.sm,
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _Action {
  const _Action(this.icon, this.label, this.onTap);

  final IconData icon;
  final String label;
  final VoidCallback onTap;
}

/// Quick actions as a grid of horizontal tiles. Row height follows the text
/// scale so large type wraps instead of overflowing.
class _ActionGrid extends StatelessWidget {
  const _ActionGrid({required this.actions});

  final List<_Action> actions;

  @override
  Widget build(BuildContext context) {
    final width = MediaQuery.sizeOf(context).width;
    final columns = width >= 900 ? 4 : (width >= AppBreakpoints.shell ? 3 : 2);
    final scale = MediaQuery.textScalerOf(context);
    return GridView.builder(
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      itemCount: actions.length,
      gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
        crossAxisCount: columns,
        mainAxisSpacing: AppSpacing.sm,
        crossAxisSpacing: AppSpacing.sm,
        mainAxisExtent: scale.scale(AppSpacing.xxl + AppSpacing.md),
      ),
      itemBuilder: (context, index) => _ActionTile(action: actions[index]),
    );
  }
}

class _ActionTile extends StatelessWidget {
  const _ActionTile({required this.action});

  final _Action action;

  @override
  Widget build(BuildContext context) {
    final radius = BorderRadius.circular(AppRadii.md);
    return PressableScale(
      child: Material(
        color: AppColors.transparent,
        borderRadius: radius,
        child: Ink(
          decoration: BoxDecoration(
            gradient: AppGradients.metal,
            borderRadius: radius,
            border: Border.all(color: AppColors.border),
          ),
          child: InkWell(
            onTap: action.onTap,
            borderRadius: radius,
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: AppSpacing.sm),
              child: Row(
                children: [
                  Icon(
                    action.icon,
                    color: AppColors.silver,
                    size: AppIconSizes.md,
                  ),
                  const SizedBox(width: AppSpacing.sm),
                  Expanded(
                    child: Text(
                      action.label,
                      style: AppText.secondary.copyWith(
                        color: AppColors.white,
                        fontWeight: AppFontWeights.semibold,
                      ),
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Weekly volume mini chart — same chart component as Progress, gold tokens.
class _WeeklyVolumeCard extends StatelessWidget {
  const _WeeklyVolumeCard({required this.workouts, required this.locale});

  final WorkoutAnalytics workouts;
  final String locale;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final weeks = [...workouts.weekly]
      ..sort((a, b) => a.weekStart.compareTo(b.weekStart));

    return OmrCard(
      padding: const EdgeInsets.all(AppSpacing.md),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(AppIcons.barChart, size: 18, color: AppColors.silver),
              const SizedBox(width: AppSpacing.xs),
              Expanded(
                child: Text(strings.chartWorkoutVolume, style: AppText.caption),
              ),
            ],
          ),
          const SizedBox(height: AppSpacing.xs),
          AnimatedBarChart(
            height: 132,
            accent: AppColors.silverMid,
            data: ChartData(
              labels: [
                for (final week in weeks)
                  formatWeekLabel(week.weekStart, locale: locale),
              ],
              values: [for (final week in weeks) week.volumeKg],
            ),
          ),
        ],
      ),
    );
  }
}
