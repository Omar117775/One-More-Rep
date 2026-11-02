import 'package:flutter/material.dart';

import '../../components/common.dart';
import '../../components/status_chip.dart';
import '../../components/subscription_required.dart';
import '../../core/formatters.dart';
import '../../data/models/assignment.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../train/session_log_screen.dart';
import 'program_builder_screen.dart';
import 'program_repository.dart';
import 'program_ui.dart';
import 'programs_view_model.dart';
import 'workout_program.dart';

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
      final confirmed = await showDialog<bool>(
        context: context,
        builder: (context) => AlertDialog(
          title: Text(strings.programsDeactivate, style: AppText.title),
          content: Text(
            strings.programsDeactivateConfirm,
            style: AppText.secondary,
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.of(context).pop(false),
              child: Text(strings.cancel),
            ),
            FilledButton(
              onPressed: () => Navigator.of(context).pop(true),
              style: FilledButton.styleFrom(
                backgroundColor: AppColors.danger,
                minimumSize: const Size(96, AppSpacing.touchTarget),
              ),
              child: Text(strings.programsDeactivate),
            ),
          ],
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
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            deactivate
                ? strings.programsDeactivated
                : strings.programsReactivated,
          ),
        ),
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
              icon: const Icon(Icons.edit_outlined),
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
              Row(
                children: [
                  OmrStatusChip(
                    label: program.isActive
                        ? strings.trainActive
                        : strings.programsInactive,
                    color: program.isActive
                        ? AppColors.goldLight
                        : AppColors.muted,
                  ),
                  if (!program.isOwn) ...[
                    const SizedBox(width: AppSpacing.sm),
                    OmrStatusChip(
                      label: strings.programsReadOnlyChip,
                      color: AppColors.bronze,
                    ),
                  ],
                ],
              ),
              if (program.description.isNotEmpty) ...[
                const SizedBox(height: AppSpacing.sm),
                Text(program.description, style: AppText.secondary),
              ],
              if (!program.isOwn) ...[
                const SizedBox(height: AppSpacing.sm),
                Text(strings.programsCoachReadOnly, style: AppText.caption),
              ],
              if (failure != null) ...[
                const SizedBox(height: AppSpacing.md),
                if (failure.subscriptionRequired)
                  const SubscriptionRequiredPanel()
                else
                  ProgramFailureBanner(failure: failure),
              ],
              for (final day in program.days)
                _DayCard(program: program, day: day),
              if (program.isOwn) ...[
                const SizedBox(height: AppSpacing.lg),
                SizedBox(
                  height: AppSpacing.touchTarget,
                  child: OutlinedButton.icon(
                    onPressed: _busy ? null : _toggleActive,
                    icon: Icon(
                      program.isActive
                          ? Icons.pause_circle_outline_rounded
                          : Icons.play_circle_outline_rounded,
                      size: 20,
                    ),
                    label: Text(
                      program.isActive
                          ? strings.programsDeactivate
                          : strings.programsReactivate,
                    ),
                  ),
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
    final title = day.name.isEmpty
        ? '${strings.dayLabel} ${formatInteger(day.dayNumber, locale: locale)}'
        : day.name;

    return Padding(
      padding: const EdgeInsets.only(top: AppSpacing.md),
      child: OmrCard(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Container(
                  width: 44,
                  height: 44,
                  alignment: Alignment.center,
                  decoration: BoxDecoration(
                    color: AppColors.gold.withValues(alpha: 0.18),
                    borderRadius: BorderRadius.circular(AppRadii.sm),
                    border: Border.all(
                      color: AppColors.gold.withValues(alpha: 0.4),
                    ),
                  ),
                  child: Text(
                    '${strings.dayLabel} ${formatInteger(day.dayNumber, locale: locale)}',
                    textAlign: TextAlign.center,
                    style: AppText.microLabel.copyWith(
                      color: AppColors.goldLight,
                      fontSize: AppFontSizes.micro,
                      letterSpacing: 0,
                    ),
                  ),
                ),
                const SizedBox(width: AppSpacing.md),
                Expanded(
                  child: Text(
                    title,
                    style: AppText.title,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
              ],
            ),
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
                        Icons.directions_run,
                        size: 16,
                        color: AppColors.bronze,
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
              SizedBox(
                width: double.infinity,
                height: AppSpacing.touchTarget,
                child: OutlinedButton.icon(
                  onPressed: () => SessionLogScreen.push(
                    context,
                    assignment: program.assignment!,
                    day: day,
                  ),
                  icon: const Icon(Icons.play_arrow_rounded, size: 20),
                  label: Text(strings.startSession),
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
          const Icon(
            Icons.fitness_center,
            size: 18,
            color: AppColors.goldLight,
          ),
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
