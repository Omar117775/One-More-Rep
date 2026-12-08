import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/overlays.dart';
import '../../components/states.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/food_log_strings.dart';
import '../../localization/nutrition_day_strings.dart';
import '../nutrition/nutrition_ui.dart';
import '../reminders/reminder_service.dart';
import 'food_ai_screen.dart';
import 'food_amount_sheet.dart';
import 'food_log_failure.dart';
import 'food_log_models.dart';
import 'food_log_repository.dart';
import 'food_log_view_model.dart';
import 'food_log_widgets.dart';
import 'food_search_screen.dart';
import 'nutrition_day_models.dart';
import 'nutrition_day_repository.dart';
import 'nutrition_day_view_model.dart';
import 'nutrition_day_widgets.dart';

/// Trainee daily food log: totals (with targets when the backend returns
/// them), entries grouped by meal, and the two ways to add food.
class FoodLogScreen extends StatefulWidget {
  const FoodLogScreen({
    this.repository,
    this.today,
    this.nutritionRepository,
    this.reminders,
    super.key,
  });

  /// Injection points for tests.
  final FoodLogRepository? repository;
  final DateTime? today;
  final NutritionDayRepository? nutritionRepository;
  final ReminderService? reminders;

  static Future<void> push(BuildContext context) =>
      Navigator.of(context)
          .push(MaterialPageRoute<void>(builder: (_) => const FoodLogScreen()));

  @override
  State<FoodLogScreen> createState() => _FoodLogScreenState();
}

class _FoodLogScreenState extends State<FoodLogScreen> {
  FoodLogViewModel? _viewModel;

  /// Meal checklist and water; null when no repository is available.
  NutritionDayViewModel? _day;

  FoodLogRepository get _repository => _viewModel!.repository;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_viewModel != null) return;
    final scope = AppScope.maybeOf(context);
    final vm = FoodLogViewModel(
      repository: widget.repository ?? AppScope.of(context).foodLog,
      today: widget.today,
    )..load();
    _viewModel = vm;
    final dayRepository = widget.nutritionRepository ?? scope?.nutritionDay;
    if (dayRepository != null) {
      final reminders = widget.reminders ?? scope?.reminders;
      _day = NutritionDayViewModel(
        repository: dayRepository,
        date: vm.date,
        onDayLoaded: (date, day) {
          final now = DateTime.now();
          final isToday =
              date.year == now.year &&
              date.month == now.month &&
              date.day == now.day;
          if (isToday) reminders?.onNutritionDay(date, day);
        },
      )..load();
      vm.addListener(_syncDate);
    }
    // After queued entries were delivered: show the server's day and list.
    _syncRevision = scope?.sync.syncRevision;
    _syncRevision?.addListener(_onSynced);
  }

  ValueNotifier<int>? _syncRevision;

  void _onSynced() {
    if (!mounted) return;
    _day?.load();
    _viewModel?.load(silent: true);
  }

  /// The checklist and water follow the date of the food log.
  void _syncDate() {
    final vm = _viewModel!;
    final day = _day;
    if (day != null && day.date != vm.date) day.setDate(vm.date);
  }

  @override
  void dispose() {
    _syncRevision?.removeListener(_onSynced);
    _viewModel?.removeListener(_syncDate);
    _viewModel?.dispose();
    _day?.dispose();
    super.dispose();
  }

  void _fail(ScaffoldMessengerState messenger, AppStrings strings, Object e) =>
      showOmrErrorSnack(
        messenger,
        strings.foodFailureText(FoodLogFailure.from(e)),
      );

  Future<void> _setMeal(DayMeal meal, MealStatus status) async {
    final strings = AppStrings.of(context);
    final messenger = ScaffoldMessenger.of(context);
    try {
      await _day!.setMealStatus(meal, status);
      // Eaten logged the planned foods on the server: refresh list + totals.
      await _viewModel!.load(silent: true);
    } catch (error) {
      _fail(messenger, strings, error);
    }
  }

  Future<void> _undoMeal(DayMeal meal) async {
    final strings = AppStrings.of(context);
    final messenger = ScaffoldMessenger.of(context);
    try {
      await _day!.undoMeal(meal);
      await _viewModel!.load(silent: true);
    } catch (error) {
      _fail(messenger, strings, error);
    }
  }

  Future<void> _addWater(int ml) async {
    final strings = AppStrings.of(context);
    final messenger = ScaffoldMessenger.of(context);
    try {
      await _day!.addWater(ml);
    } catch (error) {
      _fail(messenger, strings, error);
    }
  }

  Future<void> _customWater() async {
    final strings = AppStrings.of(context);
    final value = await showNumberDialog(
      context,
      title: strings.waterCustomTitle,
      label: strings.waterAmountLabel,
      min: waterMinMl.toDouble(),
      max: waterMaxMl.toDouble(),
      integer: true,
      invalidText: () => strings.waterAmountInvalid(
        formatDecimal(
          waterMinMl.toDouble(),
          locale: strings.localeName,
          maxDigits: 0,
        ),
        formatDecimal(
          waterMaxMl.toDouble(),
          locale: strings.localeName,
          maxDigits: 0,
        ),
      ),
    );
    if (value == null || !mounted) return;
    await _addWater(value.round());
  }

  Future<void> _undoWater() async {
    final strings = AppStrings.of(context);
    final messenger = ScaffoldMessenger.of(context);
    try {
      await _day!.undoWater();
    } catch (error) {
      _fail(messenger, strings, error);
    }
  }

  Future<void> _editGoal() async {
    final strings = AppStrings.of(context);
    final messenger = ScaffoldMessenger.of(context);
    final current = _day!.water?.goalMl;
    const minL = waterGoalMinMl / 1000;
    const maxL = waterGoalMaxMl / 1000;
    final value = await showNumberDialog(
      context,
      title: strings.waterGoalTitle,
      label: strings.waterGoalLabel,
      min: minL,
      max: maxL,
      integer: false,
      initial: current == null
          ? null
          : formatLiters(strings, current, unit: false),
      invalidText: () => strings.waterGoalInvalid(
        formatDecimal(minL, locale: strings.localeName, maxDigits: 1),
        formatDecimal(maxL, locale: strings.localeName, maxDigits: 1),
      ),
    );
    if (value == null || !mounted) return;
    try {
      await _day!.setGoal((value * 1000).round());
      showOmrSuccess(messenger, strings.waterGoalSaved);
    } catch (error) {
      _fail(messenger, strings, error);
    }
  }

  Future<void> _pickDate() async {
    final vm = _viewModel!;
    final picked = await showDatePicker(
      context: context,
      initialDate: vm.date,
      firstDate: DateTime(2020),
      lastDate: DateTime(DateTime.now().year + 1, 12, 31),
    );
    if (picked != null) await vm.setDate(picked);
  }

  Future<void> _addManual() async {
    final strings = AppStrings.of(context);
    final messenger = ScaffoldMessenger.of(context);
    final saved = await FoodSearchScreen.push(
      context,
      date: _viewModel!.date,
      repository: _repository,
    );
    if (saved != true || !mounted) return;
    await _viewModel!.load(silent: true);
    showOmrSuccess(messenger, strings.foodLogAdded);
  }

  Future<void> _addWithAi() async {
    final strings = AppStrings.of(context);
    final messenger = ScaffoldMessenger.of(context);
    final outcome = await FoodAiScreen.push(
      context,
      date: _viewModel!.date,
      repository: _repository,
    );
    if (!mounted) return;
    switch (outcome) {
      case FoodAddOutcome.saved:
        await _viewModel!.load(silent: true);
        showOmrSuccess(messenger, strings.foodAiSaved);
      case FoodAddOutcome.manual:
        await _addManual();
      case null:
        break;
    }
  }

  Future<void> _edit(FoodLogEntry entry) async {
    final strings = AppStrings.of(context);
    final messenger = ScaffoldMessenger.of(context);
    final vm = _viewModel!;
    final saved = await showFoodAmountSheet(
      context,
      title: strings.foodLogEdit,
      initialMeal: entry.meal,
      entry: entry,
      onSubmit: (meal, amount, _) async {
        try {
          final same =
              amount.toJson().toString() ==
              FoodLogViewModel.amountOf(entry).toJson().toString();
          if (meal == entry.meal && same) return null;
          await vm.update(
            entry,
            meal: meal == entry.meal ? null : meal,
            amount: same ? null : amount,
          );
          return null;
        } catch (error) {
          return FoodLogFailure.from(error);
        }
      },
    );
    if (saved == true) showOmrSuccess(messenger, strings.foodLogUpdated);
  }

  Future<void> _delete(FoodLogEntry entry) async {
    final strings = AppStrings.of(context);
    final messenger = ScaffoldMessenger.of(context);
    final confirmed = await showOmrDialog<bool>(
      context: context,
      builder: (context) => OmrDialog(
        title: strings.foodLogDeleteTitle,
        message: strings.foodLogDeleteBody,
        cancelLabel: strings.cancel,
        onCancel: () => Navigator.of(context).pop(false),
        confirmLabel: strings.delete,
        onConfirm: () => Navigator.of(context).pop(true),
        destructive: true,
      ),
    );
    if (confirmed != true) return;
    try {
      await _viewModel!.delete(entry);
      showOmrSuccess(messenger, strings.foodLogDeleted);
    } catch (error) {
      showOmrErrorSnack(
        messenger,
        strings.foodFailureText(FoodLogFailure.from(error)),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final vm = _viewModel!;
    return Scaffold(
      appBar: AppBar(title: Text(strings.foodLogTitle)),
      body: ListenableBuilder(
        listenable: vm,
        builder: (context, _) => switch (vm.status) {
          FoodLogStatus.loading => const OmrSkeletonPage(),
          FoodLogStatus.error => _error(strings, vm),
          FoodLogStatus.ready => _content(strings, vm),
        },
      ),
    );
  }

  Widget _error(AppStrings strings, FoodLogViewModel vm) {
    final failure = vm.failure!;
    if (failure.isFeatureRequired) {
      return Padding(
        padding: const EdgeInsets.all(AppSpacing.lg),
        child: Align(
          alignment: Alignment.topCenter,
          child: FoodFailureView(failure: failure),
        ),
      );
    }
    return OmrErrorPanel(
      message: failure.networkKind != null
          ? (failure.message ?? strings.errorGeneric)
          : strings.foodFailureText(failure),
      networkKind: failure.networkKind,
      onRetry: vm.load,
    );
  }

  Widget _content(AppStrings strings, FoodLogViewModel vm) {
    final groups = vm.byMeal;
    return RefreshIndicator(
      onRefresh: () => Future.wait([vm.load(silent: true), ?_day?.load()]),
      child: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(
            maxWidth: AppBreakpoints.contentMax,
          ),
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsetsDirectional.fromSTEB(
              AppSpacing.lg,
              AppSpacing.md,
              AppSpacing.lg,
              AppSpacing.xl,
            ),
            children: [
              _DateBar(vm: vm, onPick: _pickDate),
              const SizedBox(height: AppSpacing.md),
              FoodTotalsCard(
                totals: vm.totals,
                targets: vm.targets,
                remaining: vm.remaining,
                planTitle: vm.summary?.planTitle,
              ),
              const SizedBox(height: AppSpacing.lg),
              if (_day != null) ..._dayCards(vm),
              if (groups.isEmpty)
                OmrEmptyPanel(
                  icon: AppIcons.nutrition,
                  title: strings.foodLogEmptyTitle,
                  subtitle: strings.foodLogEmptySub,
                )
              else
                for (final group in groups.entries) ...[
                  SectionHeader(title: strings.foodMealLabel(group.key)),
                  for (final entry in group.value)
                    Padding(
                      padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                      child: FoodEntryCard(
                        entry: entry,
                        onEdit: () => _edit(entry),
                        onDelete: () => _delete(entry),
                      ),
                    ),
                  const SizedBox(height: AppSpacing.sm),
                ],
              const SizedBox(height: AppSpacing.md),
              OmrButton(
                label: strings.foodLogAddFood,
                icon: AppIcons.add,
                onPressed: _addManual,
              ),
              const SizedBox(height: AppSpacing.sm),
              OmrButton(
                label: strings.foodAiEntry,
                icon: AppIcons.sparkle,
                variant: OmrButtonVariant.secondary,
                onPressed: _addWithAi,
              ),
            ],
          ),
        ),
      ),
    );
  }

  List<Widget> _dayCards(FoodLogViewModel vm) {
    final dayVm = _day!;
    return [
      ListenableBuilder(
        listenable: dayVm,
        builder: (context, _) {
          final day = dayVm.day;
          if (day == null) return const SizedBox.shrink();
          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              MealChecklistCard(
                meals: day.meals,
                hasPlan: day.hasPlan,
                isToday: vm.isToday,
                busy: dayVm.busyMeals,
                onStatus: _setMeal,
                onUndo: _undoMeal,
              ),
              const SizedBox(height: AppSpacing.md),
              if (day.water != null) ...[
                WaterCard(
                  water: day.water!,
                  busy: dayVm.waterBusy,
                  onAdd: _addWater,
                  onCustom: _customWater,
                  onUndo: _undoWater,
                  onEditGoal: _editGoal,
                ),
                const SizedBox(height: AppSpacing.lg),
              ],
            ],
          );
        },
      ),
    ];
  }
}

class _DateBar extends StatelessWidget {
  const _DateBar({required this.vm, required this.onPick});

  final FoodLogViewModel vm;
  final VoidCallback onPick;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final label = vm.isToday
        ? strings.today
        : formatDate(vm.date, locale: strings.localeName);
    return Row(
      children: [
        IconButton(
          tooltip: strings.foodLogPrevDay,
          icon: const Icon(AppIcons.chevronBack),
          onPressed: () => vm.shiftDays(-1),
        ),
        Expanded(
          child: TextButton.icon(
            onPressed: onPick,
            icon: const Icon(AppIcons.calendar, size: AppIconSizes.sm),
            label: Semantics(
              label: strings.foodLogPickDate,
              child: Text(label, overflow: TextOverflow.ellipsis),
            ),
          ),
        ),
        IconButton(
          tooltip: strings.foodLogNextDay,
          icon: const Icon(AppIcons.chevronForward),
          onPressed: () => vm.shiftDays(1),
        ),
      ],
    );
  }
}

/// Daily totals. Fiber and sodium show "Unknown" when the backend lists them
/// in `totals.unknown` (or sends null). Targets and remaining appear only when
/// the backend returned them; nothing is ever invented.
class FoodTotalsCard extends StatelessWidget {
  const FoodTotalsCard({
    required this.totals,
    this.targets,
    this.remaining,
    this.planTitle,
    super.key,
  });

  final FoodTotals totals;
  final FoodTargets? targets;
  final FoodTargets? remaining;
  final String? planTitle;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    String g(double v) => formatGrams(strings, v);
    final unknown = strings.foodLogUnknown;
    final hasTargets = targets != null;
    return OmrCard(
      key: const ValueKey('food-totals-card'),
      metal: true,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(strings.foodLogTotals.toUpperCase(), style: AppText.caption),
          const SizedBox(height: AppSpacing.xs),
          if (hasTargets && targets!.kcal != null)
            CaloriesRing(
              kcal: totals.kcal,
              targetKcal: targets!.kcal!,
              remainingKcal: remaining?.kcal,
            )
          else
            Row(
              crossAxisAlignment: CrossAxisAlignment.baseline,
              textBaseline: TextBaseline.alphabetic,
              children: [
                Text(
                  formatDecimal(totals.kcal, locale: locale, maxDigits: 0),
                  style: AppText.statLarge,
                ),
                const SizedBox(width: AppSpacing.xs),
                Text(strings.unitKcal, style: AppText.secondary),
              ],
            ),
          if (hasTargets && planTitle != null)
            Text(strings.foodLogPlanTarget(planTitle!), style: AppText.caption),
          const SizedBox(height: AppSpacing.md),
          MacroRow(
            label: strings.foodLogProtein,
            eatenG: totals.proteinG,
            targetG: targets?.proteinG,
          ),
          MacroRow(
            label: strings.foodLogCarbs,
            eatenG: totals.carbsG,
            targetG: targets?.carbsG,
          ),
          MacroRow(
            label: strings.foodLogFat,
            eatenG: totals.fatG,
            targetG: targets?.fatG,
          ),
          _line(
            strings.foodLogFiber,
            totals.fiberUnknown ? unknown : g(totals.fiberG!),
            null,
            null,
            strings,
          ),
          _line(
            strings.foodLogSodium,
            totals.sodiumUnknown
                ? unknown
                : formatMg(strings, totals.sodiumMg!),
            null,
            null,
            strings,
          ),
          if (totals.unknown.isNotEmpty) ...[
            const SizedBox(height: AppSpacing.xs),
            Text(strings.foodLogUnknownNote, style: AppText.secondary),
          ],
        ],
      ),
    );
  }

  Widget _line(
    String label,
    String value,
    double? target,
    double? left,
    AppStrings strings,
  ) {
    final extra = target == null
        ? null
        : [
            '${strings.foodLogTarget} ${formatGrams(strings, target)}',
            if (left != null)
              '${strings.foodLogRemaining} ${formatGrams(strings, left)}',
          ].join(' · ');
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: AppSpacing.xxs),
      child: Semantics(
        container: true,
        label: '$label $value${extra == null ? '' : ', $extra'}',
        excludeSemantics: true,
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            SizedBox(width: 88, child: Text(label, style: AppText.secondary)),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(value, style: AppText.body),
                  if (extra != null) Text(extra, style: AppText.secondary),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// One saved entry: server nutrient values, edit and delete actions.
class FoodEntryCard extends StatelessWidget {
  const FoodEntryCard({
    required this.entry,
    required this.onEdit,
    required this.onDelete,
    super.key,
  });

  final FoodLogEntry entry;
  final VoidCallback onEdit;
  final VoidCallback onDelete;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final amount = entry.isPortion
        ? '${formatDecimal(entry.quantity, locale: locale)} '
              '${strings.foodPortionLabel}'
              '${entry.grams == null ? '' : ' · ${formatGrams(strings, entry.grams!)}'}'
        : formatGrams(strings, entry.grams ?? entry.quantity);
    return OmrCard(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(entry.name(locale), style: AppText.body),
                Text(amount, style: AppText.secondary),
                const SizedBox(height: AppSpacing.xs),
                FoodNutrientChips(nutrients: entry.nutrients),
              ],
            ),
          ),
          IconButton(
            tooltip: strings.foodLogEdit,
            icon: const Icon(AppIcons.edit),
            onPressed: onEdit,
          ),
          IconButton(
            tooltip: strings.foodLogDeleteTitle,
            icon: const Icon(AppIcons.trash),
            onPressed: onDelete,
          ),
        ],
      ),
    );
  }
}
