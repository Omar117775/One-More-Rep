import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../core/app_config.dart';
import '../../core/connectivity_service.dart';
import '../../design/tokens.dart';
import '../../localization/connection_strings.dart';
import 'waking_status.dart';

/// Full-screen "Connection Lost" state (see ConnectionGate).
class ConnectionLostScreen extends StatelessWidget {
  const ConnectionLostScreen({required this.service, super.key});

  final ConnectivityService service;

  /// Debug-only developer hint (never in release builds).
  static bool showsDevHint(ConnectivityService service) =>
      kDebugMode &&
      usesEmulatorDefaultUrl &&
      service.state != ConnectivityState.online;

  @override
  Widget build(BuildContext context) {
    final strings = ConnectionStrings.of(context);
    return ListenableBuilder(
      listenable: service,
      builder: (context, _) {
        // Cold start: friendly automatic-retry state, no Retry button yet.
        if (service.isWaking) {
          return Scaffold(
            key: const ValueKey('connection-waking'),
            backgroundColor: AppColors.background,
            body: SafeArea(
              child: Center(
                child: Padding(
                  padding: const EdgeInsets.all(AppSpacing.lg),
                  child: ConstrainedBox(
                    constraints: const BoxConstraints(
                      maxWidth: AppBreakpoints.contentMax / 1.6,
                    ),
                    child: const WakingStatus(),
                  ),
                ),
              ),
            ),
          );
        }
        final recovering = service.state == ConnectivityState.recovering;
        final busy = recovering || service.state == ConnectivityState.checking;
        return Scaffold(
          backgroundColor: AppColors.background,
          body: SafeArea(
            child: Center(
              child: SingleChildScrollView(
                padding: const EdgeInsets.all(AppSpacing.lg),
                child: ConstrainedBox(
                  constraints: const BoxConstraints(
                    maxWidth: AppBreakpoints.contentMax / 1.6,
                  ),
                  child: Container(
                    padding: const EdgeInsets.all(AppSpacing.lg),
                    decoration: BoxDecoration(
                      color: AppColors.surface,
                      borderRadius: BorderRadius.circular(AppRadii.lg),
                      border: Border.all(color: AppColors.border),
                    ),
                    child: Semantics(
                      liveRegion: true,
                      container: true,
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          const ExcludeSemantics(
                            child: SizedBox.square(
                              dimension: AppSpacing.xxl * 2,
                              child: CustomPaint(
                                painter: BrokenSignalPainter(),
                              ),
                            ),
                          ),
                          const SizedBox(height: AppSpacing.md),
                          Text(
                            strings.title,
                            style: AppText.headline,
                            textAlign: TextAlign.center,
                          ),
                          const SizedBox(height: AppSpacing.sm),
                          Text(
                            strings.description,
                            style: AppText.body,
                            textAlign: TextAlign.center,
                          ),
                          const SizedBox(height: AppSpacing.md),
                          Text(
                            strings.statusLine(
                              service.state,
                              service.lastFailure,
                            ),
                            key: const ValueKey('connection-status-line'),
                            style: AppText.secondary.copyWith(
                              color: AppColors.silver,
                            ),
                            textAlign: TextAlign.center,
                          ),
                          const SizedBox(height: AppSpacing.xxs),
                          Text(
                            strings.hint,
                            style: AppText.caption,
                            textAlign: TextAlign.center,
                          ),
                          if (showsDevHint(service)) ...[
                            const SizedBox(height: AppSpacing.md),
                            Text(
                              strings.devEmulatorHint,
                              key: const ValueKey('connection-dev-hint'),
                              style: AppText.caption.copyWith(
                                color: AppColors.warning,
                              ),
                              textAlign: TextAlign.center,
                            ),
                          ],
                          const SizedBox(height: AppSpacing.lg),
                          OmrButton(
                            key: const ValueKey('connection-retry'),
                            label: strings.retry,
                            loading: busy,
                            onPressed: () => service.retry(),
                          ),
                          if (busy) ...[
                            const SizedBox(height: AppSpacing.sm),
                            _StatusIndicator(
                              label: recovering
                                  ? strings.recovering
                                  : strings.checking,
                            ),
                          ],
                        ],
                      ),
                    ),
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

class _StatusIndicator extends StatelessWidget {
  const _StatusIndicator({required this.label});

  final String label;

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Container(
          width: AppSpacing.xs,
          height: AppSpacing.xs,
          decoration: const BoxDecoration(
            color: AppColors.gold,
            shape: BoxShape.circle,
          ),
        ),
        const SizedBox(width: AppSpacing.xs),
        Text(label, style: AppText.caption),
      ],
    );
  }
}

/// Broken-signal illustration: three Wi-Fi style arcs, a dot and a slash.
/// Static, so it is inherently reduced-motion safe.
class BrokenSignalPainter extends CustomPainter {
  const BrokenSignalPainter();

  @override
  void paint(Canvas canvas, Size size) {
    final center = Offset(size.width / 2, size.height * 0.78);
    final stroke = size.width * 0.07;
    final arc = Paint()
      ..style = PaintingStyle.stroke
      ..strokeCap = StrokeCap.round
      ..strokeWidth = stroke
      ..color = AppColors.muted;
    for (var i = 1; i <= 3; i++) {
      final radius = size.width * 0.17 * i;
      canvas.drawArc(
        Rect.fromCircle(center: center, radius: radius),
        -2.35,
        1.6,
        false,
        arc,
      );
    }
    canvas.drawCircle(center, stroke * 0.9, Paint()..color = AppColors.muted);
    final slash = Paint()
      ..style = PaintingStyle.stroke
      ..strokeCap = StrokeCap.round
      ..strokeWidth = stroke
      ..color = AppColors.gold;
    canvas.drawLine(
      Offset(size.width * 0.18, size.height * 0.14),
      Offset(size.width * 0.82, size.height * 0.88),
      slash,
    );
  }

  @override
  bool shouldRepaint(BrokenSignalPainter oldDelegate) => false;
}
