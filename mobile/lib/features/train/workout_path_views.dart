import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/list_row.dart';
import '../../components/overlays.dart';
import '../../components/states.dart';
import '../../components/stat_tile.dart';
import '../../core/app_config.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../data/models/assignment.dart' show ProgramDay;
import '../../data/models/workout_session.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/count_strings.dart';
import '../../localization/builder_strings.dart';
import '../../localization/performance_strings.dart';
import '../performance/performance_summary_screen.dart';
import '../coach/coach_screen.dart';
import '../programs/my_exercises_screen.dart';
import '../programs/program_builder_screen.dart';
import '../programs/program_detail_screen.dart';
import '../programs/workout_program.dart';
import '../records/personal_records_screen.dart';
import '../schedule/schedule_screen.dart';
import 'assignment_detail_screen.dart';
import 'session_history_screen.dart';
import 'session_log_screen.dart';
import 'workout_hub_view_model.dart';
import 'workout_path.dart';
import 'workout_widgets.dart';

/// Title of a plan day: its name, else "Day n".
String _dayTitle(AppStrings strings, ProgramDay day) => day.name.isNotEmpty
    ? day.name
    : '${strings.dayLabel} ${formatInteger(day.dayNumber, locale: strings.localeName)}';

/// Starts a session for a personal plan through its self-assignment. A plan
/// with several trainable days opens a day picker first.
Future<void> startPersonalWorkout(
  BuildContext context,
  WorkoutProgram program,
) async {
  final assignment = program.assignment;
  if (assignment == null || !program.canStartSession) return;
  final days = [
    for (final d in program.days)
      if (d.exercises.isNotEmpty) d,
  ];
  if (days.isEmpty) return;
  if (days.length == 1) {
    await SessionLogScreen.push(context, assignment: assignment, day: days[0]);
    return;
  }
  final strings = AppStrings.of(context);
  final picked = await showOmrBottomSheet<ProgramDay>(
    context: context,
    title: strings.workoutChooseDay,
    builder: (sheet) => OmrListGroup(
      children: [
        for (final day in days)
          OmrListRow(
            leadingIcon: AppIcons.workout,
            title: _dayTitle(strings, day),
            subtitle: strings.countExercises(day.exercises.length),
            trailing: const Icon(
              AppIcons.play,
              size: AppIconSizes.sm,
              color: AppColors.silver,
            ),
            onTap: () => Navigator.of(sheet).pop(day),
          ),
      ],
    ),
  );
  if (picked == null || !context.mounted) return;
  await SessionLogScreen.push(context, assignment: assignment, day: picked);
}

/// Recent sessions of one path plus a link to that path's full history.
class _HistorySection extends StatelessWidget {
  const _HistorySection({required this.path, required this.viewModel});

  final WorkoutPath path;
  final WorkoutHubViewModel viewModel;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final sessions = viewModel.sessionsOf(path);
    Future<void> openAll() async {
      await SessionHistoryScreen.push(context, path: path);
      if (context.mounted) await viewModel.load();
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SectionHeader(
          title: strings.workoutHistory,
          actionLabel: sessions.isEmpty ? null : strings.seeAll,
          onAction: openAll,
        ),
        if (sessions.isEmpty)
          OmrCard(
            child: Text(strings.sessionsEmptySub, style: AppText.secondary),
          )
        else
          OmrListGroup(
            children: [
              for (final s in sessions.take(3))
                OmrListRow(
                  leadingIcon: s.isCompleted
                      ? AppIcons.checkCircle
                      : AppIcons.pending,
                  title: formatDateTime(s.startedAt, locale: locale),
                  subtitle:
                      '${formatInteger(s.completedSets, locale: locale)}/${formatInteger(s.totalSets, locale: locale)} ${strings.targetSetsShort}',
                  onTap: openAll,
                ),
            ],
          ),
      ],
    );
  }
}

/// Session count, volume and records for one path's own sessions.
class _ProgressSection extends StatelessWidget {
  const _ProgressSection({required this.path, required this.viewModel});

  final WorkoutPath path;
  final WorkoutHubViewModel viewModel;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final stats = viewModel.statsOf(path);
    final sessionIds = {
      for (final WorkoutSessionModel s in viewModel.sessionsOf(path)) '${s.id}',
    };
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SectionHeader(
          title: path == WorkoutPath.coach
              ? strings.workoutProgressCoach
              : strings.workoutProgressPersonal,
        ),
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Expanded(
              child: OmrStatTile(
                label: strings.workoutStatSessions,
                value: formatInteger(stats.sessions, locale: locale),
              ),
            ),
            const SizedBox(width: AppSpacing.sm),
            Expanded(
              child: OmrStatTile(
                label: strings.workoutStatVolume,
                value: formatInteger(stats.volumeKg.round(), locale: locale),
                unit: strings.unitKg,
              ),
            ),
            const SizedBox(width: AppSpacing.sm),
            Expanded(
              child: OmrStatTile(
                label: strings.workoutStatRecords,
                value: formatInteger(stats.records, locale: locale),
              ),
            ),
          ],
        ),
        const SizedBox(height: AppSpacing.sm),
        OmrListGroup(
          children: [
            OmrListRow(
              leadingIcon: AppIcons.stats,
              title: strings.perfTitle,
              subtitle: strings.perfSubtitle,
              onTap: () => PerformanceSummaryScreen.push(context),
            ),
            if (AppFeatures.personalRecords)
              OmrListRow(
                leadingIcon: AppIcons.trophy,
                title: strings.recordsTitle,
                onTap: () =>
                    PersonalRecordsScreen.push(context, sessionIds: sessionIds),
              ),
          ],
        ),
      ],
    );
  }
}

/// Train With a Coach: coach-assigned plans only (owner_type coach).
class CoachPathView extends StatelessWidget {
  const CoachPathView({required this.viewModel, super.key});

  final WorkoutHubViewModel viewModel;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final groups = viewModel.coachGroups;
    final schedule = viewModel.coachSchedule;
    final hasPlans = groups.isNotEmpty;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        WorkoutHeroCard(
          path: WorkoutPath.coach,
          title: strings.workoutCoachHeroTitle,
          subtitle: strings.workoutCoachHeroSub,
        ),
        const SizedBox(height: AppSpacing.lg),
        if (!hasPlans)
          OmrCard(
            child: OmrEmptyPanel(
              icon: AppIcons.groups,
              title: viewModel.hasCoach
                  ? strings.workoutNoPlansTitle
                  : strings.workoutNoCoachTitle,
              subtitle: viewModel.hasCoach
                  ? strings.workoutNoPlansSub
                  : strings.workoutNoCoachSub,
              actionLabel: AppFeatures.coach ? strings.coachTitle : null,
              onAction: AppFeatures.coach
                  ? () => CoachScreen.push(context)
                  : null,
            ),
          )
        else
          for (final group in groups) ...[
            SectionHeader(
              title:
                  viewModel.coachName(group.key) ??
                  strings.programsCoachSection,
            ),
            for (final assignment in group.value)
              CoachPlanCard(
                assignment: assignment,
                onTap: () async {
                  await AssignmentDetailScreen.push(context, assignment);
                  if (context.mounted) await viewModel.load();
                },
              ),
          ],
        if (hasPlans && AppFeatures.schedule) ...[
          const SizedBox(height: AppSpacing.sm),
          SectionHeader(
            title: strings.workoutCoachSchedule,
            actionLabel: strings.seeAll,
            onAction: () => ScheduleScreen.push(context),
          ),
          if (schedule.isEmpty)
            OmrCard(
              child: Text(
                strings.workoutScheduleEmpty,
                style: AppText.secondary,
              ),
            )
          else
            OmrListGroup(
              children: [
                for (final item in schedule.take(3))
                  OmrListRow(
                    leadingIcon: AppIcons.calendarNote,
                    title: _dayTitle(strings, item.day),
                    subtitle:
                        '${formatDate(item.entry.date, locale: locale)} · ${item.assignment.program.name}',
                    trailing: const Icon(
                      AppIcons.play,
                      size: AppIconSizes.sm,
                      color: AppColors.silver,
                    ),
                    onTap: () async {
                      await SessionLogScreen.push(
                        context,
                        assignment: item.assignment,
                        day: item.day,
                        scheduleEntryId: item.entry.id,
                      );
                      if (context.mounted) await viewModel.load();
                    },
                  ),
              ],
            ),
        ],
        if (hasPlans) ...[
          const SizedBox(height: AppSpacing.lg),
          _HistorySection(path: WorkoutPath.coach, viewModel: viewModel),
          const SizedBox(height: AppSpacing.lg),
          _ProgressSection(path: WorkoutPath.coach, viewModel: viewModel),
        ],
        if (hasPlans && AppFeatures.coach) ...[
          const SizedBox(height: AppSpacing.lg),
          OmrListGroup(
            children: [
              OmrListRow(
                leadingIcon: AppIcons.groups,
                title: strings.coachTitle,
                onTap: () => CoachScreen.push(context),
              ),
            ],
          ),
        ],
      ],
    );
  }
}

/// Train Independently: own plans only (owner_type trainee). Works with no
/// coach at all.
class PersonalPathView extends StatelessWidget {
  const PersonalPathView({required this.viewModel, super.key});

  final WorkoutHubViewModel viewModel;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final controller = AppScope.of(context);
    final plans = viewModel.personalPlans;

    Future<void> create() async {
      final saved = await ProgramBuilderScreen.push(
        context,
        repository: controller.programs,
      );
      if (saved == true && context.mounted) await viewModel.load();
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        WorkoutHeroCard(
          path: WorkoutPath.personal,
          title: strings.workoutPersonalHeroTitle,
          subtitle: strings.workoutPersonalHeroSub,
          action: OmrButton(
            label: strings.workoutCreateNew,
            icon: AppIcons.add,
            onPressed: create,
          ),
        ),
        const SizedBox(height: AppSpacing.lg),
        SectionHeader(title: strings.workoutMyPlans),
        if (plans.isEmpty)
          OmrCard(
            child: OmrEmptyPanel(
              icon: AppIcons.assignment,
              title: strings.workoutMyPlansEmptyTitle,
              subtitle: strings.workoutMyPlansEmptySub,
            ),
          )
        else
          for (final program in plans)
            PersonalPlanCard(
              program: program,
              onOpen: () async {
                await ProgramDetailScreen.push(
                  context,
                  program: program,
                  repository: controller.programs,
                );
                if (context.mounted) await viewModel.load();
              },
              onStart: program.canStartSession
                  ? () async {
                      await startPersonalWorkout(context, program);
                      if (context.mounted) await viewModel.load();
                    }
                  : null,
            ),
        const SizedBox(height: AppSpacing.sm),
        OmrListGroup(
          children: [
            OmrListRow(
              key: const ValueKey('my-exercises-row'),
              leadingIcon: AppIcons.checklist,
              title: strings.pbMyExercises,
              subtitle: strings.pbMyExercisesSub,
              onTap: () => MyExercisesScreen.push(context),
            ),
          ],
        ),
        const SizedBox(height: AppSpacing.sm),
        _HistorySection(path: WorkoutPath.personal, viewModel: viewModel),
        const SizedBox(height: AppSpacing.lg),
        _ProgressSection(path: WorkoutPath.personal, viewModel: viewModel),
      ],
    );
  }
}
