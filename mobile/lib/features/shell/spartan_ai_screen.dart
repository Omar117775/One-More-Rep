import 'package:flutter/material.dart';

import '../../components/states.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../design/app_icons.dart';
import '../../design/motion/app_motion.dart';
import '../../design/tokens.dart';
import '../../localization/ai_strings.dart';
import '../../localization/app_strings.dart';
import '../../localization/count_strings.dart';
import '../../localization/offline_strings.dart';
import '../nutrition/nutrition_detail_screen.dart';
import '../programs/program_detail_screen.dart';
import '../spartan_ai/ai_chat_widgets.dart';
import '../spartan_ai/ai_models.dart';
import '../spartan_ai/ai_plan_widgets.dart';
import '../spartan_ai/ai_sheets.dart';
import '../spartan_ai/ai_view_model.dart';
import '../train/workout_path.dart';
import 'shell_tabs.dart';

/// Spartan AI tab: a real chat with the backend assistant. Never fabricates
/// answers; when the provider is not configured it says so.
///
/// [active] defers the first network call until the tab is shown (the shell
/// keeps every tab alive). [onNavigate] switches shell tabs after a plan is
/// saved.
class SpartanAiScreen extends StatefulWidget {
  const SpartanAiScreen({this.active = true, this.onNavigate, super.key});

  final bool active;
  final ValueChanged<int>? onNavigate;

  @override
  State<SpartanAiScreen> createState() => _SpartanAiScreenState();
}

class _SpartanAiScreenState extends State<SpartanAiScreen> {
  SpartanAiViewModel? _viewModel;
  final ScrollController _scroll = ScrollController();
  AiIntent _intent = AiIntent.chat;
  bool _started = false;
  int _shownCount = 0;
  bool _shownPending = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_viewModel == null) {
      final controller = AppScope.of(context);
      _viewModel = SpartanAiViewModel(
        repository: controller.ai,
        contextStore: controller.aiContext,
        planRequestStore: controller.aiPlanRequests,
      )..addListener(_onChanged);
    }
    _startIfActive();
  }

  @override
  void didUpdateWidget(SpartanAiScreen oldWidget) {
    super.didUpdateWidget(oldWidget);
    _startIfActive();
  }

  void _startIfActive() {
    if (_started || !widget.active) return;
    _started = true;
    _viewModel!.bootstrap();
  }

  @override
  void dispose() {
    _viewModel?.removeListener(_onChanged);
    _viewModel?.dispose();
    _scroll.dispose();
    super.dispose();
  }

  /// Keeps the newest message in view.
  void _onChanged() {
    final vm = _viewModel!;
    final changed =
        vm.entries.length != _shownCount || vm.pending != _shownPending;
    _shownCount = vm.entries.length;
    _shownPending = vm.pending;
    if (!changed) return;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted || !_scroll.hasClients) return;
      final end = _scroll.position.maxScrollExtent;
      final duration = AppMotion.resolve(context, AppDurations.fast);
      if (duration == Duration.zero) {
        _scroll.jumpTo(end);
      } else {
        _scroll.animateTo(end, duration: duration, curve: Curves.easeOut);
      }
    });
  }

  void _send(String text) {
    final intent = _intent;
    setState(() => _intent = AiIntent.chat);
    _viewModel!.send(text, intent: intent);
  }

  void _sendSuggestion(AiSuggestion suggestion) {
    final strings = AppStrings.of(context);
    _viewModel!.send(
      suggestion.textFor(strings.localeName),
      intent: suggestion.intent,
    );
  }

  Future<void> _editContext() async {
    final vm = _viewModel!;
    final result = await showAiContextSheet(context, vm.context);
    if (result != null) await vm.setContext(result);
  }

  Future<void> _chooseWorkout(AiMessage message) async {
    final plan = message.workout;
    if (plan == null) return;
    final strings = AppStrings.of(context);
    final confirmed = await showAiConfirmSheet(
      context,
      title: strings.aiConfirmWorkoutTitle,
      body: strings.aiConfirmWorkoutBody,
      summary: [
        plan.name,
        '${strings.countDays(plan.days.length)}  •  '
            '${strings.countExercises(plan.exerciseCount)}',
      ],
    );
    if (!confirmed || !mounted) return;
    final result = await _viewModel!.adoptWorkout(message);
    if (result == null || !mounted) return;

    final controller = AppScope.of(context);
    showOmrSuccess(
      ScaffoldMessenger.of(context),
      result.alreadySaved ? strings.aiAlreadySaved : strings.aiWorkoutSaved,
    );
    await controller.workoutPathStore.write(WorkoutPath.personal);
    controller.workoutPlansChanged();
    widget.onNavigate?.call(AppTab.workout.index);

    // Prefer the catalog entry: it carries the self-assignment used to start
    // sessions. The adopt response is the fallback.
    var program = result.plan;
    try {
      final catalog = await controller.programs.programs();
      for (final candidate in catalog.all) {
        if ('${candidate.id}' == '${program.id}') {
          program = candidate;
          break;
        }
      }
    } catch (_) {
      // The saved plan is still shown from the adopt response.
    }
    if (!mounted) return;
    await ProgramDetailScreen.push(
      context,
      program: program,
      repository: controller.programs,
    );
  }

  Future<void> _addNutrition(AiMessage message) async {
    final plan = message.nutrition;
    if (plan == null) return;
    final strings = AppStrings.of(context);
    final confirmed = await showAiConfirmSheet(
      context,
      title: strings.aiConfirmNutritionTitle,
      body: strings.aiConfirmNutritionBody,
      summary: [plan.name, formatKcalLine(strings, plan)],
    );
    if (!confirmed || !mounted) return;
    final result = await _viewModel!.adoptNutrition(message);
    if (result == null || !mounted) return;

    final controller = AppScope.of(context);
    showOmrSuccess(
      ScaffoldMessenger.of(context),
      result.alreadySaved ? strings.aiAlreadySaved : strings.aiNutritionSaved,
    );
    controller.nutritionPlansChanged();
    widget.onNavigate?.call(AppTab.nutrition.index);
    await NutritionPlanDetailScreen.push(
      context,
      plan: result.plan,
      repository: controller.nutrition,
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final vm = _viewModel!;
    return ListenableBuilder(
      listenable: Listenable.merge([vm, AppScope.of(context).connectivity]),
      builder: (context, _) {
        final ready = _started && vm.status == AiLoadStatus.ready;
        return Scaffold(
          appBar: AppBar(
            titleSpacing: AppSpacing.md,
            title: const AiIdentityHeader(),
            actions: [
              if (ready && vm.entries.isNotEmpty)
                IconButton(
                  key: const ValueKey('ai-new'),
                  tooltip: strings.aiNewConversation,
                  icon: const Icon(AppIcons.add),
                  onPressed: vm.pending ? null : vm.startNew,
                ),
              if (ready && !vm.activationRequired)
                IconButton(
                  key: const ValueKey('ai-history'),
                  tooltip: strings.aiHistoryTooltip,
                  icon: const Icon(AppIcons.history),
                  onPressed: () => showAiHistorySheet(context, vm),
                ),
            ],
          ),
          body: _body(context, vm, ready),
        );
      },
    );
  }

  Widget _body(BuildContext context, SpartanAiViewModel vm, bool ready) {
    final strings = AppStrings.of(context);
    // Not shown yet: stay inert (no skeleton animation behind other tabs).
    if (!_started) return const SizedBox.shrink();
    // AI runs on the server only: offline it says so (the chat is kept).
    if (AppScope.of(context).isKnownOffline) {
      final offline = OfflineStrings.of(context);
      return OmrEmptyPanel(
        key: const ValueKey('ai-needs-internet'),
        icon: AppIcons.offline,
        title: offline.aiNeedsInternetTitle,
        subtitle: offline.aiNeedsInternetBody,
      );
    }
    if (vm.status == AiLoadStatus.loading) return const OmrSkeletonList();
    if (vm.status == AiLoadStatus.error) {
      final failure = vm.bootstrapFailure;
      return OmrErrorPanel(
        message: failure == null
            ? strings.errorGeneric
            : strings.aiFailureText(failure),
        networkKind: failure?.networkKind,
        onRetry: vm.bootstrap,
      );
    }
    if (vm.activationRequired && vm.entries.isEmpty) {
      return const Center(
        child: Padding(
          padding: EdgeInsets.all(AppSpacing.lg),
          child: AiActivationPanel(),
        ),
      );
    }
    if (!vm.available && vm.entries.isEmpty) {
      return AiNotConnectedPanel(onCheckAgain: vm.bootstrap);
    }

    final entries = vm.entries;
    return Column(
      children: [
        Expanded(
          child: entries.isEmpty && !vm.drafting
              ? AiEmptyState(
                  suggestions: vm.suggestions,
                  enabled: !vm.pending,
                  onSuggestion: _sendSuggestion,
                )
              : Center(
                  child: ConstrainedBox(
                    constraints: const BoxConstraints(
                      maxWidth: AppBreakpoints.contentMax,
                    ),
                    child: ListView.separated(
                      controller: _scroll,
                      padding: const EdgeInsets.all(AppSpacing.md),
                      itemCount:
                          entries.length +
                          (vm.pending || vm.planFailure != null ? 1 : 0),
                      separatorBuilder: (_, _) =>
                          const SizedBox(height: AppSpacing.sm),
                      itemBuilder: (context, index) {
                        if (index == entries.length) {
                          if (vm.drafting) {
                            return AiDraftingBubble(
                              cancelling: vm.cancelling,
                              stalled: vm.pollingStalled,
                              failure: vm.planFailure,
                              onCancel: vm.cancelPlan,
                              onRetry: vm.retryPolling,
                            );
                          }
                          if (vm.pending) return const AiTypingIndicator();
                          return AiFailureFooter(
                            failure: vm.planFailure!,
                            onRetry: null,
                            allowRetry: false,
                          );
                        }
                        return _entry(vm, entries[index]);
                      },
                    ),
                  ),
                ),
        ),
        AiComposer(
          pending: vm.pending,
          intent: _intent,
          hasContext: !vm.context.isEmpty,
          onIntentChanged: (value) => setState(() => _intent = value),
          onContext: _editContext,
          onSend: _send,
        ),
      ],
    );
  }

  Widget _entry(SpartanAiViewModel vm, ChatEntry entry) {
    final message = entry.message;
    Widget? footer;
    if (entry.status == ChatEntryStatus.failed && entry.failure != null) {
      footer = AiFailureFooter(
        failure: entry.failure!,
        onRetry: vm.pending ? null : () => vm.retry(entry),
      );
    } else if (message != null && message.workout != null) {
      footer = AiWorkoutPlanCard(
        plan: message.workout!,
        state: vm.adoptionOf(message, AiPlanType.workout),
        onChoose: () => _chooseWorkout(message),
      );
    } else if (message != null && message.nutrition != null) {
      footer = AiNutritionPlanCard(
        plan: message.nutrition!,
        state: vm.adoptionOf(message, AiPlanType.nutrition),
        onAdd: () => _addNutrition(message),
      );
    }
    return AiBubble(
      key: ValueKey('ai-entry-${entry.localId}'),
      entry: entry,
      footer: footer,
      reported: message != null && vm.isReported(message),
      onReport: message != null && vm.canReport(entry)
          ? () => _report(message)
          : null,
    );
  }

  Future<void> _report(AiMessage message) async {
    final strings = AppStrings.of(context);
    final messenger = ScaffoldMessenger.of(context);
    final sent = await showAiReportSheet(context, _viewModel!, message);
    if (sent == true) showOmrSuccess(messenger, strings.aiReportThanks);
  }
}

/// "2,400 kcal" style one-liner for the nutrition confirmation.
String formatKcalLine(AppStrings strings, AiNutritionPlan plan) => withUnit(
  formatInteger(plan.dailyKcal.round(), locale: strings.localeName),
  strings.unitKcal,
);
