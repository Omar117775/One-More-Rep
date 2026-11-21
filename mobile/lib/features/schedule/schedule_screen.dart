import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/metal_text.dart';
import '../../components/overlays.dart';
import '../../components/states.dart';
import '../../components/status_chip.dart';
import '../../components/subscription_required.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../core/parsing.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/schedule_strings.dart';
import '../programs/program_repository.dart';
import '../programs/program_ui.dart';
import '../programs/workout_program.dart';
import '../train/session_log_screen.dart';
import 'schedule_entry.dart';
import 'schedule_repository.dart';
import 'schedule_view_model.dart';
import '../../design/app_icons.dart';

/// Label, token color and icon for a schedule status. Status is always
/// conveyed by label and icon as well as color.
({String label, Color color, IconData icon}) scheduleStatusStyle(
  AppStrings strings,
  ScheduleStatus status,
) => switch (status) {
  ScheduleStatus.scheduled => (
    label: strings.scheduleStatusScheduled,
    color: AppColors.silver,
    icon: AppIcons.calendarAvailable,
  ),
  ScheduleStatus.completed => (
    label: strings.scheduleStatusCompleted,
    color: AppColors.success,
    icon: AppIcons.checkCircleActive,
  ),
  ScheduleStatus.restDay => (
    label: strings.scheduleStatusRestDay,
    color: AppColors.silverMid,
    icon: AppIcons.mindfulness,
  ),
  ScheduleStatus.missed => (
    label: strings.scheduleStatusMissed,
    color: AppColors.danger,
    icon: AppIcons.calendarBusy,
  ),
  ScheduleStatus.canceled || ScheduleStatus.unknown => (
    label: strings.scheduleStatusCanceled,
    color: AppColors.muted,
    icon: AppIcons.cancelCircle,
  ),
};

/// Remove action label: a rest day is not a workout, so it never reads
/// "Cancel workout" (QA D17, 2026-11-11).
String scheduleCancelLabel(AppStrings strings, ScheduleStatus status) =>
    status == ScheduleStatus.restDay
    ? strings.scheduleRemoveRestDay
    : strings.scheduleCancelEntry;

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
    final request = await showOmrBottomSheet<_GenerateRequest>(
      context: context,
      title: strings.scheduleGenerateTitle,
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
      showOmrSuccess(ScaffoldMessenger.of(context), strings.scheduleGenerated);
    }
  }

  Future<void> _cancel(ScheduleEntry entry) async {
    final strings = AppStrings.of(context);
    final rest = entry.status == ScheduleStatus.restDay;
    final action = scheduleCancelLabel(strings, entry.status);
    final confirmed = await showOmrDialog<bool>(
      context: context,
      builder: (context) => OmrDialog(
        title: action,
        message: rest
            ? strings.scheduleRemoveRestDayConfirm
            : strings.scheduleCancelConfirm,
        cancelLabel: strings.scheduleKeep,
        onCancel: () => Navigator.of(context).pop(false),
        confirmLabel: action,
        onConfirm: () => Navigator.of(context).pop(true),
        destructive: true,
      ),
    );
    if (confirmed != true || !mounted) return;
    final ok = await _viewModel!.cancel(entry);
    if (ok && mounted) {
      showOmrSuccess(ScaffoldMessenger.of(context), strings.scheduleCanceled);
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
            icon: const Icon(AppIcons.calendarEdit),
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
        return const OmrSkeletonPage();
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
                    else if (failure.featureRequired)
                      SubscriptionFeatureRequiredPanel(feature: failure.feature)
                    else
                      ErrorBanner(
                        text:
                            (failure.message == null
                                ? null
                                : strings.localizedError(failure.message!)) ??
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
                        icon: AppIcons.calendarNote,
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
      padding: const EdgeInsetsDirectional.fromSTEB(
        AppSpacing.lg,
        AppSpacing.sm,
        AppSpacing.lg,
        AppSpacing.xs,
      ),
      child: OmrCard(
        metal: true,
        padding: const EdgeInsets.symmetric(horizontal: AppSpacing.xxs),
        child: Row(
          children: [
            IconButton(
              tooltip: strings.schedulePrevious,
              icon: const Icon(AppIcons.arrowBack),
              onPressed: () => viewModel.shiftMonth(-1),
            ),
            Expanded(
              child: OmrMetalText(
                applyArabicDigitPolicy(
                  DateFormat.yMMMM(locale).format(viewModel.month),
                  locale: locale,
                ),
                textAlign: TextAlign.center,
                style: AppText.title,
                maxLines: 1,
              ),
            ),
            IconButton(
              tooltip: strings.scheduleNext,
              icon: const Icon(AppIcons.arrowForward),
              onPressed: () => viewModel.shiftMonth(1),
            ),
          ],
        ),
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
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          _DateBlock(date: date, locale: locale, highlight: isToday),
          const SizedBox(width: AppSpacing.sm),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (isToday)
                  Padding(
                    padding: const EdgeInsets.only(bottom: AppSpacing.xs),
                    child: OmrStatusChip(
                      label: strings.scheduleToday,
                      color: AppColors.silver,
                    ),
                  ),
                for (final entry in entries)
                  Padding(
                    padding: const EdgeInsets.only(bottom: AppSpacing.xs),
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
          ),
        ],
      ),
    );
  }
}

/// Agenda date block: weekday over a large tabular day number; gold edge for
/// today.
class _DateBlock extends StatelessWidget {
  const _DateBlock({
    required this.date,
    required this.locale,
    required this.highlight,
  });

  final DateTime date;
  final String locale;
  final bool highlight;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: AppSpacing.xxl + AppSpacing.md,
      padding: const EdgeInsets.symmetric(vertical: AppSpacing.xs),
      decoration: BoxDecoration(
        color: highlight ? AppColors.surfaceHigh : AppColors.surface,
        borderRadius: BorderRadius.circular(AppRadii.md),
        border: Border.all(
          color: highlight ? AppColors.silver : AppColors.border,
        ),
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          FittedBox(
            fit: BoxFit.scaleDown,
            child: Text(
              DateFormat.E(locale).format(date),
              style: AppText.microLabel.copyWith(
                color: highlight ? AppColors.silver : AppColors.muted,
              ),
            ),
          ),
          FittedBox(
            fit: BoxFit.scaleDown,
            child: Text(
              formatInteger(date.day, locale: locale),
              style: AppText.stat.copyWith(
                fontSize: AppFontSizes.headingLarge,
                color: highlight ? AppColors.silver : AppColors.white,
              ),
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
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Icon(style.icon, color: style.color, size: AppIconSizes.md),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      title,
                      style: AppText.title.copyWith(
                        fontSize: AppFontSizes.subtitle,
                        decoration: struck ? TextDecoration.lineThrough : null,
                      ),
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                    ),
                    const SizedBox(height: AppSpacing.xxs),
                    OmrStatusChip(label: style.label, color: style.color),
                  ],
                ),
              ),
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
            LayoutBuilder(
              builder: (context, box) {
                final start = canStart
                    ? OmrButton(
                        variant: OmrButtonVariant.secondary,
                        icon: AppIcons.play,
                        label: strings.scheduleStart,
                        onPressed: busy ? null : onStart,
                      )
                    : null;
                final cancel = cancelable
                    ? OmrButton(
                        variant: OmrButtonVariant.ghost,
                        icon: AppIcons.close,
                        label: scheduleCancelLabel(strings, entry.status),
                        onPressed: busy ? null : onCancel,
                      )
                    : null;
                final both = start != null && cancel != null;
                if (both && box.maxWidth < 280) {
                  return Column(
                    children: [
                      start,
                      const SizedBox(height: AppSpacing.xs),
                      cancel,
                    ],
                  );
                }
                return Row(
                  children: [
                    if (start != null) Expanded(child: start),
                    if (both) const SizedBox(width: AppSpacing.sm),
                    if (cancel != null) Expanded(child: cancel),
                  ],
                );
              },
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
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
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
          OmrButton(
            label: strings.scheduleGenerate,
            onPressed: _program == null
                ? null
                : () =>
                      Navigator.of(context)
                          .pop(_GenerateRequest(_program!, _from, _to)),
          ),
        ],
      ],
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
        OmrButton(
          variant: OmrButtonVariant.secondary,
          icon: AppIcons.calendar,
          label: value,
          onPressed: onTap,
        ),
      ],
    );
  }
}
