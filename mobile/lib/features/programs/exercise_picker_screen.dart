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
import 'program_ui.dart';

/// Picks one exercise from the shared catalog (category chips use the
/// backend `?category=` filter, search is applied locally). Pops with the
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

class _ExercisePickerScreenState extends State<ExercisePickerScreen> {
  LibraryViewModel? _viewModel;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _viewModel ??= LibraryViewModel(
      repository: widget.repository ?? AppScope.of(context).exercises,
    )..load();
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
                        prefixIcon: const Icon(Icons.search_rounded, size: 20),
                      ),
                    ),
                  ),
                  if (viewModel.categories.isNotEmpty)
                    CategoryChipRow(
                      categories: viewModel.categories,
                      selected: viewModel.categoryFilter,
                      onSelected: viewModel.setCategory,
                    ),
                  Expanded(
                    child: list.isEmpty
                        ? OmrEmptyPanel(
                            icon: Icons.search_off_rounded,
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
                              return ListTile(
                                tileColor: AppColors.surface,
                                shape: RoundedRectangleBorder(
                                  borderRadius: BorderRadius.circular(
                                    AppRadii.sm,
                                  ),
                                  side: const BorderSide(
                                    color: AppColors.border,
                                  ),
                                ),
                                leading: Icon(
                                  groupIcon(exercise.group),
                                  color: AppColors.goldLight,
                                ),
                                title: Text(
                                  exercise.name,
                                  style: AppText.body,
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                ),
                                subtitle: Text(
                                  '${metricLabel(strings, exercise.metricType)}'
                                  '${exercise.equipment.isEmpty ? '' : '  •  ${exercise.equipment}'}',
                                  style: AppText.secondary,
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                ),
                                onTap: () =>
                                    Navigator.of(context).pop(exercise),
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
