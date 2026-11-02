import 'package:flutter/material.dart';

import '../../components/common.dart';
import '../../components/states.dart';
import '../../components/status_chip.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import 'program_builder_screen.dart';
import 'program_detail_screen.dart';
import 'program_repository.dart';
import 'programs_view_model.dart';
import 'workout_program.dart';

/// Programs: coach-assigned programs (read-only) and the trainee's own
/// programs, both served by the backend.
class ProgramsScreen extends StatefulWidget {
  const ProgramsScreen({this.repository, super.key});

  /// Optional injection point so tests can supply fixtures; defaults to the
  /// controller's API-backed repository.
  final ProgramRepository? repository;

  static Future<void> push(BuildContext context) => Navigator.of(context)
      .push(MaterialPageRoute<void>(builder: (_) => const ProgramsScreen()));

  @override
  State<ProgramsScreen> createState() => _ProgramsScreenState();
}

class _ProgramsScreenState extends State<ProgramsScreen> {
  ProgramsViewModel? _viewModel;
  late ProgramRepository _repository;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_viewModel == null) {
      _repository = widget.repository ?? AppScope.of(context).programs;
      _viewModel = ProgramsViewModel(repository: _repository)..load();
    }
  }

  Future<void> _create() async {
    final saved = await ProgramBuilderScreen.push(
      context,
      repository: _repository,
    );
    if (saved == true) await _viewModel!.load();
  }

  Future<void> _open(WorkoutProgram program) async {
    await ProgramDetailScreen.push(
      context,
      program: program,
      repository: _repository,
    );
    if (mounted) await _viewModel!.load();
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final viewModel = _viewModel!;

    return Scaffold(
      appBar: AppBar(
        title: Text(strings.programsTitle),
        actions: [
          IconButton(
            tooltip: strings.programsCreate,
            icon: const Icon(Icons.add_rounded),
            onPressed: _create,
          ),
        ],
      ),
      body: ListenableBuilder(
        listenable: viewModel,
        builder: (context, _) {
          switch (viewModel.status) {
            case ProgramsStatus.loading:
              return const OmrLoading();
            case ProgramsStatus.error:
              return OmrErrorPanel(
                message: viewModel.errorMessage ?? strings.errorGeneric,
                onRetry: viewModel.load,
              );
            case ProgramsStatus.ready:
              final catalog = viewModel.catalog;
              if (catalog.isEmpty) {
                return OmrEmptyPanel(
                  icon: Icons.assignment_outlined,
                  title: strings.programsEmpty,
                  subtitle: strings.programsEmptySub,
                  actionLabel: strings.programsCreate,
                  onAction: _create,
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
                        if (catalog.coachPrograms.isNotEmpty) ...[
                          SectionHeader(title: strings.programsCoachSection),
                          for (final program in catalog.coachPrograms)
                            ProgramCard(
                              program: program,
                              onTap: () => _open(program),
                            ),
                        ],
                        SectionHeader(title: strings.programsOwnSection),
                        if (catalog.ownPrograms.isEmpty)
                          Padding(
                            padding: const EdgeInsets.only(
                              bottom: AppSpacing.md,
                            ),
                            child: Text(
                              strings.programsOwnEmpty,
                              style: AppText.secondary,
                            ),
                          )
                        else
                          for (final program in catalog.ownPrograms)
                            ProgramCard(
                              program: program,
                              onTap: () => _open(program),
                            ),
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

class ProgramCard extends StatelessWidget {
  const ProgramCard({required this.program, required this.onTap, super.key});

  final WorkoutProgram program;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;

    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpacing.md),
      child: OmrCard(
        onTap: onTap,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    program.name,
                    style: AppText.title.copyWith(fontSize: AppFontSizes.title),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
                const SizedBox(width: AppSpacing.sm),
                OmrStatusChip(
                  label: program.isActive
                      ? strings.trainActive
                      : strings.programsInactive,
                  color: program.isActive
                      ? AppColors.goldLight
                      : AppColors.muted,
                ),
              ],
            ),
            if (program.description.isNotEmpty) ...[
              const SizedBox(height: AppSpacing.xs),
              Text(
                program.description,
                style: AppText.secondary,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
              ),
            ],
            const SizedBox(height: AppSpacing.sm),
            Wrap(
              spacing: AppSpacing.sm,
              runSpacing: AppSpacing.xs,
              children: [
                _MetaChip(
                  icon: Icons.calendar_view_week_rounded,
                  text:
                      '${formatInteger(program.days.length, locale: locale)} ${strings.trainDays}',
                ),
                _MetaChip(
                  icon: Icons.fitness_center,
                  text:
                      '${formatInteger(program.totalExercises, locale: locale)} ${strings.exercisesCount}',
                ),
                if (!program.isOwn)
                  _MetaChip(
                    icon: Icons.lock_outline_rounded,
                    text: strings.programsReadOnlyChip,
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class _MetaChip extends StatelessWidget {
  const _MetaChip({required this.icon, required this.text});

  final IconData icon;
  final String text;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(
        horizontal: AppSpacing.sm,
        vertical: 4,
      ),
      decoration: BoxDecoration(
        color: AppColors.surfaceLight,
        borderRadius: BorderRadius.circular(AppRadii.pill),
        border: Border.all(color: AppColors.border),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 13, color: AppColors.goldLight),
          const SizedBox(width: AppSpacing.xxs),
          Text(
            text,
            style: AppText.microLabel.copyWith(
              fontSize: AppFontSizes.small,
              letterSpacing: 0.2,
            ),
          ),
        ],
      ),
    );
  }
}
