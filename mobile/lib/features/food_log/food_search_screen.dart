import 'dart:async';

import 'package:flutter/material.dart';

import '../../components/common.dart';
import '../../components/states.dart';
import '../../core/app_scope.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/food_log_strings.dart';
import '../nutrition/nutrition_ui.dart';
import 'food_amount_sheet.dart';
import 'food_log_failure.dart';
import 'food_log_models.dart';
import 'food_log_repository.dart';
import 'food_log_widgets.dart';

/// Debounce between typing and the search request.
const foodSearchDebounce = Duration(milliseconds: 350);

/// Minimum characters the backend accepts for `q`.
const foodSearchMinChars = 2;

/// Manual food search. Pops `true` after a food was saved.
class FoodSearchScreen extends StatefulWidget {
  const FoodSearchScreen({
    required this.date,
    this.repository,
    this.initialMeal = FoodMeal.breakfast,
    super.key,
  });

  final DateTime date;
  final FoodLogRepository? repository;
  final FoodMeal initialMeal;

  static Future<bool?> push(
    BuildContext context, {
    required DateTime date,
    FoodLogRepository? repository,
    FoodMeal initialMeal = FoodMeal.breakfast,
  }) => Navigator.of(context).push<bool>(
    MaterialPageRoute(
      builder: (_) => FoodSearchScreen(
        date: date,
        repository: repository,
        initialMeal: initialMeal,
      ),
    ),
  );

  @override
  State<FoodSearchScreen> createState() => _FoodSearchScreenState();
}

enum _SearchStatus { idle, loading, ready, error }

class _FoodSearchScreenState extends State<FoodSearchScreen> {
  late FoodLogRepository _repository;
  bool _ready = false;
  final _query = TextEditingController();
  Timer? _debounce;
  int _seq = 0;
  _SearchStatus _status = _SearchStatus.idle;
  List<Food> _results = const [];
  FoodLogFailure? _failure;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_ready) {
      _repository = widget.repository ?? AppScope.of(context).foodLog;
      _ready = true;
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
    final q = _query.text.trim();
    if (q.length < foodSearchMinChars) {
      _seq++;
      setState(() => _status = _SearchStatus.idle);
      return;
    }
    _debounce = Timer(foodSearchDebounce, _search);
  }

  Future<void> _search() async {
    final q = _query.text.trim();
    if (q.length < foodSearchMinChars) return;
    final seq = ++_seq;
    setState(() => _status = _SearchStatus.loading);
    try {
      final locale = AppStrings.of(context).localeName;
      final results = await _repository.searchFoods(q, locale: locale);
      if (!mounted || seq != _seq) return;
      setState(() {
        _results = results;
        _status = _SearchStatus.ready;
      });
    } catch (error) {
      if (!mounted || seq != _seq) return;
      setState(() {
        _failure = FoodLogFailure.from(error);
        _status = _SearchStatus.error;
      });
    }
  }

  Future<void> _pick(Food food) async {
    final strings = AppStrings.of(context);
    final saved = await showFoodAmountSheet(
      context,
      title: strings.foodLogAddFood,
      initialMeal: widget.initialMeal,
      food: food,
      onSubmit: (meal, amount, clientEntryId) async {
        try {
          await _repository.add(
            foodId: food.id,
            meal: meal,
            amount: amount,
            clientEntryId: clientEntryId,
            date: widget.date,
          );
          return null;
        } catch (error) {
          return FoodLogFailure.from(error);
        }
      },
    );
    if (saved == true && mounted) Navigator.of(context).pop(true);
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(strings.foodSearchTitle)),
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
                  label: strings.foodSearchHint,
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
    _SearchStatus.idle => Padding(
      padding: const EdgeInsets.all(AppSpacing.lg),
      child: Text(strings.foodSearchMin, style: AppText.secondary),
    ),
    _SearchStatus.loading => const OmrLoading(),
    _SearchStatus.error =>
      _failure!.isFeatureRequired
          ? Padding(
              padding: const EdgeInsets.all(AppSpacing.lg),
              child: FoodFailureView(failure: _failure!),
            )
          : OmrErrorPanel(
              message: strings.foodFailureText(_failure!),
              networkKind: _failure!.networkKind,
              onRetry: _search,
            ),
    _SearchStatus.ready =>
      _results.isEmpty
          ? OmrEmptyPanel(
              icon: AppIcons.searchOff,
              title: strings.foodSearchNone,
              subtitle: strings.foodSearchNoneSub,
            )
          : ListView.separated(
              padding: const EdgeInsetsDirectional.fromSTEB(
                AppSpacing.lg,
                0,
                AppSpacing.lg,
                AppSpacing.xl,
              ),
              itemCount: _results.length,
              separatorBuilder: (_, _) => const SizedBox(height: AppSpacing.sm),
              itemBuilder: (_, i) => FoodResultRow(
                food: _results[i],
                onTap: () => _pick(_results[i]),
              ),
            ),
  };
}

/// Search result: name, per-100 g kcal, quality badge and source.
class FoodResultRow extends StatelessWidget {
  const FoodResultRow({required this.food, required this.onTap, super.key});

  final Food food;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final kcal = formatKcal(strings, food.per100g.kcal);
    final source = food.source.type;
    return Semantics(
      button: true,
      label: '${food.name(locale)}, ${strings.foodPer100(kcal)}',
      excludeSemantics: true,
      child: OmrCard(
        onTap: onTap,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(food.name(locale), style: AppText.body),
            if (food.brand != null || food.categoryLabel(locale) != null) ...[
              const SizedBox(height: AppSpacing.hairline),
              Text(
                [
                  if (food.brand != null) food.brand!,
                  ?food.categoryLabel(locale),
                ].join(' · '),
                style: AppText.secondary,
              ),
            ],
            const SizedBox(height: AppSpacing.xs),
            Wrap(
              spacing: AppSpacing.xs,
              runSpacing: AppSpacing.xs,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                Text(strings.foodPer100(kcal), style: AppText.secondary),
                FoodQualityBadge(
                  reviewed: food.reviewed,
                  quality: food.dataQuality,
                ),
                if (source != null)
                  Text(strings.foodSource(source), style: AppText.secondary),
              ],
            ),
          ],
        ),
      ),
    );
  }
}
