import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/states.dart';
import '../../core/app_scope.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/food_log_strings.dart';
import 'food_ai_view_model.dart';
import 'food_log_failure.dart';
import 'food_log_models.dart';
import 'food_log_repository.dart';
import 'food_log_widgets.dart';

/// How the add-food flow ended.
enum FoodAddOutcome { saved, manual }

/// "Describe with Spartan AI": text -> parsed preview -> confirm. Nothing is
/// saved until the user confirms; nutrition values come from the backend.
class FoodAiScreen extends StatefulWidget {
  const FoodAiScreen({
    required this.date,
    this.repository,
    this.initialMeal = FoodMeal.breakfast,
    super.key,
  });

  final DateTime date;
  final FoodLogRepository? repository;
  final FoodMeal initialMeal;

  static Future<FoodAddOutcome?> push(
    BuildContext context, {
    required DateTime date,
    FoodLogRepository? repository,
    FoodMeal initialMeal = FoodMeal.breakfast,
  }) => Navigator.of(context).push<FoodAddOutcome>(
    MaterialPageRoute(
      builder: (_) => FoodAiScreen(
        date: date,
        repository: repository,
        initialMeal: initialMeal,
      ),
    ),
  );

  @override
  State<FoodAiScreen> createState() => _FoodAiScreenState();
}

class _FoodAiScreenState extends State<FoodAiScreen> {
  FoodAiViewModel? _viewModel;
  final _text = TextEditingController();

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _viewModel ??= FoodAiViewModel(
      repository: widget.repository ?? AppScope.of(context).foodLog,
      date: widget.date,
      locale: AppStrings.of(context).localeName,
      meal: widget.initialMeal,
    );
  }

  @override
  void dispose() {
    _text.dispose();
    _viewModel?.dispose();
    super.dispose();
  }

  Future<void> _confirm() async {
    final ok = await _viewModel!.confirm();
    if (ok && mounted) Navigator.of(context).pop(FoodAddOutcome.saved);
  }

  void _manual() => Navigator.of(context).pop(FoodAddOutcome.manual);

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final vm = _viewModel!;
    return Scaffold(
      appBar: AppBar(title: Text(strings.foodAiTitle)),
      body: ListenableBuilder(
        listenable: vm,
        builder: (context, _) => Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(
              maxWidth: AppBreakpoints.contentMax,
            ),
            child: switch (vm.phase) {
              FoodAiPhase.parsing => OmrLoading(label: strings.loadingLabel),
              FoodAiPhase.preview ||
              FoodAiPhase.saving ||
              FoodAiPhase.saved => _preview(strings, vm),
              FoodAiPhase.input => _input(strings, vm),
            },
          ),
        ),
      ),
    );
  }

  Widget _input(AppStrings strings, FoodAiViewModel vm) {
    final failure = vm.failure;
    final length = _text.text.trim().length;
    return ListView(
      padding: const EdgeInsets.all(AppSpacing.lg),
      children: [
        TextField(
          controller: _text,
          minLines: 3,
          maxLines: 6,
          maxLength: 500,
          textInputAction: TextInputAction.newline,
          onChanged: (_) => setState(() {}),
          decoration: InputDecoration(
            labelText: strings.foodAiTitle,
            hintText: strings.foodAiHint,
          ),
        ),
        const SizedBox(height: AppSpacing.sm),
        MealChips(selected: vm.meal, onSelected: vm.setMeal),
        const SizedBox(height: AppSpacing.md),
        OmrButton(
          label: strings.foodAiAnalyze,
          icon: AppIcons.sparkle,
          onPressed: length >= 2 ? () => vm.describe(_text.text) : null,
        ),
        if (failure != null) ...[
          const SizedBox(height: AppSpacing.lg),
          _FailureCard(failure: failure, vm: vm, onManual: _manual),
        ],
        const SizedBox(height: AppSpacing.md),
        Text(strings.foodAiDisclaimer, style: AppText.secondary),
      ],
    );
  }

  Widget _preview(AppStrings strings, FoodAiViewModel vm) {
    final parse = vm.parse!;
    final saving = vm.phase == FoodAiPhase.saving;
    // D31: the server's meal total covers only the lines it resolved, so it is
    // shown (with a heading) only when every line is resolved and unedited;
    // otherwise it read as the values of the last, still unresolved line.
    final showTotals =
        parse.totalsPreview != null &&
        !vm.anyModified &&
        vm.lines.every((l) => l.valid);
    return ListView(
      padding: const EdgeInsets.all(AppSpacing.lg),
      children: [
        OmrCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  const Icon(
                    AppIcons.sparkle,
                    size: AppIconSizes.sm,
                    color: AppColors.silver,
                  ),
                  const SizedBox(width: AppSpacing.xs),
                  Expanded(
                    child: Text(strings.foodAiDisclaimer, style: AppText.body),
                  ),
                ],
              ),
              if ((parse.disclaimer ?? '').isNotEmpty) ...[
                const SizedBox(height: AppSpacing.xs),
                Text(parse.disclaimer!, style: AppText.secondary),
              ],
              const SizedBox(height: AppSpacing.xs),
              Text(strings.foodAiNotSaved, style: AppText.secondary),
            ],
          ),
        ),
        if (parse.questions.isNotEmpty) ...[
          const SizedBox(height: AppSpacing.md),
          Text(strings.foodAiQuestions, style: AppText.caption),
          const SizedBox(height: AppSpacing.xs),
          for (final q in parse.questions) Text(q, style: AppText.body),
        ],
        const SizedBox(height: AppSpacing.md),
        if (vm.lines.isEmpty)
          Text(strings.foodAiNoItems, style: AppText.secondary)
        else
          for (final line in vm.lines)
            Padding(
              padding: const EdgeInsets.only(bottom: AppSpacing.md),
              child: _LineCard(key: ValueKey(line), line: line, vm: vm),
            ),
        if (showTotals) ...[
          Text(
            strings.foodAiMealTotal,
            key: const ValueKey('food-ai-meal-total'),
            style: AppText.caption,
          ),
          const SizedBox(height: AppSpacing.xs),
          FoodPreviewChips(preview: parse.totalsPreview!),
        ],
        const SizedBox(height: AppSpacing.md),
        Text(strings.foodMealLabelTitle, style: AppText.caption),
        const SizedBox(height: AppSpacing.xs),
        MealChips(selected: vm.meal, onSelected: vm.setMeal),
        if (vm.failure != null) ...[
          const SizedBox(height: AppSpacing.md),
          _FailureCard(failure: vm.failure!, vm: vm, onManual: _manual),
        ],
        const SizedBox(height: AppSpacing.lg),
        OmrButton(
          label: strings.foodAiConfirm,
          icon: AppIcons.check,
          loading: saving,
          onPressed: vm.canConfirm ? _confirm : null,
        ),
      ],
    );
  }
}

/// AI failure with the right recovery: retry (respecting Retry-After) where it
/// can help, and always a way to add food manually.
class _FailureCard extends StatelessWidget {
  const _FailureCard({
    required this.failure,
    required this.vm,
    required this.onManual,
  });

  final FoodLogFailure failure;
  final FoodAiViewModel vm;
  final VoidCallback onManual;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    if (failure.isFeatureRequired) {
      return FoodFailureView(failure: failure);
    }
    final canRetry = switch (failure.kind) {
      FoodLogFailureKind.aiTimeout ||
      FoodLogFailureKind.busy ||
      FoodLogFailureKind.aiInvalidOutput => true,
      _ => false,
    };
    return OmrCard(
      key: const ValueKey('food-ai-failure'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          FoodFailureView(failure: failure),
          const SizedBox(height: AppSpacing.md),
          if (canRetry && vm.phase == FoodAiPhase.input) ...[
            OmrButton(
              label: vm.retryRemaining > 0
                  ? strings.foodRetryIn(vm.retryRemaining)
                  : strings.retry,
              variant: OmrButtonVariant.secondary,
              onPressed: vm.canRetry ? vm.retry : null,
            ),
            const SizedBox(height: AppSpacing.xs),
          ],
          OmrButton(
            label: strings.foodAiSearchManually,
            icon: AppIcons.search,
            variant: canRetry
                ? OmrButtonVariant.ghost
                : OmrButtonVariant.primary,
            onPressed: onManual,
          ),
        ],
      ),
    );
  }
}

class _LineCard extends StatelessWidget {
  const _LineCard({required this.line, required this.vm, super.key});

  final FoodAiLine line;
  final FoodAiViewModel vm;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final item = line.item;
    final needsFood = line.foodId == null;
    final amountMissing = line.amount == null;
    final portionName = item.portionName(locale);
    return OmrCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  line.foodName ?? item.foodText,
                  style: AppText.body,
                ),
              ),
              if (!line.foodChanged && item.match != null)
                FoodQualityBadge(
                  reviewed: item.match!.reviewed,
                  quality: item.match!.dataQuality,
                ),
              IconButton(
                tooltip: strings.foodAiRemoveLine,
                icon: const Icon(AppIcons.trash),
                onPressed: () => vm.removeLine(line),
              ),
            ],
          ),
          if (needsFood || item.candidates.length > 1) ...[
            if (needsFood) ...[
              Text(strings.foodAiChooseFood, style: AppText.caption),
              const SizedBox(height: AppSpacing.xs),
            ],
            Wrap(
              spacing: AppSpacing.xs,
              runSpacing: AppSpacing.xs,
              children: [
                for (final c in item.candidates)
                  ChoiceChip(
                    // O11: the theme's selected tint is subtle; a checkmark
                    // makes the chosen food unmistakable.
                    showCheckmark: true,
                    label: Text(c.name(locale)),
                    selected: line.foodId == c.foodId,
                    onSelected: (_) => vm.chooseFood(line, c),
                  ),
              ],
            ),
            const SizedBox(height: AppSpacing.sm),
          ],
          if (line.portionAvailable) ...[
            Wrap(
              spacing: AppSpacing.xs,
              children: [
                ChoiceChip(
                  label: Text(portionName ?? strings.foodPortionLabel),
                  selected: line.portionMode,
                  onSelected: (_) => vm.setPortionMode(line, true),
                ),
                ChoiceChip(
                  label: Text(strings.foodGramsLabel),
                  selected: !line.portionMode,
                  onSelected: (_) => vm.setPortionMode(line, false),
                ),
              ],
            ),
            const SizedBox(height: AppSpacing.sm),
          ],
          OmrTextField(
            label: line.portionMode
                ? strings.foodCountLabel
                : strings.foodGramsLabel,
            controller: line.amountText,
            keyboardType: const TextInputType.numberWithOptions(decimal: true),
            onChanged: (_) => vm.touch(),
          ),
          if (amountMissing) ...[
            const SizedBox(height: AppSpacing.xs),
            Text(
              item.needsQuantity
                  ? strings.foodAiQuantityNeeded
                  : strings.foodAiPortionNeeded,
              style: AppText.secondary.copyWith(color: AppColors.warning),
            ),
          ],
          if (!line.modified && item.preview != null) ...[
            const SizedBox(height: AppSpacing.sm),
            FoodPreviewChips(preview: item.preview!),
          ],
        ],
      ),
    );
  }
}
