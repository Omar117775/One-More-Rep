import 'package:flutter/material.dart';

import '../../components/common.dart';
import '../../components/metal_text.dart';
import '../../components/states.dart';
import '../../components/status_chip.dart';
import '../../core/api_exception.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/count_strings.dart';
import 'personal_record.dart';
import 'personal_records_repository.dart';
import '../../design/app_icons.dart';

/// Personal records grouped per exercise: type, value, date and source
/// session. Estimated 1RM values are labeled as calculated estimates.
class PersonalRecordsScreen extends StatefulWidget {
  const PersonalRecordsScreen({this.repository, this.sessionIds, super.key});

  final PersonalRecordsRepository? repository;

  /// When set, only records set in these workout sessions are shown (used by
  /// the Workout tab to keep coach and personal training apart).
  final Set<String>? sessionIds;

  static Future<void> push(BuildContext context, {Set<String>? sessionIds}) =>
      Navigator.of(context).push(
        MaterialPageRoute<void>(
          builder: (_) => PersonalRecordsScreen(sessionIds: sessionIds),
        ),
      );

  @override
  State<PersonalRecordsScreen> createState() => _PersonalRecordsScreenState();
}

enum _Status { loading, error, ready }

class _PersonalRecordsScreenState extends State<PersonalRecordsScreen> {
  _Status _status = _Status.loading;
  String? _error;
  List<ExerciseRecords> _groups = const [];
  PersonalRecordsRepository? _repository;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_repository == null) {
      _repository = widget.repository ?? AppScope.of(context).personalRecords;
      _load();
    }
  }

  Future<void> _load() async {
    setState(() => _status = _Status.loading);
    try {
      var records = await _repository!.records();
      final only = widget.sessionIds;
      if (only != null) {
        records = [
          for (final r in records)
            if (r.sessionId != null && only.contains('${r.sessionId}')) r,
        ];
      }
      if (!mounted) return;
      setState(() {
        _groups = groupRecordsByExercise(records);
        _status = _Status.ready;
      });
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _error = error is ApiException ? error.message : null;
        _status = _Status.error;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(strings.recordsTitle)),
      body: switch (_status) {
        _Status.loading => const OmrSkeletonPage(),
        _Status.error => OmrErrorPanel(
          message: _error ?? strings.errorGeneric,
          onRetry: _load,
        ),
        _Status.ready =>
          _groups.isEmpty
              ? OmrEmptyPanel(
                  icon: AppIcons.trophy,
                  title: strings.recordsEmpty,
                  subtitle: strings.recordsEmptySub,
                )
              : RefreshIndicator(
                  onRefresh: _load,
                  child: Center(
                    child: ConstrainedBox(
                      constraints: const BoxConstraints(
                        maxWidth: AppBreakpoints.contentMax,
                      ),
                      child: ListView.separated(
                        physics: const AlwaysScrollableScrollPhysics(),
                        padding: const EdgeInsets.all(AppSpacing.lg),
                        itemCount: _groups.length,
                        separatorBuilder: (_, _) =>
                            const SizedBox(height: AppSpacing.md),
                        itemBuilder: (context, index) =>
                            _ExerciseRecordsCard(group: _groups[index]),
                      ),
                    ),
                  ),
                ),
      },
    );
  }
}

String recordTypeLabel(AppStrings strings, PersonalRecordType type) =>
    switch (type) {
      PersonalRecordType.maxWeight => strings.recordMaxWeight,
      PersonalRecordType.estimated1rm => strings.recordE1rm,
      PersonalRecordType.maxBodyweightReps => strings.recordMaxBodyweightReps,
      PersonalRecordType.unknown => strings.recordsTitle,
    };

/// Display value, e.g. `100 kg` or `20 reps`.
String recordValueText(
  AppStrings strings,
  String locale,
  PersonalRecord record,
) {
  final number = formatDecimal(record.value, locale: locale, maxDigits: 2);
  return record.type.isWeight
      ? withUnit(number, strings.unitKg)
      : withUnit(number, strings.recordRepsUnit);
}

class _ExerciseRecordsCard extends StatelessWidget {
  const _ExerciseRecordsCard({required this.group});

  final ExerciseRecords group;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    return OmrCard(
      metal: true,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(
                AppIcons.trophyActive,
                color: AppColors.goldLight,
                size: AppIconSizes.md,
              ),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: Text(
                  group.exerciseName,
                  style: AppText.title,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                ),
              ),
            ],
          ),
          const SizedBox(height: AppSpacing.sm),
          for (final record in group.records)
            Padding(
              padding: const EdgeInsets.only(bottom: AppSpacing.sm),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          recordTypeLabel(strings, record.type),
                          style: AppText.secondary,
                        ),
                      ),
                      if (record.type.isEstimate)
                        Flexible(
                          child: OmrStatusChip(
                            label: strings.recordEstimatedNote,
                            color: AppColors.bronze,
                          ),
                        ),
                    ],
                  ),
                  const SizedBox(height: AppSpacing.hairline),
                  OmrMetalText(
                    recordValueText(strings, locale, record),
                    style: AppText.stat,
                    gradient: AppGradients.gold,
                    maxLines: 1,
                  ),
                  Text(
                    [
                      if (record.reps != null && record.type.isWeight)
                        strings.recordAtReps.replaceAll(
                          '{reps}',
                          formatInteger(record.reps, locale: locale),
                        ),
                      formatDate(record.achievedAt, locale: locale),
                      if (record.sessionId != null)
                        '${strings.recordSession} #${formatInteger(num.tryParse('${record.sessionId}'), locale: locale, fallback: '${record.sessionId}')}',
                    ].join('  •  '),
                    style: AppText.microLabel.copyWith(
                      fontSize: AppFontSizes.small,
                    ),
                  ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}
