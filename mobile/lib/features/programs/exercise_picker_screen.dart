import 'package:flutter/material.dart';

import '../../components/states.dart';
import '../../core/app_scope.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../library/exercise.dart';
import '../library/exercise_repository.dart';
import '../library/exercise_ui.dart';
import '../library/library_screen.dart';
import '../library/library_view_model.dart';
import '../../components/common.dart';
import 'builder_widgets.dart';
import '../../design/app_icons.dart';

/// Picks one exercise from the shared catalog plus the trainee's own custom
/// exercises (`include_custom=1`); category chips and search use the backend
/// `?category=` / `?q=` filters. Pops with the
/// chosen [Exercise].
class ExercisePickerScreen extends StatefulWidget {
  const ExercisePickerScreen({this.repository, super.key});

  final ExerciseRepository? repository;

  static Future<Exercise?> push(
    BuildContext context, {
    ExerciseRepository? repository,
  }) {
    return Navigator.of(context).push(
      MaterialPageRoute<Exercise>(
        builder: (_) => ExercisePickerScreen(repository: repository),
      ),
    );
  }

  @override
  State<ExercisePickerScreen> createState() => _ExercisePickerScreenState();
}

String? _detail(AppStrings strings, Exercise exercise) {
  final parts = [
    if (exercise.equipment.isNotEmpty) exercise.equipment,
    if (exercise.primaryMuscles.isNotEmpty)
      strings.muscle(exercise.primaryMuscles.first),
  ];
  return parts.isEmpty ? null : parts.join('  •  ');
}

class _ExercisePickerScreenState extends State<ExercisePickerScreen> {
  LibraryViewModel? _viewModel;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _viewModel ??= LibraryViewModel(
      repository: widget.repository ?? AppScope.of(context).exercises,
      includeCustom: true,
    )..load();
  }

  @override
  void dispose() {
    _viewModel?.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final viewModel = _viewModel!;

    return Scaffold(
      appBar: AppBar(title: Text(strings.pickerTitle)),
      body: ListenableBuilder(
        listenable: viewModel,
        builder: (context, _) {
          switch (viewModel.status) {
            case LibraryStatus.loading:
              return const OmrLoading();
            case LibraryStatus.error:
              return OmrErrorPanel(
                message: viewModel.errorMessage ?? strings.errorGeneric,
                onRetry: viewModel.load,
              );
            case LibraryStatus.ready:
              final list = [
                for (final e in viewModel.filtered)
                  if (!e.isRetired) e,
              ];
              return Column(
                children: [
                  Padding(
                    padding: const EdgeInsetsDirectional.fromSTEB(
                      AppSpacing.lg,
                      AppSpacing.md,
                      AppSpacing.lg,
                      AppSpacing.xs,
                    ),
                    child: TextField(
                      onChanged: viewModel.search,
                      decoration: InputDecoration(
                        hintText: strings.librarySearchHint,
                        prefixIcon: const Icon(AppIcons.search, size: 20),
                      ),
                    ),
                  ),
                  if (viewModel.categories.isNotEmpty)
                    CategoryChipRow(
                      categories: viewModel.categories,
                      selected: viewModel.categoryFilter,
                      onSelected: viewModel.setCategory,
                    ),
                  DifficultyChipRow(
                    selected: viewModel.difficultyFilter,
                    onSelected: viewModel.setDifficulty,
                  ),
                  Expanded(
                    child: list.isEmpty
                        ? OmrEmptyPanel(
                            icon: AppIcons.searchOff,
                            title: strings.libraryEmpty,
                            subtitle: strings.librarySearchHint,
                          )
                        : ListView.separated(
                            padding: const EdgeInsets.all(AppSpacing.lg),
                            itemCount: list.length,
                            separatorBuilder: (_, _) =>
                                const SizedBox(height: AppSpacing.xs),
                            itemBuilder: (context, index) {
                              final exercise = list[index];
                              return OmrCard(
                                key: ValueKey('pick-${exercise.id}'),
                                onTap: () =>
                                    Navigator.of(context).pop(exercise),
                                child: Row(
                                  children: [
                                    Icon(
                                      groupIcon(exercise.group),
                                      color: AppColors.silver,
                                    ),
                                    const SizedBox(width: AppSpacing.sm),
                                    Expanded(
                                      child: Column(
                                        crossAxisAlignment:
                                            CrossAxisAlignment.start,
                                        children: [
                                          Text(
                                            exercise.name,
                                            style: AppText.body,
                                            maxLines: 2,
                                            overflow: TextOverflow.ellipsis,
                                          ),
                                          const SizedBox(
                                            height: AppSpacing.xxs,
                                          ),
                                          ExerciseBadges(
                                            metricType: exercise.metricType,
                                            isCustom: exercise.isCustom,
                                          ),
                                          if (_detail(strings, exercise)
                                              case final detail?)
                                            Padding(
                                              padding: const EdgeInsets.only(
                                                top: AppSpacing.xxs,
                                              ),
                                              child: Text(
                                                detail,
                                                style: AppText.secondary,
                                                maxLines: 1,
                                                overflow: TextOverflow.ellipsis,
                                              ),
                                            ),
                                        ],
                                      ),
                                    ),
                                    if (exercise.difficulty != null)
                                      DifficultyPill(
                                        strings: strings,
                                        difficulty: exercise.difficulty!,
                                      ),
                                  ],
                                ),
                              );
                            },
                          ),
                  ),
                ],
              );
          }
        },
      ),
    );
  }
}
