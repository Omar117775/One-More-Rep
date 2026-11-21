import 'package:flutter/material.dart';

import '../../components/charts.dart';
import '../../components/common.dart';
import '../../components/overlays.dart';
import '../../components/segmented_control.dart';
import '../../components/states.dart';
import '../../core/app_config.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../design/tokens.dart';
import '../../data/models/progress_entry.dart';
import '../../localization/app_strings.dart';
import '../records/personal_records_screen.dart';
import 'progress_form_screen.dart';
import 'progress_view_model.dart';
import '../../design/app_icons.dart';

/// Progress tab: range selector, animated charts, measurements CRUD.
class ProgressScreen extends StatefulWidget {
  const ProgressScreen({super.key});

  /// Standalone entry (Profile → body-at-a-glance); the shell tab uses the
  /// same widget through the indexed stack.
  static Future<void> pushStandalone(BuildContext context) => Navigator.of(
    context,
  ).push(MaterialPageRoute<void>(builder: (_) => const ProgressScreen()));

  @override
  State<ProgressScreen> createState() => _ProgressScreenState();
}

class _ProgressScreenState extends State<ProgressScreen> {
  ProgressViewModel? _viewModel;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _viewModel ??= ProgressViewModel(
      progressRepo: AppScope.of(context).progress,
      analyticsRepo: AppScope.of(context).analytics,
    )..load();
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final viewModel = _viewModel!;
    return Scaffold(
      appBar: AppBar(
        title: Text(strings.progressTitle),
        actions: [
          if (AppFeatures.personalRecords)
            IconButton(
              tooltip: strings.recordsTitle,
              icon: const Icon(AppIcons.trophy),
              onPressed: () => PersonalRecordsScreen.push(context),
            ),
        ],
      ),
      body: ListenableBuilder(
        listenable: viewModel,
        builder: (context, _) {
          switch (viewModel.status) {
            case ProgressStatus.loading:
              return const OmrSkeletonPage();
            case ProgressStatus.error:
              return OmrErrorPanel(
                message: viewModel.errorMessage ?? strings.errorGeneric,
                onRetry: viewModel.load,
              );
            case ProgressStatus.ready:
              return RefreshIndicator(
                onRefresh: viewModel.load,
                child: ListView(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.all(AppSpacing.lg),
                  children: [
                    _RangeSelector(viewModel: viewModel),
                    const SizedBox(height: AppSpacing.md),
                    _TrendSummary(viewModel: viewModel),
                    const SizedBox(height: AppSpacing.md),
                    if (viewModel.busy)
                      const LinearProgressIndicator(minHeight: 2),
                    _ChartsSection(viewModel: viewModel),
                    const SizedBox(height: AppSpacing.lg),
                    SectionHeader(title: strings.measurementsHeader),
                    _MeasurementsList(viewModel: viewModel),
                    const SizedBox(height: AppSpacing.xl),
                  ],
                ),
              );
          }
        },
      ),
    );
  }
}

class _RangeSelector extends StatelessWidget {
  const _RangeSelector({required this.viewModel});

  final ProgressViewModel viewModel;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final choices = {
      7: strings.range7,
      30: strings.range30,
      90: strings.range90,
      365: strings.range365,
    };
    return OmrSegmentedControl<int>(
      segments: [
        for (final entry in choices.entries)
          OmrSegment(value: entry.key, label: entry.value),
      ],
      selected: viewModel.rangeDays,
      onChanged: viewModel.setRange,
    );
  }
}

/// Compact range-level trends computed from the analytics payload. These are
/// derived from recorded data only; they never invent or smooth values.
class _TrendSummary extends StatelessWidget {
  const _TrendSummary({required this.viewModel});

  final ProgressViewModel viewModel;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = AppScope.of(context).strings.localeName;
    final analytics = viewModel.analytics!;
    final rangeLabel = switch (viewModel.rangeDays) {
      7 => strings.range7,
      90 => strings.range90,
      365 => strings.range365,
      _ => strings.range30,
    };

    final bodyPoints = [...analytics.body.series]
      ..sort((a, b) => a.measuredOn.compareTo(b.measuredOn));
    final weights = bodyPoints
        .where((point) => point.weightKg != null)
        .toList(growable: false);
    final latestWeight = weights.isEmpty ? null : weights.last.weightKg;
    String weightDetail = strings.trendNoComparison;
    if (weights.length >= 2) {
      final delta = weights.last.weightKg! - weights.first.weightKg!;
      if (delta == 0) {
        weightDetail = strings.trendSteady;
      } else {
        final sign = delta > 0 ? '+' : '−';
        weightDetail =
            '$sign${formatDecimal(delta.abs(), locale: locale)} '
            '${strings.targetWeightShort} ${strings.trendOver} $rangeLabel';
      }
    }

    final weeks = [...analytics.workouts.weekly]
      ..sort((a, b) => a.weekStart.compareTo(b.weekStart));
    final cardioWeeks = [...analytics.cardio.weekly]
      ..sort((a, b) => a.weekStart.compareTo(b.weekStart));

    return OmrCard(
      metal: true,
      child: Column(
        children: [
          _TrendRow(
            icon: AppIcons.weight,
            label: strings.chartBodyWeight,
            value: latestWeight == null
                ? '—'
                : '${formatDecimal(latestWeight, locale: locale, maxDigits: 2)} '
                      '${strings.targetWeightShort}',
            detail: weightDetail,
          ),
          const Divider(height: AppSpacing.lg, color: AppColors.border),
          _TrendRow(
            icon: AppIcons.workout,
            label: strings.chartWorkoutVolume,
            value: analytics.workouts.hasData
                ? '${formatDecimal(analytics.workouts.volumeKg, locale: locale, maxDigits: 0)} '
                      '${strings.targetWeightShort}'
                : '—',
            detail: _percentTrend(
              weeks.map((week) => week.volumeKg).toList(growable: false),
              strings: strings,
              locale: locale,
            ),
          ),
          const Divider(height: AppSpacing.lg, color: AppColors.border),
          _TrendRow(
            icon: AppIcons.run,
            label: strings.chartCardioDuration,
            value: analytics.cardio.hasData
                ? formatSecondsCompact(
                    analytics.cardio.durationSeconds,
                    locale: locale,
                  )
                : '—',
            detail: _percentTrend(
              cardioWeeks
                  .map((week) => week.durationSeconds.toDouble())
                  .toList(growable: false),
              strings: strings,
              locale: locale,
            ),
          ),
        ],
      ),
    );
  }

  String _percentTrend(
    List<double> values, {
    required AppStrings strings,
    required String locale,
  }) {
    if (values.length < 2 || values.first <= 0) {
      return strings.trendNoComparison;
    }
    final change = (values.last - values.first) / values.first * 100;
    if (change.abs() < 1) return strings.trendSteady;
    final sign = change > 0 ? '+' : '−';
    return '$sign${formatDecimal(change.abs(), locale: locale)}% '
        '${strings.trendVsFirstWeek}';
  }
}

class _TrendRow extends StatelessWidget {
  const _TrendRow({
    required this.icon,
    required this.label,
    required this.value,
    required this.detail,
  });

  final IconData icon;
  final String label;
  final String value;
  final String detail;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Container(
          width: AppSpacing.xl + AppSpacing.xxs,
          height: AppSpacing.xl + AppSpacing.xxs,
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: AppColors.silver.withValues(alpha: 0.16),
            borderRadius: BorderRadius.circular(AppRadii.sm),
          ),
          child: Icon(icon, size: AppIconSizes.sm, color: AppColors.silver),
        ),
        const SizedBox(width: AppSpacing.sm),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(label, style: AppText.secondary),
              const SizedBox(height: AppSpacing.hairline),
              Text(
                detail,
                style: AppText.microLabel.copyWith(
                  fontSize: AppFontSizes.caption,
                ),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
              ),
            ],
          ),
        ),
        const SizedBox(width: AppSpacing.sm),
        Flexible(
          flex: 0,
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 120),
            child: FittedBox(
              fit: BoxFit.scaleDown,
              alignment: AlignmentDirectional.centerEnd,
              child: Text(
                value,
                style: AppText.stat.copyWith(fontSize: AppFontSizes.titleLarge),
                textAlign: TextAlign.end,
              ),
            ),
          ),
        ),
      ],
    );
  }
}

class _ChartsSection extends StatelessWidget {
  const _ChartsSection({required this.viewModel});

  final ProgressViewModel viewModel;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final controller = AppScope.of(context);
    final locale = controller.strings.localeName;
    final analytics = viewModel.analytics!;

    final weightData = ChartData(
      labels: analytics.body.series
          .map((p) => formatDate(p.measuredOn, locale: locale))
          .toList(),
      values: analytics.body.series.map((p) => p.weightKg).toList(),
    );

    final volumeData = ChartData(
      labels: analytics.workouts.weekly
          .map((w) => formatWeekLabel(w.weekStart, locale: locale))
          .toList(),
      values: analytics.workouts.weekly.map((w) => w.volumeKg).toList(),
    );

    final cardioData = ChartData(
      labels: analytics.cardio.weekly
          .map((w) => formatWeekLabel(w.weekStart, locale: locale))
          .toList(),
      values: analytics.cardio.weekly
          .map((w) => w.durationSeconds / 60.0)
          .cast<double?>()
          .toList(),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SectionHeader(title: strings.chartBodyWeight),
        OmrCard(
          metal: true,
          child: AnimatedLineChart(data: weightData, accent: AppColors.silver),
        ),
        const SizedBox(height: AppSpacing.md),
        SectionHeader(title: strings.chartWorkoutVolume),
        OmrCard(
          metal: true,
          child: AnimatedBarChart(data: volumeData, accent: AppColors.silver),
        ),
        const SizedBox(height: AppSpacing.md),
        SectionHeader(title: strings.chartCardioDuration),
        OmrCard(
          metal: true,
          child: AnimatedBarChart(
            data: cardioData,
            accent: AppColors.silverMid,
          ),
        ),
      ],
    );
  }
}

class _MeasurementsList extends StatelessWidget {
  const _MeasurementsList({required this.viewModel});

  final ProgressViewModel viewModel;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final controller = AppScope.of(context);
    final locale = controller.strings.localeName;

    if (viewModel.entries.isEmpty) {
      return OmrEmptyPanel(
        icon: AppIcons.weight,
        title: strings.measurementsEmpty,
        subtitle: strings.measurementsEmptySub,
        actionLabel: strings.addMeasurement,
        onAction: () {
          ProgressFormScreen.push(
            context,
            viewModel: viewModel,
          ).then((_) => viewModel.load());
        },
      );
    }

    return Column(
      children: [
        for (final entry in viewModel.entriesNewestFirst)
          Padding(
            padding: const EdgeInsets.only(bottom: AppSpacing.md),
            child: _EntryCard(
              entry: entry,
              locale: locale,
              strings: strings,
              viewModel: viewModel,
            ),
          ),
      ],
    );
  }
}

class _EntryCard extends StatelessWidget {
  const _EntryCard({
    required this.entry,
    required this.locale,
    required this.strings,
    required this.viewModel,
  });

  final ProgressEntry entry;
  final String locale;
  final AppStrings strings;
  final ProgressViewModel viewModel;

  @override
  Widget build(BuildContext context) {
    String fmt(double? v) => formatDecimal(v, locale: locale, maxDigits: 2);
    final values = <({String label, String value})>[
      if (entry.weightKg != null)
        (label: strings.weightKg, value: fmt(entry.weightKg)),
      if (entry.bodyFatPercentage != null)
        (label: strings.bodyFatPercentage, value: fmt(entry.bodyFatPercentage)),
      if (entry.waistCm != null)
        (label: strings.waistCm, value: fmt(entry.waistCm)),
      if (entry.chestCm != null)
        (label: strings.chestCm, value: fmt(entry.chestCm)),
      if (entry.armCm != null) (label: strings.armCm, value: fmt(entry.armCm)),
    ];

    return OmrCard(
      onTap: () {
        ProgressFormScreen.push(
          context,
          viewModel: viewModel,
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
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  borderRadius: BorderRadius.circular(AppRadii.sm),
                  color: AppColors.silverMid.withValues(alpha: 0.14),
                  border: Border.all(
                    color: AppColors.silverMid.withValues(alpha: 0.4),
                  ),
                ),
                child: Text(
                  formatInteger(entry.measuredOn.day, locale: locale),
                  style: AppText.stat.copyWith(
                    color: AppColors.silver,
                    fontSize: AppFontSizes.titleLarge,
                  ),
                ),
              ),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: Text(
                  formatDate(entry.measuredOn, locale: locale),
                  style: AppText.title,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                ),
              ),
              IconPill(
                icon: AppIcons.trash,
                tooltip: strings.deleteMeasurement,
                onPressed: () => _confirmDelete(context),
              ),
            ],
          ),
          if (values.isNotEmpty) ...[
            const SizedBox(height: AppSpacing.sm),
            Wrap(
              spacing: AppSpacing.lg,
              runSpacing: AppSpacing.xs,
              children: [
                for (final item in values)
                  Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        item.value,
                        style: AppText.stat.copyWith(
                          fontSize: AppFontSizes.titleLarge,
                        ),
                      ),
                      Text(item.label, style: AppText.microLabel),
                    ],
                  ),
              ],
            ),
          ],
        ],
      ),
    );
  }

  Future<void> _confirmDelete(BuildContext context) async {
    final confirmed = await showOmrDialog<bool>(
      context: context,
      builder: (context) => OmrDialog(
        title: strings.deleteMeasurement,
        message: strings.deleteMeasurementConfirm,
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
