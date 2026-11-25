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
import '../nutrition/nutrition_ui.dart';
import 'food_ai_screen.dart';
import 'food_amount_sheet.dart';
import 'food_log_failure.dart';
import 'food_log_models.dart';
import 'food_log_repository.dart';
import 'food_log_view_model.dart';
import 'food_log_widgets.dart';
import 'food_search_screen.dart';

/// Trainee daily food log: totals (with targets when the backend returns
/// them), entries grouped by meal, and the two ways to add food.
class FoodLogScreen extends StatefulWidget {
  const FoodLogScreen({this.repository, this.today, super.key});

  /// Injection points for tests.
  final FoodLogRepository? repository;
  final DateTime? today;

  static Future<void> push(BuildContext context) =>
      Navigator.of(context)
          .push(MaterialPageRoute<void>(builder: (_) => const FoodLogScreen()));

  @override
  State<FoodLogScreen> createState() => _FoodLogScreenState();
}

class _FoodLogScreenState extends State<FoodLogScreen> {
  FoodLogViewModel? _viewModel;

  FoodLogRepository get _repository => _viewModel!.repository;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _viewModel ??= FoodLogViewModel(
      repository: widget.repository ?? AppScope.of(context).foodLog,
      today: widget.today,
    )..load();
  }

  @override
  void dispose() {
    _viewModel?.dispose();
    super.dispose();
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
      onRefresh: () => vm.load(silent: true),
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
          if (hasTargets && targets!.kcal != null)
            Text(
              [
                '${strings.foodLogTarget} ${formatKcal(strings, targets!.kcal!)}',
                if (remaining?.kcal != null)
                  '${strings.foodLogRemaining} ${formatKcal(strings, remaining!.kcal!)}',
              ].join(' · '),
              style: AppText.secondary,
            ),
          if (hasTargets && planTitle != null)
            Text(strings.foodLogPlanTarget(planTitle!), style: AppText.caption),
          const SizedBox(height: AppSpacing.md),
          _line(
            strings.nutritionProteinShort,
            g(totals.proteinG),
            targets?.proteinG,
            remaining?.proteinG,
            strings,
          ),
          _line(
            strings.nutritionCarbsShort,
            g(totals.carbsG),
            targets?.carbsG,
            remaining?.carbsG,
            strings,
          ),
          _line(
            strings.nutritionFatShort,
            g(totals.fatG),
            targets?.fatG,
            remaining?.fatG,
            strings,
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
