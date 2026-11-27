import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../components/buttons.dart';
import '../../components/overlays.dart';
import '../../components/states.dart';
import '../../core/formatters.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/ai_strings.dart';
import '../../localization/app_strings.dart';
import '../programs/program_ui.dart';
import 'ai_models.dart';
import 'ai_view_model.dart';

// ---------------------------------------------------------------------------
// Context
// ---------------------------------------------------------------------------

/// Edits the optional context. Returns the new context (possibly empty) or
/// null when dismissed.
Future<AiChatContext?> showAiContextSheet(
  BuildContext context,
  AiChatContext current,
) {
  final strings = AppStrings.of(context);
  return showOmrBottomSheet<AiChatContext>(
    context: context,
    title: strings.aiContextTitle,
    builder: (_) => _ContextForm(initial: current),
  );
}

class _ContextForm extends StatefulWidget {
  const _ContextForm({required this.initial});

  final AiChatContext initial;

  @override
  State<_ContextForm> createState() => _ContextFormState();
}

class _ContextFormState extends State<_ContextForm> {
  AiGoal? _goal;
  AiExperience? _experience;
  int? _days;
  late Set<AiEquipment> _equipment;
  AiUnits? _units;

  @override
  void initState() {
    super.initState();
    final c = widget.initial;
    _goal = c.goal;
    _experience = c.experience;
    _days = c.daysPerWeek;
    _equipment = {...c.equipment};
    _units = c.units;
  }

  AiChatContext _build() => AiChatContext(
    goal: _goal,
    experience: _experience,
    daysPerWeek: _days,
    equipment: [
      for (final e in AiEquipment.values)
        if (_equipment.contains(e)) e,
    ],
    units: _units,
  );

  Widget _section(String title, Widget child) => Padding(
    padding: const EdgeInsets.only(bottom: AppSpacing.md),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(title, style: AppText.caption),
        const SizedBox(height: AppSpacing.xs),
        child,
      ],
    ),
  );

  Widget _chips<T>({
    required Iterable<T> values,
    required String Function(T) label,
    required bool Function(T) selected,
    required void Function(T) onTap,
    String keyPrefix = 'ai-ctx',
  }) => Wrap(
    spacing: AppSpacing.xs,
    runSpacing: AppSpacing.xs,
    children: [
      for (final v in values)
        ChoiceChip(
          key: ValueKey('$keyPrefix-${label(v)}'),
          label: Text(label(v)),
          selected: selected(v),
          onSelected: (_) => setState(() => onTap(v)),
        ),
    ],
  );

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(strings.aiContextBody, style: AppText.secondary),
        const SizedBox(height: AppSpacing.md),
        _section(
          strings.aiContextGoal,
          _chips<AiGoal>(
            values: AiGoal.values,
            label: strings.aiGoalLabel,
            selected: (v) => _goal == v,
            onTap: (v) => _goal = _goal == v ? null : v,
          ),
        ),
        _section(
          strings.aiContextExperience,
          _chips<AiExperience>(
            values: AiExperience.values,
            label: strings.aiExperienceLabel,
            selected: (v) => _experience == v,
            onTap: (v) => _experience = _experience == v ? null : v,
          ),
        ),
        _section(
          strings.aiContextDays,
          _chips<int>(
            values: const [1, 2, 3, 4, 5, 6, 7],
            label: (v) => formatInteger(v, locale: locale),
            selected: (v) => _days == v,
            onTap: (v) => _days = _days == v ? null : v,
            keyPrefix: 'ai-days',
          ),
        ),
        _section(
          strings.aiContextEquipment,
          _chips<AiEquipment>(
            values: AiEquipment.values,
            label: strings.aiEquipmentLabel,
            selected: _equipment.contains,
            onTap: (v) {
              if (!_equipment.remove(v)) _equipment.add(v);
            },
          ),
        ),
        _section(
          strings.aiContextUnits,
          _chips<AiUnits>(
            values: AiUnits.values,
            label: strings.aiUnitsLabel,
            selected: (v) => _units == v,
            onTap: (v) => _units = _units == v ? null : v,
          ),
        ),
        OmrButton(
          key: const ValueKey('ai-context-save'),
          label: strings.aiContextSave,
          onPressed: () => Navigator.of(context).pop(_build()),
        ),
        const SizedBox(height: AppSpacing.xs),
        OmrButton(
          key: const ValueKey('ai-context-clear'),
          label: strings.aiContextClear,
          variant: OmrButtonVariant.ghost,
          onPressed: () => Navigator.of(context).pop(AiChatContext.empty),
        ),
      ],
    );
  }
}

// ---------------------------------------------------------------------------
// History
// ---------------------------------------------------------------------------

Future<void> showAiHistorySheet(
  BuildContext context,
  SpartanAiViewModel viewModel,
) {
  final strings = AppStrings.of(context);
  viewModel.loadHistory();
  return showOmrBottomSheet<void>(
    context: context,
    title: strings.aiHistoryTitle,
    builder: (sheetContext) => _HistoryBody(viewModel: viewModel),
  );
}

class _HistoryBody extends StatelessWidget {
  const _HistoryBody({required this.viewModel});

  final SpartanAiViewModel viewModel;

  Future<void> _delete(BuildContext context, AiConversation c) async {
    final strings = AppStrings.of(context);
    final confirmed = await showOmrDialog<bool>(
      context: context,
      builder: (dialogContext) => OmrDialog(
        title: strings.aiDeleteTitle,
        message: strings.aiDeleteBody,
        cancelLabel: strings.cancel,
        confirmLabel: strings.delete,
        destructive: true,
        onCancel: () => Navigator.of(dialogContext).pop(false),
        onConfirm: () => Navigator.of(dialogContext).pop(true),
      ),
    );
    if (confirmed == true) await viewModel.deleteConversation(c.id);
  }

  Future<void> _open(BuildContext context, AiConversation c) async {
    final navigator = Navigator.of(context);
    if (await viewModel.openConversation(c.id)) navigator.pop();
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    return ListenableBuilder(
      listenable: viewModel,
      builder: (context, _) {
        final Widget list;
        switch (viewModel.historyStatus) {
          case AiLoadStatus.loading:
            list = const OmrSkeletonList();
          case AiLoadStatus.error:
            list = OmrErrorPanel(
              message: viewModel.historyFailure == null
                  ? strings.errorGeneric
                  : strings.aiFailureText(viewModel.historyFailure!),
              onRetry: viewModel.loadHistory,
            );
          case AiLoadStatus.ready:
            list = viewModel.conversations.isEmpty
                ? Padding(
                    padding: const EdgeInsets.all(AppSpacing.lg),
                    child: Text(
                      strings.aiHistoryEmpty,
                      textAlign: TextAlign.center,
                      style: AppText.secondary,
                    ),
                  )
                : Column(
                    children: [
                      for (final c in viewModel.conversations)
                        _HistoryRow(
                          conversation: c,
                          selected: '${c.id}' == '${viewModel.conversationId}',
                          deleting: viewModel.deletingId == c.id,
                          subtitle: c.updatedAt == null
                              ? null
                              : formatDateTime(c.updatedAt, locale: locale),
                          onOpen: () => _open(context, c),
                          onDelete: () => _delete(context, c),
                        ),
                    ],
                  );
        }
        final failure = viewModel.actionFailure;
        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            OmrButton(
              key: const ValueKey('ai-new-conversation'),
              label: strings.aiNewConversation,
              variant: OmrButtonVariant.secondary,
              icon: AppIcons.add,
              onPressed: viewModel.pending
                  ? null
                  : () {
                      viewModel.startNew();
                      Navigator.of(context).pop();
                    },
            ),
            const SizedBox(height: AppSpacing.sm),
            if (failure != null) ...[
              ErrorBanner(text: strings.aiFailureText(failure)),
              const SizedBox(height: AppSpacing.sm),
            ],
            list,
          ],
        );
      },
    );
  }
}

class _HistoryRow extends StatelessWidget {
  const _HistoryRow({
    required this.conversation,
    required this.selected,
    required this.deleting,
    required this.onOpen,
    required this.onDelete,
    this.subtitle,
  });

  final AiConversation conversation;
  final bool selected;
  final bool deleting;
  final String? subtitle;
  final VoidCallback onOpen;
  final VoidCallback onDelete;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpacing.xs),
      child: DecoratedBox(
        decoration: BoxDecoration(
          color: AppColors.surface,
          borderRadius: BorderRadius.circular(AppRadii.md),
          border: Border.all(
            color: selected ? AppColors.silverDim : AppColors.border,
          ),
        ),
        child: Row(
          children: [
            Expanded(
              child: InkWell(
                key: ValueKey('ai-conversation-${conversation.id}'),
                borderRadius: BorderRadius.circular(AppRadii.md),
                onTap: deleting ? null : onOpen,
                child: ConstrainedBox(
                  constraints: const BoxConstraints(
                    minHeight: AppSpacing.touchTarget,
                  ),
                  child: Padding(
                    padding: const EdgeInsets.symmetric(
                      horizontal: AppSpacing.sm,
                      vertical: AppSpacing.xs,
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        Text(
                          conversation.title.isEmpty
                              ? strings.aiUntitled
                              : conversation.title,
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                          style: AppText.body.copyWith(
                            color: AppColors.silverHigh,
                          ),
                        ),
                        if (subtitle != null)
                          Text(subtitle!, style: AppText.caption),
                      ],
                    ),
                  ),
                ),
              ),
            ),
            IconButton(
              key: ValueKey('ai-delete-${conversation.id}'),
              tooltip: strings.aiDeleteTooltip,
              onPressed: deleting ? null : onDelete,
              icon: deleting
                  ? const SizedBox.square(
                      dimension: AppIconSizes.sm,
                      child: CircularProgressIndicator(strokeWidth: 2.2),
                    )
                  : const Icon(AppIcons.trash, color: AppColors.danger),
            ),
          ],
        ),
      ),
    );
  }
}

// ---------------------------------------------------------------------------
// Report a response
// ---------------------------------------------------------------------------

/// Reports an assistant [message]. Resolves true once the server accepted the
/// report, null/false when dismissed. Failures stay inside the sheet so the
/// user can retry; the conversation behind it is never touched.
Future<bool?> showAiReportSheet(
  BuildContext context,
  SpartanAiViewModel viewModel,
  AiMessage message,
) {
  final strings = AppStrings.of(context);
  return showOmrBottomSheet<bool>(
    context: context,
    title: strings.aiReportTitle,
    builder: (_) => _ReportForm(viewModel: viewModel, message: message),
  );
}

class _ReportForm extends StatefulWidget {
  const _ReportForm({required this.viewModel, required this.message});

  final SpartanAiViewModel viewModel;
  final AiMessage message;

  @override
  State<_ReportForm> createState() => _ReportFormState();
}

class _ReportFormState extends State<_ReportForm> {
  final TextEditingController _note = TextEditingController();
  AiReportReason? _reason;
  bool _sending = false;
  String? _error;

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    final reason = _reason;
    if (reason == null || _sending) return;
    final strings = AppStrings.of(context);
    final navigator = Navigator.of(context);
    setState(() {
      _sending = true;
      _error = null;
    });
    final ok = await widget.viewModel.reportMessage(
      widget.message,
      reason: reason,
      note: _note.text,
    );
    if (!mounted) return;
    if (ok) {
      navigator.pop(true);
      return;
    }
    final failure = widget.viewModel.reportFailure;
    setState(() {
      _sending = false;
      _error = failure == null
          ? strings.errorGeneric
          : strings.aiFailureText(failure);
    });
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(strings.aiReportBody, style: AppText.secondary),
        const SizedBox(height: AppSpacing.md),
        Wrap(
          spacing: AppSpacing.xs,
          runSpacing: AppSpacing.xs,
          children: [
            for (final reason in AiReportReason.values)
              ChoiceChip(
                key: ValueKey('ai-report-reason-${reason.wire}'),
                label: Text(strings.aiReportReasonLabel(reason)),
                selected: _reason == reason,
                onSelected: _sending
                    ? null
                    : (_) => setState(() => _reason = reason),
              ),
          ],
        ),
        const SizedBox(height: AppSpacing.md),
        TextField(
          key: const ValueKey('ai-report-note'),
          controller: _note,
          enabled: !_sending,
          minLines: 2,
          maxLines: 4,
          maxLength: aiMaxReportNoteLength,
          textCapitalization: TextCapitalization.sentences,
          keyboardType: TextInputType.multiline,
          inputFormatters: [
            LengthLimitingTextInputFormatter(aiMaxReportNoteLength),
          ],
          onChanged: (_) => setState(() {}),
          buildCounter:
              (
                context, {
                required currentLength,
                required isFocused,
                required maxLength,
              }) => Text(
                strings.aiCounter(
                  localizedDigits(currentLength, locale: locale),
                  localizedDigits(
                    maxLength ?? aiMaxReportNoteLength,
                    locale: locale,
                  ),
                ),
                key: const ValueKey('ai-report-counter'),
                style: AppText.caption.copyWith(color: AppColors.muted),
              ),
          decoration: InputDecoration(hintText: strings.aiReportNoteHint),
        ),
        if (_error != null) ...[
          const SizedBox(height: AppSpacing.xs),
          ErrorBanner(key: const ValueKey('ai-report-error'), text: _error!),
        ],
        const SizedBox(height: AppSpacing.md),
        OmrButton(
          key: const ValueKey('ai-report-submit'),
          label: strings.aiReportSubmit,
          loading: _sending,
          onPressed: _reason == null || _sending ? null : _submit,
        ),
        const SizedBox(height: AppSpacing.xs),
        OmrButton(
          key: const ValueKey('ai-report-cancel'),
          label: strings.cancel,
          variant: OmrButtonVariant.ghost,
          onPressed: _sending ? null : () => Navigator.of(context).pop(false),
        ),
      ],
    );
  }
}

// ---------------------------------------------------------------------------
// Adopt confirmation
// ---------------------------------------------------------------------------

/// Confirms saving a plan. [summary] lines describe what will be saved.
Future<bool> showAiConfirmSheet(
  BuildContext context, {
  required String title,
  required String body,
  required List<String> summary,
}) async {
  final strings = AppStrings.of(context);
  final result = await showOmrBottomSheet<bool>(
    context: context,
    title: title,
    builder: (sheetContext) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final line in summary)
          Padding(
            padding: const EdgeInsets.only(bottom: AppSpacing.xxs),
            child: Text(
              line,
              style: AppText.body.copyWith(color: AppColors.silverHigh),
            ),
          ),
        const SizedBox(height: AppSpacing.xs),
        Text(body, style: AppText.secondary),
        const SizedBox(height: AppSpacing.md),
        OmrButton(
          key: const ValueKey('ai-confirm'),
          label: strings.aiConfirm,
          onPressed: () => Navigator.of(sheetContext).pop(true),
        ),
        const SizedBox(height: AppSpacing.xs),
        OmrButton(
          label: strings.cancel,
          variant: OmrButtonVariant.ghost,
          onPressed: () => Navigator.of(sheetContext).pop(false),
        ),
      ],
    ),
  );
  return result == true;
}
