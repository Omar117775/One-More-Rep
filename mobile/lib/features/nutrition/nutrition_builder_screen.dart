import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/states.dart';
import '../../components/subscription_required.dart';
import '../../core/api_exception.dart';
import '../../core/formatters.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../programs/program_ui.dart' show ErrorBanner;
import 'nutrition.dart';
import 'nutrition_builder_view_model.dart';
import 'nutrition_draft.dart';
import 'nutrition_repository.dart';
import 'nutrition_ui.dart';
import 'picker/food_picker_repository.dart';
import 'picker/food_picker_screen.dart';
import '../../localization/nutrition_picker_strings.dart';
import '../../design/app_icons.dart';

/// Create or edit an own nutrition plan: header, days (every day or specific
/// weekdays), meals and food items. Pops `true` after a successful save.
/// Coach plans never reach this screen (they are read-only).
class NutritionBuilderScreen extends StatefulWidget {
  const NutritionBuilderScreen({
    required this.repository,
    this.existing,
    this.pickerRepository,
    super.key,
  });

  final NutritionRepository repository;

  /// Plan being edited (must carry the tree); null creates a new one.
  final NutritionPlan? existing;

  /// Catalogue search override (tests).
  final FoodPickerRepository? pickerRepository;

  static Future<bool?> push(
    BuildContext context, {
    required NutritionRepository repository,
    NutritionPlan? existing,
  }) => Navigator.of(context).push(
    MaterialPageRoute<bool>(
      builder: (_) =>
          NutritionBuilderScreen(repository: repository, existing: existing),
    ),
  );

  @override
  State<NutritionBuilderScreen> createState() => _NutritionBuilderScreenState();
}

class _NutritionBuilderScreenState extends State<NutritionBuilderScreen> {
  late final NutritionBuilderViewModel _viewModel;
  final _scroll = ScrollController();

  @override
  void initState() {
    super.initState();
    final existing = widget.existing;
    _viewModel = NutritionBuilderViewModel(
      repository: widget.repository,
      draft: existing == null
          ? NutritionPlanDraft()
          : NutritionPlanDraft.fromPlan(existing),
      editingId: existing?.id,
      pickerRepository: widget.pickerRepository,
    );
  }

  @override
  void dispose() {
    _viewModel.dispose();
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    final strings = AppStrings.of(context);
    final saved = await _viewModel.save();
    if (!mounted) return;
    if (saved != null) {
      showOmrSuccess(ScaffoldMessenger.of(context), strings.nutritionSaved);
      Navigator.of(context).pop(true);
      return;
    }
    // Banners live at the top; jump there without animation (reduced motion).
    if (_scroll.hasClients) _scroll.jumpTo(0);
  }

  /// Local issue first, otherwise the server's message for the same path.
  String? _error(AppStrings strings, String path) {
    final issue = _viewModel.issues[path];
    if (issue != null) return nutritionIssueText(strings, issue);
    return _viewModel.serverError(path);
  }

  String? _bannerText(AppStrings strings) {
    final failure = _viewModel.failure;
    if (failure == null) return null;
    if (failure.rateLimited) return strings.paymentsThrottled;
    if (failure.message != null) {
      return strings.localizedError(failure.message!);
    }
    final extra = _viewModel.unattachedServerErrors;
    if (extra.isNotEmpty) return extra.join(' ');
    if (failure.fieldErrors.isEmpty) return strings.nutritionWriteFailed;
    return null;
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Scaffold(
      appBar: AppBar(
        title: Text(
          widget.existing == null
              ? strings.nutritionBuilderCreateTitle
              : strings.nutritionBuilderEditTitle,
        ),
      ),
      bottomNavigationBar: DecoratedBox(
        decoration: const BoxDecoration(
          color: AppColors.surface,
          border: Border(top: BorderSide(color: AppColors.border)),
        ),
        child: SafeArea(
          child: Padding(
            padding: const EdgeInsets.all(AppSpacing.md),
            child: ListenableBuilder(
              listenable: _viewModel,
              builder: (context, _) => PrimaryButton(
                label: strings.nutritionSavePlan,
                loading: _viewModel.saving,
                onPressed: _save,
              ),
            ),
          ),
        ),
      ),
      body: ListenableBuilder(
        listenable: _viewModel,
        builder: (context, _) {
          final vm = _viewModel;
          final draft = vm.draft;
          final failure = vm.failure;
          final daysIssue = vm.issues['days'];
          final daysError = daysIssue == null
              ? null
              : nutritionIssueText(strings, daysIssue);
          return Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(
                maxWidth: AppBreakpoints.contentMax,
              ),
              child: ListView(
                controller: _scroll,
                padding: const EdgeInsets.all(AppSpacing.lg),
                children: [
                  if (failure != null) ...[
                    if (failure.featureRequired)
                      SubscriptionFeatureRequiredPanel(feature: failure.feature)
                    else if (failure.subscriptionRequired)
                      const SubscriptionRequiredPanel()
                    else if (networkKindOfMessage(failure.message) != null)
                      OmrNetworkBanner(busy: vm.saving, onRetry: _save)
                    else if (_bannerText(strings) case final text?)
                      ErrorBanner(text: text),
                    const SizedBox(height: AppSpacing.md),
                  ],
                  if (vm.issues.isNotEmpty ||
                      (failure?.fieldErrors.isNotEmpty ?? false)) ...[
                    ErrorBanner(text: strings.builderFixErrors),
                    const SizedBox(height: AppSpacing.md),
                  ],
                  OmrCard(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        _TextInput(
                          key: const ValueKey('nutrition-title'),
                          label: strings.nutritionTitleLabel,
                          initial: draft.title,
                          errorText: _error(strings, 'title'),
                          onChanged: (v) {
                            draft.title = v;
                            vm.revalidate();
                          },
                        ),
                        const SizedBox(height: AppSpacing.md),
                        _TextInput(
                          key: const ValueKey('nutrition-notes'),
                          label: strings.nutritionNotesLabel,
                          initial: draft.notes,
                          maxLines: 3,
                          errorText: _error(strings, 'notes'),
                          onChanged: (v) {
                            draft.notes = v;
                            vm.revalidate();
                          },
                        ),
                        const SizedBox(height: AppSpacing.md),
                        Row(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Expanded(
                              child: _DateField(
                                key: const ValueKey('nutrition-starts-on'),
                                label: strings.nutritionStartsOn,
                                value: draft.startsOn,
                                errorText: _error(strings, 'starts_on'),
                                onChanged: (d) {
                                  draft.startsOn = d;
                                  vm.touch();
                                  vm.revalidate();
                                },
                              ),
                            ),
                            const SizedBox(width: AppSpacing.md),
                            Expanded(
                              child: _DateField(
                                key: const ValueKey('nutrition-ends-on'),
                                label: strings.nutritionEndsOn,
                                value: draft.endsOn,
                                errorText: _error(strings, 'ends_on'),
                                onChanged: (d) {
                                  draft.endsOn = d;
                                  vm.touch();
                                  vm.revalidate();
                                },
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: AppSpacing.xs),
                        Row(
                          children: [
                            Expanded(
                              child: Text(
                                strings.nutritionActiveLabel,
                                style: AppText.body,
                              ),
                            ),
                            Switch(
                              key: const ValueKey('nutrition-active'),
                              value: draft.isActive,
                              onChanged: (v) {
                                draft.isActive = v;
                                vm.touch();
                              },
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: AppSpacing.lg),
                  SectionHeader(title: strings.nutritionDaysSection),
                  Wrap(
                    spacing: AppSpacing.xs,
                    runSpacing: AppSpacing.xs,
                    children: [
                      ChoiceChip(
                        key: const ValueKey('mode-every-day'),
                        label: Text(strings.nutritionEveryDay),
                        selected: draft.isEveryDay,
                        showCheckmark: false,
                        onSelected: (_) => vm.setEveryDay(true),
                      ),
                      ChoiceChip(
                        key: const ValueKey('mode-specific-days'),
                        label: Text(strings.nutritionModeSpecific),
                        selected: !draft.isEveryDay,
                        showCheckmark: false,
                        onSelected: (_) => vm.setEveryDay(false),
                      ),
                    ],
                  ),
                  if (!draft.isEveryDay) ...[
                    const SizedBox(height: AppSpacing.sm),
                    Text(strings.nutritionPickDays, style: AppText.secondary),
                    const SizedBox(height: AppSpacing.xs),
                    Wrap(
                      spacing: AppSpacing.xs,
                      runSpacing: AppSpacing.xs,
                      children: [
                        for (var n = 1; n <= NutritionLimits.maxDays; n++)
                          FilterChip(
                            key: ValueKey('weekday-$n'),
                            label: Text(weekdayShort(strings.localeName, n)),
                            selected: vm.hasWeekday(n),
                            showCheckmark: false,
                            onSelected: (_) => vm.toggleWeekday(n),
                          ),
                      ],
                    ),
                  ],
                  if (daysError != null)
                    Padding(
                      padding: const EdgeInsets.only(top: AppSpacing.sm),
                      child: _ErrorText(daysError),
                    ),
                  const SizedBox(height: AppSpacing.md),
                  for (var d = 0; d < draft.days.length; d++)
                    _DayEditor(
                      key: ObjectKey(draft.days[d]),
                      dayIndex: d,
                      viewModel: vm,
                      errorFor: (path) => _error(strings, path),
                    ),
                  const SizedBox(height: AppSpacing.xl),
                ],
              ),
            ),
          );
        },
      ),
    );
  }
}

class _ErrorText extends StatelessWidget {
  const _ErrorText(this.text);

  final String text;

  @override
  Widget build(BuildContext context) =>
      Text(text, style: AppText.secondary.copyWith(color: AppColors.danger));
}

class _DayEditor extends StatelessWidget {
  const _DayEditor({
    required this.dayIndex,
    required this.viewModel,
    required this.errorFor,
    super.key,
  });

  final int dayIndex;
  final NutritionBuilderViewModel viewModel;
  final String? Function(String path) errorFor;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final day = viewModel.draft.days[dayIndex];
    final mealsError = errorFor('days.$dayIndex.meals');
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpacing.md),
      child: OmrCard(
        metal: true,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                const Icon(
                  AppIcons.calendarWeek,
                  size: AppIconSizes.sm,
                  color: AppColors.silver,
                ),
                const SizedBox(width: AppSpacing.xs),
                Expanded(
                  child: Text(
                    planDayLabel(strings, day.dayOfWeek),
                    style: AppText.title,
                  ),
                ),
              ],
            ),
            const SizedBox(height: AppSpacing.sm),
            for (var m = 0; m < day.meals.length; m++)
              _MealEditor(
                key: ObjectKey(day.meals[m]),
                dayIndex: dayIndex,
                mealIndex: m,
                viewModel: viewModel,
                errorFor: errorFor,
              ),
            if (mealsError != null)
              Padding(
                padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                child: _ErrorText(mealsError),
              ),
            OmrButton(
              variant: OmrButtonVariant.secondary,
              icon: AppIcons.add,
              label: strings.nutritionAddMeal,
              onPressed: viewModel.canAddMeal(dayIndex)
                  ? () => viewModel.addMeal(dayIndex)
                  : null,
            ),
          ],
        ),
      ),
    );
  }
}

class _MealEditor extends StatelessWidget {
  const _MealEditor({
    required this.dayIndex,
    required this.mealIndex,
    required this.viewModel,
    required this.errorFor,
    super.key,
  });

  final int dayIndex;
  final int mealIndex;
  final NutritionBuilderViewModel viewModel;
  final String? Function(String path) errorFor;

  Future<void> _pickFood(BuildContext context) async {
    final locale = AppStrings.of(context).localeName;
    final pick = await FoodPickerScreen.push(
      context,
      repository: viewModel.pickerRepository,
    );
    if (pick == null) return;
    viewModel.addPickedItem(
      dayIndex,
      mealIndex,
      DraftFoodItem.fromPicker(pick, locale),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final meals = viewModel.draft.days[dayIndex].meals;
    final meal = meals[mealIndex];
    final path = 'days.$dayIndex.meals.$mealIndex';
    final hash = identityHashCode(meal);
    final itemsError = errorFor('$path.items');
    return Container(
      margin: const EdgeInsets.only(bottom: AppSpacing.sm),
      padding: const EdgeInsets.all(AppSpacing.sm),
      decoration: BoxDecoration(
        color: AppColors.surfaceLight,
        borderRadius: BorderRadius.circular(AppRadii.sm),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: _TextInput(
                  key: ValueKey('meal-name-$hash'),
                  label: strings.nutritionMealName,
                  initial: meal.name,
                  errorText: errorFor('$path.name'),
                  onChanged: (v) {
                    meal.name = v;
                    viewModel.revalidate();
                  },
                ),
              ),
              IconButton(
                tooltip: strings.builderMoveUp,
                icon: const Icon(AppIcons.arrowUp, size: AppIconSizes.sm),
                onPressed: mealIndex == 0
                    ? null
                    : () => viewModel.moveMeal(dayIndex, mealIndex, -1),
              ),
              IconButton(
                tooltip: strings.builderMoveDown,
                icon: const Icon(AppIcons.arrowDown, size: AppIconSizes.sm),
                onPressed: mealIndex >= meals.length - 1
                    ? null
                    : () => viewModel.moveMeal(dayIndex, mealIndex, 1),
              ),
              IconButton(
                tooltip: strings.builderRemove,
                icon: const Icon(
                  AppIcons.close,
                  size: AppIconSizes.sm,
                  color: AppColors.danger,
                ),
                onPressed: () => viewModel.removeMeal(dayIndex, mealIndex),
              ),
            ],
          ),
          const SizedBox(height: AppSpacing.sm),
          SizedBox(
            width: _fieldWidth * 1.5,
            child: _TextInput(
              key: ValueKey('meal-time-$hash'),
              label: strings.nutritionMealTime,
              initial: meal.time,
              keyboardType: TextInputType.datetime,
              errorText: errorFor('$path.meal_time'),
              onChanged: (v) {
                meal.time = v;
                viewModel.revalidate();
              },
            ),
          ),
          const SizedBox(height: AppSpacing.sm),
          for (var i = 0; i < meal.items.length; i++)
            _ItemEditor(
              key: ObjectKey(meal.items[i]),
              dayIndex: dayIndex,
              mealIndex: mealIndex,
              itemIndex: i,
              viewModel: viewModel,
              errorFor: errorFor,
            ),
          if (itemsError != null)
            Padding(
              padding: const EdgeInsets.only(bottom: AppSpacing.sm),
              child: _ErrorText(itemsError),
            ),
          OmrButton(
            variant: OmrButtonVariant.secondary,
            icon: AppIcons.search,
            label: strings.mealPickerAddFromList,
            onPressed: viewModel.canAddItem(dayIndex, mealIndex)
                ? () => _pickFood(context)
                : null,
          ),
          const SizedBox(height: AppSpacing.sm),
          OmrButton(
            variant: OmrButtonVariant.secondary,
            icon: AppIcons.nutrition,
            label: strings.nutritionAddFood,
            onPressed: viewModel.canAddItem(dayIndex, mealIndex)
                ? () => viewModel.addItem(dayIndex, mealIndex)
                : null,
          ),
        ],
      ),
    );
  }
}

class _ItemEditor extends StatelessWidget {
  const _ItemEditor({
    required this.dayIndex,
    required this.mealIndex,
    required this.itemIndex,
    required this.viewModel,
    required this.errorFor,
    super.key,
  });

  final int dayIndex;
  final int mealIndex;
  final int itemIndex;
  final NutritionBuilderViewModel viewModel;
  final String? Function(String path) errorFor;

  /// Catalogue item: name, amount only and the (estimated or server) values.
  Widget _linked(
    BuildContext context,
    AppStrings strings,
    DraftFoodItem item,
    String path,
    int hash,
  ) {
    final amountKey = item.byGrams ? 'grams' : 'quantity';
    final changed = parseDraftNumber(item.quantity) != item.baseQuantity;
    final isEstimate = item.estimated || changed;
    String value(String raw, String Function(double) fmt) {
      final v = item.scaled(raw);
      return v == null ? '—' : fmt(v);
    }

    final extraErrors = [
      for (final k in const ['food_id', 'food_portion_id'])
        ?errorFor('$path.$k'),
    ];
    return Container(
      key: ValueKey('linked-$hash'),
      margin: const EdgeInsets.only(bottom: AppSpacing.sm),
      padding: const EdgeInsets.all(AppSpacing.sm),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(AppRadii.sm),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(child: Text(item.food, style: AppText.body)),
              IconButton(
                tooltip: strings.builderRemove,
                icon: const Icon(
                  AppIcons.close,
                  size: AppIconSizes.sm,
                  color: AppColors.danger,
                ),
                onPressed: () =>
                    viewModel.removeItem(dayIndex, mealIndex, itemIndex),
              ),
            ],
          ),
          const SizedBox(height: AppSpacing.sm),
          SizedBox(
            width: _fieldWidth * 1.5,
            child: _TextInput(
              key: ValueKey('amount-$hash'),
              label: item.byGrams
                  ? strings.mealPickerGramsField
                  : strings.mealPickerPortionCount,
              initial: item.quantity,
              numeric: true,
              errorText: errorFor('$path.$amountKey'),
              onChanged: (v) {
                item.quantity = v;
                viewModel.touch();
                viewModel.revalidate();
              },
            ),
          ),
          for (final message in extraErrors) _ErrorText(message),
          const SizedBox(height: AppSpacing.sm),
          Text(
            isEstimate
                ? strings.mealPickerEstimateTitle
                : strings.mealPickerServerValues,
            style: AppText.caption,
          ),
          const SizedBox(height: AppSpacing.xs),
          Text(
            '${value(item.kcal, (v) => formatKcal(strings, v))}  '
            '${strings.nutritionProteinShort} '
            '${value(item.protein, (v) => formatGrams(strings, v))}  '
            '${strings.nutritionCarbsShort} '
            '${value(item.carbs, (v) => formatGrams(strings, v))}  '
            '${strings.nutritionFatShort} '
            '${value(item.fat, (v) => formatGrams(strings, v))}',
            key: ValueKey('linked-values-$hash'),
            style: AppText.secondary,
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final item =
        viewModel.draft.days[dayIndex].meals[mealIndex].items[itemIndex];
    final path = 'days.$dayIndex.meals.$mealIndex.items.$itemIndex';
    final hash = identityHashCode(item);

    Widget number(
      String field,
      String label,
      String initial,
      ValueChanged<String> onChanged,
    ) => SizedBox(
      width: _fieldWidth,
      child: _TextInput(
        key: ValueKey('$field-$hash'),
        label: label,
        initial: initial,
        numeric: true,
        errorText: errorFor('$path.$field'),
        onChanged: (v) {
          onChanged(v);
          viewModel.revalidate();
        },
      ),
    );

    if (item.isLinked) {
      return _linked(context, strings, item, path, hash);
    }

    return Container(
      margin: const EdgeInsets.only(bottom: AppSpacing.sm),
      padding: const EdgeInsets.all(AppSpacing.sm),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(AppRadii.sm),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: _TextInput(
                  key: ValueKey('food-$hash'),
                  label: strings.nutritionFoodName,
                  initial: item.food,
                  errorText: errorFor('$path.food_name'),
                  onChanged: (v) {
                    item.food = v;
                    viewModel.revalidate();
                  },
                ),
              ),
              IconButton(
                tooltip: strings.builderRemove,
                icon: const Icon(
                  AppIcons.close,
                  size: AppIconSizes.sm,
                  color: AppColors.danger,
                ),
                onPressed: () =>
                    viewModel.removeItem(dayIndex, mealIndex, itemIndex),
              ),
            ],
          ),
          const SizedBox(height: AppSpacing.sm),
          Wrap(
            spacing: AppSpacing.sm,
            runSpacing: AppSpacing.sm,
            crossAxisAlignment: WrapCrossAlignment.start,
            children: [
              number(
                'quantity',
                strings.nutritionQuantity,
                item.quantity,
                (v) => item.quantity = v,
              ),
              SizedBox(
                width: _fieldWidth + AppSpacing.lg,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(strings.nutritionUnit, style: AppText.caption),
                    const SizedBox(height: AppSpacing.xs),
                    DropdownButtonFormField<FoodUnit>(
                      key: ValueKey('unit-$hash'),
                      initialValue: item.unit,
                      isExpanded: true,
                      decoration: InputDecoration(
                        errorText: errorFor('$path.unit'),
                      ),
                      items: [
                        for (final unit in FoodUnit.values)
                          DropdownMenuItem(
                            value: unit,
                            child: Text(foodUnitLabel(strings, unit)),
                          ),
                      ],
                      onChanged: (v) {
                        if (v != null) item.unit = v;
                      },
                    ),
                  ],
                ),
              ),
              number(
                'kcal',
                strings.nutritionKcalField,
                item.kcal,
                (v) => item.kcal = v,
              ),
              number(
                'protein_g',
                strings.nutritionProteinField,
                item.protein,
                (v) => item.protein = v,
              ),
              number(
                'carbs_g',
                strings.nutritionCarbsField,
                item.carbs,
                (v) => item.carbs = v,
              ),
              number(
                'fat_g',
                strings.nutritionFatField,
                item.fat,
                (v) => item.fat = v,
              ),
            ],
          ),
        ],
      ),
    );
  }
}

/// Width of one numeric input inside the wrapping field grid.
const double _fieldWidth = 104;

/// Labeled text input that reports changes and shows an external error.
class _TextInput extends StatelessWidget {
  const _TextInput({
    required this.label,
    required this.initial,
    required this.onChanged,
    this.errorText,
    this.numeric = false,
    this.maxLines = 1,
    this.keyboardType,
    super.key,
  });

  final String label;
  final String initial;
  final ValueChanged<String> onChanged;
  final String? errorText;
  final bool numeric;
  final int maxLines;
  final TextInputType? keyboardType;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: AppText.caption),
        const SizedBox(height: AppSpacing.xs),
        TextFormField(
          initialValue: initial,
          maxLines: maxLines,
          keyboardType:
              keyboardType ??
              (numeric
                  ? const TextInputType.numberWithOptions(decimal: true)
                  : TextInputType.text),
          onChanged: onChanged,
          decoration: InputDecoration(errorText: errorText),
        ),
      ],
    );
  }
}

/// Date field opening the platform date picker, with a clear button.
class _DateField extends StatelessWidget {
  const _DateField({
    required this.label,
    required this.value,
    required this.onChanged,
    this.errorText,
    super.key,
  });

  final String label;
  final DateTime? value;
  final ValueChanged<DateTime?> onChanged;
  final String? errorText;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final text = value == null
        ? strings.nutritionDateNotSet
        : formatDate(value, locale: strings.localeName);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: AppText.caption),
        const SizedBox(height: AppSpacing.xs),
        Row(
          children: [
            Expanded(
              child: OmrButton(
                variant: OmrButtonVariant.secondary,
                icon: AppIcons.calendar,
                label: text,
                onPressed: () async {
                  final now = DateTime.now();
                  final picked = await showDatePicker(
                    context: context,
                    initialDate: value ?? now,
                    firstDate: DateTime(now.year - 2),
                    lastDate: DateTime(now.year + 5),
                  );
                  if (picked != null) {
                    onChanged(
                      DateTime.utc(picked.year, picked.month, picked.day),
                    );
                  }
                },
              ),
            ),
            if (value != null)
              IconButton(
                tooltip: strings.nutritionClearDate,
                icon: const Icon(AppIcons.close, size: AppIconSizes.xs + 2),
                onPressed: () => onChanged(null),
              ),
          ],
        ),
        if (errorText != null) _ErrorText(errorText!),
      ],
    );
  }
}
