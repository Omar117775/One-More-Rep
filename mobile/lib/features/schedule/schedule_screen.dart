import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../components/common.dart';
import '../../components/states.dart';
import '../../components/status_chip.dart';
import '../../components/subscription_required.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../core/parsing.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../programs/program_repository.dart';
import '../programs/program_ui.dart';
import '../programs/workout_program.dart';
import '../train/session_log_screen.dart';
import 'schedule_entry.dart';
import 'schedule_repository.dart';
import 'schedule_view_model.dart';

/// Label, token color and icon for a schedule status. Status is always
/// conveyed by label and icon as well as color.
({String label, Color color, IconData icon}) scheduleStatusStyle(
  AppStrings strings,
  ScheduleStatus status,
) => switch (status) {
  ScheduleStatus.scheduled => (
    label: strings.scheduleStatusScheduled,
    color: AppColors.goldLight,
    icon: Icons.event_available_rounded,
  ),
  ScheduleStatus.completed => (
    label: strings.scheduleStatusCompleted,
    color: AppColors.success,
    icon: Icons.check_circle_rounded,
  ),
  ScheduleStatus.restDay => (
    label: strings.scheduleStatusRestDay,
    color: AppColors.bronze,
    icon: Icons.self_improvement_rounded,
  ),
  ScheduleStatus.missed => (
    label: strings.scheduleStatusMissed,
    color: AppColors.danger,
    icon: Icons.event_busy_rounded,
  ),
  ScheduleStatus.canceled || ScheduleStatus.unknown => (
    label: strings.scheduleStatusCanceled,
    color: AppColors.muted,
    icon: Icons.cancel_outlined,
  ),
};

/// Month agenda of the trainee's schedule with generate/cancel/start actions.
class ScheduleScreen extends StatefulWidget {
  const ScheduleScreen({this.repository, this.programRepository, super.key});

  final ScheduleRepository? repository;
  final ProgramRepository? programRepository;

  static Future<void> push(BuildContext context) => Navigator.of(context)
      .push(MaterialPageRoute<void>(builder: (_) => const ScheduleScreen()));

  @override
  State<ScheduleScreen> createState() => _ScheduleScreenState();
}

class _ScheduleScreenState extends State<ScheduleScreen> {
  ScheduleViewModel? _viewModel;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_viewModel == null) {
      final controller = AppScope.of(context);
      _viewModel = ScheduleViewModel(
        repository: widget.repository ?? controller.schedule,
        programs: widget.programRepository ?? controller.programs,
      )..load();
    }
  }

  Future<void> _generate() async {
    final viewModel = _viewModel!;
    final strings = AppStrings.of(context);
    final request = await showModalBottomSheet<_GenerateRequest>(
      context: context,
      isScrollControlled: true,
      backgroundColor: AppColors.surface,
      builder: (_) => _GenerateSheet(
        programs: viewModel.generatablePrograms,
        today: viewModel.today,
      ),
    );
    if (request == null || !mounted) return;
    final result = await viewModel.generate(
      program: request.program,
      from: request.from,
      to: request.to,
    );
    if (result != null && mounted) {
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(strings.scheduleGenerated)));
    }
  }

  Future<void> _cancel(ScheduleEntry entry) async {
    final strings = AppStrings.of(context);
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(strings.scheduleCancelEntry, style: AppText.title),
        content: Text(strings.scheduleCancelConfirm, style: AppText.secondary),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(context).pop(false),
            child: Text(strings.scheduleKeep),
          ),
          FilledButton(
            onPressed: () => Navigator.of(context).pop(true),
            style: FilledButton.styleFrom(
              backgroundColor: AppColors.danger,
              minimumSize: const Size(96, AppSpacing.touchTarget),
            ),
            child: Text(strings.scheduleCancelEntry),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;
    final ok = await _viewModel!.cancel(entry);
    if (ok && mounted) {
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(strings.scheduleCanceled)));
    }
  }

  Future<void> _start(ScheduleEntry entry) async {
    final target = _viewModel!.resolveStart(entry);
    final assignment = target?.program.assignment;
    if (target == null || assignment == null) return;
    final saved = await SessionLogScreen.push(
      context,
      assignment: assignment,
      day: target.day,
      scheduleEntryId: entry.id,
    );
    if (saved != null && mounted) await _viewModel!.load();
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final viewModel = _viewModel!;

    return Scaffold(
      appBar: AppBar(
        title: Text(strings.scheduleTitle),
        actions: [
          IconButton(
            tooltip: strings.scheduleGenerate,
            icon: const Icon(Icons.edit_calendar_outlined),
            onPressed: _generate,
          ),
        ],
      ),
      body: ListenableBuilder(
        listenable: viewModel,
        builder: (context, _) {
          return Column(
            children: [
              _MonthHeader(viewModel: viewModel),
              Expanded(child: _body(context, strings, viewModel)),
            ],
          );
        },
      ),
    );
  }

  Widget _body(
    BuildContext context,
    AppStrings strings,
    ScheduleViewModel viewModel,
  ) {
    switch (viewModel.status) {
      case ScheduleLoadStatus.loading:
        return const OmrLoading();
      case ScheduleLoadStatus.error:
        return OmrErrorPanel(
          message: viewModel.errorMessage ?? strings.errorGeneric,
          onRetry: viewModel.load,
        );
      case ScheduleLoadStatus.ready:
        final groups = viewModel.byDate;
        final failure = viewModel.writeFailure;
        return RefreshIndicator(
          onRefresh: viewModel.load,
          child: Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(
                maxWidth: AppBreakpoints.contentMax,
              ),
              child: ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsetsDirectional.fromSTEB(
                  AppSpacing.lg,
                  AppSpacing.sm,
                  AppSpacing.lg,
                  AppSpacing.xl,
                ),
                children: [
                  if (failure != null) ...[
                    if (failure.subscriptionRequired)
                      const SubscriptionRequiredPanel()
                    else
                      ErrorBanner(
                        text: failure.forbidden
                            ? strings.scheduleWriteFailed
                            : failure.message ??
                                  (failure.fieldErrors.isNotEmpty
                                      ? failure.fieldErrors.values
                                            .expand((e) => e)
                                            .join(' ')
                                      : strings.scheduleWriteFailed),
                      ),
                    const SizedBox(height: AppSpacing.md),
                  ],
                  if (groups.isEmpty)
                    SizedBox(
                      height: 320,
                      child: OmrEmptyPanel(
                        icon: Icons.event_note_outlined,
                        title: strings.scheduleEmpty,
                        subtitle: strings.scheduleEmptySub,
                        actionLabel: strings.scheduleGenerate,
                        onAction: _generate,
                      ),
                    )
                  else
                    for (final group in groups)
                      _DayGroup(
                        dateKey: group.key,
                        entries: group.value,
                        today: viewModel.today,
                        busy: viewModel.busy,
                        canStart: (e) => viewModel.resolveStart(e) != null,
                        onStart: _start,
                        onCancel: _cancel,
                      ),
                ],
              ),
            ),
          ),
        );
    }
  }
}

class _MonthHeader extends StatelessWidget {
  const _MonthHeader({required this.viewModel});

  final ScheduleViewModel viewModel;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName == 'ar' ? 'ar' : 'en';
    return Padding(
      padding: const EdgeInsets.symmetric(
        horizontal: AppSpacing.md,
        vertical: AppSpacing.xs,
      ),
      child: Row(
        children: [
          IconButton(
            tooltip: strings.schedulePrevious,
            icon: const Icon(Icons.arrow_back_rounded),
            onPressed: () => viewModel.shiftMonth(-1),
          ),
          Expanded(
            child: Text(
              DateFormat.yMMMM(locale).format(viewModel.month),
              textAlign: TextAlign.center,
              style: AppText.title,
            ),
          ),
          IconButton(
            tooltip: strings.scheduleNext,
            icon: const Icon(Icons.arrow_forward_rounded),
            onPressed: () => viewModel.shiftMonth(1),
          ),
        ],
      ),
    );
  }
}

class _DayGroup extends StatelessWidget {
  const _DayGroup({
    required this.dateKey,
    required this.entries,
    required this.today,
    required this.busy,
    required this.canStart,
    required this.onStart,
    required this.onCancel,
  });

  final String dateKey;
  final List<ScheduleEntry> entries;
  final DateTime today;
  final bool busy;
  final bool Function(ScheduleEntry) canStart;
  final void Function(ScheduleEntry) onStart;
  final void Function(ScheduleEntry) onCancel;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName == 'ar' ? 'ar' : 'en';
    final date = entries.first.date;
    final isToday = dateKey == formatDateYdm(today);

    return Padding(
      padding: const EdgeInsets.only(top: AppSpacing.md),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Text(
                DateFormat.MMMEd(locale).format(date),
                style: AppText.caption,
              ),
              if (isToday) ...[
                const SizedBox(width: AppSpacing.sm),
                OmrStatusChip(
                  label: strings.scheduleToday,
                  color: AppColors.gold,
                ),
              ],
            ],
          ),
          const SizedBox(height: AppSpacing.xs),
          for (final entry in entries)
            Padding(
              padding: const EdgeInsets.only(bottom: AppSpacing.sm),
              child: ScheduleEntryCard(
                entry: entry,
                busy: busy,
                canStart: canStart(entry),
                onStart: () => onStart(entry),
                onCancel: () => onCancel(entry),
              ),
            ),
        ],
      ),
    );
  }
}

/// One schedule entry: status icon + label chip, day name, planned cardio
/// and the available actions.
class ScheduleEntryCard extends StatelessWidget {
  const ScheduleEntryCard({
    required this.entry,
    required this.canStart,
    required this.busy,
    required this.onStart,
    required this.onCancel,
    this.allowCancel = true,
    super.key,
  });

  final ScheduleEntry entry;
  final bool canStart;
  final bool busy;
  final VoidCallback onStart;
  final VoidCallback onCancel;

  /// Hides the cancel action (read-only surfaces such as the home dashboard).
  final bool allowCancel;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final cancelable = allowCancel && entry.status.cancelable;
    final style = scheduleStatusStyle(strings, entry.status);
    final title = entry.status == ScheduleStatus.restDay
        ? strings.scheduleStatusRestDay
        : entry.dayName.isNotEmpty
        ? entry.dayName
        : entry.dayNumber != null
        ? weekdayName(locale, entry.dayNumber!)
        : style.label;
    final struck = entry.status == ScheduleStatus.canceled;

    return OmrCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(style.icon, color: style.color, size: 22),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: Text(
                  title,
                  style: AppText.title.copyWith(
                    fontSize: AppFontSizes.subtitle,
                    decoration: struck ? TextDecoration.lineThrough : null,
                  ),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                ),
              ),
              OmrStatusChip(label: style.label, color: style.color),
            ],
          ),
          if (entry.cardioItems.isNotEmpty) ...[
            const SizedBox(height: AppSpacing.xs),
            Text(
              '${strings.scheduleCardioPlanned}: ${formatInteger(entry.cardioItems.length, locale: locale)}',
              style: AppText.secondary,
            ),
          ],
          if (canStart || cancelable) ...[
            const SizedBox(height: AppSpacing.sm),
            Row(
              children: [
                if (canStart)
                  Expanded(
                    child: SizedBox(
                      height: AppSpacing.touchTarget,
                      child: OutlinedButton.icon(
                        onPressed: busy ? null : onStart,
                        icon: const Icon(Icons.play_arrow_rounded, size: 20),
                        label: Text(strings.scheduleStart),
                      ),
                    ),
                  ),
                if (canStart && cancelable)
                  const SizedBox(width: AppSpacing.sm),
                if (cancelable)
                  Expanded(
                    child: SizedBox(
                      height: AppSpacing.touchTarget,
                      child: TextButton.icon(
                        onPressed: busy ? null : onCancel,
                        icon: const Icon(Icons.close_rounded, size: 18),
                        label: Text(strings.scheduleCancelEntry),
                      ),
                    ),
                  ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

class _GenerateRequest {
  const _GenerateRequest(this.program, this.from, this.to);

  final WorkoutProgram program;
  final DateTime from;
  final DateTime to;
}

class _GenerateSheet extends StatefulWidget {
  const _GenerateSheet({required this.programs, required this.today});

  final List<WorkoutProgram> programs;
  final DateTime today;

  @override
  State<_GenerateSheet> createState() => _GenerateSheetState();
}

class _GenerateSheetState extends State<_GenerateSheet> {
  WorkoutProgram? _program;
  late DateTime _from = widget.today;
  late DateTime _to = widget.today.add(const Duration(days: 27));

  @override
  void initState() {
    super.initState();
    if (widget.programs.isNotEmpty) _program = widget.programs.first;
  }

  Future<void> _pick({required bool from}) async {
    final last = widget.today.add(
      const Duration(days: scheduleMaxRangeDays - 1),
    );
    final picked = await showDatePicker(
      context: context,
      initialDate: from ? _from : _to,
      firstDate: from ? widget.today : _from,
      lastDate: last,
    );
    if (picked == null) return;
    setState(() {
      if (from) {
        _from = picked;
        if (_to.isBefore(_from)) _to = _from;
      } else {
        _to = picked;
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    return SafeArea(
      child: Padding(
        padding: EdgeInsetsDirectional.fromSTEB(
          AppSpacing.lg,
          AppSpacing.lg,
          AppSpacing.lg,
          AppSpacing.lg + MediaQuery.of(context).viewInsets.bottom,
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(strings.scheduleGenerateTitle, style: AppText.headline),
            const SizedBox(height: AppSpacing.xs),
            Text(
              strings.scheduleGenerateHint.replaceAll(
                '{days}',
                formatInteger(scheduleMaxRangeDays, locale: locale),
              ),
              style: AppText.secondary,
            ),
            const SizedBox(height: AppSpacing.md),
            if (widget.programs.isEmpty)
              Text(strings.scheduleNoOwnPrograms, style: AppText.body)
            else ...[
              Text(strings.scheduleProgramLabel, style: AppText.caption),
              const SizedBox(height: AppSpacing.xs),
              DropdownButtonFormField<WorkoutProgram>(
                initialValue: _program,
                isExpanded: true,
                items: [
                  for (final p in widget.programs)
                    DropdownMenuItem(
                      value: p,
                      child: Text(p.name, overflow: TextOverflow.ellipsis),
                    ),
                ],
                onChanged: (value) => setState(() => _program = value),
              ),
              const SizedBox(height: AppSpacing.md),
              Row(
                children: [
                  Expanded(
                    child: _DateButton(
                      label: strings.scheduleFrom,
                      value: formatDate(_from, locale: locale),
                      onTap: () => _pick(from: true),
                    ),
                  ),
                  const SizedBox(width: AppSpacing.sm),
                  Expanded(
                    child: _DateButton(
                      label: strings.scheduleTo,
                      value: formatDate(_to, locale: locale),
                      onTap: () => _pick(from: false),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: AppSpacing.lg),
              PrimaryButton(
                label: strings.scheduleGenerate,
                onPressed: _program == null
                    ? null
                    : () =>
                          Navigator.of(context)
                              .pop(_GenerateRequest(_program!, _from, _to)),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

class _DateButton extends StatelessWidget {
  const _DateButton({
    required this.label,
    required this.value,
    required this.onTap,
  });

  final String label;
  final String value;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: AppText.caption),
        const SizedBox(height: AppSpacing.xs),
        SizedBox(
          width: double.infinity,
          height: AppSpacing.touchTarget,
          child: OutlinedButton.icon(
            onPressed: onTap,
            icon: const Icon(Icons.calendar_today_outlined, size: 16),
            label: Text(value, overflow: TextOverflow.ellipsis),
          ),
        ),
      ],
    );
  }
}
