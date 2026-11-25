import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/overlays.dart';
import '../../core/uuid.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/food_log_strings.dart';
import '../nutrition/nutrition_ui.dart';
import 'food_log_failure.dart';
import 'food_log_models.dart';
import 'food_log_widgets.dart';

/// Writes the chosen values; returns a failure, or null on success. The
/// [clientEntryId] is stable across retries of an unchanged payload.
typedef FoodAmountSubmit = Future<FoodLogFailure?> Function(
  FoodMeal meal,
  FoodAmount amount,
  String clientEntryId,
);

/// Bottom sheet to choose meal and amount (grams or portion x count) for one
/// food, or to edit an existing entry. For a new food it shows a clearly
/// labelled display-only estimate (per-100 g x grams); the saved values are
/// always the server's.
Future<bool?> showFoodAmountSheet(
  BuildContext context, {
  required String title,
  required FoodMeal initialMeal,
  required FoodAmountSubmit onSubmit,
  Food? food,
  FoodLogEntry? entry,
}) => showOmrBottomSheet<bool>(
  context: context,
  title: title,
  builder: (_) => FoodAmountSheet(
    initialMeal: initialMeal,
    onSubmit: onSubmit,
    food: food,
    entry: entry,
  ),
);

class FoodAmountSheet extends StatefulWidget {
  const FoodAmountSheet({
    required this.initialMeal,
    required this.onSubmit,
    this.food,
    this.entry,
    super.key,
  });

  final FoodMeal initialMeal;
  final FoodAmountSubmit onSubmit;

  /// New entry: the food being added (portions + per-100 g estimate).
  final Food? food;

  /// Edit mode: the saved entry (its unit decides grams vs portion count).
  final FoodLogEntry? entry;

  @override
  State<FoodAmountSheet> createState() => _FoodAmountSheetState();
}

class _FoodAmountSheetState extends State<FoodAmountSheet> {
  late FoodMeal _meal = widget.initialMeal;
  late final TextEditingController _amount;
  Object? _portionId;
  bool _portionMode = false;
  bool _busy = false;
  FoodLogFailure? _failure;
  String _attemptKey = '';
  String _attemptId = generateUuidV4();

  @override
  void initState() {
    super.initState();
    final entry = widget.entry;
    final food = widget.food;
    if (entry != null) {
      _portionMode = entry.isPortion && entry.portionId != null;
      _portionId = entry.portionId;
      _amount = TextEditingController(
        text: _portionMode
            ? _plain(entry.quantity)
            : _plain(entry.grams ?? entry.quantity),
      );
    } else {
      final portion = food?.defaultPortion;
      _portionMode = portion != null;
      _portionId = portion?.id;
      _amount = TextEditingController(text: portion != null ? '1' : '100');
    }
  }

  @override
  void dispose() {
    _amount.dispose();
    super.dispose();
  }

  static String _plain(double v) =>
      v == v.roundToDouble() ? v.toStringAsFixed(0) : '$v';

  FoodPortion? get _selectedPortion {
    for (final p in widget.food?.portions ?? const <FoodPortion>[]) {
      if (p.id == _portionId) return p;
    }
    return null;
  }

  FoodAmount? get _currentAmount {
    final value = parseAmountInput(_amount.text);
    if (value == null) return null;
    if (_portionMode) {
      return _portionId == null ? null : FoodAmount.portion(_portionId!, value);
    }
    return FoodAmount.grams(value);
  }

  double? get _estimateGrams {
    final value = parseAmountInput(_amount.text);
    if (value == null) return null;
    if (!_portionMode) return value;
    final portion = _selectedPortion;
    return portion == null ? null : portion.grams * value;
  }

  Future<void> _submit() async {
    final amount = _currentAmount;
    if (amount == null || _busy) return;
    // A new idempotency key only when the payload changed; an unchanged retry
    // reuses it so a request that actually landed is not duplicated.
    final key = '${widget.food?.id}|${_meal.name}|${amount.toJson()}';
    if (key != _attemptKey) {
      _attemptKey = key;
      _attemptId = generateUuidV4();
    }
    setState(() {
      _busy = true;
      _failure = null;
    });
    final failure = await widget.onSubmit(_meal, amount, _attemptId);
    if (!mounted) return;
    if (failure == null) {
      Navigator.of(context).pop(true);
    } else {
      setState(() {
        _busy = false;
        _failure = failure;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final food = widget.food;
    final entry = widget.entry;
    final portions = food?.portions ?? const <FoodPortion>[];
    final grams = _estimateGrams;
    final valid = _currentAmount != null;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      mainAxisSize: MainAxisSize.min,
      children: [
        if (food != null || entry != null) ...[
          Text(
            food?.name(strings.localeName) ?? entry!.name(strings.localeName),
            style: AppText.body,
          ),
          const SizedBox(height: AppSpacing.md),
        ],
        Text(strings.foodMealLabelTitle, style: AppText.caption),
        const SizedBox(height: AppSpacing.xs),
        MealChips(
          selected: _meal,
          onSelected: (m) => setState(() => _meal = m),
        ),
        const SizedBox(height: AppSpacing.md),
        if (portions.isNotEmpty) ...[
          Text(strings.foodAmount, style: AppText.caption),
          const SizedBox(height: AppSpacing.xs),
          Wrap(
            spacing: AppSpacing.xs,
            runSpacing: AppSpacing.xs,
            children: [
              for (final p in portions)
                ChoiceChip(
                  label: Text(
                    strings.foodPortionGrams(
                      p.name(strings.localeName),
                      formatGrams(strings, p.grams),
                    ),
                  ),
                  selected: _portionMode && _portionId == p.id,
                  onSelected: (_) => setState(() {
                    _portionMode = true;
                    _portionId = p.id;
                    _amount.text = '1';
                  }),
                ),
              ChoiceChip(
                label: Text(strings.foodGramsLabel),
                selected: !_portionMode,
                onSelected: (_) => setState(() {
                  _portionMode = false;
                  _amount.text = '100';
                }),
              ),
            ],
          ),
          const SizedBox(height: AppSpacing.md),
        ],
        OmrTextField(
          label: _portionMode ? strings.foodCountLabel : strings.foodGramsLabel,
          controller: _amount,
          keyboardType: const TextInputType.numberWithOptions(decimal: true),
          onChanged: (_) => setState(() {}),
          validator: (v) =>
              parseAmountInput(v) == null ? strings.foodAmountInvalid : null,
        ),
        if (food != null && grams != null) ...[
          const SizedBox(height: AppSpacing.md),
          FoodNutrientChips(nutrients: food.per100g.scaled(grams)),
          const SizedBox(height: AppSpacing.xs),
          Text(strings.foodEstimateLabel, style: AppText.secondary),
        ],
        if (_failure != null) ...[
          const SizedBox(height: AppSpacing.md),
          FoodFailureView(failure: _failure!),
        ],
        const SizedBox(height: AppSpacing.lg),
        OmrButton(
          label: strings.foodSave,
          loading: _busy,
          onPressed: valid ? _submit : null,
        ),
      ],
    );
  }
}
