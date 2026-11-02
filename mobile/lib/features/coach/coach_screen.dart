import 'package:flutter/material.dart';

import '../../components/common.dart';
import '../../components/states.dart';
import '../../components/status_chip.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../programs/program_detail_screen.dart';
import '../programs/program_repository.dart';
import '../programs/programs_screen.dart';
import 'coach_models.dart';
import 'coach_repository.dart';
import 'coach_view_model.dart';

/// "My coach": the active coach(es) with profile, coach-assigned programs and
/// the ended relationship history. Coaches are assigned by the administrator,
/// so independent trainees get an explanatory empty state, never a request
/// flow.
class CoachScreen extends StatefulWidget {
  const CoachScreen({this.coaches, this.programs, super.key});

  /// Injection points for tests; default to the controller's repositories.
  final CoachRepository? coaches;
  final ProgramRepository? programs;

  static Future<void> push(BuildContext context) =>
      Navigator.of(context)
          .push(MaterialPageRoute<void>(builder: (_) => const CoachScreen()));

  @override
  State<CoachScreen> createState() => _CoachScreenState();
}

class _CoachScreenState extends State<CoachScreen> {
  CoachViewModel? _viewModel;
  late ProgramRepository _programs;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_viewModel == null) {
      final controller = AppScope.of(context);
      _programs = widget.programs ?? controller.programs;
      _viewModel = CoachViewModel(
        coaches: widget.coaches ?? controller.coaches,
        programs: _programs,
      )..load();
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final viewModel = _viewModel!;

    return Scaffold(
      appBar: AppBar(title: Text(strings.coachTitle)),
      body: ListenableBuilder(
        listenable: viewModel,
        builder: (context, _) {
          switch (viewModel.status) {
            case CoachLoadStatus.loading:
              return const OmrSkeletonPage();
            case CoachLoadStatus.error:
              return OmrErrorPanel(
                message: viewModel.errorMessage ?? strings.errorGeneric,
                onRetry: viewModel.load,
              );
            case CoachLoadStatus.ready:
              if (viewModel.isEmpty) {
                return RefreshIndicator(
                  onRefresh: viewModel.load,
                  child: LayoutBuilder(
                    builder: (context, constraints) => SingleChildScrollView(
                      physics: const AlwaysScrollableScrollPhysics(),
                      child: SizedBox(
                        height: constraints.maxHeight,
                        child: OmrEmptyPanel(
                          icon: Icons.groups_outlined,
                          title: strings.coachEmptyTitle,
                          subtitle: strings.coachEmptySub,
                        ),
                      ),
                    ),
                  ),
                );
              }
              return RefreshIndicator(
                onRefresh: viewModel.load,
                child: Center(
                  child: ConstrainedBox(
                    constraints: const BoxConstraints(
                      maxWidth: AppBreakpoints.contentMax,
                    ),
                    child: ListView(
                      physics: const AlwaysScrollableScrollPhysics(),
                      padding: const EdgeInsetsDirectional.fromSTEB(
                        AppSpacing.lg,
                        AppSpacing.md,
                        AppSpacing.lg,
                        AppSpacing.xl,
                      ),
                      children: [
                        SectionHeader(title: strings.coachCurrentSection),
                        if (viewModel.hasCoach)
                          for (final relationship in viewModel.active)
                            Padding(
                              padding: const EdgeInsets.only(
                                bottom: AppSpacing.md,
                              ),
                              child: _CoachCard(
                                relationship: relationship,
                                info: viewModel
                                    .coachInfo['${relationship.coachId}'],
                              ),
                            )
                        else
                          Padding(
                            padding: const EdgeInsets.only(
                              bottom: AppSpacing.md,
                            ),
                            child: OmrCard(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    strings.coachEmptyTitle,
                                    style: AppText.title,
                                  ),
                                  const SizedBox(height: AppSpacing.xs),
                                  Text(
                                    strings.coachEmptySub,
                                    style: AppText.secondary,
                                  ),
                                ],
                              ),
                            ),
                          ),
                        if (viewModel.hasCoach ||
                            viewModel.coachPrograms.isNotEmpty) ...[
                          SectionHeader(title: strings.coachProgramsSection),
                          if (viewModel.coachPrograms.isEmpty)
                            Padding(
                              padding: const EdgeInsets.only(
                                bottom: AppSpacing.md,
                              ),
                              child: Text(
                                strings.coachNoPrograms,
                                style: AppText.secondary,
                              ),
                            )
                          else
                            for (final program in viewModel.coachPrograms)
                              ProgramCard(
                                program: program,
                                onTap: () => ProgramDetailScreen.push(
                                  context,
                                  program: program,
                                  repository: _programs,
                                ),
                              ),
                        ],
                        if (viewModel.history.isNotEmpty) ...[
                          SectionHeader(title: strings.coachHistorySection),
                          for (final relationship in viewModel.history)
                            Padding(
                              padding: const EdgeInsets.only(
                                bottom: AppSpacing.sm,
                              ),
                              child: _HistoryCard(relationship: relationship),
                            ),
                        ],
                      ],
                    ),
                  ),
                ),
              );
          }
        },
      ),
    );
  }
}

String _typeLabel(AppStrings strings, RelationshipType type) => switch (type) {
  RelationshipType.primary => strings.coachRolePrimary,
  RelationshipType.secondary => strings.coachRoleSecondary,
  RelationshipType.unknown => strings.coachTitle,
};

class _CoachCard extends StatelessWidget {
  const _CoachCard({required this.relationship, this.info});

  final CoachRelationship relationship;
  final CoachInfo? info;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final name = info != null && info!.label.isNotEmpty
        ? info!.label
        : relationship.label;
    final bio = info?.bio.trim() ?? '';

    return OmrCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: 52,
                height: 52,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  color: AppColors.gold.withValues(alpha: 0.10),
                  border: Border.all(
                    color: AppColors.gold.withValues(alpha: 0.4),
                  ),
                ),
                child: const Icon(
                  Icons.sports_gymnastics_rounded,
                  color: AppColors.goldLight,
                ),
              ),
              const SizedBox(width: AppSpacing.md),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      name,
                      style: AppText.title.copyWith(
                        fontSize: AppFontSizes.title,
                      ),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                    const SizedBox(height: AppSpacing.xs),
                    Wrap(
                      spacing: AppSpacing.sm,
                      runSpacing: AppSpacing.xs,
                      children: [
                        OmrStatusChip(
                          label: _typeLabel(strings, relationship.type),
                          color: AppColors.goldLight,
                        ),
                        if (relationship.startedAt != null)
                          Text(
                            '${strings.coachSince} '
                            '${formatDate(relationship.startedAt, locale: locale)}',
                            style: AppText.microLabel,
                          ),
                      ],
                    ),
                  ],
                ),
              ),
            ],
          ),
          if (bio.isNotEmpty) ...[
            const SizedBox(height: AppSpacing.sm),
            Text(bio, style: AppText.secondary),
          ],
        ],
      ),
    );
  }
}

class _HistoryCard extends StatelessWidget {
  const _HistoryCard({required this.relationship});

  final CoachRelationship relationship;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final (label, color) = switch (relationship.status) {
      RelationshipStatus.ended => (strings.coachStatusEnded, AppColors.muted),
      RelationshipStatus.pending => (
        strings.coachStatusPending,
        AppColors.bronze,
      ),
      RelationshipStatus.rejected => (
        strings.coachStatusRejected,
        AppColors.danger,
      ),
      _ => (strings.coachStatusCancelled, AppColors.muted),
    };
    final dates = [
      if (relationship.startedAt != null)
        '${strings.coachSince} '
            '${formatDate(relationship.startedAt, locale: locale)}',
      if (relationship.endedAt != null)
        '${strings.coachEndedOn} '
            '${formatDate(relationship.endedAt, locale: locale)}',
    ].join('  •  ');

    return OmrCard(
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  relationship.label,
                  style: AppText.title,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                ),
                if (dates.isNotEmpty) ...[
                  const SizedBox(height: AppSpacing.hairline),
                  Text(dates, style: AppText.microLabel),
                ],
              ],
            ),
          ),
          const SizedBox(width: AppSpacing.sm),
          OmrStatusChip(label: label, color: color),
        ],
      ),
    );
  }
}
