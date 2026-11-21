import 'package:flutter/material.dart';

import '../../components/segmented_control.dart';
import '../../components/states.dart';
import '../../components/subscription_required.dart';
import '../../core/app_config.dart';
import '../../core/app_scope.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import 'workout_hub_view_model.dart';
import 'workout_path.dart';
import 'workout_path_views.dart';

/// Workout tab: two clearly separated paths. "With a Coach" shows only
/// coach-assigned plans; "Independent" shows only the trainee's own plans and
/// works with no coach. The last-used path is remembered.
class TrainScreen extends StatefulWidget {
  const TrainScreen({super.key});

  @override
  State<TrainScreen> createState() => _TrainScreenState();
}

class _TrainScreenState extends State<TrainScreen> {
  WorkoutHubViewModel? _viewModel;
  ValueNotifier<int>? _revision;

  /// A Spartan AI plan was saved: show the Independent path with fresh data.
  void _onPlanSaved() {
    _viewModel?.selectPath(WorkoutPath.personal);
    _viewModel?.load();
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_viewModel != null) return;
    final controller = AppScope.of(context);
    _revision = controller.workoutRevision..addListener(_onPlanSaved);
    _viewModel = WorkoutHubViewModel(
      train: controller.train,
      programs: controller.programs,
      pathStore: controller.workoutPathStore,
      coaches: AppFeatures.coach ? controller.coaches : null,
      schedule: AppFeatures.schedule ? controller.schedule : null,
      records: AppFeatures.personalRecords ? controller.personalRecords : null,
    )..restorePath();
    _viewModel!.load();
  }

  @override
  void dispose() {
    _revision?.removeListener(_onPlanSaved);
    _viewModel?.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final viewModel = _viewModel!;
    return Scaffold(
      appBar: AppBar(title: Text(strings.navWorkout)),
      body: ListenableBuilder(
        listenable: viewModel,
        builder: (context, _) {
          switch (viewModel.status) {
            case WorkoutHubStatus.loading:
              return const OmrSkeletonPage();
            case WorkoutHubStatus.error:
              if (viewModel.subscriptionRequired) {
                return const Center(
                  child: Padding(
                    padding: EdgeInsets.all(AppSpacing.lg),
                    child: SubscriptionRequiredPanel(),
                  ),
                );
              }
              return OmrErrorPanel(
                message: viewModel.errorMessage ?? strings.errorGeneric,
                onRetry: viewModel.load,
              );
            case WorkoutHubStatus.ready:
              return _Ready(viewModel: viewModel);
          }
        },
      ),
    );
  }
}

class _Ready extends StatelessWidget {
  const _Ready({required this.viewModel});

  final WorkoutHubViewModel viewModel;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final path = viewModel.path;
    return Center(
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: AppBreakpoints.contentMax),
        child: Column(
          children: [
            Padding(
              padding: const EdgeInsetsDirectional.fromSTEB(
                AppSpacing.lg,
                AppSpacing.sm,
                AppSpacing.lg,
                AppSpacing.sm,
              ),
              child: OmrSegmentedControl<WorkoutPath>(
                segments: [
                  OmrSegment(
                    value: WorkoutPath.coach,
                    label: strings.workoutPathCoach,
                    icon: AppIcons.groups,
                  ),
                  OmrSegment(
                    value: WorkoutPath.personal,
                    label: strings.workoutPathPersonal,
                    icon: AppIcons.profile,
                  ),
                ],
                selected: path,
                onChanged: viewModel.selectPath,
              ),
            ),
            Expanded(
              child: RefreshIndicator(
                onRefresh: viewModel.load,
                child: ListView(
                  key: PageStorageKey<WorkoutPath>(path),
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsetsDirectional.fromSTEB(
                    AppSpacing.lg,
                    AppSpacing.sm,
                    AppSpacing.lg,
                    AppSpacing.xl,
                  ),
                  children: [
                    if (path == WorkoutPath.coach)
                      CoachPathView(viewModel: viewModel)
                    else
                      PersonalPathView(viewModel: viewModel),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
