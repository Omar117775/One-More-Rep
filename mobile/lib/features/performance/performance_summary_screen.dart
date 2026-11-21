import 'package:flutter/material.dart';

import '../../components/common.dart';
import '../../components/list_row.dart';
import '../../components/segmented_control.dart';
import '../../components/states.dart';
import '../../components/stat_tile.dart';
import '../../core/api_exception.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../data/contract/activation_progress_contract.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/performance_strings.dart';
import 'exercise_performance_screen.dart';
import 'performance_repository.dart';
import 'performance_widgets.dart';

/// Period totals, training consistency, most-trained exercises and personal
/// records (GET /trainee/performance/summary). Entry point of the performance
/// section from the Progress areas of the workout paths.
class PerformanceSummaryScreen extends StatefulWidget {
  const PerformanceSummaryScreen({this.repository, super.key});

  /// Test seam; defaults to the app controller's repository.
  final PerformanceRepository? repository;

  static Future<void> push(BuildContext context) => Navigator.of(context).push(
    MaterialPageRoute<void>(builder: (_) => const PerformanceSummaryScreen()),
  );

  @override
  State<PerformanceSummaryScreen> createState() => _State();
}

class _State extends State<PerformanceSummaryScreen> {
  String _period = 'week';
  PerformanceSummary? _summary;
  bool _loading = true;
  String? _error;
  NetworkFailureKind? _networkKind;
  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _load();
  }

  Future<void> _load() async {
    final repo = widget.repository ?? AppScope.of(context).performance;
    final strings = AppStrings.of(context);
    final period = _period;
    setState(() {
      _loading = true;
      _error = null;
      _networkKind = null;
    });
    try {
      final summary = await repo.summary(period: period);
      if (!mounted || period != _period) return;
      setState(() {
        _summary = summary;
        _loading = false;
      });
    } catch (error) {
      if (!mounted || period != _period) return;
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

  void _select(String period) {
    if (period == _period) return;
    setState(() => _period = period);
    _load();
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final summary = _summary;
    final Widget content;
    if (_loading) {
      content = const OmrSkeletonPage();
    } else if (_error != null) {
      content = OmrErrorPanel(
        message: _error!,
        networkKind: _networkKind,
        onRetry: _load,
      );
    } else if (summary == null ||
        (summary.isEmpty && summary.records.isEmpty)) {
      content = OmrEmptyPanel(
        icon: AppIcons.stats,
        title: strings.perfNoDataTitle,
        subtitle: strings.perfNoDataBody,
      );
    } else {
      content = _Body(summary: summary);
    }
    return Scaffold(
      appBar: AppBar(title: Text(strings.perfTitle)),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(
              AppSpacing.lg,
              AppSpacing.md,
              AppSpacing.lg,
              AppSpacing.sm,
            ),
            child: OmrSegmentedControl<String>(
              segments: [
                OmrSegment(value: 'week', label: strings.perfPeriodWeek),
                OmrSegment(value: 'month', label: strings.perfPeriodMonth),
                OmrSegment(value: '90d', label: strings.perfPeriod90d),
              ],
              selected: _period,
              onChanged: _select,
            ),
          ),
          Expanded(child: content),
        ],
      ),
    );
  }
}

class _Body extends StatelessWidget {
  const _Body({required this.summary});

  final PerformanceSummary summary;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    return ListView(
      padding: const EdgeInsets.all(AppSpacing.lg),
      children: [
        StatGrid(
          children: [
            OmrStatTile(
              label: strings.perfSessions,
              value: formatInteger(summary.sessions, locale: locale),
            ),
            OmrStatTile(
              label: strings.perfSets,
              value: formatInteger(summary.sets, locale: locale),
            ),
            OmrStatTile(
              label: strings.perfReps,
              value: formatInteger(summary.reps, locale: locale),
            ),
            OmrStatTile(
              label: strings.perfVolume,
              value: formatInteger(summary.volumeKg.round(), locale: locale),
              unit: strings.targetWeightShort,
            ),
          ],
        ),
        const SizedBox(height: AppSpacing.lg),
        SectionHeader(title: strings.perfConsistency),
        StatGrid(
          children: [
            OmrStatTile(
              label: strings.perfActiveDays,
              value: formatInteger(summary.activeDays, locale: locale),
            ),
            OmrStatTile(
              label: strings.perfPerWeek,
              value: formatDecimal(
                summary.sessionsPerWeek,
                locale: locale,
                maxDigits: 1,
              ),
            ),
          ],
        ),
        const SizedBox(height: AppSpacing.lg),
        if (summary.topExercises.isNotEmpty) ...[
          SectionHeader(title: strings.perfTopExercises),
          OmrListGroup(
            children: [
              for (final top in summary.topExercises)
                OmrListRow(
                  leadingIcon: AppIcons.workout,
                  title: top.exerciseName,
                  subtitle:
                      '${formatInteger(top.sets, locale: locale)} ${strings.perfSets} · '
                      '${formatInteger(top.volumeKg.round(), locale: locale)} ${strings.targetWeightShort}',
                  onTap: top.exerciseId == null
                      ? null
                      : () => ExercisePerformanceScreen.push(
                          context,
                          exerciseId: top.exerciseId!,
                          exerciseName: top.exerciseName,
                        ),
                ),
            ],
          ),
          const SizedBox(height: AppSpacing.lg),
        ],
        SectionHeader(title: strings.perfRecordsTitle),
        if (summary.records.isEmpty)
          Text(strings.perfNoRecords, style: AppText.secondary)
        else
          RecordsList(records: summary.records, strings: strings),
        const SizedBox(height: AppSpacing.lg),
      ],
    );
  }
}
