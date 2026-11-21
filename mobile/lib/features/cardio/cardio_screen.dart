import 'package:flutter/material.dart';

import '../../components/common.dart';
import '../../components/overlays.dart';
import '../../components/states.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../design/tokens.dart';
import '../../data/models/cardio_entry.dart';
import '../../localization/app_strings.dart';
import '../../localization/count_strings.dart';
import 'cardio_activities.dart' show CardioActivityOption;
import 'cardio_form_screen.dart';
import 'cardio_view_model.dart';
import '../../design/app_icons.dart';

/// Cardio screen: history list with create/edit/delete via the form screen.
class CardioScreen extends StatefulWidget {
  const CardioScreen({super.key});

  /// Opened from Home quick actions (cardio is no longer a shell tab).
  static Future<void> push(BuildContext context) =>
      Navigator.of(context)
          .push(MaterialPageRoute<void>(builder: (_) => const CardioScreen()));

  @override
  State<CardioScreen> createState() => _CardioScreenState();
}

class _CardioScreenState extends State<CardioScreen> {
  CardioViewModel? _viewModel;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _viewModel ??= CardioViewModel(repo: AppScope.of(context).cardio)..load();
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final viewModel = _viewModel!;
    return Scaffold(
      appBar: AppBar(title: Text(strings.cardioTitle)),
      floatingActionButton: FloatingActionButton.extended(
        heroTag: 'cardio-add',
        backgroundColor: AppColors.gold,
        foregroundColor: AppColors.onAccent,
        icon: const Icon(AppIcons.add),
        label: Text(strings.addCardio),
        onPressed: () {
          CardioFormScreen.push(context).then((_) => viewModel.load());
        },
      ),
      body: ListenableBuilder(
        listenable: viewModel,
        builder: (context, _) {
          switch (viewModel.status) {
            case CardioStatus.loading:
              return const OmrSkeletonPage();
            case CardioStatus.error:
              return OmrErrorPanel(
                message: viewModel.errorMessage ?? strings.errorGeneric,
                onRetry: viewModel.load,
              );
            case CardioStatus.ready:
              final list = viewModel.entriesNewestFirst;
              if (list.isEmpty) {
                return OmrEmptyPanel(
                  icon: AppIcons.run,
                  title: strings.cardioEmpty,
                  subtitle: strings.cardioEmptySub,
                );
              }
              return RefreshIndicator(
                onRefresh: viewModel.load,
                child: ListView.separated(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsetsDirectional.fromSTEB(
                    AppSpacing.lg,
                    AppSpacing.md,
                    AppSpacing.lg,
                    AppSpacing.xxl + AppSpacing.xl,
                  ),
                  itemCount: list.length,
                  separatorBuilder: (_, _) =>
                      const SizedBox(height: AppSpacing.md),
                  itemBuilder: (context, index) =>
                      _EntryCard(entry: list[index], viewModel: viewModel),
                ),
              );
          }
        },
      ),
    );
  }
}

class _EntryCard extends StatelessWidget {
  const _EntryCard({required this.entry, required this.viewModel});

  final CardioEntry entry;
  final CardioViewModel viewModel;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final controller = AppScope.of(context);
    final locale = controller.strings.localeName;

    final distance = entry.distanceKm;
    final heartRate = entry.averageHeartRate;

    return OmrCard(
      onTap: () {
        CardioFormScreen.push(
          context,
          entry: entry,
        ).then((_) => viewModel.load());
      },
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: AppSpacing.xl + AppSpacing.xs,
                height: AppSpacing.xl + AppSpacing.xs,
                decoration: BoxDecoration(
                  borderRadius: BorderRadius.circular(AppRadii.sm),
                  color: AppColors.silver.withValues(alpha: 0.14),
                  border: Border.all(
                    color: AppColors.silver.withValues(alpha: 0.4),
                  ),
                ),
                child: Icon(
                  entryIcon,
                  color: AppColors.silver,
                  size: AppIconSizes.md,
                ),
              ),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      cardioActivityLabel(strings, entry.activityType),
                      style: AppText.title,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                    Text(
                      formatDateTime(entry.performedAt, locale: locale),
                      style: AppText.secondary,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ],
                ),
              ),
              IconPill(
                icon: AppIcons.trash,
                tooltip: strings.deleteEntry,
                onPressed: () => _confirmDelete(context, strings),
              ),
            ],
          ),
          const SizedBox(height: AppSpacing.sm),
          Wrap(
            spacing: AppSpacing.lg,
            runSpacing: AppSpacing.xs,
            children: [
              _Metric(
                value: formatSecondsCompact(
                  entry.durationSeconds,
                  locale: locale,
                ),
                icon: AppIcons.timer,
              ),
              if (distance != null)
                _Metric(
                  value: withUnit(
                    formatDecimal(distance, locale: locale),
                    strings.unitKm,
                  ),
                  icon: AppIcons.run,
                ),
              if (heartRate != null)
                _Metric(
                  value: formatInteger(heartRate, locale: locale),
                  icon: AppIcons.fire,
                ),
            ],
          ),
        ],
      ),
    );
  }

  IconData get entryIcon =>
      CardioActivityOption.resolve(entry.activityType).icon;

  String cardioActivityLabel(AppStrings strings, String type) =>
      CardioActivityOption.resolve(type).label(strings);

  Future<void> _confirmDelete(BuildContext context, AppStrings strings) async {
    final confirmed = await showOmrDialog<bool>(
      context: context,
      builder: (context) => OmrDialog(
        title: strings.deleteEntry,
        message: strings.deleteEntryConfirm,
        cancelLabel: strings.cancel,
        onCancel: () => Navigator.of(context).pop(false),
        confirmLabel: strings.delete,
        onConfirm: () => Navigator.of(context).pop(true),
        destructive: true,
      ),
    );
    if (confirmed == true) {
      final ok = await viewModel.delete(entry.id);
      if (ok && context.mounted) {
        showOmrSuccess(ScaffoldMessenger.of(context), strings.savedNote);
      }
    }
  }
}

/// One tabular metric (duration, distance, heart rate) with a silver icon.
class _Metric extends StatelessWidget {
  const _Metric({required this.value, required this.icon});

  final String value;
  final IconData icon;

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(icon, size: AppIconSizes.xs, color: AppColors.silver),
        const SizedBox(width: AppSpacing.xxs),
        Text(value, style: AppText.stat.copyWith(fontSize: AppFontSizes.title)),
      ],
    );
  }
}
