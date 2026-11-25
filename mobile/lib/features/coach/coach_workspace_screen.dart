import 'package:flutter/material.dart';

import '../../components/common.dart';
import '../../components/states.dart';
import '../../core/app_scope.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../nutrition/nutrition_detail_screen.dart';
import '../nutrition/nutrition_repository.dart';
import '../nutrition/nutrition_ui.dart';
import '../programs/program_detail_screen.dart';
import '../programs/program_repository.dart';
import '../programs/programs_screen.dart';
import 'coach_models.dart';
import 'coach_repository.dart';
import 'coach_screen.dart';
import 'coach_service_actions.dart';
import 'coach_service_plans_screen.dart';
import 'coach_view_model.dart';
import '../../design/app_icons.dart';

/// One coach's workspace: a Workout tab with only that coach's programs and,
/// while the backend reports the nutrition service, a Nutrition tab.
class CoachWorkspaceScreen extends StatefulWidget {
  const CoachWorkspaceScreen({
    required this.coachId,
    required this.title,
    this.coaches,
    this.programs,
    super.key,
  });

  final Object? coachId;
  final String title;

  /// Injection points for tests; default to the controller's repositories.
  final CoachRepository? coaches;
  final ProgramRepository? programs;

  static Future<void> push(
    BuildContext context, {
    required Object? coachId,
    required String title,
    CoachRepository? coaches,
    ProgramRepository? programs,
  }) => Navigator.of(context).push(
    MaterialPageRoute<void>(
      builder: (_) => CoachWorkspaceScreen(
        coachId: coachId,
        title: title,
        coaches: coaches,
        programs: programs,
      ),
    ),
  );

  @override
  State<CoachWorkspaceScreen> createState() => _CoachWorkspaceScreenState();
}

class _CoachWorkspaceScreenState extends State<CoachWorkspaceScreen> {
  CoachWorkspaceViewModel? _viewModel;
  late ProgramRepository _programs;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_viewModel == null) {
      final controller = AppScope.of(context);
      _programs = widget.programs ?? controller.programs;
      _viewModel = CoachWorkspaceViewModel(
        coaches: widget.coaches ?? controller.coaches,
        coachId: widget.coachId,
      )..load();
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

    return ListenableBuilder(
      listenable: viewModel,
      builder: (context, _) {
        final workspace = viewModel.workspace;
        if (viewModel.status != CoachLoadStatus.ready || workspace == null) {
          return Scaffold(
            appBar: AppBar(title: Text(widget.title)),
            body: viewModel.status == CoachLoadStatus.error
                ? OmrErrorPanel(
                    message: viewModel.errorMessage ?? strings.errorGeneric,
                    onRetry: viewModel.load,
                  )
                : const OmrSkeletonPage(),
          );
        }
        final nutrition = workspace.hasNutrition;
        return DefaultTabController(
          key: ValueKey(nutrition),
          length: nutrition ? 2 : 1,
          child: Scaffold(
            appBar: AppBar(
              title: Text(widget.title),
              bottom: nutrition
                  ? TabBar(
                      tabs: [
                        Tab(text: strings.coachTabWorkout),
                        Tab(text: strings.coachTabNutrition),
                      ],
                    )
                  : null,
            ),
            body: TabBarView(
              children: [
                _WorkoutTab(
                  workspace: workspace,
                  programs: _programs,
                  onRefresh: viewModel.load,
                  onGetService: (service) => CoachServicePlansScreen.push(
                    context,
                    coachId: widget.coachId,
                    coachName: widget.title,
                    service: service,
                  ),
                ),
                if (nutrition)
                  _NutritionTab(
                    workspace: workspace,
                    repository: AppScope.of(context).nutrition,
                    onRefresh: viewModel.load,
                  ),
              ],
            ),
          ),
        );
      },
    );
  }
}

class _WorkoutTab extends StatelessWidget {
  const _WorkoutTab({
    required this.workspace,
    required this.programs,
    required this.onRefresh,
    required this.onGetService,
  });

  final CoachWorkspace workspace;
  final ProgramRepository programs;
  final Future<void> Function() onRefresh;
  final void Function(CoachService service) onGetService;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return RefreshIndicator(
      onRefresh: onRefresh,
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
              if (workspace.services.isNotEmpty ||
                  purchasableServices(workspace.services).isNotEmpty)
                Padding(
                  padding: const EdgeInsets.only(bottom: AppSpacing.lg),
                  child: OmrCard(
                    metal: true,
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        if (workspace.services.isNotEmpty)
                          CoachServiceBadges(services: workspace.services),
                        if (workspace.services.isNotEmpty &&
                            purchasableServices(workspace.services).isNotEmpty)
                          const SizedBox(height: AppSpacing.sm),
                        CoachServiceActions(
                          services: workspace.services,
                          onGet: onGetService,
                        ),
                      ],
                    ),
                  ),
                ),
              SectionHeader(title: strings.coachProgramsSection),
              if (workspace.programs.isEmpty)
                OmrCard(
                  child: Text(
                    strings.coachNoPrograms,
                    style: AppText.secondary,
                  ),
                )
              else
                for (final program in workspace.programs)
                  ProgramCard(
                    program: program,
                    onTap: () => ProgramDetailScreen.push(
                      context,
                      program: program,
                      repository: programs,
                    ),
                  ),
            ],
          ),
        ),
      ),
    );
  }
}

/// That coach's nutrition plans from the workspace endpoint. Plans are shown
/// only when the backend reports `available`; they are read-only here.
class _NutritionTab extends StatelessWidget {
  const _NutritionTab({
    required this.workspace,
    required this.repository,
    required this.onRefresh,
  });

  final CoachWorkspace workspace;
  final NutritionRepository repository;
  final Future<void> Function() onRefresh;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final section = workspace.nutrition;
    if (!section.available) {
      return OmrRefreshableEmpty(
        onRefresh: onRefresh,
        child: OmrEmptyPanel(
          icon: AppIcons.nutrition,
          title: strings.coachTabNutrition,
          subtitle: strings.coachNutritionPlaceholder,
        ),
      );
    }
    if (section.plans.isEmpty) {
      return OmrRefreshableEmpty(
        onRefresh: onRefresh,
        child: OmrEmptyPanel(
          icon: AppIcons.nutrition,
          title: strings.nutritionEmptyTitle,
          subtitle: strings.nutritionEmptyCoachSub,
        ),
      );
    }
    final coachName = workspace.coach.label.isEmpty
        ? null
        : workspace.coach.label;
    return RefreshIndicator(
      onRefresh: onRefresh,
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
              for (final plan in section.plans)
                NutritionPlanCard(
                  plan: plan,
                  coachName: coachName,
                  onTap: () => NutritionPlanDetailScreen.push(
                    context,
                    plan: plan,
                    repository: repository,
                    coachName: coachName,
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}
