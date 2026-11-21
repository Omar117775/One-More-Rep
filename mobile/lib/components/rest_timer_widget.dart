import 'package:flutter/material.dart';

import '../core/formatters.dart';
import '../design/app_icons.dart';
import '../design/tokens.dart';
import '../features/train/rest_timer_controller.dart';
import '../localization/app_strings.dart';
import 'buttons.dart';
import 'common.dart';
import 'overlays.dart';
import 'progress_ring.dart';

/// Formats [totalSeconds] as MM:SS with locale digits.
String formatRestClock(int totalSeconds, String locale) {
  final safe = totalSeconds < 0 ? 0 : totalSeconds;
  String two(int v) => v < 10
      ? '${formatInteger(0, locale: locale)}${formatInteger(v, locale: locale)}'
      : formatInteger(v, locale: locale);
  return '${two(safe ~/ 60)}:${two(safe % 60)}';
}

/// Docked view of THE single app-wide rest timer (not a modal: logging stays possible). Shows a
/// large tabular countdown inside a progress ring with pause/resume, reset,
/// +/-15s, skip, an editable duration and the timer settings. Running,
/// paused and done are visually distinct; done flashes gold (a static
/// highlight under reduced motion) and is announced to screen readers, as is
/// the remaining time every 10 seconds.
class RestTimerWidget extends StatefulWidget {
  const RestTimerWidget({
    required this.controller,
    required this.settings,
    this.onDismiss,
    super.key,
  });

  final RestTimerController controller;
  final RestTimerSettings settings;
  final VoidCallback? onDismiss;

  @override
  State<RestTimerWidget> createState() => _RestTimerWidgetState();
}

class _RestTimerWidgetState extends State<RestTimerWidget>
    with SingleTickerProviderStateMixin {
  late final AnimationController _flash;
  RestTimerStatus _lastStatus = RestTimerStatus.idle;
  int _announceSeconds = 0;

  @override
  void initState() {
    super.initState();
    _flash = AnimationController(vsync: this, duration: AppDurations.medium);
    _lastStatus = widget.controller.value.status;
    _announceSeconds = widget.controller.value.remainingSeconds;
    widget.controller.addListener(_onState);
  }

  @override
  void dispose() {
    widget.controller.removeListener(_onState);
    _flash.dispose();
    super.dispose();
  }

  void _onState() {
    final s = widget.controller.value;
    if (s.status != _lastStatus) {
      if (s.status == RestTimerStatus.done &&
          !MediaQuery.of(context).disableAnimations) {
        _flash.repeat(reverse: true, count: 6);
      } else {
        _flash.stop();
        _flash.value = 0;
      }
    }
    // Screen readers hear a stable label that only changes every 10 seconds
    // (and on every state change), not on each 250 ms tick.
    if (s.status != _lastStatus ||
        s.status != RestTimerStatus.running ||
        s.remainingSeconds % 10 == 0) {
      _announceSeconds = s.remainingSeconds;
    }
    _lastStatus = s.status;
  }

  Future<void> _editDuration(RestTimerState state) async {
    final picked = await showRestDurationSheet(
      context,
      Duration(seconds: state.total.inSeconds),
    );
    if (picked != null) widget.controller.setDuration(picked);
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final controller = widget.controller;

    return ValueListenableBuilder<RestTimerState>(
      valueListenable: controller,
      builder: (context, state, _) {
        final done = state.status == RestTimerStatus.done;
        final running = state.status == RestTimerStatus.running;
        final clock = formatRestClock(state.remainingSeconds, locale);
        final statusLabel = done
            ? strings.restTimerDone
            : running
            ? strings.restTimerResting
            : state.isReady
            ? strings.restTimerReady
            : strings.restTimerPaused;
        final announce = done
            ? strings.restTimerDone
            : (running
                      ? strings.restTimerAnnounce
                      : strings.restTimerPausedAnnounce)
                  .replaceAll(
                    '{time}',
                    formatRestClock(_announceSeconds, locale),
                  );
        final unit = strings.restTimerSecondsUnit;
        final step = kRestAdjustStep.inSeconds;
        final accent = done
            ? AppColors.gold
            : running
            ? AppColors.silver
            : AppColors.silverMid;

        return AnimatedBuilder(
          animation: _flash,
          builder: (context, child) {
            final t = _flash.value;
            return Container(
              key: const Key('rest-timer-panel'),
              margin: const EdgeInsetsDirectional.fromSTEB(
                AppSpacing.md,
                AppSpacing.sm,
                AppSpacing.md,
                0,
              ),
              padding: const EdgeInsets.all(AppSpacing.sm),
              decoration: BoxDecoration(
                color: done ? AppColors.surfaceHigh : AppColors.surface,
                borderRadius: BorderRadius.circular(AppRadii.lg),
                border: Border.all(
                  color: done
                      ? Color.lerp(AppColors.gold, AppColors.goldLight, t)!
                      : running
                      ? AppColors.goldDim
                      : AppColors.border,
                  width: done ? 2 : 1,
                ),
                boxShadow: done
                    ? [
                        BoxShadow(
                          color: AppColors.gold.withValues(
                            alpha: 0.18 + 0.3 * t,
                          ),
                          blurRadius: 16,
                        ),
                      ]
                    : null,
              ),
              child: child,
            );
          },
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.center,
            children: [
              OmrProgressRing(
                value: done ? 1 : state.progress,
                centerLabel: clock,
                size: 104,
                strokeWidth: 7,
              ),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Semantics(
                      liveRegion: true,
                      container: true,
                      label: announce,
                      excludeSemantics: true,
                      child: Text(
                        statusLabel,
                        style: AppText.caption.copyWith(color: accent),
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                    const SizedBox(height: AppSpacing.xxs),
                    Wrap(
                      spacing: AppSpacing.xxs,
                      runSpacing: AppSpacing.xxs,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      children: [
                        _PillButton(
                          label: '-$step$unit',
                          tooltip: strings.restTimerSubTooltip,
                          onPressed: done
                              ? null
                              : () => controller.adjust(-kRestAdjustStep),
                        ),
                        IconButton(
                          tooltip: done
                              ? strings.restTimerDone
                              : running
                              ? strings.restTimerPause
                              : state.isReady
                              ? strings.restTimerStart
                              : strings.restTimerResume,
                          iconSize: AppIconSizes.lg,
                          color: AppColors.gold,
                          onPressed: done ? null : controller.toggle,
                          icon: Icon(
                            running
                                ? AppIcons.pauseCircleActive
                                : AppIcons.playCircleActive,
                          ),
                        ),
                        _PillButton(
                          label: '+$step$unit',
                          tooltip: strings.restTimerAddTooltip,
                          onPressed: done
                              ? null
                              : () => controller.adjust(kRestAdjustStep),
                        ),
                      ],
                    ),
                    Wrap(
                      spacing: AppSpacing.xxs,
                      runSpacing: AppSpacing.xxs,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      children: [
                        _PillButton(
                          label: strings.restTimerReset,
                          tooltip: strings.restTimerReset,
                          onPressed: state.isReady || done
                              ? null
                              : controller.reset,
                        ),
                        _PillButton(
                          label: formatRestClock(state.total.inSeconds, locale),
                          tooltip: strings.restTimerEdit,
                          onPressed: done ? null : () => _editDuration(state),
                        ),
                        IconButton(
                          tooltip: strings.restTimerSettingsTitle,
                          icon: const Icon(AppIcons.settings),
                          onPressed: () => showRestTimerSettingsSheet(
                            context,
                            widget.settings,
                          ),
                        ),
                        _PillButton(
                          label: strings.restTimerSkip,
                          tooltip: strings.restTimerSkip,
                          onPressed: () {
                            controller.skip();
                            widget.onDismiss?.call();
                          },
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ],
          ),
        );
      },
    );
  }
}

class _PillButton extends StatelessWidget {
  const _PillButton({
    required this.label,
    required this.tooltip,
    required this.onPressed,
  });

  final String label;
  final String tooltip;
  final VoidCallback? onPressed;

  @override
  Widget build(BuildContext context) {
    return Tooltip(
      message: tooltip,
      child: OutlinedButton(
        onPressed: onPressed,
        style: OutlinedButton.styleFrom(
          minimumSize: const Size(AppSpacing.xl, AppSpacing.xl + AppSpacing.xs),
          padding: const EdgeInsets.symmetric(horizontal: AppSpacing.sm),
          tapTargetSize: MaterialTapTargetSize.shrinkWrap,
          textStyle: AppText.caption.copyWith(letterSpacing: 0),
        ),
        child: Text(label, maxLines: 1, softWrap: false),
      ),
    );
  }
}

const List<int> _presetSeconds = [30, 45, 60, 90, 120, 180];
const int _minPickSeconds = 15;
const int _maxPickSeconds = 3600;

/// Bottom-sheet duration picker. Resolves to the chosen duration, or null.
Future<Duration?> showRestDurationSheet(
  BuildContext context,
  Duration initial,
) {
  final strings = AppStrings.of(context);
  return showOmrBottomSheet<Duration>(
    context: context,
    title: strings.restTimerEdit,
    builder: (_) => _DurationSheet(initial: initial),
  );
}

class _DurationSheet extends StatefulWidget {
  const _DurationSheet({required this.initial});

  final Duration initial;

  @override
  State<_DurationSheet> createState() => _DurationSheetState();
}

class _DurationSheetState extends State<_DurationSheet> {
  late int _seconds = widget.initial.inSeconds.clamp(
    _minPickSeconds,
    _maxPickSeconds,
  );

  void _set(int seconds) => setState(
    () => _seconds = seconds.clamp(_minPickSeconds, _maxPickSeconds),
  );

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final step = kRestAdjustStep.inSeconds;
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            IconPill(
              icon: AppIcons.remove,
              tooltip: strings.restTimerSubTooltip,
              onPressed: () => _set(_seconds - step),
            ),
            const SizedBox(width: AppSpacing.md),
            Flexible(
              child: FittedBox(
                fit: BoxFit.scaleDown,
                child: Text(
                  formatRestClock(_seconds, locale),
                  key: const Key('rest-duration-value'),
                  style: AppText.stat,
                ),
              ),
            ),
            const SizedBox(width: AppSpacing.md),
            IconPill(
              icon: AppIcons.add,
              tooltip: strings.restTimerAddTooltip,
              onPressed: () => _set(_seconds + step),
            ),
          ],
        ),
        const SizedBox(height: AppSpacing.md),
        Wrap(
          alignment: WrapAlignment.center,
          spacing: AppSpacing.xs,
          runSpacing: AppSpacing.xs,
          children: [
            for (final preset in _presetSeconds)
              ChoiceChip(
                label: Text(formatRestClock(preset, locale)),
                selected: _seconds == preset,
                onSelected: (_) => _set(preset),
              ),
          ],
        ),
        const SizedBox(height: AppSpacing.lg),
        OmrButton(
          label: strings.restTimerApply,
          onPressed: () =>
              Navigator.of(context).pop(Duration(seconds: _seconds)),
        ),
      ],
    );
  }
}

/// Bottom sheet with the auto-start, sound and vibration switches.
Future<void> showRestTimerSettingsSheet(
  BuildContext context,
  RestTimerSettings settings,
) {
  final strings = AppStrings.of(context);
  return showOmrBottomSheet<void>(
    context: context,
    title: strings.restTimerSettingsTitle,
    builder: (_) => ListenableBuilder(
      listenable: settings,
      builder: (context, _) => Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          SwitchListTile(
            contentPadding: EdgeInsets.zero,
            title: Text(strings.restTimerAutoStart),
            subtitle: Text(strings.restTimerAutoStartHint),
            value: settings.autoStart,
            onChanged: settings.setAutoStart,
          ),
          SwitchListTile(
            contentPadding: EdgeInsets.zero,
            title: Text(strings.restTimerSound),
            value: settings.sound,
            onChanged: settings.setSound,
          ),
          SwitchListTile(
            contentPadding: EdgeInsets.zero,
            title: Text(strings.restTimerVibration),
            value: settings.vibration,
            onChanged: settings.setVibration,
          ),
        ],
      ),
    ),
  );
}
