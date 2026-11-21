import 'package:flutter/material.dart';

import '../../components/common.dart';
import '../../components/states.dart';
import '../../components/status_chip.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../programs/program_repository.dart';
import 'coach_models.dart';
import 'coach_repository.dart';
import 'coach_service_actions.dart';
import 'coach_service_plans_screen.dart';
import 'coach_view_model.dart';
import 'coach_workspace_screen.dart';
import '../../design/app_icons.dart';

/// "My coaches": every active coach with service badges (each opens that
/// coach's workspace) and the ended relationship history. Coaches are assigned by the administrator,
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
  late CoachRepository _coaches;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_viewModel == null) {
      final controller = AppScope.of(context);
      _programs = widget.programs ?? controller.programs;
      _coaches = widget.coaches ?? controller.coaches;
      _viewModel = CoachViewModel(coaches: _coaches)..load();
      _revision = controller.coachRevision..addListener(_reload);
    }
  }

  ValueNotifier<int>? _revision;

  /// A service code was redeemed elsewhere: re-fetch the server's view.
  void _reload() => _viewModel?.load();

  @override
  void dispose() {
    _revision?.removeListener(_reload);
    _viewModel?.dispose();
    super.dispose();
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
                          icon: AppIcons.groups,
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
                                onGetService: (service) =>
                                    CoachServicePlansScreen.push(
                                      context,
                                      coachId: relationship.coachId,
                                      coachName: viewModel.labelFor(
                                        relationship,
                                      ),
                                      service: service,
                                    ),
                                onTap: () => CoachWorkspaceScreen.push(
                                  context,
                                  coachId: relationship.coachId,
                                  title: viewModel.labelFor(relationship),
                                  coaches: _coaches,
                                  programs: _programs,
                                ),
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
  const _CoachCard({
    required this.relationship,
    required this.onTap,
    required this.onGetService,
    this.info,
  });

  final CoachRelationship relationship;
  final CoachInfo? info;
  final VoidCallback onTap;
  final void Function(CoachService service) onGetService;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final name = info != null && info!.label.isNotEmpty
        ? info!.label
        : relationship.label;
    final bio = info?.bio.trim() ?? '';

    final accountName = relationship.coachName.trim();

    return OmrCard(
      metal: true,
      onTap: onTap,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: AppIconSizes.xl + AppSpacing.xs,
                height: AppIconSizes.xl + AppSpacing.xs,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  borderRadius: BorderRadius.circular(AppRadii.md),
                  gradient: AppGradients.silver,
                ),
                child: const Icon(
                  AppIcons.gymnastics,
                  color: AppColors.onAccent,
                  size: AppIconSizes.lg,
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
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                    ),
                    if (accountName.isNotEmpty && accountName != name) ...[
                      Text(
                        accountName,
                        style: AppText.microLabel,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                    ],
                    const SizedBox(height: AppSpacing.xs),
                    Wrap(
                      spacing: AppSpacing.sm,
                      runSpacing: AppSpacing.xs,
                      children: [
                        OmrStatusChip(
                          label: _typeLabel(strings, relationship.type),
                          color: AppColors.silver,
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
              const Icon(
                AppIcons.chevronForward,
                size: AppIconSizes.sm,
                color: AppColors.silverDim,
              ),
            ],
          ),
          if (relationship.services.isNotEmpty) ...[
            const SizedBox(height: AppSpacing.sm),
            CoachServiceBadges(services: relationship.services),
          ],
          if (purchasableServices(relationship.services).isNotEmpty) ...[
            const SizedBox(height: AppSpacing.sm),
            CoachServiceActions(
              services: relationship.services,
              onGet: onGetService,
            ),
          ],
          if (bio.isNotEmpty) ...[
            const SizedBox(height: AppSpacing.sm),
            Text(bio, style: AppText.secondary),
          ],
        ],
      ),
    );
  }
}

/// Workout / Nutrition badges, each with its active-until date. Only
/// services the backend reports as active are shown.
class CoachServiceBadges extends StatelessWidget {
  const CoachServiceBadges({required this.services, super.key});

  final List<ServiceEntitlement> services;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    return Wrap(
      spacing: AppSpacing.sm,
      runSpacing: AppSpacing.xs,
      children: [
        for (final service in CoachService.values)
          if (activeEntitlementFor(services, service) case final active?)
            OmrStatusChip(
              label:
                  '${service == CoachService.workout ? strings.coachServiceWorkout : strings.coachServiceNutrition}'
                  ' · ${active.endsAt == null ? strings.coachServiceOpenEnded : '${strings.coachServiceUntil} ${formatDate(active.endsAt, locale: locale)}'}',
              color: service == CoachService.workout
                  ? AppColors.silver
                  : AppColors.silverMid,
            ),
      ],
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
        AppColors.silverMid,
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
