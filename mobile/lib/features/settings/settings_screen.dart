import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/list_row.dart';
import '../../components/metal_text.dart';
import '../../components/overlays.dart';
import '../../components/segmented_control.dart';
import '../../core/app_config.dart';
import '../../core/app_scope.dart';
import '../../core/formatters.dart';
import '../../design/app_icons.dart';
import '../../design/brand/spartan_emblem.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/reminder_strings.dart';
import '../../localization/offline_strings.dart';
import '../../localization/onboarding_strings.dart';
import '../auth/onboarding_screen.dart';
import '../coach/coach_screen.dart';
import '../notifications/notifications_screen.dart';
import '../profile/profile_screen.dart';
import '../reminders/reminder_settings_screen.dart';
import '../subscriptions/subscriptions_screen.dart';
import 'legal_section.dart';

/// Settings: identity header, grouped account rows, language switch (rebuilds
/// all screens), about info and sign out.
class SettingsScreen extends StatefulWidget {
  const SettingsScreen({super.key});

  @override
  State<SettingsScreen> createState() => _SettingsScreenState();
}

class _SettingsScreenState extends State<SettingsScreen> {
  void _push(Widget screen) =>
      Navigator.of(context)
          .push(MaterialPageRoute<void>(builder: (_) => screen));

  /// Shows the onboarding again; completion is already stored, so closing it
  /// just returns here.
  void _replayOnboarding() => Navigator.of(context).push(
    MaterialPageRoute<void>(
      builder: (routeContext) =>
          OnboardingScreen(onFinish: () => Navigator.of(routeContext).pop()),
    ),
  );

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final controller = AppScope.of(context);
    final user = controller.user;

    return Scaffold(
      appBar: AppBar(title: Text(strings.settingsTitle)),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(
            maxWidth: AppBreakpoints.contentMax,
          ),
          child: ListView(
            padding: const EdgeInsets.all(AppSpacing.lg),
            children: [
              if (user != null) ...[
                _IdentityCard(
                  name: user.displayName,
                  email: user.email,
                  onTap: () => _push(const ProfileScreen()),
                ),
                const SizedBox(height: AppSpacing.lg),
              ],
              OmrListGroup(
                title: strings.settingsAccountSection,
                children: [
                  OmrListRow(
                    leadingIcon: AppIcons.profile,
                    title: strings.profileTitle,
                    onTap: () => _push(const ProfileScreen()),
                  ),
                  if (AppFeatures.coach)
                    OmrListRow(
                      leadingIcon: AppIcons.groups,
                      title: strings.coachTitle,
                      onTap: () => CoachScreen.push(context),
                    ),
                  if (AppFeatures.subscriptions)
                    OmrListRow(
                      leadingIcon: AppIcons.membership,
                      title: strings.settingsSubscriptionsRow,
                      onTap: () => _push(const SubscriptionsScreen()),
                    ),
                  if (AppFeatures.showMockFeatures)
                    OmrListRow(
                      leadingIcon: AppIcons.notifications,
                      title: strings.notificationsTitle,
                      onTap: () => _push(const NotificationsScreen()),
                    ),
                  OmrListRow(
                    key: const ValueKey('settings-reminders-row'),
                    leadingIcon: AppIcons.timer,
                    title: strings.remSettingsRow,
                    subtitle: strings.remSettingsRowSub,
                    onTap: () => _push(
                      ReminderSettingsScreen(service: controller.reminders),
                    ),
                  ),
                  OmrListRow(
                    leadingIcon: AppIcons.play,
                    title: strings.onbReplay,
                    subtitle: strings.onbReplaySub,
                    onTap: _replayOnboarding,
                  ),
                ],
              ),
              const SizedBox(height: AppSpacing.lg),
              SectionHeader(title: strings.languageSection),
              OmrSegmentedControl<bool>(
                selected: controller.isArabic,
                onChanged: (arabic) =>
                    controller.setLocale(Locale(arabic ? 'ar' : 'en')),
                segments: [
                  OmrSegment(
                    value: false,
                    label: strings.languageEnglish,
                    icon: AppIcons.translate,
                  ),
                  OmrSegment(
                    value: true,
                    label: strings.languageArabic,
                    icon: AppIcons.translate,
                  ),
                ],
              ),
              const SizedBox(height: AppSpacing.lg),
              const LegalSection(),
              const SizedBox(height: AppSpacing.lg),
              SectionHeader(title: strings.aboutSection),
              OmrCard(
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const SpartanEmblem(size: 40, emphasis: 1.1),
                    const SizedBox(width: AppSpacing.md),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(strings.appVersionLabel, style: AppText.body),
                          const SizedBox(height: AppSpacing.xs),
                          Text(strings.profileNote, style: AppText.secondary),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: AppSpacing.lg),
              OmrButton(
                label: strings.signOut,
                icon: AppIcons.logout,
                variant: OmrButtonVariant.destructive,
                onPressed: _confirmSignOut,
              ),
              const SizedBox(height: AppSpacing.lg),
            ],
          ),
        ),
      ),
    );
  }

  Future<void> _confirmSignOut() async {
    final strings = AppStrings.of(context);
    // Entries not synced yet stay on this phone: say so before signing out.
    final unsynced = AppScope.of(context).sync.unsyncedCount;
    final offline = OfflineStrings.of(context);
    // true = sign out (keeping entries), 'discard' = sign out and delete them.
    final choice = await showOmrDialog<Object>(
      context: context,
      builder: (dialogContext) => OmrDialog(
        title: strings.signOut,
        message: unsynced > 0 ? null : strings.signOutConfirm,
        // OmrDialog shows content instead of message, so the unsynced
        // explanation is part of the content here.
        content: unsynced > 0
            ? Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(
                    offline.signOutUnsynced(
                      unsynced,
                      formatInteger(unsynced, locale: strings.localeName),
                    ),
                  ),
                  const SizedBox(height: AppSpacing.sm),
                  OmrButton(
                    key: const ValueKey('sign-out-discard'),
                    label: offline.signOutDiscard,
                    variant: OmrButtonVariant.ghost,
                    onPressed: () => Navigator.of(dialogContext).pop('discard'),
                  ),
                ],
              )
            : null,
        cancelLabel: strings.cancel,
        onCancel: () => Navigator.of(dialogContext).pop(false),
        confirmLabel: unsynced > 0 ? offline.signOutKeep : strings.signOut,
        destructive: unsynced == 0,
        onConfirm: () => Navigator.of(dialogContext).pop(true),
      ),
    );
    if (!mounted || choice == null || choice == false) return;
    var discard = false;
    if (choice == 'discard') {
      final sure = await showOmrDialog<bool>(
        context: context,
        builder: (dialogContext) => OmrDialog(
          title: offline.discardAllTitle,
          message: offline.discardAllMessage,
          cancelLabel: offline.cancel,
          onCancel: () => Navigator.of(dialogContext).pop(false),
          confirmLabel: offline.signOutDiscard,
          destructive: true,
          onConfirm: () => Navigator.of(dialogContext).pop(true),
        ),
      );
      if (sure != true || !mounted) return;
      discard = true;
    }
    await AppScope.of(context).signOut(discardUnsynced: discard);
  }
}

/// Account identity on a metal card: emblem, metallic name and e-mail.
class _IdentityCard extends StatelessWidget {
  const _IdentityCard({
    required this.name,
    required this.email,
    required this.onTap,
  });

  final String name;
  final String email;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return OmrCard(
      metal: true,
      onTap: onTap,
      child: Row(
        children: [
          const SpartanEmblem(size: 56, emphasis: 1.2),
          const SizedBox(width: AppSpacing.md),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                OmrMetalText(name, style: AppText.headline, maxLines: 1),
                Text(
                  email,
                  textDirection: TextDirection.ltr,
                  style: AppText.secondary,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                ),
              ],
            ),
          ),
          const Icon(
            AppIcons.chevronForward,
            size: AppIconSizes.sm,
            color: AppColors.silverDim,
          ),
        ],
      ),
    );
  }
}
