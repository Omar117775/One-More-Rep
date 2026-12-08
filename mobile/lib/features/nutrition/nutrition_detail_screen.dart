import 'package:flutter/material.dart';

import '../../components/common.dart';
import '../../components/overlays.dart';
import '../../components/meta_chip.dart';
import '../../components/states.dart';
import '../../core/api_exception.dart';
import '../../core/formatters.dart';
import '../../design/tokens.dart';
import '../../localization/ai_strings.dart';
import '../../localization/app_strings.dart';
import '../../localization/nutrition_day_strings.dart';
import '../programs/program_ui.dart' show ErrorBanner;
import 'nutrition.dart';
import 'nutrition_builder_screen.dart';
import 'nutrition_repository.dart';
import 'nutrition_ui.dart';
import 'nutrition_view_model.dart';
import '../../design/app_icons.dart';

/// Plan detail: day picker (Every day / Mon..Sun), meals with items, meal and
/// day totals and macro bars. Coach plans are read-only; own plans can be
/// edited or deleted (with confirmation).
class NutritionPlanDetailScreen extends StatefulWidget {
  const NutritionPlanDetailScreen({
    required this.plan,
    required this.repository,
    this.coachName,
    this.readOnlyHistory = false,
    super.key,
  });

  /// Summary or full plan. A summary (no tree) is fetched by id.
  final NutritionPlan plan;
  final NutritionRepository repository;
  final String? coachName;
  final bool readOnlyHistory;

  static Future<void> push(
    BuildContext context, {
    required NutritionPlan plan,
    required NutritionRepository repository,
    String? coachName,
    bool readOnlyHistory = false,
  }) => Navigator.of(context).push(
    MaterialPageRoute<void>(
      builder: (_) => NutritionPlanDetailScreen(
        plan: plan,
        repository: repository,
        coachName: coachName,
        readOnlyHistory: readOnlyHistory,
      ),
    ),
  );

  @override
  State<NutritionPlanDetailScreen> createState() =>
      _NutritionPlanDetailScreenState();
}

class _NutritionPlanDetailScreenState extends State<NutritionPlanDetailScreen> {
  NutritionPlan? _plan;
  String? _loadError;
  bool _busy = false;
  NutritionWriteFailure? _failure;

  /// 0 = every day, 1..7 = Monday..Sunday.
  int? _selected;

  @override
  void initState() {
    super.initState();
    if (widget.plan.hasTree) {
      _plan = widget.plan;
      _selected = _defaultSelection(widget.plan);
    } else {
      _load();
    }
  }

  Future<void> _load() async {
    setState(() => _loadError = null);
    try {
      final plan = await widget.repository.plan(widget.plan.id);
      if (!mounted) return;
      setState(() {
        _plan = plan;
        _selected = _defaultSelection(plan);
      });
    } on ApiException catch (error) {
      if (mounted) setState(() => _loadError = error.message);
    } catch (_) {
      if (mounted) setState(() => _loadError = '');
    }
  }

  static int? _defaultSelection(NutritionPlan plan) {
    if (plan.days.isEmpty) return null;
    if (plan.days.any((d) => d.isEveryDay)) return 0;
    final today = DateTime.now().weekday;
    if (plan.days.any((d) => d.dayOfWeek == today)) return today;
    return plan.days.first.dayOfWeek;
  }

  Future<void> _edit() async {
    final plan = _plan;
    if (plan == null) return;
    final saved = await NutritionBuilderScreen.push(
      context,
      repository: widget.repository,
      existing: plan,
    );
    if (saved == true && mounted) {
      setState(() => _plan = null);
      await _load();
    }
  }

  Future<void> _delete() async {
    final strings = AppStrings.of(context);
    final confirmed = await showOmrDialog<bool>(
      context: context,
      builder: (context) => OmrDialog(
        title: strings.nutritionDeletePlan,
        message: strings.nutritionDeleteConfirm,
        cancelLabel: strings.cancel,
        onCancel: () => Navigator.of(context).pop(false),
        confirmLabel: strings.delete,
        onConfirm: () => Navigator.of(context).pop(true),
        destructive: true,
      ),
    );
    if (confirmed != true || !mounted) return;
    setState(() {
      _busy = true;
      _failure = null;
    });
    try {
      await widget.repository.delete(widget.plan.id);
      if (!mounted) return;
      showOmrSuccess(ScaffoldMessenger.of(context), strings.nutritionDeleted);
      Navigator.of(context).pop();
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _busy = false;
        _failure = NutritionWriteFailure.from(error);
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final plan = _plan;
    final editable = plan != null && plan.isOwn;
    return Scaffold(
      appBar: AppBar(
        title: Text(plan?.title ?? widget.plan.title),
        actions: [
          if (editable) ...[
            IconButton(
              tooltip: strings.nutritionEdit,
              icon: const Icon(AppIcons.edit),
              onPressed: _busy ? null : _edit,
            ),
            IconButton(
              tooltip: strings.nutritionDeletePlan,
              icon: const Icon(AppIcons.trash, color: AppColors.danger),
              onPressed: _busy ? null : _delete,
            ),
          ],
        ],
      ),
      body: plan == null
          ? (_loadError != null
                ? OmrErrorPanel(
                    message: _loadError!.isEmpty
                        ? strings.errorGeneric
                        : _loadError!,
                    onRetry: _load,
                  )
                : const OmrSkeletonPage())
          : _body(context, strings, plan),
    );
  }

  Widget _body(BuildContext context, AppStrings strings, NutritionPlan plan) {
    final locale = strings.localeName;
    final failure = _failure;
    final byKey = {for (final d in plan.days) d.dayOfWeek ?? 0: d};
    final day = byKey[_selected];
    return Center(
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: AppBreakpoints.contentMax),
        child: ListView(
          padding: const EdgeInsetsDirectional.fromSTEB(
            AppSpacing.lg,
            AppSpacing.md,
            AppSpacing.lg,
            AppSpacing.xl,
          ),
          children: [
            if (failure != null) ...[
              if (failure.rateLimited)
                ErrorBanner(text: strings.paymentsThrottled)
              else if (networkKindOfMessage(failure.message) != null)
                OmrNetworkBanner(busy: _busy, onRetry: _delete)
              else
                ErrorBanner(
                  text: strings.localizedError(
                    failure.message ?? strings.nutritionDeleteFailed,
                  ),
                ),
              const SizedBox(height: AppSpacing.md),
            ],
            Wrap(
              spacing: AppSpacing.sm,
              runSpacing: AppSpacing.xs,
              children: [
                OmrMetaChip(
                  icon: plan.isCoach ? AppIcons.groups : AppIcons.profile,
                  text: plan.isCoach
                      ? (widget.coachName ?? strings.nutritionSourceCoach)
                      : strings.nutritionSourceOwn,
                ),
                OmrMetaChip(
                  text: plan.isActive
                      ? strings.trainActive
                      : strings.programsInactive,
                ),
                if (plan.isAi)
                  OmrMetaChip(icon: AppIcons.ai, text: strings.aiAiBadge),
                if (plan.isCoach)
                  OmrMetaChip(
                    icon: AppIcons.lock,
                    text: widget.readOnlyHistory
                        ? strings.nutritionHistoryReadOnly
                        : strings.programsReadOnlyChip,
                  ),
                if (plan.startsOn != null)
                  OmrMetaChip(
                    icon: AppIcons.calendar,
                    text:
                        '${strings.nutritionStartsOn}: ${formatDate(plan.startsOn, locale: locale)}',
                  ),
                if (plan.endsOn != null)
                  OmrMetaChip(
                    icon: AppIcons.calendarBusy,
                    text:
                        '${strings.nutritionEndsOn}: ${formatDate(plan.endsOn, locale: locale)}',
                  ),
              ],
            ),
            if (plan.isCoach) ...[
              const SizedBox(height: AppSpacing.sm),
              OmrCard(
                padding: const EdgeInsets.all(AppSpacing.sm),
                child: Row(
                  children: [
                    const Icon(
                      AppIcons.lock,
                      size: AppIconSizes.xs,
                      color: AppColors.muted,
                    ),
                    const SizedBox(width: AppSpacing.xs),
                    Expanded(
                      child: Text(
                        strings.nutritionReadOnlyNote,
                        style: AppText.secondary,
                      ),
                    ),
                  ],
                ),
              ),
            ],
            if (plan.notes.isNotEmpty) ...[
              const SizedBox(height: AppSpacing.sm),
              Text(plan.notes, style: AppText.secondary),
            ],
            const SizedBox(height: AppSpacing.md),
            _DayPicker(
              available: byKey.keys.toSet(),
              selected: _selected,
              onSelected: (key) => setState(() => _selected = key),
            ),
            const SizedBox(height: AppSpacing.md),
            if (day == null)
              Text(strings.nutritionNoDayData, style: AppText.secondary)
            else ...[
              _DayTotals(day: day),
              const SizedBox(height: AppSpacing.md),
              if (day.meals.isEmpty)
                Text(strings.nutritionNoMeals, style: AppText.secondary)
              else
                for (final meal in day.meals) _MealCard(meal: meal),
            ],
          ],
        ),
      ),
    );
  }
}

/// "Every day" + Monday..Sunday chips. Days without data are disabled.
/// Wrapping chips flow with the ambient text direction (RTL safe).
class _DayPicker extends StatelessWidget {
  const _DayPicker({
    required this.available,
    required this.selected,
    required this.onSelected,
  });

  final Set<int> available;
  final int? selected;
  final ValueChanged<int> onSelected;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return SizedBox(
      height: AppSpacing.touchTarget - AppSpacing.xxs,
      child: ListView(
        scrollDirection: Axis.horizontal,
        children: [
          for (var key = 0; key <= 7; key++)
            if (key != 0 || available.contains(0))
              Center(
                child: Padding(
                  padding: const EdgeInsetsDirectional.only(end: AppSpacing.xs),
                  child: ChoiceChip(
                    key: ValueKey('nutrition-day-$key'),
                    label: Text(planDayLabel(strings, key == 0 ? null : key)),
                    selected: selected == key,
                    onSelected: available.contains(key)
                        ? (_) => onSelected(key)
                        : null,
                  ),
                ),
              ),
        ],
      ),
    );
  }
}

class _DayTotals extends StatelessWidget {
  const _DayTotals({required this.day});

  final NutritionPlanDay day;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return OmrCard(
      metal: true,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(strings.nutritionDayTotal, style: AppText.caption),
          const SizedBox(height: AppSpacing.sm),
          MacroSummary(totals: day.totals),
        ],
      ),
    );
  }
}

class _MealCard extends StatelessWidget {
  const _MealCard({required this.meal});

  final NutritionMeal meal;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpacing.md),
      child: OmrCard(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    meal.name,
                    style: AppText.title.copyWith(fontSize: AppFontSizes.body),
                  ),
                ),
                if (meal.mealTime != null)
                  OmrMetaChip(icon: AppIcons.schedule, text: meal.mealTime!),
              ],
            ),
            const SizedBox(height: AppSpacing.sm),
            for (final item in meal.items) _ItemRow(item: item),
            const Divider(height: AppSpacing.md, color: AppColors.border),
            Text(strings.nutritionMealTotal, style: AppText.caption),
            const SizedBox(height: AppSpacing.xs),
            MacroChips(totals: meal.totals),
          ],
        ),
      ),
    );
  }
}

class _ItemRow extends StatelessWidget {
  const _ItemRow({required this.item});

  final NutritionItem item;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpacing.sm),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(child: Text(item.name(locale), style: AppText.body)),
              const SizedBox(width: AppSpacing.sm),
              Text(
                formatKcal(strings, item.kcal),
                style: AppText.body.copyWith(
                  color: AppColors.silver,
                  fontFeatures: kTabularFigures,
                ),
              ),
            ],
          ),
          Text(
            '${formatDecimal(item.quantity, locale: locale, maxDigits: 2)} '
            '${foodUnitLabel(strings, item.unit)}',
            style: AppText.secondary,
          ),
          Text(
            '${strings.nutritionProteinShort} ${formatDecimal(item.proteinG, locale: locale)} · '
            '${strings.nutritionCarbsShort} ${formatDecimal(item.carbsG, locale: locale)} · '
            '${strings.nutritionFatShort} ${formatDecimal(item.fatG, locale: locale)}',
            style: AppText.microLabel,
          ),
          if (item.foodId == null)
            Text(strings.planItemNotCounted, style: AppText.caption),
        ],
      ),
    );
  }
}
