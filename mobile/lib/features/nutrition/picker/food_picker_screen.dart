import 'dart:async';

import 'package:flutter/material.dart';

import '../../../components/buttons.dart';
import '../../../components/common.dart';
import '../../../components/overlays.dart';
import '../../../components/states.dart';
import '../../../core/app_scope.dart';
import '../../../design/app_icons.dart';
import '../../../design/tokens.dart';
import '../../../localization/app_strings.dart';
import '../../../localization/food_log_strings.dart';
import '../../../localization/nutrition_picker_strings.dart';
import '../../food_log/food_log_failure.dart';
import '../nutrition_draft.dart' show parseDraftNumber;
import '../nutrition_ui.dart';
import 'food_picker_models.dart';
import 'food_picker_repository.dart';

/// Debounce between typing and the search request.
const foodPickerDebounce = Duration(milliseconds: 350);

/// Minimum characters the backend accepts for `q`.
const foodPickerMinChars = 2;

/// Search the available meals and choose an amount. Pops a
/// [FoodPickerResult], or null when dismissed.
class FoodPickerScreen extends StatefulWidget {
  const FoodPickerScreen({this.repository, super.key});

  final FoodPickerRepository? repository;

  static Future<FoodPickerResult?> push(
    BuildContext context, {
    FoodPickerRepository? repository,
  }) => Navigator.of(context).push<FoodPickerResult>(
    MaterialPageRoute(builder: (_) => FoodPickerScreen(repository: repository)),
  );

  @override
  State<FoodPickerScreen> createState() => _FoodPickerScreenState();
}

enum _Status { loading, ready, error }

class _FoodPickerScreenState extends State<FoodPickerScreen> {
  late FoodPickerRepository _repository;
  bool _ready = false;
  final _query = TextEditingController();
  Timer? _debounce;
  int _seq = 0;
  _Status _status = _Status.loading;
  List<PickerFood> _foods = const [];
  PickerPage? _last;
  FoodLogFailure? _failure;
  bool _loadingMore = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_ready) {
      _repository =
          widget.repository ??
          ApiFoodPickerRepository(AppScope.of(context).api);
      _ready = true;
      _load();
    }
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _query.dispose();
    super.dispose();
  }

  void _onChanged(String _) {
    _debounce?.cancel();
    _debounce = Timer(foodPickerDebounce, _load);
  }

  Future<void> _load() async {
    final q = _query.text.trim();
    final seq = ++_seq;
    setState(() {
      _status = _Status.loading;
      _loadingMore = false;
    });
    try {
      final page = await _repository.search(
        query: q.length < foodPickerMinChars ? null : q,
        locale: AppStrings.of(context).localeName,
      );
      if (!mounted || seq != _seq) return;
      setState(() {
        _foods = page.foods;
        _last = page;
        _status = _Status.ready;
      });
    } catch (error) {
      if (!mounted || seq != _seq) return;
      setState(() {
        _failure = FoodLogFailure.from(error);
        _status = _Status.error;
      });
    }
  }

  Future<void> _loadMore() async {
    final last = _last;
    if (last == null || !last.hasMore || _loadingMore) return;
    final q = _query.text.trim();
    final seq = _seq;
    setState(() => _loadingMore = true);
    try {
      final page = await _repository.search(
        query: q.length < foodPickerMinChars ? null : q,
        locale: AppStrings.of(context).localeName,
        page: last.page + 1,
      );
      if (!mounted || seq != _seq) return;
      setState(() {
        _foods = [..._foods, ...page.foods];
        _last = page;
        _loadingMore = false;
      });
    } catch (error) {
      if (!mounted || seq != _seq) return;
      setState(() {
        _failure = FoodLogFailure.from(error);
        _status = _Status.error;
        _loadingMore = false;
      });
    }
  }

  Future<void> _select(PickerFood food) async {
    final result = await showOmrBottomSheet<FoodPickerResult>(
      context: context,
      title: AppStrings.of(context).mealPickerAmountTitle,
      builder: (_) => FoodAmountPicker(food: food),
    );
    if (result != null && mounted) Navigator.of(context).pop(result);
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(strings.mealPickerTitle)),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(
            maxWidth: AppBreakpoints.contentMax,
          ),
          child: Column(
            children: [
              Padding(
                padding: const EdgeInsets.all(AppSpacing.lg),
                child: OmrTextField(
                  label: strings.mealPickerSearchHint,
                  controller: _query,
                  onChanged: _onChanged,
                  suffixIcon: const Icon(AppIcons.search),
                ),
              ),
              Expanded(child: _body(strings)),
            ],
          ),
        ),
      ),
    );
  }

  Widget _body(AppStrings strings) => switch (_status) {
    _Status.loading => const OmrLoading(),
    _Status.error => OmrErrorPanel(
      message: strings.foodFailureText(_failure!),
      networkKind: _failure!.networkKind,
      onRetry: _load,
    ),
    _Status.ready =>
      _foods.isEmpty
          ? OmrEmptyPanel(
              icon: AppIcons.searchOff,
              title: strings.mealPickerEmptyTitle,
              subtitle: strings.mealPickerEmptyBody,
            )
          : ListView.separated(
              padding: const EdgeInsetsDirectional.fromSTEB(
                AppSpacing.lg,
                0,
                AppSpacing.lg,
                AppSpacing.xl,
              ),
              itemCount: _foods.length + ((_last?.hasMore ?? false) ? 1 : 0),
              separatorBuilder: (_, _) => const SizedBox(height: AppSpacing.sm),
              itemBuilder: (_, i) {
                if (i >= _foods.length) {
                  return OmrButton(
                    variant: OmrButtonVariant.secondary,
                    label: strings.mealPickerLoadMore,
                    onPressed: _loadingMore ? null : _loadMore,
                  );
                }
                return PickerFoodRow(
                  food: _foods[i],
                  onTap: () => _select(_foods[i]),
                );
              },
            ),
  };
}

/// Result row: localized name, kcal per 100 g and the "recently used" badge.
class PickerFoodRow extends StatelessWidget {
  const PickerFoodRow({required this.food, required this.onTap, super.key});

  final PickerFood food;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final name = food.name(strings.localeName);
    final kcal = strings.foodPer100(formatKcal(strings, food.kcalPer100g));
    return Semantics(
      button: true,
      label: '$name, $kcal',
      excludeSemantics: true,
      child: OmrCard(
        onTap: onTap,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(name, style: AppText.body),
            const SizedBox(height: AppSpacing.xs),
            Wrap(
              spacing: AppSpacing.sm,
              runSpacing: AppSpacing.xs,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                Text(kcal, style: AppText.secondary),
                if (food.recentlyUsed)
                  Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      const Icon(
                        AppIcons.history,
                        size: AppIconSizes.sm,
                        color: AppColors.gold,
                      ),
                      const SizedBox(width: AppSpacing.xs),
                      Text(
                        strings.mealPickerRecentlyUsed,
                        style: AppText.caption,
                      ),
                    ],
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

/// Portion/grams choice with a live, clearly labelled estimate.
class FoodAmountPicker extends StatefulWidget {
  const FoodAmountPicker({required this.food, super.key});

  final PickerFood food;

  @override
  State<FoodAmountPicker> createState() => _FoodAmountPickerState();
}

class _FoodAmountPickerState extends State<FoodAmountPicker> {
  /// Null = grams.
  PickerPortion? _portion;
  late final TextEditingController _amount;
  bool _submitted = false;

  @override
  void initState() {
    super.initState();
    _portion = widget.food.defaultPortion;
    _amount = TextEditingController(text: _portion == null ? '100' : '1');
  }

  @override
  void dispose() {
    _amount.dispose();
    super.dispose();
  }

  double? get _value {
    final v = parseDraftNumber(_amount.text);
    return v != null && v > 0 ? v : null;
  }

  PickerEstimate? get _estimate {
    final v = _value;
    if (v == null) return null;
    final p = _portion;
    return p == null
        ? widget.food.estimateForGrams(v)
        : widget.food.estimateForPortion(p, v);
  }

  void _choose(PickerPortion? portion) {
    setState(() {
      _portion = portion;
      _amount.text = portion == null ? '100' : '1';
    });
  }

  void _submit() {
    final estimate = _estimate;
    if (estimate == null) {
      setState(() => _submitted = true);
      return;
    }
    Navigator.of(context).pop(
      FoodPickerResult(
        food: widget.food,
        portion: _portion,
        amount: _value!,
        estimate: estimate,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final estimate = _estimate;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(widget.food.name(locale), style: AppText.body),
        const SizedBox(height: AppSpacing.md),
        Text(strings.mealPickerPortionLabel, style: AppText.caption),
        const SizedBox(height: AppSpacing.xs),
        Wrap(
          spacing: AppSpacing.sm,
          runSpacing: AppSpacing.sm,
          children: [
            for (final p in widget.food.portions)
              ChoiceChip(
                key: ValueKey('portion-${p.id}'),
                label: Text(
                  '${p.name(locale)} (${formatGrams(strings, p.grams)})',
                ),
                selected: _portion?.id == p.id,
                onSelected: (_) => _choose(p),
              ),
            ChoiceChip(
              key: const ValueKey('portion-grams'),
              label: Text(strings.mealPickerGramsOption),
              selected: _portion == null,
              onSelected: (_) => _choose(null),
            ),
          ],
        ),
        const SizedBox(height: AppSpacing.md),
        OmrTextField(
          key: const ValueKey('picker-amount'),
          label: _portion == null
              ? strings.mealPickerGramsField
              : strings.mealPickerPortionCount,
          controller: _amount,
          keyboardType: const TextInputType.numberWithOptions(decimal: true),
          onChanged: (_) => setState(() {}),
        ),
        if (_submitted && estimate == null)
          Padding(
            padding: const EdgeInsets.only(top: AppSpacing.xs),
            child: Text(
              strings.mealPickerInvalidAmount,
              style: AppText.caption.copyWith(color: AppColors.danger),
            ),
          ),
        const SizedBox(height: AppSpacing.md),
        EstimateCard(estimate: estimate),
        const SizedBox(height: AppSpacing.md),
        OmrButton(label: strings.mealPickerAdd, onPressed: _submit),
      ],
    );
  }
}

/// Estimate block, always labelled as an estimate.
class EstimateCard extends StatelessWidget {
  const EstimateCard({required this.estimate, super.key});

  final PickerEstimate? estimate;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final e = estimate;
    return OmrCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(strings.mealPickerEstimateTitle, style: AppText.caption),
          const SizedBox(height: AppSpacing.xs),
          if (e == null)
            Text('—', style: AppText.body)
          else ...[
            Text(
              '${formatKcal(strings, e.kcal)} · ${formatGrams(strings, e.grams)}',
              key: const ValueKey('picker-estimate-kcal'),
              style: AppText.body,
            ),
            const SizedBox(height: AppSpacing.xs),
            Text(
              '${strings.nutritionProteinShort} ${formatGrams(strings, e.proteinG)}'
              '  ${strings.nutritionCarbsShort} ${formatGrams(strings, e.carbsG)}'
              '  ${strings.nutritionFatShort} ${formatGrams(strings, e.fatG)}',
              key: const ValueKey('picker-estimate-macros'),
              style: AppText.secondary,
            ),
          ],
          const SizedBox(height: AppSpacing.xs),
          Text(strings.mealPickerEstimateNote, style: AppText.caption),
        ],
      ),
    );
  }
}
