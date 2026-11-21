import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/day_header.dart';
import '../../components/overlays.dart';
import '../../components/states.dart';
import '../../components/status_chip.dart';
import '../../components/subscription_required.dart';
import '../../data/models/assignment.dart';
import '../../design/tokens.dart';
import '../../localization/ai_strings.dart';
import '../../localization/app_strings.dart';
import '../../localization/builder_strings.dart';
import '../train/session_log_screen.dart';
import '../train/workout_path.dart';
import '../train/workout_widgets.dart';
import 'program_builder_screen.dart';
import 'program_repository.dart';
import 'program_ui.dart';
import 'programs_view_model.dart';
import 'workout_program.dart';
import '../../design/app_icons.dart';

/// Program detail: days with prescribed exercises and cardio. Coach-assigned
/// programs are read-only; own programs can be edited, deactivated or
/// reactivated (the backend decides what is allowed). Sessions start from a
/// day through the program's assignment.
class ProgramDetailScreen extends StatefulWidget {
  const ProgramDetailScreen({
    required this.program,
    required this.repository,
    super.key,
  });

  final WorkoutProgram program;
  final ProgramRepository repository;

  static Future<void> push(
    BuildContext context, {
    required WorkoutProgram program,
    required ProgramRepository repository,
  }) {
    return Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) =>
            ProgramDetailScreen(program: program, repository: repository),
      ),
    );
  }

  @override
  State<ProgramDetailScreen> createState() => _ProgramDetailScreenState();
}

class _ProgramDetailScreenState extends State<ProgramDetailScreen> {
  late WorkoutProgram _program = widget.program;
  bool _busy = false;
  ProgramWriteFailure? _failure;

  Future<void> _edit() async {
    final saved = await ProgramBuilderScreen.push(
      context,
      repository: widget.repository,
      existing: _program,
    );
    if (saved == true && mounted) Navigator.of(context).pop();
  }

  Future<void> _toggleActive() async {
    final strings = AppStrings.of(context);
    final deactivate = _program.isActive;
    if (deactivate) {
      final confirmed = await showOmrDialog<bool>(
        context: context,
        builder: (context) => OmrDialog(
          title: strings.programsDeactivate,
          message: strings.programsDeactivateConfirm,
          cancelLabel: strings.cancel,
          onCancel: () => Navigator.of(context).pop(false),
          confirmLabel: strings.programsDeactivate,
          onConfirm: () => Navigator.of(context).pop(true),
          destructive: true,
        ),
      );
      if (confirmed != true) return;
    }
    setState(() {
      _busy = true;
      _failure = null;
    });
    try {
      final updated = deactivate
          ? await widget.repository.deactivate(_program.id)
          : await widget.repository.setActive(_program.id, active: true);
      if (!mounted) return;
      setState(() {
        _busy = false;
        _program = WorkoutProgram(
          summary: updated.summary,
          assignment: _program.assignment,
        );
      });
      showOmrSuccess(
        ScaffoldMessenger.of(context),
        deactivate ? strings.programsDeactivated : strings.programsReactivated,
      );
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _busy = false;
        _failure = ProgramWriteFailure.from(error);
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final program = _program;
    final failure = _failure;

    return Scaffold(
      appBar: AppBar(
        title: Text(program.name, overflow: TextOverflow.ellipsis),
        actions: [
          if (program.isOwn)
            IconButton(
              tooltip: strings.programsEdit,
              icon: const Icon(AppIcons.edit),
              onPressed: _busy ? null : _edit,
            ),
        ],
      ),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(
            maxWidth: AppBreakpoints.contentMax,
          ),
          child: ListView(
            padding: const EdgeInsets.all(AppSpacing.lg),
            children: [
              Wrap(
                spacing: AppSpacing.sm,
                runSpacing: AppSpacing.xs,
                children: [
                  WorkoutPathBadge(
                    path: program.isOwn
                        ? WorkoutPath.personal
                        : WorkoutPath.coach,
                  ),
                  OmrStatusChip(
                    label: program.isActive
                        ? strings.trainActive
                        : strings.programsInactive,
                    color: program.isActive
                        ? (program.isOwn
                              ? AppColors.silverHigh
                              : AppColors.silver)
                        : AppColors.muted,
                  ),
                  if (program.isAi)
                    OmrStatusChip(
                      label: strings.aiAiBadge,
                      color: AppColors.silverMid,
                    ),
                  if (!program.isOwn)
                    OmrStatusChip(
                      label: strings.programsReadOnlyChip,
                      color: AppColors.silverMid,
                    ),
                ],
              ),
              if (program.description.isNotEmpty) ...[
                const SizedBox(height: AppSpacing.md),
                OmrCard(
                  metal: !program.isOwn,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      if (!program.isOwn) ...[
                        Text(
                          strings.workoutInstructions,
                          style: AppText.caption,
                        ),
                        const SizedBox(height: AppSpacing.xs),
                      ],
                      Text(program.description, style: AppText.body),
                    ],
                  ),
                ),
              ],
              if (!program.isOwn) ...[
                const SizedBox(height: AppSpacing.sm),
                Text(strings.programsCoachReadOnly, style: AppText.caption),
              ],
              if (failure != null) ...[
                const SizedBox(height: AppSpacing.md),
                if (failure.featureRequired)
                  SubscriptionFeatureRequiredPanel(feature: failure.feature)
                else if (failure.subscriptionRequired)
                  const SubscriptionRequiredPanel()
                else
                  ProgramFailureBanner(failure: failure),
              ],
              for (final day in program.days)
                _DayCard(program: program, day: day),
              if (program.isOwn) ...[
                const SizedBox(height: AppSpacing.lg),
                OmrButton(
                  variant: OmrButtonVariant.secondary,
                  onPressed: _busy ? null : _toggleActive,
                  icon: program.isActive
                      ? AppIcons.pauseCircle
                      : AppIcons.playCircle,
                  label: program.isActive
                      ? strings.programsDeactivate
                      : strings.programsReactivate,
                ),
              ],
              const SizedBox(height: AppSpacing.xl),
            ],
          ),
        ),
      ),
    );
  }
}

class _DayCard extends StatelessWidget {
  const _DayCard({required this.program, required this.day});

  final WorkoutProgram program;
  final ProgramDay day;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;

    return Padding(
      padding: const EdgeInsets.only(top: AppSpacing.md),
      child: OmrCard(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            OmrDayHeader(dayNumber: day.dayNumber, name: day.name),
            const SizedBox(height: AppSpacing.md),
            for (final exercise in day.exercises)
              _ExerciseRow(
                exercise: exercise,
                strings: strings,
                locale: locale,
              ),
            if (day.cardioItems.isNotEmpty) ...[
              const SizedBox(height: AppSpacing.xs),
              Text(strings.programsCardioPlan, style: AppText.caption),
              const SizedBox(height: AppSpacing.xs),
              for (final item in day.cardioItems)
                Padding(
                  padding: const EdgeInsets.only(bottom: AppSpacing.xs),
                  child: Row(
                    children: [
                      const Icon(
                        AppIcons.run,
                        size: 16,
                        color: AppColors.silverMid,
                      ),
                      const SizedBox(width: AppSpacing.sm),
                      Expanded(
                        child: Text(
                          cardioTargetText(strings, locale, item),
                          style: AppText.secondary,
                        ),
                      ),
                    ],
                  ),
                ),
            ],
            if (program.canStartSession && day.exercises.isNotEmpty) ...[
              const SizedBox(height: AppSpacing.sm),
              OmrButton(
                variant: OmrButtonVariant.secondary,
                icon: AppIcons.play,
                label: strings.workoutStart,
                onPressed: () => SessionLogScreen.push(
                  context,
                  assignment: program.assignment!,
                  day: day,
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

class _ExerciseRow extends StatelessWidget {
  const _ExerciseRow({
    required this.exercise,
    required this.strings,
    required this.locale,
  });

  final ProgramExercise exercise;
  final AppStrings strings;
  final String locale;

  @override
  Widget build(BuildContext context) {
    final tags = exerciseTargetTags(strings, locale, exercise);
    return Container(
      margin: const EdgeInsets.only(bottom: AppSpacing.xs),
      padding: const EdgeInsets.all(AppSpacing.sm),
      decoration: BoxDecoration(
        color: AppColors.surfaceLight,
        borderRadius: BorderRadius.circular(AppRadii.sm),
        border: Border.all(color: AppColors.border),
      ),
      child: Row(
        children: [
          const Icon(AppIcons.workout, size: 18, color: AppColors.silver),
          const SizedBox(width: AppSpacing.sm),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  exercise.exercise.name,
                  style: AppText.body,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                ),
                if (exercise.exercise.isRetired)
                  Padding(
                    padding: const EdgeInsets.only(top: AppSpacing.xxs),
                    child: OmrStatusChip(
                      label: strings.pbRetired,
                      color: AppColors.warning,
                    ),
                  ),
                const SizedBox(height: AppSpacing.xxs),
                Text(
                  tags.join('  •  '),
                  style: AppText.microLabel.copyWith(
                    fontSize: AppFontSizes.caption,
                  ),
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
