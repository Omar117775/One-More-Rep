import 'package:flutter/material.dart';

import '../../components/common.dart';
import '../../components/states.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import 'achievement.dart';
import 'achievements_repository.dart';
import 'achievements_view_model.dart';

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
            icon: Icons.military_tech_outlined,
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
                  '${overview.earned.length}/${overview.total}',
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
    String weeks(int n) =>
        '${formatInteger(n, locale: locale)} ${strings.achievementsWeeks}';
    return OmrCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(strings.achievementsStreakTitle, style: AppText.microLabel),
          const SizedBox(height: AppSpacing.sm),
          Row(
            children: [
              Expanded(
                child: _StreakFigure(
                  label: strings.achievementsStreakCurrent,
                  value: weeks(streak.currentWeeks),
                ),
              ),
              Expanded(
                child: _StreakFigure(
                  label: strings.achievementsStreakBest,
                  value: weeks(streak.bestWeeks),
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
        const SizedBox(height: AppSpacing.hairline),
        Text(
          value,
          style: AppText.headline.copyWith(color: AppColors.metallicGold),
        ),
      ],
    );
  }
}

class _BadgeTile extends StatelessWidget {
  const _BadgeTile({required this.badge});

  final Achievement badge;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final earned = badge.isEarned;
    final description = strings.achievementDescription(badge.key);
    return Semantics(
      container: true,
      child: DecoratedBox(
        decoration: BoxDecoration(
          color: AppColors.surface,
          borderRadius: BorderRadius.circular(AppRadii.md),
          border: Border.all(
            color: earned ? AppColors.metallicGold : AppColors.border,
          ),
        ),
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.md),
          child: Row(
            children: [
              Icon(
                earned ? Icons.military_tech : Icons.lock_outline,
                color: earned ? AppColors.metallicGold : AppColors.neutralGray,
                size: 32,
              ),
              const SizedBox(width: AppSpacing.md),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      strings.achievementTitle(badge.key),
                      style: AppText.title,
                    ),
                    if (description != null)
                      Text(description, style: AppText.secondary),
                    const SizedBox(height: AppSpacing.xs),
                    if (earned)
                      Text(
                        '${strings.achievementsEarnedOn} '
                        '${formatDate(badge.earnedAt?.toLocal(), locale: locale)}',
                        style: AppText.caption.copyWith(
                          color: AppColors.metallicGold,
                        ),
                      )
                    else
                      _ProgressRow(badge: badge, locale: locale),
                  ],
                ),
              ),
            ],
          ),
        ),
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
            borderRadius: BorderRadius.circular(AppRadii.pill),
            child: LinearProgressIndicator(
              value: badge.fraction,
              minHeight: AppSpacing.compact,
              backgroundColor: AppColors.surfaceLight,
              valueColor: const AlwaysStoppedAnimation(AppColors.metallicGold),
            ),
          ),
        ),
        const SizedBox(width: AppSpacing.sm),
        Text(
          '${formatInteger(badge.current, locale: locale)} / '
          '${formatInteger(badge.target, locale: locale)}',
          style: AppText.caption,
        ),
      ],
    );
  }
}
