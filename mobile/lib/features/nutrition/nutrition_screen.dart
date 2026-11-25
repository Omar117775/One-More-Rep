import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/states.dart';
import '../../core/app_scope.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../coach/coach_repository.dart';
import '../food_log/food_log_screen.dart';
import '../../localization/food_log_strings.dart';
import 'nutrition.dart';
import 'nutrition_builder_screen.dart';
import 'nutrition_detail_screen.dart';
import 'nutrition_repository.dart';
import 'nutrition_ui.dart';
import 'nutrition_view_model.dart';
import '../../design/app_icons.dart';

/// Nutrition plans: "From my coaches" (grouped by coach, read-only) and
/// "My plans" (own, editable). Served by the real trainee API.
class NutritionScreen extends StatefulWidget {
  const NutritionScreen({this.repository, this.coaches, super.key});

  /// Injection points for tests; default to the controller's repositories.
  final NutritionRepository? repository;
  final CoachRepository? coaches;

  static Future<void> push(BuildContext context) => Navigator.of(context)
      .push(MaterialPageRoute<void>(builder: (_) => const NutritionScreen()));

  @override
  State<NutritionScreen> createState() => _NutritionScreenState();
}

class _NutritionScreenState extends State<NutritionScreen>
    with SingleTickerProviderStateMixin {
  NutritionViewModel? _viewModel;
  late NutritionRepository _repository;
  late final TabController _tabs = TabController(length: 2, vsync: this);
  ValueNotifier<int>? _revision;

  /// A Spartan AI plan was saved: reload and show "My plans".
  void _onPlanSaved() {
    _viewModel?.load();
    _tabs.index = 1;
  }

  @override
  void dispose() {
    _revision?.removeListener(_onPlanSaved);
    _tabs.dispose();
    super.dispose();
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_viewModel == null) {
      final controller = AppScope.of(context);
      _revision = controller.nutritionRevision..addListener(_onPlanSaved);
      _repository = widget.repository ?? controller.nutrition;
      _viewModel = NutritionViewModel(
        repository: _repository,
        coaches: widget.coaches ?? controller.coaches,
      )..load();
    }
  }

  Future<void> _create() async {
    final saved = await NutritionBuilderScreen.push(
      context,
      repository: _repository,
    );
    if (saved == true) await _viewModel!.load();
  }

  Future<void> _open(
    NutritionPlan plan, {
    String? coachName,
    bool lapsed = false,
  }) async {
    await NutritionPlanDetailScreen.push(
      context,
      plan: plan,
      repository: _repository,
      coachName: coachName,
      readOnlyHistory: lapsed,
    );
    if (mounted) await _viewModel!.load();
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final viewModel = _viewModel!;
    return ListenableBuilder(
      listenable: viewModel,
      builder: (context, _) {
        final ready = viewModel.status == NutritionStatus.ready;
        return Scaffold(
          appBar: AppBar(
            title: Text(strings.nutritionTitle),
            actions: [
              IconButton(
                tooltip: strings.foodLogOpen,
                icon: const Icon(AppIcons.checklist),
                onPressed: () => FoodLogScreen.push(context),
              ),
              IconButton(
                tooltip: strings.nutritionCreate,
                icon: const Icon(AppIcons.add),
                onPressed: ready ? _create : null,
              ),
            ],
            bottom: ready
                ? TabBar(
                    controller: _tabs,
                    tabs: [
                      Tab(text: strings.nutritionTabCoaches),
                      Tab(text: strings.nutritionTabMine),
                    ],
                  )
                : null,
          ),
          body: switch (viewModel.status) {
            NutritionStatus.loading => const OmrSkeletonPage(),
            NutritionStatus.error => OmrErrorPanel(
              message: viewModel.errorMessage ?? strings.errorGeneric,
              onRetry: viewModel.load,
            ),
            NutritionStatus.ready => TabBarView(
              controller: _tabs,
              children: [
                _CoachTab(viewModel: viewModel, onOpen: _open),
                _OwnTab(viewModel: viewModel, onOpen: _open, onCreate: _create),
              ],
            ),
          },
        );
      },
    );
  }
}

class _Scrollable extends StatelessWidget {
  const _Scrollable({required this.onRefresh, required this.children});

  final Future<void> Function() onRefresh;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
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
            children: children,
          ),
        ),
      ),
    );
  }
}

typedef _OpenPlan = Future<void> Function(
  NutritionPlan plan, {
  String? coachName,
  bool lapsed,
});

class _CoachTab extends StatelessWidget {
  const _CoachTab({required this.viewModel, required this.onOpen});

  final NutritionViewModel viewModel;
  final _OpenPlan onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    if (viewModel.groups.isEmpty) {
      return OmrRefreshableEmpty(
        onRefresh: viewModel.load,
        child: OmrEmptyPanel(
          icon: AppIcons.nutrition,
          title: strings.nutritionEmptyTitle,
          subtitle: strings.nutritionEmptyCoachSub,
        ),
      );
    }
    return _Scrollable(
      onRefresh: viewModel.load,
      children: [
        for (final group in viewModel.groups) ...[
          SectionHeader(
            title: group.coachName ?? strings.nutritionCoachGroupFallback,
          ),
          for (final plan in group.plans)
            NutritionPlanCard(
              plan: plan,
              coachName: group.coachName,
              readOnlyHistory: group.lapsed,
              onTap: () => onOpen(
                plan,
                coachName: group.coachName,
                lapsed: group.lapsed,
              ),
            ),
        ],
      ],
    );
  }
}

class _OwnTab extends StatelessWidget {
  const _OwnTab({
    required this.viewModel,
    required this.onOpen,
    required this.onCreate,
  });

  final NutritionViewModel viewModel;
  final _OpenPlan onOpen;
  final VoidCallback onCreate;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    if (viewModel.ownPlans.isEmpty) {
      return OmrRefreshableEmpty(
        onRefresh: viewModel.load,
        child: OmrEmptyPanel(
          icon: AppIcons.nutrition,
          title: strings.nutritionEmptyTitle,
          subtitle: strings.nutritionEmptyOwnSub,
          actionLabel: strings.nutritionCreate,
          onAction: onCreate,
        ),
      );
    }
    return _Scrollable(
      onRefresh: viewModel.load,
      children: [
        for (final plan in viewModel.ownPlans)
          NutritionPlanCard(plan: plan, onTap: () => onOpen(plan)),
        OmrButton(
          variant: OmrButtonVariant.secondary,
          icon: AppIcons.add,
          label: strings.nutritionCreate,
          onPressed: onCreate,
        ),
      ],
    );
  }
}
