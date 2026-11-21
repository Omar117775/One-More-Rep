import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/charts.dart';
import '../../components/common.dart';
import '../../components/metal_text.dart';
import '../../components/states.dart';
import '../../components/stat_tile.dart';
import '../../components/status_chip.dart';
import '../../core/api_exception.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../data/contract/activation_progress_contract.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/performance_strings.dart';
import 'performance_repository.dart';
import 'performance_series.dart';
import 'performance_widgets.dart';

/// Exercise performance over time (owner decision J): reps at the same
/// weight, weight progression, volume, estimated 1RM, personal records and the
/// set history with the exercise-name snapshot. Every number comes from the
/// server; empty data shows an empty state, nothing is invented.
class ExercisePerformanceScreen extends StatefulWidget {
  const ExercisePerformanceScreen({
    required this.exerciseId,
    this.exerciseName,
    this.repository,
    super.key,
  });

  final Object exerciseId;
  final String? exerciseName;

  /// Test seam; defaults to the app controller's repository.
  final PerformanceRepository? repository;

  static Future<void> push(
    BuildContext context, {
    required Object exerciseId,
    String? exerciseName,
  }) => Navigator.of(context).push(
    MaterialPageRoute<void>(
      builder: (_) => ExercisePerformanceScreen(
        exerciseId: exerciseId,
        exerciseName: exerciseName,
      ),
    ),
  );

  @override
  State<ExercisePerformanceScreen> createState() => _State();
}

class _State extends State<ExercisePerformanceScreen> {
  ExercisePerformance? _progress;
  final List<PerformanceSetEntry> _history = [];
  String? _cursor;
  bool _loading = true;
  bool _loadingMore = false;
  String? _error;
  NetworkFailureKind? _networkKind;
  bool _started = false;

  PerformanceRepository get _repo =>
      widget.repository ?? AppScope.of(context).performance;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
      _networkKind = null;
    });
    final strings = AppStrings.of(context);
    try {
      final results = await Future.wait([
        _repo.progress(widget.exerciseId),
        _repo.history(widget.exerciseId),
      ]);
      if (!mounted) return;
      final page = results[1] as PerformanceHistoryPage;
      setState(() {
        _progress = results[0] as ExercisePerformance;
        _history
          ..clear()
          ..addAll(page.entries);
        _cursor = page.nextCursor;
        _loading = false;
      });
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        if (error is ApiException) {
          _networkKind = error.isNetwork ? error.networkKind : null;
          _error = error.message;
        } else {
          _error = strings.errorGeneric;
        }
      });
    }
  }

  Future<void> _loadMore() async {
    final cursor = _cursor;
    if (cursor == null || _loadingMore) return;
    setState(() => _loadingMore = true);
    try {
      final page = await _repo.history(widget.exerciseId, cursor: cursor);
      if (!mounted) return;
      setState(() {
        _history.addAll(page.entries);
        _cursor = page.nextCursor;
        _loadingMore = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() => _loadingMore = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final progress = _progress;
    final Widget body;
    if (_loading) {
      body = const OmrSkeletonPage();
    } else if (_error != null) {
      body = OmrErrorPanel(
        message: _error!,
        networkKind: _networkKind,
        onRetry: _load,
      );
    } else if (progress == null || (progress.isEmpty && _history.isEmpty)) {
      body = OmrEmptyPanel(
        icon: AppIcons.stats,
        title: strings.perfNoDataTitle,
        subtitle: strings.perfNoDataBody,
      );
    } else {
      body = _Content(
        name: _displayName(),
        progress: progress,
        history: _history,
        hasMore: _cursor != null,
        loadingMore: _loadingMore,
        onLoadMore: _loadMore,
      );
    }
    return Scaffold(
      appBar: AppBar(title: Text(strings.perfYourProgress)),
      body: body,
    );
  }

  String _displayName() {
    final given = widget.exerciseName;
    if (given != null && given.isNotEmpty) return given;
    return _history.isNotEmpty ? _history.first.exerciseName : '';
  }
}

class _Content extends StatelessWidget {
  const _Content({
    required this.name,
    required this.progress,
    required this.history,
    required this.hasMore,
    required this.loadingMore,
    required this.onLoadMore,
  });

  final String name;
  final ExercisePerformance progress;
  final List<PerformanceSetEntry> history;
  final bool hasMore;
  final bool loadingMore;
  final VoidCallback onLoadMore;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final sessions = progress.sessions;
    final series = buildConfigSeries(progress);
    final latest = sessions.isEmpty ? null : sessions.last;

    String shortDate(DateTime? d) =>
        d == null ? '' : formatWeekLabel(d.toLocal(), locale: locale);

    final weightData = ChartData(
      labels: [for (final s in sessions) shortDate(s.performedAt)],
      values: [for (final s in sessions) s.maxWeightKg],
    );
    final volumeData = ChartData(
      labels: [for (final s in sessions) shortDate(s.performedAt)],
      values: [for (final s in sessions) s.volumeKg],
    );

    return ListView(
      padding: const EdgeInsets.all(AppSpacing.lg),
      children: [
        if (name.isNotEmpty) OmrMetalText(name, style: AppText.headline),
        Text(strings.perfSnapshotNote, style: AppText.caption),
        const SizedBox(height: AppSpacing.md),
        if (latest != null) ...[
          SectionHeader(title: strings.perfLatestSession),
          StatGrid(
            children: [
              if (latest.maxWeightKg != null)
                OmrStatTile(
                  label: strings.perfMaxWeight,
                  value: formatDecimal(
                    latest.maxWeightKg,
                    locale: locale,
                    maxDigits: 2,
                  ),
                  unit: strings.targetWeightShort,
                  caption: latest.maxWeightDeltaKg == null
                      ? null
                      : strings.perfWeightDelta(
                          latest.maxWeightDeltaKg!,
                          unit: strings.targetWeightShort,
                        ),
                ),
              OmrStatTile(
                label: strings.perfVolume,
                value: formatInteger(latest.volumeKg.round(), locale: locale),
                unit: strings.targetWeightShort,
              ),
              if (latest.estimatedOneRmKg != null)
                OmrStatTile(
                  label: strings.perfEstimated1rm,
                  value: formatDecimal(
                    latest.estimatedOneRmKg,
                    locale: locale,
                    maxDigits: 1,
                  ),
                  unit: strings.targetWeightShort,
                  caption: latest.estimatedOneRmDeltaKg == null
                      ? null
                      : strings.perfWeightDelta(
                          latest.estimatedOneRmDeltaKg!,
                          unit: strings.targetWeightShort,
                        ),
                ),
            ],
          ),
          if (latest.estimatedOneRmKg != null) ...[
            const SizedBox(height: AppSpacing.xs),
            Text(strings.perfEstimateNote, style: AppText.caption),
          ],
          const SizedBox(height: AppSpacing.lg),
        ],
        for (final s in series) ...[
          SectionHeader(title: s.title(strings)),
          OmrCard(
            metal: true,
            child: ConfigSeriesView(
              key: ValueKey('series-${s.metricType}-${s.loadKg}'),
              series: s,
              strings: strings,
              labelFor: shortDate,
            ),
          ),
          const SizedBox(height: AppSpacing.lg),
        ],
        if (weightData.isEmpty == false) ...[
          SectionHeader(title: strings.perfWeightProgress),
          OmrCard(
            metal: true,
            child: AnimatedLineChart(
              key: const ValueKey('weight-chart'),
              data: weightData,
            ),
          ),
          const SizedBox(height: AppSpacing.lg),
        ],
        if (volumeData.isEmpty == false) ...[
          SectionHeader(title: strings.perfVolumeProgress),
          OmrCard(
            metal: true,
            child: AnimatedBarChart(
              key: const ValueKey('volume-chart'),
              data: volumeData,
            ),
          ),
          const SizedBox(height: AppSpacing.lg),
        ],
        if (progress.records.isNotEmpty) ...[
          SectionHeader(title: strings.perfRecordsTitle),
          RecordsList(records: progress.records, strings: strings),
          const SizedBox(height: AppSpacing.lg),
        ],
        if (history.isNotEmpty) ...[
          SectionHeader(title: strings.perfHistory),
          OmrCard(
            child: Column(
              children: [
                for (final entry in history)
                  _HistoryRow(entry: entry, strings: strings),
              ],
            ),
          ),
          if (hasMore) ...[
            const SizedBox(height: AppSpacing.sm),
            OmrButton(
              label: strings.perfLoadMore,
              variant: OmrButtonVariant.secondary,
              loading: loadingMore,
              onPressed: loadingMore ? null : onLoadMore,
            ),
          ],
        ],
        const SizedBox(height: AppSpacing.lg),
      ],
    );
  }
}

class _HistoryRow extends StatelessWidget {
  const _HistoryRow({required this.entry, required this.strings});

  final PerformanceSetEntry entry;
  final AppStrings strings;

  @override
  Widget build(BuildContext context) {
    final locale = strings.localeName;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: AppSpacing.xs),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: Text(
                  entry.exerciseName,
                  style: AppText.body,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                ),
              ),
              const SizedBox(width: AppSpacing.sm),
              Flexible(
                child: Text(
                  setSummary(entry, strings),
                  style: AppText.title,
                  textAlign: TextAlign.end,
                ),
              ),
            ],
          ),
          Wrap(
            spacing: AppSpacing.sm,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              Text(
                formatDateTime(entry.performedAt?.toLocal(), locale: locale),
                style: AppText.caption,
              ),
              if (entry.wasCorrected)
                OmrStatusChip(
                  label: strings.perfCorrected,
                  color: AppColors.silverMid,
                ),
            ],
          ),
          if (entry.notes != null && entry.notes!.isNotEmpty)
            Text(entry.notes!, style: AppText.caption),
        ],
      ),
    );
  }
}
