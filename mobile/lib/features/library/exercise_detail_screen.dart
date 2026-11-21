import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/list_row.dart';
import '../../components/metal_text.dart';
import '../../components/meta_chip.dart';
import '../../components/states.dart';
import '../../core/api_exception.dart';
import '../../core/app_scope.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/performance_strings.dart';
import '../performance/exercise_performance_screen.dart';
import '../programs/program_ui.dart';
import 'exercise.dart';
import 'exercise_repository.dart';
import 'exercise_ui.dart';
import '../../design/app_icons.dart';

/// Read-only exercise detail. Opened with an already-loaded [Exercise] (list
/// payloads carry every field) or with an [exerciseId] that is fetched with
/// skeleton / error / retry states.
class ExerciseDetailScreen extends StatefulWidget {
  const ExerciseDetailScreen({
    this.exercise,
    this.exerciseId,
    this.repository,
    super.key,
  }) : assert(exercise != null || exerciseId != null);

  final Exercise? exercise;
  final String? exerciseId;
  final ExerciseRepository? repository;

  static Future<void> push(BuildContext context, Exercise exercise) {
    return Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => ExerciseDetailScreen(exercise: exercise),
      ),
    );
  }

  @override
  State<ExerciseDetailScreen> createState() => _ExerciseDetailScreenState();
}

class _ExerciseDetailScreenState extends State<ExerciseDetailScreen> {
  Exercise? _exercise;
  String? _error;
  bool _loading = false;
  bool _started = false;

  @override
  void initState() {
    super.initState();
    _exercise = widget.exercise;
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_started && _exercise == null) {
      _started = true;
      _load();
    }
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    final repository = widget.repository ?? AppScope.of(context).exercises;
    try {
      final result = await repository.exercise(widget.exerciseId!);
      if (!mounted) return;
      setState(() {
        _exercise = result;
        _loading = false;
      });
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _error = error is ApiException
            ? error.message
            : AppStrings.of(context).errorGeneric;
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final exercise = _exercise;
    final Widget body;
    if (exercise != null) {
      body = _DetailBody(exercise: exercise);
    } else if (_error != null && !_loading) {
      body = OmrErrorPanel(message: _error!, onRetry: _load);
    } else {
      body = const OmrSkeletonPage();
    }
    return Scaffold(
      appBar: AppBar(title: Text(strings.libraryTitle)),
      body: body,
    );
  }
}

class _DetailBody extends StatelessWidget {
  const _DetailBody({required this.exercise});

  final Exercise exercise;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final difficulty = exercise.difficulty;
    final steps = instructionSteps(exercise.instructions);
    final video = exercise.videoUrl;

    return ListView(
      padding: const EdgeInsets.all(AppSpacing.lg),
      children: [
        ExerciseImage(exercise: exercise, height: 180),
        if (exercise.imageUrl != null &&
            (exercise.imageCredit?.isNotEmpty ?? false))
          Padding(
            padding: const EdgeInsetsDirectional.only(top: AppSpacing.xxs),
            child: Text(
              '${strings.imageCreditPrefix}: ${exercise.imageCredit}',
              style: AppText.caption,
            ),
          ),
        const SizedBox(height: AppSpacing.md),
        OmrMetalText(exercise.name, style: AppText.headline),
        const SizedBox(height: AppSpacing.xs),
        Wrap(
          spacing: AppSpacing.sm,
          runSpacing: AppSpacing.xs,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            if (difficulty != null)
              DifficultyPill(strings: strings, difficulty: difficulty),
            for (final name in exercise.categoryNames)
              OmrMetaChip(text: name, icon: AppIcons.tag),
          ],
        ),
        const SizedBox(height: AppSpacing.sm),
        Wrap(
          spacing: AppSpacing.sm,
          runSpacing: AppSpacing.xs,
          children: [
            OmrMetaChip(text: groupLabel(strings, exercise.group)),
            OmrMetaChip(
              text: exercise.isCardio
                  ? strings.typeCardio
                  : strings.typeStrength,
            ),
            if (exercise.equipment.isNotEmpty)
              OmrMetaChip(
                text: '${strings.equipmentLabel} ${exercise.equipment}',
                icon: AppIcons.workout,
              ),
            OmrMetaChip(
              text: metricLabel(strings, exercise.metricType),
              icon: AppIcons.measure,
            ),
          ],
        ),
        if (!exercise.isReviewed) ...[
          const SizedBox(height: AppSpacing.md),
          _DraftNote(text: strings.exerciseDraftNote),
        ],
        const SizedBox(height: AppSpacing.lg),
        OmrListGroup(
          children: [
            OmrListRow(
              leadingIcon: AppIcons.stats,
              title: strings.perfYourProgress,
              subtitle: strings.perfOpen,
              onTap: () => ExercisePerformanceScreen.push(
                context,
                exerciseId: exercise.id,
                exerciseName: exercise.name,
              ),
            ),
          ],
        ),
        const SizedBox(height: AppSpacing.lg),
        if (!exercise.hasGuidance)
          OmrCard(
            child: Column(
              children: [
                const Icon(
                  AppIcons.book,
                  color: AppColors.silver,
                  size: AppIconSizes.lg,
                ),
                const SizedBox(height: AppSpacing.sm),
                Text(
                  strings.exerciseNoGuidance,
                  style: AppText.title,
                  textAlign: TextAlign.center,
                ),
                const SizedBox(height: AppSpacing.xxs),
                Text(
                  strings.exerciseNoGuidanceHint,
                  style: AppText.secondary,
                  textAlign: TextAlign.center,
                ),
              ],
            ),
          ),
        if (exercise.description.isNotEmpty) ...[
          SectionHeader(title: strings.exerciseAboutLabel),
          OmrCard(child: Text(exercise.description, style: AppText.body)),
          const SizedBox(height: AppSpacing.lg),
        ],
        if (exercise.primaryMuscles.isNotEmpty) ...[
          SectionHeader(title: strings.primaryMusclesLabel),
          _MuscleChips(muscles: exercise.primaryMuscles, emphasized: true),
          const SizedBox(height: AppSpacing.lg),
        ],
        if (exercise.secondaryMuscles.isNotEmpty) ...[
          SectionHeader(title: strings.secondaryMusclesLabel),
          _MuscleChips(muscles: exercise.secondaryMuscles),
          const SizedBox(height: AppSpacing.lg),
        ],
        if (steps.isNotEmpty) ...[
          SectionHeader(title: strings.instructionsLabel),
          OmrCard(
            child: steps.length == 1
                ? Text(steps.single, style: AppText.body)
                : Column(
                    children: [
                      for (var i = 0; i < steps.length; i++)
                        _NumberedStep(number: i + 1, text: steps[i]),
                    ],
                  ),
          ),
          const SizedBox(height: AppSpacing.lg),
        ],
        if (exercise.commonMistakes.isNotEmpty) ...[
          SectionHeader(title: strings.commonMistakesLabel),
          OmrCard(
            child: Column(
              children: [
                for (final item in exercise.commonMistakes)
                  _BulletLine(
                    text: item,
                    icon: AppIcons.close,
                    color: AppColors.danger,
                  ),
              ],
            ),
          ),
          const SizedBox(height: AppSpacing.lg),
        ],
        if (exercise.safetyNotes.isNotEmpty) ...[
          _SafetyNotes(notes: exercise.safetyNotes),
          const SizedBox(height: AppSpacing.lg),
        ],
        if (video != null) ...[
          SectionHeader(title: strings.exerciseVideoLabel),
          _VideoLink(url: video),
          const SizedBox(height: AppSpacing.lg),
        ],
        const SizedBox(height: AppSpacing.md),
      ],
    );
  }
}

/// Splits backend instructions into steps: one per non-empty line, with any
/// leading "1." / "2)" numbering removed so the UI numbers them itself.
List<String> instructionSteps(String instructions) => [
  for (final line in instructions.split('\n'))
    if (line.trim().isNotEmpty)
      line.trim().replaceFirst(RegExp(r'^\d+\s*[.)\-:]\s*'), ''),
];

/// Exercise photo when `image_url` is set (with loading/error states), else a
/// token-styled muscle-group icon tile. Never shows a placeholder photo.
class ExerciseImage extends StatelessWidget {
  const ExerciseImage({required this.exercise, this.height = 180, super.key});

  final Exercise exercise;
  final double height;

  @override
  Widget build(BuildContext context) {
    final url = exercise.imageUrl;
    final fallback = _FallbackTile(exercise: exercise, height: height);
    if (url == null) return fallback;
    return ClipRRect(
      borderRadius: BorderRadius.circular(AppRadii.md),
      child: SizedBox(
        height: height,
        width: double.infinity,
        child: Image.network(
          url,
          fit: BoxFit.cover,
          semanticLabel: exercise.name,
          loadingBuilder: (context, child, progress) => progress == null
              ? child
              : OmrSkeleton(height: height, radius: AppRadii.md),
          errorBuilder: (context, error, stack) => fallback,
        ),
      ),
    );
  }
}

class _FallbackTile extends StatelessWidget {
  const _FallbackTile({required this.exercise, required this.height});

  final Exercise exercise;
  final double height;

  @override
  Widget build(BuildContext context) {
    final accent = exercise.isCardio ? AppColors.silverMid : AppColors.silver;
    return Container(
      key: const ValueKey('exercise-image-fallback'),
      height: height,
      width: double.infinity,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        gradient: AppGradients.metal,
        border: Border.all(color: accent.withValues(alpha: 0.5)),
        borderRadius: BorderRadius.circular(AppRadii.md),
      ),
      child: ExcludeSemantics(
        child: Container(
          width: AppIconSizes.xl + AppSpacing.lg,
          height: AppIconSizes.xl + AppSpacing.lg,
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: accent.withValues(alpha: 0.14),
            border: Border.all(color: accent.withValues(alpha: 0.4)),
            borderRadius: BorderRadius.circular(AppRadii.md),
          ),
          child: Icon(
            groupIcon(exercise.group),
            size: AppIconSizes.xl,
            color: exercise.isCardio ? AppColors.silverMid : AppColors.silver,
          ),
        ),
      ),
    );
  }
}

class _DraftNote extends StatelessWidget {
  const _DraftNote({required this.text});

  final String text;

  @override
  Widget build(BuildContext context) {
    return Container(
      key: const ValueKey('exercise-draft-note'),
      padding: const EdgeInsets.all(AppSpacing.sm),
      decoration: BoxDecoration(
        color: AppColors.surfaceLight,
        borderRadius: BorderRadius.circular(AppRadii.md),
        border: Border.all(color: AppColors.border),
      ),
      child: Row(
        children: [
          const Icon(
            AppIcons.pending,
            size: AppIconSizes.xs,
            color: AppColors.muted,
          ),
          const SizedBox(width: AppSpacing.xs),
          Expanded(child: Text(text, style: AppText.secondary)),
        ],
      ),
    );
  }
}

class _MuscleChips extends StatelessWidget {
  const _MuscleChips({required this.muscles, this.emphasized = false});

  final List<String> muscles;
  final bool emphasized;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Align(
      alignment: AlignmentDirectional.centerStart,
      child: Wrap(
        spacing: AppSpacing.sm,
        runSpacing: AppSpacing.xs,
        children: [
          for (final key in muscles)
            OmrMetaChip(
              text: strings.muscle(key),
              icon: emphasized ? AppIcons.bolt : null,
            ),
        ],
      ),
    );
  }
}

class _NumberedStep extends StatelessWidget {
  const _NumberedStep({required this.number, required this.text});

  final int number;
  final String text;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: AppSpacing.xxs),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            width: AppIconSizes.md,
            height: AppIconSizes.md,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(AppRadii.sm),
              color: AppColors.silver.withValues(alpha: 0.14),
              border: Border.all(
                color: AppColors.silver.withValues(alpha: 0.4),
              ),
            ),
            child: Text(
              '$number',
              style: AppText.stat.copyWith(
                fontSize: AppFontSizes.body,
                color: AppColors.silver,
              ),
            ),
          ),
          const SizedBox(width: AppSpacing.sm),
          Expanded(child: Text(text, style: AppText.body)),
        ],
      ),
    );
  }
}

class _BulletLine extends StatelessWidget {
  const _BulletLine({
    required this.text,
    required this.icon,
    required this.color,
  });

  final String text;
  final IconData icon;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: AppSpacing.xxs),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Padding(
            padding: const EdgeInsets.only(top: AppSpacing.hairline),
            child: Icon(icon, size: AppIconSizes.xs + 2, color: color),
          ),
          const SizedBox(width: AppSpacing.sm),
          Expanded(child: Text(text, style: AppText.body)),
        ],
      ),
    );
  }
}

/// Safety panel: warning-tinted surface and edge from tokens, with a clear
/// header so it reads as a caution rather than another list.
class _SafetyNotes extends StatelessWidget {
  const _SafetyNotes({required this.notes});

  final List<String> notes;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(AppSpacing.md),
      decoration: BoxDecoration(
        color: AppColors.warning.withValues(alpha: 0.08),
        borderRadius: BorderRadius.circular(AppRadii.md),
        border: Border.all(color: AppColors.warning.withValues(alpha: 0.35)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(
                AppIcons.warning,
                size: AppIconSizes.sm,
                color: AppColors.warning,
              ),
              const SizedBox(width: AppSpacing.xs),
              Expanded(
                child: Text(
                  strings.safetyNotesLabel,
                  style: AppText.title.copyWith(
                    fontSize: AppFontSizes.subtitle,
                    color: AppColors.warning,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: AppSpacing.xs),
          for (final note in notes)
            _BulletLine(
              text: note,
              icon: AppIcons.flag,
              color: AppColors.warning,
            ),
        ],
      ),
    );
  }
}

/// The https link is shown as selectable text
/// with a copy action and an explanatory note.
class _VideoLink extends StatelessWidget {
  const _VideoLink({required this.url});

  final String url;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return OmrCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(AppIcons.playCircle, color: AppColors.silver),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: SelectableText(
                  url,
                  style: AppText.body.copyWith(color: AppColors.silver),
                  textDirection: TextDirection.ltr,
                ),
              ),
            ],
          ),
          const SizedBox(height: AppSpacing.xs),
          Text(strings.exerciseVideoLinkNote, style: AppText.secondary),
          const SizedBox(height: AppSpacing.sm),
          OmrButton(
            variant: OmrButtonVariant.secondary,
            expand: false,
            icon: AppIcons.copy,
            label: strings.copyLink,
            onPressed: () async {
              await Clipboard.setData(ClipboardData(text: url));
              if (!context.mounted) return;
              ScaffoldMessenger.of(context)
                  .showSnackBar(SnackBar(content: Text(strings.linkCopied)));
            },
          ),
        ],
      ),
    );
  }
}
