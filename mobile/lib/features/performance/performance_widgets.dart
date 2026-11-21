import 'package:flutter/material.dart';

import '../../components/charts.dart';
import '../../components/common.dart';
import '../../core/formatters.dart';
import '../../data/contract/activation_progress_contract.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/performance_strings.dart';
import 'performance_series.dart';

/// Two-column grid of stat tiles that stays readable at 320 dp and large text
/// (tiles wrap to the next row instead of shrinking).
class StatGrid extends StatelessWidget {
  const StatGrid({required this.children, super.key});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, constraints) {
        final width = (constraints.maxWidth - AppSpacing.sm) / 2;
        return Wrap(
          spacing: AppSpacing.sm,
          runSpacing: AppSpacing.sm,
          children: [
            for (final child in children) SizedBox(width: width, child: child),
          ],
        );
      },
    );
  }
}

/// Chart of one comparable configuration plus the server-computed delta
/// ("+1 rep at 40 kg"). A single data point shows the value and no chart.
class ConfigSeriesView extends StatelessWidget {
  const ConfigSeriesView({
    required this.series,
    required this.strings,
    required this.labelFor,
    super.key,
  });

  final ConfigSeries series;
  final AppStrings strings;
  final String Function(DateTime?) labelFor;

  @override
  Widget build(BuildContext context) {
    final locale = strings.localeName;
    final points = series.points;
    final latest = series.latest;
    final value = series.isDuration
        ? formatSecondsCompact(latest.value.round(), locale: locale)
        : formatInteger(latest.value.round(), locale: locale);
    final delta = latest.delta;
    final positive = delta != null && delta != 0 && _improved(series, delta);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (points.length >= 2)
          AnimatedLineChart(
            data: ChartData(
              labels: [for (final p in points) labelFor(p.at)],
              values: [for (final p in points) p.value],
            ),
            height: 160,
          )
        else
          Text(
            '${strings.perfLatest}: $value',
            key: const ValueKey('series-single'),
            style: AppText.title,
          ),
        const SizedBox(height: AppSpacing.sm),
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Icon(
              positive ? AppIcons.arrowUp : AppIcons.stats,
              size: AppIconSizes.sm,
              color: positive ? AppColors.success : AppColors.silverMid,
            ),
            const SizedBox(width: AppSpacing.xs),
            Expanded(
              child: Text(
                series.deltaLabel(strings),
                key: const ValueKey('series-delta'),
                style: AppText.secondary.copyWith(
                  color: positive ? AppColors.success : AppColors.silver,
                ),
              ),
            ),
          ],
        ),
      ],
    );
  }
}

/// Reps up is better; for plain/distance durations the meaning differs, so
/// only reps metrics are highlighted as an improvement.
bool _improved(ConfigSeries series, int delta) =>
    !series.isDuration && delta > 0;

/// Personal records, newest first as sent by the server.
class RecordsList extends StatelessWidget {
  const RecordsList({required this.records, required this.strings, super.key});

  final List<PerformanceRecord> records;
  final AppStrings strings;

  @override
  Widget build(BuildContext context) {
    final locale = strings.localeName;
    return OmrCard(
      child: Column(
        children: [
          for (final record in records)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: AppSpacing.xs),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Icon(
                    AppIcons.trophy,
                    size: AppIconSizes.sm,
                    color: AppColors.gold,
                  ),
                  const SizedBox(width: AppSpacing.sm),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          record.exerciseName == null
                              ? strings.perfRecordLabel(record.recordType)
                              : '${record.exerciseName} · ${strings.perfRecordLabel(record.recordType)}',
                          style: AppText.body,
                        ),
                        if (record.achievedAt != null)
                          Text(
                            formatDate(
                              record.achievedAt!.toLocal(),
                              locale: locale,
                            ),
                            style: AppText.caption,
                          ),
                      ],
                    ),
                  ),
                  const SizedBox(width: AppSpacing.sm),
                  Text(recordValueText(record, strings), style: AppText.title),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

String recordValueText(PerformanceRecord record, AppStrings strings) {
  final locale = strings.localeName;
  final value = record.value;
  if (value == null) return '—';
  if (record.recordType == 'max_bodyweight_reps') {
    return formatInteger(value.round(), locale: locale);
  }
  final text =
      '${formatDecimal(value, locale: locale, maxDigits: 2)} ${strings.targetWeightShort}';
  final reps = record.reps;
  return reps == null || reps <= 0
      ? text
      : '$text × ${formatInteger(reps, locale: locale)}';
}

/// One set as text: "40 kg × 8", "+10 kg × 8", "12m", "5 km · 25m".
String setSummary(PerformanceSetEntry entry, AppStrings strings) {
  final locale = strings.localeName;
  String kg(double v) =>
      '${formatDecimal(v, locale: locale, maxDigits: 2)} ${strings.targetWeightShort}';
  final reps = entry.reps == null
      ? null
      : formatInteger(entry.reps, locale: locale);
  switch (entry.metricType) {
    case 'bodyweight_reps':
      final load = entry.addedLoadKg;
      final lead = (load == null || load <= 0)
          ? strings.perfBodyweight
          : '+${kg(load)}';
      return reps == null ? lead : '$lead × $reps';
    case 'duration':
      return formatSecondsCompact(entry.durationSeconds, locale: locale);
    case 'distance_duration':
      final d = entry.distanceKm;
      final time = formatSecondsCompact(entry.durationSeconds, locale: locale);
      return d == null
          ? time
          : '${formatDecimal(d, locale: locale, maxDigits: 2)} ${strings.sessionKmShort} · $time';
    default:
      final w = entry.weightKg;
      if (w == null || w <= 0) return reps ?? '—';
      return reps == null ? kg(w) : '${kg(w)} × $reps';
  }
}
