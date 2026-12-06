import 'package:flutter/material.dart';

import '../core/api_exception.dart';
import '../design/motion/app_motion.dart';
import '../design/tokens.dart';
import '../localization/app_strings.dart';
import '../design/app_icons.dart';
import 'spartan_loader.dart';

/// Shared async-state widgets: loading spinner, error panel with retry,
/// empty-state panel with optional action, skeleton placeholders and a
/// success panel.

class OmrLoading extends StatelessWidget {
  const OmrLoading({this.label, super.key});

  final String? label;

  @override
  Widget build(BuildContext context) {
    return Center(
      // Scrolls instead of overflowing in short viewports (landscape phones,
      // large text scale, longer Arabic copy). QA 2026-11-23.
      child: SingleChildScrollView(
        padding: const EdgeInsets.all(AppSpacing.xl),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const SpartanLoader(),
            if (label != null) ...[
              const SizedBox(height: AppSpacing.md),
              Text(
                label!,
                style: AppText.secondary,
                textAlign: TextAlign.center,
              ),
            ],
          ],
        ),
      ),
    );
  }
}

/// Initial-load failure state. Network failures (offline/timeout/TLS/bad
/// response, recognised from the [ApiException.network] fallback message or an
/// explicit [networkKind]) render the distinct [OmrNetworkErrorPanel]; server
/// errors keep the generic panel with the server's message.
class OmrErrorPanel extends StatelessWidget {
  const OmrErrorPanel({
    required this.message,
    this.onRetry,
    this.networkKind,
    super.key,
  });

  final String message;
  final VoidCallback? onRetry;
  final NetworkFailureKind? networkKind;

  @override
  Widget build(BuildContext context) {
    final kind = networkKind ?? networkKindOfMessage(message);
    if (kind != null) return OmrNetworkErrorPanel(kind: kind, onRetry: onRetry);
    final strings = AppStrings.of(context);
    return Center(
      // Scrolls instead of overflowing in short viewports (landscape phones,
      // large text scale, longer Arabic copy). QA 2026-11-23.
      child: SingleChildScrollView(
        padding: const EdgeInsets.all(AppSpacing.xl),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(AppIcons.error, color: AppColors.danger, size: 40),
            const SizedBox(height: AppSpacing.md),
            ConstrainedBox(
              constraints: const BoxConstraints(
                maxWidth: AppBreakpoints.contentMax,
              ),
              child: Text(
                // Server messages pass through unchanged; the client-side
                // "Request failed (NNN)" fallback is localized (QA 2026-11-23).
                strings.localizedError(message),
                style: AppText.body,
                textAlign: TextAlign.center,
              ),
            ),
            if (onRetry != null) ...[
              const SizedBox(height: AppSpacing.lg),
              OutlinedButton(onPressed: onRetry, child: Text(strings.retry)),
            ],
          ],
        ),
      ),
    );
  }
}

/// Offline / timeout / TLS / bad-response state with a Retry button. Distinct
/// from server errors: different icon, localized title and guidance.
class OmrNetworkErrorPanel extends StatelessWidget {
  const OmrNetworkErrorPanel({required this.kind, this.onRetry, super.key});

  final NetworkFailureKind kind;
  final VoidCallback? onRetry;

  IconData get _icon => switch (kind) {
    NetworkFailureKind.noNetwork ||
    NetworkFailureKind.dnsFailure ||
    NetworkFailureKind.connectionRefused => AppIcons.offline,
    NetworkFailureKind.connectTimeout ||
    NetworkFailureKind.receiveTimeout => AppIcons.pending,
    NetworkFailureKind.tls => AppIcons.lock,
    NetworkFailureKind.badResponse => AppIcons.syncProblem,
  };

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Center(
      // Scrolls instead of overflowing in short viewports (landscape phones,
      // large text scale, longer Arabic copy). QA 2026-11-23.
      child: SingleChildScrollView(
        padding: const EdgeInsets.all(AppSpacing.xl),
        child: Semantics(
          liveRegion: true,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(_icon, color: AppColors.muted, size: 40),
              const SizedBox(height: AppSpacing.md),
              Text(
                strings.networkTitle(kind),
                style: AppText.title,
                textAlign: TextAlign.center,
              ),
              const SizedBox(height: AppSpacing.xs),
              ConstrainedBox(
                constraints: const BoxConstraints(
                  maxWidth: AppBreakpoints.contentMax,
                ),
                child: Text(
                  strings.networkBody(kind),
                  style: AppText.secondary,
                  textAlign: TextAlign.center,
                ),
              ),
              if (onRetry != null) ...[
                const SizedBox(height: AppSpacing.lg),
                OutlinedButton(onPressed: onRetry, child: Text(strings.retry)),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

/// Non-destructive banner for failed writes: keeps the form on screen and
/// offers Retry. Use [message] for server errors; a network [networkKind]
/// shows the localized "input is kept" copy.
class OmrNetworkBanner extends StatelessWidget {
  const OmrNetworkBanner({this.onRetry, this.busy = false, super.key});

  final VoidCallback? onRetry;

  /// Disables Retry while a retry is in flight (no double submit).
  final bool busy;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Semantics(
      liveRegion: true,
      child: Container(
        margin: const EdgeInsets.only(bottom: AppSpacing.md),
        padding: const EdgeInsets.all(AppSpacing.sm),
        decoration: BoxDecoration(
          color: AppColors.surfaceLight,
          borderRadius: BorderRadius.circular(AppRadii.sm),
          border: Border.all(color: AppColors.border),
        ),
        child: Row(
          children: [
            const Icon(AppIcons.offline, color: AppColors.muted, size: 20),
            const SizedBox(width: AppSpacing.sm),
            Expanded(
              child: Text(strings.networkWriteBanner, style: AppText.secondary),
            ),
            if (onRetry != null)
              TextButton(
                onPressed: busy ? null : onRetry,
                child: Text(strings.retry),
              ),
          ],
        ),
      ),
    );
  }
}

class OmrEmptyPanel extends StatelessWidget {
  const OmrEmptyPanel({
    required this.icon,
    required this.title,
    required this.subtitle,
    this.actionLabel,
    this.onAction,
    super.key,
  });

  final IconData icon;
  final String title;
  final String subtitle;
  final String? actionLabel;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    return Center(
      // Scrolls instead of overflowing in short viewports (landscape phones,
      // large text scale, longer Arabic copy). QA 2026-11-23.
      child: SingleChildScrollView(
        padding: const EdgeInsets.all(AppSpacing.xl),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: 72,
              height: 72,
              decoration: BoxDecoration(
                shape: BoxShape.circle,
                color: AppColors.surfaceLight,
                border: Border.all(color: AppColors.border),
              ),
              child: Icon(icon, color: AppColors.silver, size: 32),
            ),
            const SizedBox(height: AppSpacing.md),
            ConstrainedBox(
              constraints: const BoxConstraints(
                maxWidth: AppBreakpoints.contentMax,
              ),
              child: Text(
                title,
                style: AppText.title,
                textAlign: TextAlign.center,
              ),
            ),
            const SizedBox(height: AppSpacing.xs),
            ConstrainedBox(
              constraints: const BoxConstraints(
                maxWidth: AppBreakpoints.contentMax,
              ),
              child: Text(
                subtitle,
                style: AppText.secondary,
                textAlign: TextAlign.center,
              ),
            ),
            if (actionLabel != null) ...[
              const SizedBox(height: AppSpacing.lg),
              SizedBox(
                width: 220,
                child: OutlinedButton(
                  onPressed: onAction,
                  child: Text(actionLabel!),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

/// Placeholder block for content that is loading. Pulses between
/// [AppColors.surfaceLight] and [AppColors.border]; static under reduced
/// motion. Decorative: excluded from semantics.
class OmrSkeleton extends StatefulWidget {
  const OmrSkeleton({
    this.width,
    this.height = AppSpacing.md,
    this.radius = AppRadii.sm,
    super.key,
  });

  final double? width;
  final double height;
  final double radius;

  @override
  State<OmrSkeleton> createState() => _OmrSkeletonState();
}

class _OmrSkeletonState extends State<OmrSkeleton>
    with SingleTickerProviderStateMixin {
  late final AnimationController _controller = AnimationController(
    vsync: this,
    duration: AppMotion.breathe,
  );

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (AppMotion.reduced(context)) {
      _controller
        ..stop()
        ..value = 0;
    } else if (!_controller.isAnimating) {
      _controller.repeat(reverse: true);
    }
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return ExcludeSemantics(
      child: AnimatedBuilder(
        animation: _controller,
        builder: (context, _) => Container(
          width: widget.width,
          height: widget.height,
          decoration: BoxDecoration(
            color: Color.lerp(
              AppColors.surfaceLight,
              AppColors.border,
              AppMotion.easeInOut.transform(_controller.value),
            ),
            borderRadius: BorderRadius.circular(widget.radius),
          ),
        ),
      ),
    );
  }
}

/// A card-shaped skeleton list used while a list screen loads.
class OmrSkeletonList extends StatelessWidget {
  const OmrSkeletonList({this.count = 3, super.key});

  final int count;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      label: AppStrings.of(context).loadingLabel,
      child: Column(
        children: [
          for (var i = 0; i < count; i++) ...[
            const OmrSkeleton(height: AppSpacing.xl * 2, radius: AppRadii.md),
            if (i < count - 1) const SizedBox(height: AppSpacing.sm),
          ],
        ],
      ),
    );
  }
}

/// Full-page initial-load placeholder: a scrollable [OmrSkeletonList] inside
/// the standard page padding. Replaces the centered spinner on list/detail
/// screens.
class OmrSkeletonPage extends StatelessWidget {
  const OmrSkeletonPage({this.count = 4, super.key});

  final int count;

  @override
  Widget build(BuildContext context) {
    return SingleChildScrollView(
      physics: const NeverScrollableScrollPhysics(),
      padding: const EdgeInsets.all(AppSpacing.lg),
      child: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(
            maxWidth: AppBreakpoints.contentMax,
          ),
          child: OmrSkeletonList(count: count),
        ),
      ),
    );
  }
}

/// Confirmation panel after a completed action. Uses [AppColors.success]
/// for the icon; gold is reserved for achievements.
class OmrSuccessPanel extends StatelessWidget {
  const OmrSuccessPanel({
    required this.title,
    this.subtitle,
    this.actionLabel,
    this.onAction,
    super.key,
  });

  final String title;
  final String? subtitle;
  final String? actionLabel;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    return Center(
      // Scrolls instead of overflowing in short viewports (landscape phones,
      // large text scale, longer Arabic copy). QA 2026-11-23.
      child: SingleChildScrollView(
        padding: const EdgeInsets.all(AppSpacing.xl),
        child: Semantics(
          liveRegion: true,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Icon(
                AppIcons.checkCircle,
                color: AppColors.success,
                size: 40,
              ),
              const SizedBox(height: AppSpacing.md),
              Text(title, style: AppText.title, textAlign: TextAlign.center),
              if (subtitle != null) ...[
                const SizedBox(height: AppSpacing.xs),
                Text(
                  subtitle!,
                  style: AppText.secondary,
                  textAlign: TextAlign.center,
                ),
              ],
              if (actionLabel != null) ...[
                const SizedBox(height: AppSpacing.lg),
                OutlinedButton(onPressed: onAction, child: Text(actionLabel!)),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

/// Consistent transient success feedback for completed writes (replaces
/// ad-hoc SnackBars). Success green icon, token styling, announced to screen
/// readers; gold stays reserved for achievements.
void showOmrSuccess(ScaffoldMessengerState messenger, String message) {
  messenger
    ..hideCurrentSnackBar()
    ..showSnackBar(
      SnackBar(
        content: Semantics(
          liveRegion: true,
          child: Row(
            children: [
              const Icon(
                AppIcons.checkCircle,
                color: AppColors.success,
                size: 20,
              ),
              const SizedBox(width: AppSpacing.sm),
              Expanded(child: Text(message)),
            ],
          ),
        ),
      ),
    );
}

/// Window in which an identical error snackbar is shown only once.
const omrSnackbarDedupe = Duration(seconds: 3);

String? _lastErrorMessage;
DateTime? _lastErrorAt;

/// Shows an error snackbar for [message]; the same message within
/// [omrSnackbarDedupe] is shown once. Returns whether it was shown.
/// [now] is injectable for tests.
bool showOmrErrorSnack(
  ScaffoldMessengerState messenger,
  String message, {
  DateTime? now,
}) {
  final at = now ?? DateTime.now();
  final last = _lastErrorAt;
  if (message == _lastErrorMessage &&
      last != null &&
      at.difference(last) < omrSnackbarDedupe) {
    return false;
  }
  _lastErrorMessage = message;
  _lastErrorAt = at;
  messenger
    ..hideCurrentSnackBar()
    ..showSnackBar(
      SnackBar(
        content: Semantics(
          liveRegion: true,
          child: Row(
            children: [
              const Icon(AppIcons.error, color: AppColors.danger, size: 20),
              const SizedBox(width: AppSpacing.sm),
              Expanded(child: Text(message)),
            ],
          ),
        ),
      ),
    );
  return true;
}

/// Resets the de-duplication memory (tests).
@visibleForTesting
void resetOmrErrorSnackDedupe() {
  _lastErrorMessage = null;
  _lastErrorAt = null;
}

/// Wraps an empty/unavailable panel so pull-to-refresh still works: the list
/// is empty, so there is no scrollable for [RefreshIndicator] to attach to.
class OmrRefreshableEmpty extends StatelessWidget {
  const OmrRefreshableEmpty({
    required this.onRefresh,
    required this.child,
    super.key,
  });

  final Future<void> Function() onRefresh;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return RefreshIndicator(
      onRefresh: onRefresh,
      // The panel itself may scroll (short viewports); react to the outer
      // scrollable and to the panel's own overscroll alike.
      notificationPredicate: (_) => true,
      child: LayoutBuilder(
        builder: (context, constraints) => SingleChildScrollView(
          physics: const AlwaysScrollableScrollPhysics(),
          child: ConstrainedBox(
            constraints: BoxConstraints(minHeight: constraints.maxHeight),
            child: Center(child: child),
          ),
        ),
      ),
    );
  }
}
