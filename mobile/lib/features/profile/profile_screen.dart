import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/list_row.dart';
import '../../components/metal_text.dart';
import '../../components/progress_ring.dart';
import '../../components/stat_tile.dart';
import '../../components/states.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../design/brand/spartan_emblem.dart';
import '../../design/tokens.dart';
import '../../localization/account_strings.dart';
import '../../localization/app_strings.dart';
import '../../localization/count_strings.dart';
import '../progress/progress_screen.dart';
import 'delete_account_screen.dart';
import 'profile_edit_screen.dart';
import 'profile_repository.dart';
import 'profile_view_model.dart';
import '../../design/app_icons.dart';

/// Trainee profile: ember-glow avatar, headline stats with
/// count-up numbers, the weekly-goal ring (first ProgressRingBar consumer),
/// goals summary and a body-at-a-glance link into the existing Progress
/// screen. Editing goes through [ProfileEditScreen] (PATCH /profile).
class ProfileScreen extends StatefulWidget {
  const ProfileScreen({this.repository, super.key});

  /// Optional injection point for tests; defaults to the API repository.
  final ProfileRepository? repository;

  @override
  State<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends State<ProfileScreen> {
  ProfileViewModel? _viewModel;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _viewModel ??= ProfileViewModel(
      repository: widget.repository ?? AppScope.of(context).profile,
    )..load();
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final viewModel = _viewModel!;

    return Scaffold(
      appBar: AppBar(title: Text(strings.profileTitle)),
      body: ListenableBuilder(
        listenable: viewModel,
        builder: (context, _) {
          switch (viewModel.status) {
            case ProfileStatus.loading:
              return const OmrSkeletonPage();
            case ProfileStatus.error:
              return OmrErrorPanel(
                message: viewModel.errorMessage ?? strings.errorGeneric,
                onRetry: viewModel.load,
              );
            case ProfileStatus.ready:
              return Center(
                child: ConstrainedBox(
                  constraints: const BoxConstraints(
                    maxWidth: AppBreakpoints.contentMax,
                  ),
                  child: ListView(
                    padding: const EdgeInsets.all(AppSpacing.lg),
                    children: [
                      _IdentityHeader(viewModel: viewModel),
                      const SizedBox(height: AppSpacing.lg),
                      if (viewModel.profile!.hasStats) ...[
                        SectionHeader(title: strings.profileStatsHeader),
                        _StatsSection(viewModel: viewModel),
                        const SizedBox(height: AppSpacing.lg),
                      ],
                      if (viewModel.profile!.hasWeeklyGoal) ...[
                        SectionHeader(title: strings.profileWeeklyGoalHeader),
                        _WeeklyGoalCard(viewModel: viewModel),
                        const SizedBox(height: AppSpacing.lg),
                      ],
                      if (viewModel.profile!.goals.isNotEmpty) ...[
                        SectionHeader(title: strings.profileGoalsHeader),
                        OmrCard(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              for (final goal in viewModel.profile!.goals) ...[
                                Padding(
                                  padding: const EdgeInsets.only(
                                    bottom: AppSpacing.xs,
                                  ),
                                  child: Row(
                                    children: [
                                      const Icon(
                                        AppIcons.checkCircle,
                                        size: 18,
                                        color: AppColors.silver,
                                      ),
                                      const SizedBox(width: AppSpacing.sm),
                                      // Mock goals copy (English-only catalog
                                      // content); the header is localized.
                                      Expanded(
                                        child: Text(goal, style: AppText.body),
                                      ),
                                    ],
                                  ),
                                ),
                              ],
                            ],
                          ),
                        ),
                        const SizedBox(height: AppSpacing.lg),
                      ],
                      if (viewModel.profile!.hasBody) ...[
                        SectionHeader(title: strings.profileBodyHeader),
                        _BodyGlanceCard(viewModel: viewModel),
                        const SizedBox(height: AppSpacing.md),
                      ],
                      OmrButton(
                        label: strings.profileEditCta,
                        icon: AppIcons.edit,
                        variant: OmrButtonVariant.secondary,
                        onPressed: () async {
                          // The view model already holds the saved profile.
                          await ProfileEditScreen.push(
                            context,
                            viewModel: viewModel,
                          );
                        },
                      ),
                      const SizedBox(height: AppSpacing.xl),
                      OmrListGroup(
                        children: [
                          OmrListRow(
                            key: const ValueKey('profile-delete-account'),
                            leadingIcon: AppIcons.trash,
                            title: strings.deleteAccountRow,
                            subtitle: strings.deleteAccountRowSub,
                            destructive: true,
                            onTap: () => DeleteAccountScreen.push(context),
                          ),
                        ],
                      ),
                      const SizedBox(height: AppSpacing.xl),
                    ],
                  ),
                ),
              );
          }
        },
      ),
    );
  }
}

class _IdentityHeader extends StatelessWidget {
  const _IdentityHeader({required this.viewModel});

  final ProfileViewModel viewModel;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final controller = AppScope.of(context);
    final locale = controller.strings.localeName;
    final profile = viewModel.profile!;

    return OmrCard(
      metal: true,
      padding: const EdgeInsets.all(AppSpacing.lg),
      child: Row(
        children: [
          // Emblem in a tight gold-edged plate (static, no glow).
          Container(
            width: 72,
            height: 72,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(AppRadii.md),
              color: AppColors.surface,
              border: Border.all(color: AppColors.silverDim),
            ),
            child: const SpartanEmblem(size: 52, emphasis: 1.15),
          ),
          const SizedBox(width: AppSpacing.md),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                OmrMetalText(
                  profile.displayName,
                  style: AppText.headline,
                  maxLines: 2,
                ),
                const SizedBox(height: AppSpacing.hairline),
                Text(
                  profile.handle,
                  style: AppText.secondary.copyWith(color: AppColors.silver),
                ),
                if (profile.joinedOn != null) ...[
                  const SizedBox(height: AppSpacing.xxs),
                  Text(
                    // Joined date is a dated record: localized formatting.
                    '${strings.profileJoined} '
                    '${formatDate(profile.joinedOn!, locale: locale)}',
                    style: AppText.microLabel,
                  ),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _StatsSection extends StatelessWidget {
  const _StatsSection({required this.viewModel});

  final ProfileViewModel viewModel;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final controller = AppScope.of(context);
    final locale = controller.strings.localeName;
    final profile = viewModel.profile!;

    return Column(
      children: [
        IntrinsicHeight(
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Expanded(
                child: OmrStatTile(
                  label: strings.profileStatSessions,
                  value: formatInteger(
                    profile.sessionsCompleted!,
                    locale: locale,
                  ),
                ),
              ),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: OmrStatTile(
                  label: strings.profileStatStreak,
                  value: formatInteger(
                    profile.currentStreakDays!,
                    locale: locale,
                  ),
                  unit: strings.unitDaysFor(profile.currentStreakDays!),
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: AppSpacing.sm),
        SizedBox(
          width: double.infinity,
          child: OmrStatTile(
            label: strings.profileStatVolume,
            value: formatDecimal(
              profile.volume30dKg!,
              locale: locale,
              maxDigits: 0,
            ),
            unit: strings.unitKg,
          ),
        ),
      ],
    );
  }
}

/// Weekly-goal ring beside the goal copy.
class _WeeklyGoalCard extends StatelessWidget {
  const _WeeklyGoalCard({required this.viewModel});

  final ProfileViewModel viewModel;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final controller = AppScope.of(context);
    final locale = controller.strings.localeName;
    final profile = viewModel.profile!;
    final goal = profile.weeklyGoalSessions!;
    final done = profile.weeklyDoneSessions!;
    final progress = goal > 0 ? (done / goal).clamp(0.0, 1.0) : 0.0;

    return OmrCard(
      metal: true,
      child: Row(
        children: [
          OmrProgressRing(
            value: progress,
            centerLabel:
                '${formatInteger(done, locale: locale)}'
                ' / ${formatInteger(goal, locale: locale)}',
            size: 96,
          ),
          const SizedBox(width: AppSpacing.md),
          Expanded(
            child: Text(
              '${strings.profileWeeklyGoalHeader}\n'
              '$goal '
              '${strings.profileSessionsShort}',
              style: AppText.secondary.copyWith(height: 1.25),
            ),
          ),
        ],
      ),
    );
  }
}

class _BodyGlanceCard extends StatelessWidget {
  const _BodyGlanceCard({required this.viewModel});

  final ProfileViewModel viewModel;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final controller = AppScope.of(context);
    final locale = controller.strings.localeName;
    final profile = viewModel.profile!;

    return OmrCard(
      onTap: () => ProgressScreen.pushStandalone(context),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  [
                    if (profile.weightKg != null)
                      withUnit(
                        formatDecimal(profile.weightKg, locale: locale),
                        strings.unitKg,
                      ),
                    if (profile.heightCm != null)
                      withUnit(
                        formatInteger(profile.heightCm, locale: locale),
                        strings.unitCentimeters,
                      ),
                    if (profile.ageYears != null)
                      withUnit(
                        formatInteger(profile.ageYears, locale: locale),
                        strings.unitYears,
                      ),
                  ].join('  •  '),
                  style: AppText.body,
                ),
                const SizedBox(height: AppSpacing.xs),
                Text(
                  // Point at the source of truth: dated progress records
                  // live in the Progress screen (history, never overwritten).
                  '${strings.profileOpenProgress}: '
                  '${strings.chartBodyWeight}',
                  style: AppText.secondary.copyWith(
                    fontSize: AppFontSizes.label,
                  ),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                ),
              ],
            ),
          ),
          const Icon(AppIcons.chevronForward, color: AppColors.silver),
        ],
      ),
    );
  }
}
