import 'package:flutter/material.dart';

import '../../components/chip_strip.dart';
import '../../components/common.dart';
import '../../components/states.dart';
import '../../core/app_scope.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import 'exercise.dart';
import 'exercise_detail_screen.dart';
import 'exercise_repository.dart';
import 'exercise_ui.dart';
import 'library_view_model.dart';
import '../../design/app_icons.dart';

/// Exercise library: search field, group/type filter chips and the catalog
/// cards served by the backend. Detail opens via the theme page transition.
class LibraryScreen extends StatefulWidget {
  const LibraryScreen({this.repository, super.key});

  /// Optional injection point so tests can supply fixtures; defaults to the
  /// controller's API-backed repository.
  final ExerciseRepository? repository;

  static Future<void> push(BuildContext context) =>
      Navigator.of(context)
          .push(MaterialPageRoute<void>(builder: (_) => const LibraryScreen()));

  @override
  State<LibraryScreen> createState() => _LibraryScreenState();
}

class _LibraryScreenState extends State<LibraryScreen> {
  LibraryViewModel? _viewModel;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _viewModel ??= LibraryViewModel(
      repository: widget.repository ?? AppScope.of(context).exercises,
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
      appBar: AppBar(title: Text(strings.libraryTitle)),
      body: ListenableBuilder(
        listenable: viewModel,
        builder: (context, _) {
          switch (viewModel.status) {
            case LibraryStatus.loading:
              return const OmrSkeletonPage();
            case LibraryStatus.error:
              return OmrErrorPanel(
                message: viewModel.errorMessage ?? strings.errorGeneric,
                onRetry: viewModel.load,
              );
            case LibraryStatus.ready:
              final list = viewModel.filtered;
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
                        prefixIcon: const Icon(
                          AppIcons.search,
                          size: AppIconSizes.sm,
                        ),
                      ),
                    ),
                  ),
                  _FilterRow(viewModel: viewModel),
                  Expanded(
                    child: list.isEmpty
                        ? OmrEmptyPanel(
                            icon: AppIcons.searchOff,
                            title: strings.libraryEmpty,
                            subtitle: strings.librarySearchHint,
                          )
                        : ListView.separated(
                            padding: const EdgeInsetsDirectional.fromSTEB(
                              AppSpacing.lg,
                              AppSpacing.md,
                              AppSpacing.lg,
                              AppSpacing.xl,
                            ),
                            itemCount: list.length,
                            separatorBuilder: (_, _) =>
                                const SizedBox(height: AppSpacing.sm),
                            itemBuilder: (context, index) =>
                                _ExerciseCard(exercise: list[index]),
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

class _FilterRow extends StatelessWidget {
  const _FilterRow({required this.viewModel});

  final LibraryViewModel viewModel;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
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
        OmrChipStrip<ExerciseGroup>(
          allLabel: strings.libraryAll,
          options: [
            for (final group in ExerciseGroup.values)
              OmrChipOption(value: group, label: groupLabel(strings, group)),
          ],
          selected: viewModel.groupFilter,
          onSelected: viewModel.setGroup,
        ),
        OmrChipStrip<bool>(
          allLabel: strings.libraryAll,
          options: [
            OmrChipOption(value: false, label: strings.typeStrength),
            OmrChipOption(value: true, label: strings.typeCardio),
          ],
          selected: viewModel.typeFilter,
          onSelected: viewModel.setType,
        ),
      ],
    );
  }
}

/// Horizontal category chips fed by GET /exercise-categories. Shared with
/// the program builder's exercise picker.
class CategoryChipRow extends StatelessWidget {
  const CategoryChipRow({
    required this.categories,
    required this.selected,
    required this.onSelected,
    super.key,
  });

  final List<ExerciseCategory> categories;
  final String? selected;
  final ValueChanged<String?> onSelected;

  @override
  Widget build(BuildContext context) {
    return OmrChipStrip<String>(
      allLabel: AppStrings.of(context).libraryAllCategories,
      options: [
        for (final category in categories)
          OmrChipOption(value: category.slug, label: category.name),
      ],
      selected: selected,
      onSelected: onSelected,
    );
  }
}

/// Horizontal difficulty chips; selection maps to the backend
/// `?difficulty=` filter.
class DifficultyChipRow extends StatelessWidget {
  const DifficultyChipRow({
    required this.selected,
    required this.onSelected,
    super.key,
  });

  final ExerciseDifficulty? selected;
  final ValueChanged<ExerciseDifficulty?> onSelected;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return OmrChipStrip<ExerciseDifficulty>(
      allLabel: strings.libraryAllLevels,
      options: [
        for (final level in ExerciseDifficulty.values)
          OmrChipOption(value: level, label: difficultyLabel(strings, level)),
      ],
      selected: selected,
      onSelected: onSelected,
    );
  }
}

/// Dense athletic row: icon tile, name, primary muscle and equipment, and the
/// difficulty pill at the trailing edge.
class _ExerciseCard extends StatelessWidget {
  const _ExerciseCard({required this.exercise});

  final Exercise exercise;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final difficulty = exercise.difficulty;
    final accent = exercise.isCardio ? AppColors.silverMid : AppColors.silver;
    final primary = exercise.primaryMuscles.isNotEmpty
        ? strings.muscle(exercise.primaryMuscles.first)
        : groupLabel(strings, exercise.group);
    final detail = [
      primary,
      if (exercise.equipment.isNotEmpty) exercise.equipment,
    ].join('  •  ');

    return OmrCard(
      padding: const EdgeInsets.all(AppSpacing.sm),
      onTap: () => ExerciseDetailScreen.push(context, exercise),
      child: Row(
        children: [
          Container(
            width: AppSpacing.xl + AppSpacing.xs,
            height: AppSpacing.xl + AppSpacing.xs,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              color: accent.withValues(alpha: 0.14),
              border: Border.all(color: accent.withValues(alpha: 0.4)),
              borderRadius: BorderRadius.circular(AppRadii.sm),
            ),
            child: Icon(
              groupIcon(exercise.group),
              size: AppIconSizes.md,
              color: exercise.isCardio ? AppColors.silverMid : AppColors.silver,
            ),
          ),
          const SizedBox(width: AppSpacing.sm),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  exercise.name,
                  style: AppText.title.copyWith(
                    fontSize: AppFontSizes.bodyLarge,
                  ),
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                ),
                const SizedBox(height: AppSpacing.hairline),
                Text(
                  detail,
                  style: AppText.secondary.copyWith(
                    fontSize: AppFontSizes.label,
                  ),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                ),
              ],
            ),
          ),
          if (difficulty != null) ...[
            const SizedBox(width: AppSpacing.xs),
            ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 96),
              child: FittedBox(
                fit: BoxFit.scaleDown,
                child: DifficultyPill(strings: strings, difficulty: difficulty),
              ),
            ),
          ],
        ],
      ),
    );
  }
}
