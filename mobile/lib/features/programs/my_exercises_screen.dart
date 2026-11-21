import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/overlays.dart';
import '../../components/states.dart';
import '../../components/subscription_required.dart';
import '../../core/app_scope.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/builder_strings.dart';
import 'builder_widgets.dart';
import 'custom_exercise_repository.dart';
import 'my_exercises_view_model.dart';
import 'program_draft.dart';
import 'program_ui.dart';

/// "My exercises": the trainee's own exercises (list, create, edit, delete).
/// Deleting an exercise that history still uses retires it instead; the
/// backend reports which happened and the row shows a "retired" badge.
class MyExercisesScreen extends StatefulWidget {
  const MyExercisesScreen({this.repository, super.key});

  final CustomExerciseRepository? repository;

  static Future<void> push(
    BuildContext context, {
    CustomExerciseRepository? repository,
  }) {
    return Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => MyExercisesScreen(repository: repository),
      ),
    );
  }

  @override
  State<MyExercisesScreen> createState() => _MyExercisesScreenState();
}

class _MyExercisesScreenState extends State<MyExercisesScreen> {
  MyExercisesViewModel? _viewModel;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _viewModel ??= MyExercisesViewModel(
      repository: widget.repository ?? AppScope.of(context).customExercises,
    )..load();
  }

  @override
  void dispose() {
    _viewModel?.dispose();
    super.dispose();
  }

  Future<void> _openForm([CustomExercise? existing]) async {
    final vm = _viewModel!;
    vm.clearFailure();
    await showOmrBottomSheet<bool>(
      context: context,
      title: existing == null
          ? AppStrings.of(context).pbManualTitle
          : AppStrings.of(context).pbEditExercise,
      builder: (sheet) => _ExerciseForm(viewModel: vm, existing: existing),
    );
    vm.clearFailure();
  }

  Future<void> _delete(CustomExercise item) async {
    final strings = AppStrings.of(context);
    final vm = _viewModel!;
    final messenger = ScaffoldMessenger.of(context);
    final confirmed = await showOmrDialog<bool>(
      context: context,
      builder: (dialog) => OmrDialog(
        title: strings.pbDeleteExerciseTitle,
        message: strings.pbDeleteExerciseMessage,
        cancelLabel: strings.cancel,
        onCancel: () => Navigator.of(dialog).pop(false),
        confirmLabel: strings.delete,
        destructive: true,
        onConfirm: () => Navigator.of(dialog).pop(true),
      ),
    );
    if (confirmed != true) return;
    final outcome = await vm.delete(item);
    if (outcome == null) return;
    showOmrSuccess(
      messenger,
      outcome == CustomExerciseOutcome.retired
          ? strings.pbExerciseRetired
          : strings.pbExerciseDeleted,
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final vm = _viewModel!;
    return Scaffold(
      appBar: AppBar(title: Text(strings.pbMyExercises)),
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.md),
          child: OmrButton(
            key: const ValueKey('create-custom-exercise'),
            label: strings.pbCreateManual,
            icon: AppIcons.add,
            onPressed: () => _openForm(),
          ),
        ),
      ),
      body: ListenableBuilder(
        listenable: vm,
        builder: (context, _) {
          switch (vm.status) {
            case MyExercisesStatus.loading:
              return const OmrLoading();
            case MyExercisesStatus.error:
              return OmrErrorPanel(
                message: vm.errorMessage ?? strings.errorGeneric,
                onRetry: vm.load,
              );
            case MyExercisesStatus.ready:
              return Center(
                child: ConstrainedBox(
                  constraints: const BoxConstraints(
                    maxWidth: AppBreakpoints.contentMax,
                  ),
                  child: ListView(
                    padding: const EdgeInsets.all(AppSpacing.lg),
                    children: [
                      _FailureView(viewModel: vm),
                      if (vm.items.isEmpty)
                        OmrEmptyPanel(
                          icon: AppIcons.checklist,
                          title: strings.pbMyExercisesEmptyTitle,
                          subtitle: strings.pbMyExercisesEmptySub,
                        ),
                      for (final item in vm.items)
                        Padding(
                          padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                          child: _ExerciseRow(
                            item: item,
                            onEdit: () => _openForm(item),
                            onDelete: () => _delete(item),
                          ),
                        ),
                    ],
                  ),
                ),
              );
          }
        },
      ),
    );
  }
}

class _ExerciseRow extends StatelessWidget {
  const _ExerciseRow({
    required this.item,
    required this.onEdit,
    required this.onDelete,
  });

  final CustomExercise item;
  final VoidCallback onEdit;
  final VoidCallback onDelete;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return OmrCard(
      key: ValueKey('custom-${item.id}'),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  item.name,
                  style: AppText.body,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                ),
                const SizedBox(height: AppSpacing.xxs),
                ExerciseBadges(
                  metricType: item.metricType,
                  isRetired: item.isRetired,
                ),
                if (item.equipment.isNotEmpty)
                  Padding(
                    padding: const EdgeInsets.only(top: AppSpacing.xxs),
                    child: Text(
                      strings.pbEquipmentLabel(item.equipment),
                      style: AppText.secondary,
                    ),
                  ),
              ],
            ),
          ),
          if (!item.isRetired) ...[
            IconButton(
              key: ValueKey('edit-${item.id}'),
              tooltip: strings.pbEditExercise,
              icon: const Icon(AppIcons.edit),
              onPressed: onEdit,
            ),
            IconButton(
              key: ValueKey('delete-${item.id}'),
              tooltip: strings.delete,
              icon: const Icon(AppIcons.trash, color: AppColors.danger),
              onPressed: onDelete,
            ),
          ],
        ],
      ),
    );
  }
}

/// Subscription / rate-limit / generic failure of the last write.
class _FailureView extends StatelessWidget {
  const _FailureView({required this.viewModel});

  final MyExercisesViewModel viewModel;

  @override
  Widget build(BuildContext context) {
    final failure = viewModel.failure;
    if (failure == null) return const SizedBox.shrink();
    final strings = AppStrings.of(context);
    final Widget child;
    if (failure.featureRequired) {
      child = SubscriptionFeatureRequiredPanel(feature: failure.feature);
    } else if (failure.subscriptionRequired) {
      child = const SubscriptionRequiredPanel();
    } else if (viewModel.rateLimited) {
      child = ErrorBanner(text: strings.pbTooManyRequests);
    } else if (failure.message != null) {
      child = ErrorBanner(text: strings.localizedError(failure.message!));
    } else if (failure.fieldErrors.isEmpty) {
      child = ErrorBanner(text: strings.programsWriteFailed);
    } else {
      return const SizedBox.shrink();
    }
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpacing.md),
      child: child,
    );
  }
}

/// Create / edit form: name, type, equipment, notes. Server 422s map onto the
/// same fields.
class _ExerciseForm extends StatefulWidget {
  const _ExerciseForm({required this.viewModel, this.existing});

  final MyExercisesViewModel viewModel;
  final CustomExercise? existing;

  @override
  State<_ExerciseForm> createState() => _ExerciseFormState();
}

class _ExerciseFormState extends State<_ExerciseForm> {
  late String _name = widget.existing?.name ?? '';
  late String _metric = widget.existing?.metricType ?? 'weight_reps';
  late String _equipment = widget.existing?.equipment ?? '';
  late String _notes = widget.existing?.notes ?? '';
  DraftIssue? _nameIssue;

  Future<void> _submit() async {
    final trimmed = _name.trim();
    DraftIssue? issue;
    if (trimmed.isEmpty) {
      issue = DraftIssue.required;
    } else if (trimmed.length < ProgramLimits.exerciseNameMin ||
        trimmed.length > ProgramLimits.exerciseNameMax) {
      issue = DraftIssue.exerciseNameLength;
    }
    setState(() => _nameIssue = issue);
    if (issue != null) return;
    final ok = await widget.viewModel.save(
      id: widget.existing?.id,
      name: trimmed,
      metricType: _metric,
      equipment: _equipment,
      notes: _notes,
    );
    if (ok && mounted) Navigator.of(context).pop(true);
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final vm = widget.viewModel;
    return ListenableBuilder(
      listenable: vm,
      builder: (context, _) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _FailureView(viewModel: vm),
          BuilderTextInput(
            key: const ValueKey('custom-name'),
            label: strings.pbExerciseName,
            initial: _name,
            errorText: _nameIssue != null
                ? issueText(strings, _nameIssue!)
                : vm.fieldError('name'),
            onChanged: (v) => _name = v,
          ),
          const SizedBox(height: AppSpacing.md),
          Text(strings.pbMetricType, style: AppText.caption),
          const SizedBox(height: AppSpacing.xs),
          DropdownButtonFormField<String>(
            key: const ValueKey('custom-metric'),
            initialValue: _metric,
            isExpanded: true,
            decoration: InputDecoration(
              errorText: vm.fieldError('metric_type'),
            ),
            items: [
              for (final type in const [
                'weight_reps',
                'bodyweight_reps',
                'duration',
                'distance_duration',
              ])
                DropdownMenuItem(
                  value: type,
                  child: Text(
                    metricLabel(strings, type),
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
            ],
            onChanged: (value) {
              if (value != null) _metric = value;
            },
          ),
          const SizedBox(height: AppSpacing.md),
          // The server accepts only ExerciseEquipment codes, so this is a
          // picker, not free text (typing "Barbell" was rejected as invalid).
          Text(strings.pbEquipment, style: AppText.caption),
          const SizedBox(height: AppSpacing.xs),
          DropdownButtonFormField<String>(
            key: const ValueKey('custom-equipment'),
            initialValue: equipmentCodes.contains(_equipment) ? _equipment : '',
            isExpanded: true,
            decoration: InputDecoration(errorText: vm.fieldError('equipment')),
            items: [
              DropdownMenuItem(value: '', child: Text(strings.pbEquipmentNone)),
              for (final code in equipmentCodes)
                DropdownMenuItem(
                  value: code,
                  child: Text(
                    strings.pbEquipmentLabel(code),
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
            ],
            onChanged: (value) => _equipment = value ?? '',
          ),
          const SizedBox(height: AppSpacing.md),
          BuilderTextInput(
            key: const ValueKey('custom-notes'),
            label: strings.pbNotes,
            initial: _notes,
            maxLines: 2,
            errorText: vm.fieldError('notes'),
            onChanged: (v) => _notes = v,
          ),
          const SizedBox(height: AppSpacing.lg),
          OmrButton(
            key: const ValueKey('custom-save'),
            label: strings.pbSave,
            loading: vm.busy,
            onPressed: _submit,
          ),
        ],
      ),
    );
  }
}
