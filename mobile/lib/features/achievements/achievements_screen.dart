import 'package:flutter/material.dart';

import '../../components/common.dart';
import '../../components/metal_text.dart';
import '../../components/progress_ring.dart';
import '../../components/states.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import 'achievement.dart';
import 'achievements_repository.dart';
import 'achievements_view_model.dart';
import '../../design/app_icons.dart';

/// Real achievements: earned badges (gold accent), locked badges with
/// progress and the weekly streak. All values come from
/// `GET /trainee/achievements`; the client never computes awards.
class AchievementsScreen extends StatefulWidget {
  const AchievementsScreen({this.repository, super.key});

  final AchievementsRepository? repository;

  static Future<void> push(BuildContext context) => Navigator.of(
    context,
  ).push(MaterialPageRoute<void>(builder: (_) => const AchievementsScreen()));

  @override
  State<AchievementsScreen> createState() => _AchievementsScreenState();
}

class _AchievementsScreenState extends State<AchievementsScreen> {
  AchievementsViewModel? _viewModel;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _viewModel ??= AchievementsViewModel(
      widget.repository ?? AppScope.of(context).achievements,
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
      appBar: AppBar(title: Text(strings.achievementsTitle)),
      body: ListenableBuilder(
        listenable: viewModel,
        builder: (context, _) => switch (viewModel.status) {
          AchievementsStatus.loading => const OmrSkeletonPage(),
          AchievementsStatus.error => OmrErrorPanel(
            message: viewModel.errorMessage ?? strings.errorGeneric,
            onRetry: viewModel.load,
          ),
          AchievementsStatus.empty => OmrEmptyPanel(
            icon: AppIcons.medal,
            title: strings.achievementsEmptyTitle,
            subtitle: strings.achievementsEmptySubtitle,
          ),
          AchievementsStatus.ready => RefreshIndicator(
            onRefresh: viewModel.load,
            child: _AchievementsBody(overview: viewModel.overview!),
          ),
        },
      ),
    );
  }
}

class _AchievementsBody extends StatelessWidget {
  const _AchievementsBody({required this.overview});

  final AchievementOverview overview;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Center(
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: AppBreakpoints.contentMax),
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.all(AppSpacing.lg),
          children: [
            _StreakCard(streak: overview.streak),
            const SizedBox(height: AppSpacing.lg),
            SectionHeader(
              title:
                  '${strings.achievementsEarnedSection} · '
                  // Same digit policy as the rest of the screen (device QA:
                  // the header showed Latin "0/7" in Arabic).
                  '${formatInteger(overview.earned.length, locale: strings.localeName)}'
                  '/${formatInteger(overview.total, locale: strings.localeName)}',
            ),
            if (overview.earned.isEmpty)
              Padding(
                padding: const EdgeInsets.only(bottom: AppSpacing.md),
                child: Text(
                  strings.achievementsNoneEarned,
                  style: AppText.secondary,
                ),
              ),
            for (final badge in overview.earned) ...[
              _BadgeTile(badge: badge),
              const SizedBox(height: AppSpacing.sm),
            ],
            if (overview.locked.isNotEmpty) ...[
              const SizedBox(height: AppSpacing.md),
              SectionHeader(title: strings.achievementsLockedSection),
              for (final badge in overview.locked) ...[
                _BadgeTile(badge: badge),
                const SizedBox(height: AppSpacing.sm),
              ],
            ],
          ],
        ),
      ),
    );
  }
}

class _StreakCard extends StatelessWidget {
  const _StreakCard({required this.streak});

  final AchievementStreak streak;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final target = streak.targetWeeks <= 0 ? 1 : streak.targetWeeks;
    return OmrCard(
      metal: true,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(strings.achievementsStreakTitle, style: AppText.microLabel),
          const SizedBox(height: AppSpacing.sm),
          Row(
            children: [
              OmrProgressRing(
                value: (streak.currentWeeks / target).clamp(0.0, 1.0),
                centerLabel: formatInteger(streak.currentWeeks, locale: locale),
                caption: strings.achievementsWeeks,
                size: 88,
              ),
              const SizedBox(width: AppSpacing.md),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    _StreakFigure(
                      label: strings.achievementsStreakCurrent,
                      value:
                          '${formatInteger(streak.currentWeeks, locale: locale)} '
                          '${strings.achievementsWeeks}',
                    ),
                    const SizedBox(height: AppSpacing.xs),
                    _StreakFigure(
                      label: strings.achievementsStreakBest,
                      value:
                          '${formatInteger(streak.bestWeeks, locale: locale)} '
                          '${strings.achievementsWeeks}',
                    ),
                  ],
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

class _StreakFigure extends StatelessWidget {
  const _StreakFigure({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: AppText.caption),
        OmrMetalText(
          value,
          style: AppText.stat.copyWith(fontSize: AppFontSizes.heading),
          gradient: AppGradients.gold,
          maxLines: 1,
        ),
      ],
    );
  }
}

/// Earned badges use gold metal (gold medallion, metal card, gold edge);
/// locked badges are muted graphite with a lock and a gold progress bar.
class _BadgeTile extends StatelessWidget {
  const _BadgeTile({required this.badge});

  final Achievement badge;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final earned = badge.isEarned;
    final description = strings.achievementDescription(badge.key);
    final body = Row(
      children: [
        _Medallion(earned: earned),
        const SizedBox(width: AppSpacing.md),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                strings.achievementTitle(badge.key),
                style: AppText.title.copyWith(
                  color: earned ? AppColors.white : AppColors.silverMid,
                ),
              ),
              if (description != null)
                Text(description, style: AppText.secondary),
              const SizedBox(height: AppSpacing.xs),
              if (earned)
                Text(
                  '${strings.achievementsEarnedOn} '
                  '${formatDate(badge.earnedAt?.toLocal(), locale: locale)}',
                  style: AppText.caption.copyWith(color: AppColors.goldLight),
                )
              else
                _ProgressRow(badge: badge, locale: locale),
            ],
          ),
        ),
      ],
    );
    return Semantics(
      container: true,
      child: earned
          ? DecoratedBox(
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(AppRadii.md),
                border: Border.all(color: AppColors.gold),
              ),
              child: OmrCard(metal: true, child: body),
            )
          : OmrCard(child: body),
    );
  }
}

class _Medallion extends StatelessWidget {
  const _Medallion({required this.earned});

  final bool earned;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: AppIconSizes.xl,
      height: AppIconSizes.xl,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        gradient: earned ? AppGradients.gold : null,
        color: earned ? null : AppColors.surfaceLight,
        borderRadius: BorderRadius.circular(AppRadii.md),
        border: Border.all(
          color: earned ? AppColors.goldLight : AppColors.border,
        ),
      ),
      child: Icon(
        earned ? AppIcons.medalActive : AppIcons.lock,
        color: earned ? AppColors.onAccent : AppColors.silverDim,
        size: AppIconSizes.lg,
      ),
    );
  }
}

class _ProgressRow extends StatelessWidget {
  const _ProgressRow({required this.badge, required this.locale});

  final Achievement badge;
  final String locale;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Expanded(
          child: ClipRRect(
            borderRadius: BorderRadius.circular(AppRadii.xs),
            child: LinearProgressIndicator(
              value: badge.fraction,
              minHeight: AppSpacing.xs,
              backgroundColor: AppColors.surfaceHigh,
              valueColor: const AlwaysStoppedAnimation(AppColors.gold),
            ),
          ),
        ),
        const SizedBox(width: AppSpacing.sm),
        Text(
          '${formatInteger(badge.current, locale: locale)} / '
          '${formatInteger(badge.target, locale: locale)}',
          style: AppText.stat.copyWith(fontSize: AppFontSizes.subtitle),
        ),
      ],
    );
  }
}
