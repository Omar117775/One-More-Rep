import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/subscription_required.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../design/app_icons.dart';
import '../../design/brand/spartan_emblem.dart';
import '../../design/motion/app_motion.dart';
import '../../design/tokens.dart';
import '../../localization/ai_strings.dart';
import '../../localization/app_strings.dart';
import 'ai_failure.dart';
import 'ai_grounding_widgets.dart';
import 'ai_models.dart';
import 'ai_source_widgets.dart';
import 'ai_view_model.dart';

final _arabicLetters = RegExp(r'[؀-ۿ]');

/// Direction for free text that may differ from the UI language.
TextDirection textDirectionFor(String text, {String? language}) {
  if (language == 'ar') return TextDirection.rtl;
  if (language == 'en') return TextDirection.ltr;
  return _arabicLetters.hasMatch(text) ? TextDirection.rtl : TextDirection.ltr;
}

/// App bar title: emblem plus "Spartan AI" and a one-line role.
class AiIdentityHeader extends StatelessWidget {
  const AiIdentityHeader({super.key});

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        const SpartanEmblem(size: 32, emphasis: 0.6),
        const SizedBox(width: AppSpacing.sm),
        Flexible(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(
                strings.navSpartanAi,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: AppText.title,
              ),
              Text(
                strings.aiSubtitle,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: AppText.caption,
              ),
            ],
          ),
        ),
      ],
    );
  }
}

/// One message bubble. User: graphite with silver text. Assistant: deep
/// surface with a subtle antique-gold edge. Refusal: warning edge and icon.
class AiBubble extends StatelessWidget {
  const AiBubble({
    required this.entry,
    this.footer,
    this.onReport,
    this.reported = false,
    super.key,
  });

  final ChatEntry entry;

  /// Opens the report sheet; null hides the action (user bubbles, messages
  /// the server does not know).
  final VoidCallback? onReport;

  /// This response was already reported (flag shown filled, tap disabled).
  final bool reported;

  /// Plan card or failure area rendered under the text, inside the column.
  final Widget? footer;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final message = entry.message;
    final isUser = entry.role == AiRole.user;
    final refusal = message?.isRefusal ?? false;
    final failed = entry.status == ChatEntryStatus.failed;

    final Color fill = isUser ? AppColors.surfaceLight : AppColors.surface;
    final Color edge = failed
        ? AppColors.danger.withValues(alpha: 0.6)
        : refusal
        ? AppColors.warning.withValues(alpha: 0.55)
        : isUser
        ? AppColors.borderStrong
        : AppColors.goldDim.withValues(alpha: 0.7);

    final direction = textDirectionFor(
      entry.content,
      language: message?.language,
    );

    final bubble = DecoratedBox(
      decoration: BoxDecoration(
        color: fill,
        borderRadius: BorderRadiusDirectional.only(
          topStart: const Radius.circular(AppRadii.lg),
          topEnd: const Radius.circular(AppRadii.lg),
          bottomStart: Radius.circular(isUser ? AppRadii.lg : AppRadii.xs),
          bottomEnd: Radius.circular(isUser ? AppRadii.xs : AppRadii.lg),
        ),
        border: Border.all(color: edge),
      ),
      child: Padding(
        padding: const EdgeInsets.symmetric(
          horizontal: AppSpacing.md,
          vertical: AppSpacing.sm,
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          children: [
            if (refusal) ...[
              Row(
                children: [
                  const Icon(
                    AppIcons.shield,
                    size: AppIconSizes.xs,
                    color: AppColors.warning,
                  ),
                  const SizedBox(width: AppSpacing.xs),
                  Expanded(
                    child: Text(
                      strings.aiRefusalLabel,
                      style: AppText.microLabel.copyWith(
                        color: AppColors.warning,
                      ),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: AppSpacing.xs),
            ],
            if (entry.content.isNotEmpty)
              SelectableText(
                entry.content,
                textDirection: direction,
                textAlign: TextAlign.start,
                style: AppText.body.copyWith(
                  color: isUser ? AppColors.silverHigh : AppColors.silver,
                ),
              ),
            if (!isUser && message != null)
              AiGroundingSection(grounding: message.grounding),
            if (!isUser && message != null)
              AiKnowledgeSection(message: message),
            if (!isUser && message?.disclaimer != null) ...[
              const SizedBox(height: AppSpacing.xs),
              Text(
                message!.disclaimer!,
                textDirection: textDirectionFor(
                  message.disclaimer!,
                  language: message.language,
                ),
                style: AppText.caption.copyWith(color: AppColors.muted),
              ),
            ],
          ],
        ),
      ),
    );

    return LayoutBuilder(
      builder: (context, constraints) {
        final maxWidth = constraints.maxWidth * (isUser ? 0.86 : 0.94);
        return Align(
          alignment: isUser
              ? AlignmentDirectional.centerEnd
              : AlignmentDirectional.centerStart,
          child: ConstrainedBox(
            constraints: BoxConstraints(maxWidth: maxWidth),
            child: Column(
              crossAxisAlignment: isUser
                  ? CrossAxisAlignment.end
                  : CrossAxisAlignment.start,
              children: [
                Semantics(
                  container: true,
                  label: isUser ? strings.aiYou : strings.navSpartanAi,
                  child: bubble,
                ),
                if (!isUser && onReport != null)
                  Semantics(
                    container: true,
                    label: reported
                        ? strings.aiReportedLabel
                        : strings.aiReportAction,
                    button: !reported,
                    excludeSemantics: true,
                    child: IconButton(
                      key: ValueKey('ai-report-${entry.localId}'),
                      tooltip: reported
                          ? strings.aiReportedLabel
                          : strings.aiReportAction,
                      visualDensity: VisualDensity.compact,
                      iconSize: AppIconSizes.sm,
                      onPressed: reported ? null : onReport,
                      icon: Icon(
                        reported ? AppIcons.flagActive : AppIcons.flag,
                        color: reported ? AppColors.warning : AppColors.muted,
                      ),
                    ),
                  ),
                if (footer != null) ...[
                  const SizedBox(height: AppSpacing.xs),
                  isUser
                      ? footer!
                      : SizedBox(width: double.infinity, child: footer),
                ],
              ],
            ),
          ),
        );
      },
    );
  }
}

/// Three pulsing dots plus a rotating friendly status line ("Reading your
/// plan...") in an assistant-styled bubble. Answers arrive in one response
/// (5-30 s), so this is the only progress signal. The dots are static under
/// reduced motion (no running animation); the status text still rotates.
class AiTypingIndicator extends StatefulWidget {
  const AiTypingIndicator({
    this.stepInterval = const Duration(seconds: 4),
    super.key,
  });

  /// Time each status line stays before the next one.
  final Duration stepInterval;

  @override
  State<AiTypingIndicator> createState() => _AiTypingIndicatorState();
}

class _AiTypingIndicatorState extends State<AiTypingIndicator>
    with SingleTickerProviderStateMixin {
  late final AnimationController _controller = AnimationController(
    vsync: this,
    duration: AppMotion.breathe,
  );
  Timer? _stepTimer;
  int _step = 0;

  @override
  void initState() {
    super.initState();
    _stepTimer = Timer.periodic(widget.stepInterval, (_) {
      if (mounted) setState(() => _step++);
    });
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (AppMotion.reduced(context)) {
      _controller.stop();
    } else if (!_controller.isAnimating) {
      _controller.repeat();
    }
  }

  @override
  void dispose() {
    _stepTimer?.cancel();
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final steps = strings.aiThinkingSteps;
    // Stays on the last line ("Writing your answer...") instead of looping
    // back, so a slow answer never reads as "restarted".
    final status = steps[_step < steps.length ? _step : steps.length - 1];
    return Align(
      alignment: AlignmentDirectional.centerStart,
      child: Semantics(
        liveRegion: true,
        label: '${strings.aiTyping}. $status',
        child: ExcludeSemantics(
          child: DecoratedBox(
            key: const ValueKey('ai-typing'),
            decoration: BoxDecoration(
              color: AppColors.surface,
              borderRadius: BorderRadius.circular(AppRadii.lg),
              border: Border.all(
                color: AppColors.goldDim.withValues(alpha: 0.7),
              ),
            ),
            child: Padding(
              padding: const EdgeInsets.symmetric(
                horizontal: AppSpacing.md,
                vertical: AppSpacing.sm,
              ),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  AnimatedBuilder(
                    animation: _controller,
                    builder: (context, _) => Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        for (var i = 0; i < 3; i++) ...[
                          if (i > 0) const SizedBox(width: AppSpacing.xs),
                          _Dot(opacity: _dotOpacity(i)),
                        ],
                      ],
                    ),
                  ),
                  const SizedBox(width: AppSpacing.sm),
                  Flexible(
                    child: AnimatedSwitcher(
                      duration: AppMotion.reduced(context)
                          ? Duration.zero
                          : AppDurations.fast,
                      child: Text(
                        status,
                        key: ValueKey('ai-thinking-$_step'),
                        style: AppText.secondary,
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }

  double _dotOpacity(int index) {
    if (!_controller.isAnimating) return 0.7;
    final phase = (_controller.value - index * 0.18) % 1.0;
    // Triangle wave 0.3..1.0.
    final wave = phase < 0.5 ? phase * 2 : (1 - phase) * 2;
    return 0.3 + 0.7 * wave;
  }
}

/// "Spartan is drafting your plan…" with Cancel. Plain copy, no progress
/// figures (the backend gives none). While polling is stalled by connection
/// errors the error and a Retry action replace the spinner.
class AiDraftingBubble extends StatelessWidget {
  const AiDraftingBubble({
    required this.onCancel,
    required this.onRetry,
    this.cancelling = false,
    this.stalled = false,
    this.failure,
    super.key,
  });

  final VoidCallback onCancel;
  final VoidCallback onRetry;
  final bool cancelling;
  final bool stalled;
  final AiFailure? failure;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final failure = this.failure;
    return Align(
      alignment: AlignmentDirectional.centerStart,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          DecoratedBox(
            key: const ValueKey('ai-drafting'),
            decoration: BoxDecoration(
              color: AppColors.surface,
              borderRadius: BorderRadius.circular(AppRadii.lg),
              border: Border.all(
                color: AppColors.goldDim.withValues(alpha: 0.7),
              ),
            ),
            child: Padding(
              padding: const EdgeInsets.symmetric(
                horizontal: AppSpacing.md,
                vertical: AppSpacing.sm,
              ),
              child: Semantics(
                liveRegion: true,
                container: true,
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const SizedBox(
                      width: AppIconSizes.sm,
                      height: AppIconSizes.sm,
                      child: CircularProgressIndicator(strokeWidth: 2),
                    ),
                    const SizedBox(width: AppSpacing.sm),
                    Flexible(
                      child: Text(
                        strings.aiDrafting,
                        style: AppText.body.copyWith(color: AppColors.silver),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
          if (failure != null)
            AiFailureFooter(
              failure: failure,
              onRetry: onRetry,
              allowRetry: stalled,
            ),
          TextButton(
            key: const ValueKey('ai-drafting-cancel'),
            onPressed: cancelling ? null : onCancel,
            child: Text(strings.aiDraftingCancel),
          ),
        ],
      ),
    );
  }
}

class _Dot extends StatelessWidget {
  const _Dot({required this.opacity});

  final double opacity;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: AppSpacing.xs,
      height: AppSpacing.xs,
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        color: AppColors.silver.withValues(alpha: opacity),
      ),
    );
  }
}

/// Inline failure under a user bubble: localized reason plus Retry (or the
/// subscription / activation panels when retrying cannot help).
class AiFailureFooter extends StatelessWidget {
  const AiFailureFooter({
    required this.failure,
    required this.onRetry,
    this.allowRetry = true,
    super.key,
  });

  final AiFailure failure;

  /// Null disables Retry (another request is running).
  final VoidCallback? onRetry;

  /// False hides Retry (a failure not tied to a re-sendable message).
  final bool allowRetry;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    if (failure.kind == AiFailureKind.featureRequired) {
      return SubscriptionFeatureRequiredPanel(feature: failure.feature);
    }
    if (failure.kind == AiFailureKind.subscription) {
      return const SubscriptionRequiredPanel();
    }
    if (failure.kind == AiFailureKind.activation) {
      return const AiActivationPanel();
    }
    return Semantics(
      liveRegion: true,
      container: true,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.end,
        children: [
          Row(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Padding(
                padding: EdgeInsets.only(top: AppSpacing.hairline),
                child: Icon(
                  AppIcons.warning,
                  size: AppIconSizes.xs,
                  color: AppColors.danger,
                ),
              ),
              const SizedBox(width: AppSpacing.xs),
              Flexible(
                child: Text(
                  strings.aiFailureText(failure),
                  style: AppText.secondary.copyWith(color: AppColors.danger),
                ),
              ),
            ],
          ),
          if (failure.retryable && allowRetry)
            TextButton.icon(
              onPressed: onRetry,
              icon: const Icon(AppIcons.syncProblem, size: AppIconSizes.sm),
              label: Text(strings.retry),
            ),
        ],
      ),
    );
  }
}

/// Shown when the backend says the account is not activated yet
/// (403 `activation_required`). The button routes through the one central
/// activation handler of the app controller to the activation screen; the
/// backend decides access.
class AiActivationPanel extends StatelessWidget {
  const AiActivationPanel({super.key});

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return OmrCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(
                AppIcons.lock,
                color: AppColors.silver,
                size: AppIconSizes.md,
              ),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: Text(strings.aiActivationTitle, style: AppText.title),
              ),
            ],
          ),
          const SizedBox(height: AppSpacing.xs),
          Text(strings.aiActivationBody, style: AppText.secondary),
          const SizedBox(height: AppSpacing.md),
          SizedBox(
            width: double.infinity,
            child: OutlinedButton(
              onPressed: () => AppScope.of(context).requireActivation(),
              child: Text(strings.aiActivationCta),
            ),
          ),
        ],
      ),
    );
  }
}

/// Honest "not configured" state. Never shows any generated content.
class AiNotConnectedPanel extends StatelessWidget {
  const AiNotConnectedPanel({required this.onCheckAgain, super.key});

  final VoidCallback onCheckAgain;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Center(
      child: SingleChildScrollView(
        padding: const EdgeInsets.all(AppSpacing.lg),
        child: ConstrainedBox(
          constraints: const BoxConstraints(
            maxWidth: AppBreakpoints.contentMax,
          ),
          child: OmrCard(
            metal: true,
            padding: const EdgeInsets.all(AppSpacing.lg),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                const SpartanEmblem(size: 64, emphasis: 0.7),
                const SizedBox(height: AppSpacing.md),
                Text(
                  strings.aiNotConnectedTitle,
                  textAlign: TextAlign.center,
                  style: AppText.title,
                ),
                const SizedBox(height: AppSpacing.xs),
                Text(
                  strings.aiNotConnectedBody,
                  textAlign: TextAlign.center,
                  style: AppText.secondary,
                ),
                const SizedBox(height: AppSpacing.md),
                OmrButton(
                  label: strings.aiCheckAgain,
                  variant: OmrButtonVariant.secondary,
                  icon: AppIcons.syncProblem,
                  onPressed: onCheckAgain,
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// Empty conversation: identity, short pitch and suggestion chips (in the
/// device language, from the backend).
class AiEmptyState extends StatelessWidget {
  const AiEmptyState({
    required this.suggestions,
    required this.onSuggestion,
    this.enabled = true,
    super.key,
  });

  final List<AiSuggestion> suggestions;
  final ValueChanged<AiSuggestion> onSuggestion;
  final bool enabled;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    // The backend list wins; local quick prompts only when it sent none.
    final suggestions = this.suggestions.isEmpty
        ? defaultAiSuggestions
        : this.suggestions;
    return Center(
      child: SingleChildScrollView(
        padding: const EdgeInsets.all(AppSpacing.lg),
        child: ConstrainedBox(
          constraints: const BoxConstraints(
            maxWidth: AppBreakpoints.contentMax,
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const SpartanEmblem(size: 72, emphasis: 0.8),
              const SizedBox(height: AppSpacing.md),
              Text(
                strings.aiEmptyTitle,
                textAlign: TextAlign.center,
                style: AppText.headline.copyWith(
                  fontSize: AppFontSizes.heading,
                ),
              ),
              const SizedBox(height: AppSpacing.xs),
              Text(
                strings.aiEmptyBody,
                textAlign: TextAlign.center,
                style: AppText.secondary,
              ),
              if (suggestions.isNotEmpty) ...[
                const SizedBox(height: AppSpacing.lg),
                Text(strings.aiSuggestionsLabel, style: AppText.caption),
                const SizedBox(height: AppSpacing.xs),
                Wrap(
                  alignment: WrapAlignment.center,
                  spacing: AppSpacing.xs,
                  runSpacing: AppSpacing.xs,
                  children: [
                    for (final suggestion in suggestions)
                      ConstrainedBox(
                        constraints: const BoxConstraints(
                          maxWidth: AppBreakpoints.contentMax,
                        ),
                        child: ActionChip(
                          onPressed: enabled
                              ? () => onSuggestion(suggestion)
                              : null,
                          label: Text(
                            suggestion.textFor(strings.localeName),
                            maxLines: 3,
                            overflow: TextOverflow.ellipsis,
                          ),
                        ),
                      ),
                  ],
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

/// Input area: "Plan for me" intent chips, personalize chip, text field with a
/// character counter and the send button. Disabled while a request is pending.
class AiComposer extends StatefulWidget {
  const AiComposer({
    required this.pending,
    required this.intent,
    required this.hasContext,
    required this.onIntentChanged,
    required this.onContext,
    required this.onSend,
    super.key,
  });

  final bool pending;
  final AiIntent intent;
  final bool hasContext;
  final ValueChanged<AiIntent> onIntentChanged;
  final VoidCallback onContext;
  final ValueChanged<String> onSend;

  @override
  State<AiComposer> createState() => _AiComposerState();
}

class _AiComposerState extends State<AiComposer> {
  final TextEditingController _controller = TextEditingController();

  @override
  void initState() {
    super.initState();
    _controller.addListener(() => setState(() {}));
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  bool get _canSend =>
      !widget.pending &&
      _controller.text.trim().isNotEmpty &&
      _controller.text.length <= aiMaxMessageLength;

  void _submit() {
    if (!_canSend) return;
    final text = _controller.text;
    _controller.clear();
    FocusManager.instance.primaryFocus?.unfocus();
    widget.onSend(text);
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return DecoratedBox(
      decoration: const BoxDecoration(
        color: AppColors.surface,
        border: Border(top: BorderSide(color: AppColors.border)),
      ),
      child: SafeArea(
        top: false,
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(
              maxWidth: AppBreakpoints.contentMax,
            ),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                SizedBox(
                  height: AppSpacing.touchTarget,
                  child: SingleChildScrollView(
                    scrollDirection: Axis.horizontal,
                    padding: const EdgeInsets.symmetric(
                      horizontal: AppSpacing.md,
                    ),
                    child: Row(
                      children: [
                        Center(
                          child: Padding(
                            padding: const EdgeInsetsDirectional.only(
                              end: AppSpacing.xs,
                            ),
                            child: Text(
                              strings.aiPlanForMe,
                              style: AppText.caption,
                            ),
                          ),
                        ),
                        for (final (value, label) in [
                          (AiIntent.chat, strings.aiIntentChat),
                          (AiIntent.workoutPlan, strings.aiIntentWorkout),
                          (AiIntent.nutritionPlan, strings.aiIntentNutrition),
                        ])
                          Center(
                            child: Padding(
                              padding: const EdgeInsetsDirectional.only(
                                end: AppSpacing.xs,
                              ),
                              child: ChoiceChip(
                                key: ValueKey('ai-intent-${value.wire}'),
                                label: Text(label),
                                selected: widget.intent == value,
                                onSelected: widget.pending
                                    ? null
                                    : (_) => widget.onIntentChanged(value),
                              ),
                            ),
                          ),
                        Center(
                          child: ActionChip(
                            key: const ValueKey('ai-context-chip'),
                            avatar: Icon(
                              widget.hasContext
                                  ? AppIcons.checkCircle
                                  : AppIcons.profile,
                              size: AppIconSizes.xs,
                            ),
                            label: Text(
                              widget.hasContext
                                  ? strings.aiPersonalized
                                  : strings.aiPersonalize,
                            ),
                            onPressed: widget.onContext,
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
                Padding(
                  padding: const EdgeInsetsDirectional.fromSTEB(
                    AppSpacing.md,
                    0,
                    AppSpacing.xs,
                    AppSpacing.xs,
                  ),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.end,
                    children: [
                      Expanded(
                        child: TextField(
                          key: const ValueKey('ai-input'),
                          controller: _controller,
                          enabled: !widget.pending,
                          minLines: 1,
                          maxLines: 4,
                          maxLength: aiMaxMessageLength,
                          textInputAction: TextInputAction.newline,
                          keyboardType: TextInputType.multiline,
                          textCapitalization: TextCapitalization.sentences,
                          inputFormatters: [
                            LengthLimitingTextInputFormatter(
                              aiMaxMessageLength,
                            ),
                          ],
                          buildCounter:
                              (
                                context, {
                                required currentLength,
                                required isFocused,
                                required maxLength,
                              }) => Text(
                                strings.aiCounter(
                                  localizedDigits(
                                    currentLength,
                                    locale: strings.localeName,
                                  ),
                                  localizedDigits(
                                    maxLength ?? aiMaxMessageLength,
                                    locale: strings.localeName,
                                  ),
                                ),
                                key: const ValueKey('ai-counter'),
                                style: AppText.caption.copyWith(
                                  color: currentLength > maxLength! * 0.9
                                      ? AppColors.warning
                                      : AppColors.muted,
                                ),
                              ),
                          decoration: InputDecoration(
                            hintText: strings.aiInputHint,
                          ),
                          onSubmitted: (_) => _submit(),
                        ),
                      ),
                      const SizedBox(width: AppSpacing.xs),
                      Padding(
                        padding: const EdgeInsets.only(bottom: AppSpacing.md),
                        child: IconButton.filled(
                          key: const ValueKey('ai-send'),
                          tooltip: strings.aiSend,
                          onPressed: _canSend ? _submit : null,
                          icon: const Icon(AppIcons.send),
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
