import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/overlays.dart';
import '../../core/app_scope.dart';
import '../../core/connectivity_service.dart';
import '../../core/formatters.dart';
import '../../core/offline/outbox.dart';
import '../../core/offline/sync_service.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/offline_strings.dart';

/// What the slim shell banner shows.
enum OfflineBannerState { hidden, connecting, offline, problems, syncing }

/// Pure decision (unit-testable): a cold-start wake shows "connecting"; an
/// unreachable backend shows "offline"; otherwise entries that could not sync
/// win over the "syncing" progress; nothing to say hides the banner.
OfflineBannerState offlineBannerState({
  required ConnectivityState connectivity,
  required bool waking,
  required int problems,
  required int pending,
}) {
  if (waking) return OfflineBannerState.connecting;
  final offline = switch (connectivity) {
    ConnectivityState.noNetwork ||
    ConnectivityState.backendUnreachable ||
    ConnectivityState.recovering => true,
    ConnectivityState.online || ConnectivityState.checking => false,
  };
  if (offline) return OfflineBannerState.offline;
  if (problems > 0) return OfflineBannerState.problems;
  if (pending > 0) return OfflineBannerState.syncing;
  return OfflineBannerState.hidden;
}

/// Slim status strip of the shell for offline mode. Never blocks the app.
class OfflineBanner extends StatelessWidget {
  const OfflineBanner({super.key});

  @override
  Widget build(BuildContext context) {
    final controller = AppScope.of(context);
    final connectivity = controller.connectivity;
    final sync = controller.sync;
    return ListenableBuilder(
      listenable: Listenable.merge([connectivity, sync]),
      builder: (context, _) {
        final state = offlineBannerState(
          connectivity: connectivity.state,
          waking: connectivity.isWaking,
          problems: sync.problems.length,
          pending: sync.pendingCount,
        );
        if (state == OfflineBannerState.hidden) {
          return const SizedBox.shrink(key: ValueKey('offline-banner-hidden'));
        }
        final strings = OfflineStrings.of(context);
        final locale = AppStrings.of(context).localeName;
        String count(int n) => formatInteger(n, locale: locale);
        final savedAt = sync.cachedDataSavedAt;
        final (icon, color, text) = switch (state) {
          OfflineBannerState.connecting => (
            AppIcons.pending,
            AppColors.silverMid,
            strings.connecting,
          ),
          OfflineBannerState.offline => (
            AppIcons.offline,
            AppColors.warning,
            strings.offlineBanner,
          ),
          OfflineBannerState.problems => (
            AppIcons.syncProblem,
            AppColors.danger,
            strings.couldntSync(
              sync.problems.length,
              count(sync.problems.length),
            ),
          ),
          _ => (
            AppIcons.pending,
            AppColors.silverMid,
            strings.syncing(count(sync.pendingCount)),
          ),
        };
        final tappable = state == OfflineBannerState.problems;
        final cachedLine =
            state == OfflineBannerState.offline && savedAt != null
            ? strings.cachedAt(formatDateTime(savedAt, locale: locale))
            : null;
        return Semantics(
          liveRegion: true,
          container: true,
          child: Material(
            key: ValueKey('offline-banner-${state.name}'),
            color: AppColors.surface,
            child: InkWell(
              onTap: tappable ? () => showSyncProblemsSheet(context) : null,
              child: DecoratedBox(
                decoration: const BoxDecoration(
                  border: Border(top: BorderSide(color: AppColors.border)),
                ),
                child: Padding(
                  padding: const EdgeInsets.symmetric(
                    horizontal: AppSpacing.md,
                    vertical: AppSpacing.xs,
                  ),
                  child: Row(
                    children: [
                      Icon(icon, size: AppIconSizes.sm, color: color),
                      const SizedBox(width: AppSpacing.xs),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(text, style: AppText.secondary),
                            if (cachedLine != null)
                              Text(
                                cachedLine,
                                key: const ValueKey('offline-banner-cached'),
                                style: AppText.caption,
                              ),
                          ],
                        ),
                      ),
                      if (tappable)
                        const Icon(
                          AppIcons.chevronForward,
                          size: AppIconSizes.sm,
                          color: AppColors.silverMid,
                        ),
                    ],
                  ),
                ),
              ),
            ),
          ),
        );
      },
    );
  }
}

/// Sheet listing every entry that could not sync, each with its reason and
/// Retry / Discard (discard asks for confirmation first).
Future<void> showSyncProblemsSheet(BuildContext context) {
  final strings = OfflineStrings.of(context);
  return showOmrBottomSheet<void>(
    context: context,
    title: strings.syncSheetTitle,
    builder: (_) => const SyncProblemsList(),
  );
}

class SyncProblemsList extends StatelessWidget {
  const SyncProblemsList({super.key});

  static String reasonOf(OfflineStrings strings, OutboxItem item) {
    if (item.status == OutboxStatus.blocked) {
      return switch (item.lastCode) {
        'subscription_expired' => strings.reasonSubscriptionExpired,
        'subscription_feature_required' => strings.reasonFeatureRequired,
        'activation_required' => strings.reasonActivation,
        _ => item.lastError ?? strings.reasonGeneric,
      };
    }
    final message = item.lastError;
    return (message == null || message.isEmpty)
        ? strings.reasonGeneric
        : message;
  }

  Future<void> _confirmDiscard(
    BuildContext context,
    SyncService sync,
    OutboxItem item,
    OfflineStrings strings,
  ) async {
    final confirmed = await showOmrDialog<bool>(
      context: context,
      builder: (dialogContext) => OmrDialog(
        title: strings.discardTitle,
        message: strings.discardMessage,
        cancelLabel: strings.cancel,
        onCancel: () => Navigator.of(dialogContext).pop(false),
        confirmLabel: strings.discard,
        destructive: true,
        onConfirm: () => Navigator.of(dialogContext).pop(true),
      ),
    );
    if (confirmed == true) await sync.discard(item.id);
  }

  @override
  Widget build(BuildContext context) {
    final controller = AppScope.of(context);
    final sync = controller.sync;
    final strings = OfflineStrings.of(context);
    final locale = AppStrings.of(context).localeName;
    return ListenableBuilder(
      listenable: sync,
      builder: (context, _) {
        final problems = sync.problems;
        if (problems.isEmpty) {
          // Everything was retried or discarded: close the sheet.
          WidgetsBinding.instance.addPostFrameCallback((_) {
            if (context.mounted && Navigator.of(context).canPop()) {
              Navigator.of(context).pop();
            }
          });
        }
        return Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final item in problems)
              Padding(
                key: ValueKey('sync-problem-${item.id}'),
                padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                child: OmrCard(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        item.kind == OutboxKind.sessionUpdate
                            ? strings.kindSessionUpdate
                            : strings.kindSession,
                        style: AppText.title,
                      ),
                      Text(
                        formatDateTime(
                          item.createdAt.toLocal(),
                          locale: locale,
                        ),
                        style: AppText.caption,
                      ),
                      const SizedBox(height: AppSpacing.xs),
                      Text(reasonOf(strings, item), style: AppText.secondary),
                      const SizedBox(height: AppSpacing.sm),
                      Row(
                        children: [
                          Expanded(
                            child: OmrButton(
                              key: ValueKey('sync-retry-${item.id}'),
                              label: strings.retry,
                              variant: OmrButtonVariant.secondary,
                              onPressed: () => sync.retry(item.id),
                            ),
                          ),
                          const SizedBox(width: AppSpacing.sm),
                          Expanded(
                            child: OmrButton(
                              key: ValueKey('sync-discard-${item.id}'),
                              label: strings.discard,
                              variant: OmrButtonVariant.ghost,
                              onPressed: () =>
                                  _confirmDiscard(context, sync, item, strings),
                            ),
                          ),
                        ],
                      ),
                    ],
                  ),
                ),
              ),
          ],
        );
      },
    );
  }
}
