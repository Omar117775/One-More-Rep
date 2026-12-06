import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/material.dart';

import '../design/motion/app_motion.dart';
import '../design/tokens.dart';
import '../localization/app_strings.dart';
import '../localization/loader_strings.dart';

/// The three loader sizes: inline (buttons, list rows), section, and the
/// full-screen splash / cold-start wait.
enum SpartanLoaderSize {
  small(24),
  medium(72),
  fullScreen(148);

  const SpartanLoaderSize(this.extent);

  /// Side of the square the helmet is painted in.
  final double extent;
}

/// Brand loading animation: an original, minimal Corinthian-style helmet.
///
/// One loop ([AppMotion.loaderCycle]): the outline draws itself, the crest
/// fills like a progress sweep, then both retract so the loop restarts from an
/// empty frame without a jump. A shield ring pulses twice per loop
/// (medium and full-screen only). With reduced motion
/// (`MediaQuery.disableAnimations`) it shows the static, complete helmet and a
/// plain progress bar.
///
/// [captions] cycle every [captionInterval]; [SpartanLoader.warmUp] uses the
/// localized cold-start captions.
class SpartanLoader extends StatefulWidget {
  const SpartanLoader({
    this.size = SpartanLoaderSize.medium,
    this.captions,
    this.captionInterval = const Duration(milliseconds: 2800),
    this.color,
    this.semanticsLabel,
    super.key,
  }) : _warmUp = false;

  /// Full-screen loader with the localized "warming up the server" captions,
  /// for the splash screen and other waits that can hit a cold start.
  const SpartanLoader.warmUp({
    this.captionInterval = const Duration(milliseconds: 2800),
    this.semanticsLabel,
    super.key,
  }) : size = SpartanLoaderSize.fullScreen,
       captions = null,
       color = null,
       _warmUp = true;

  final SpartanLoaderSize size;

  /// Optional captions under the helmet (medium and full-screen only).
  final List<String>? captions;
  final Duration captionInterval;

  /// Accent for the outline and crest; defaults to [AppColors.gold]. The small
  /// size inside a gold button passes [AppColors.onAccent].
  final Color? color;

  /// Overrides the default localized "Loading" label.
  final String? semanticsLabel;

  bool get _usesWarmUpCaptions => _warmUp;
  final bool _warmUp;

  @override
  State<SpartanLoader> createState() => _SpartanLoaderState();
}

class _SpartanLoaderState extends State<SpartanLoader>
    with SingleTickerProviderStateMixin {
  late final AnimationController _controller = AnimationController(
    vsync: this,
    duration: AppMotion.loaderCycle,
  );
  Timer? _captionTimer;
  int _captionIndex = 0;
  bool? _reduced;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final reduced = AppMotion.reduced(context);
    if (reduced == _reduced) return;
    _reduced = reduced;
    if (reduced) {
      _controller.stop();
      _controller.value = 1;
    } else {
      _controller.repeat();
    }
  }

  @override
  void initState() {
    super.initState();
    _captionTimer = Timer.periodic(widget.captionInterval, (_) {
      if (mounted) setState(() => _captionIndex++);
    });
  }

  @override
  void dispose() {
    _captionTimer?.cancel();
    _controller.dispose();
    super.dispose();
  }

  List<String> _captions(AppStrings strings) {
    if (widget.size == SpartanLoaderSize.small) return const [];
    if (widget._usesWarmUpCaptions) return strings.loaderWarmUpCaptions;
    return widget.captions ?? const [];
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final reduced = _reduced ?? AppMotion.reduced(context);
    final color = widget.color ?? AppColors.gold;
    final extent = widget.size.extent;
    final captions = _captions(strings);
    final showRing = widget.size != SpartanLoaderSize.small;

    final helmet = SizedBox.square(
      dimension: extent,
      child: reduced
          ? CustomPaint(
              key: const ValueKey('spartan-loader-static'),
              painter: SpartanHelmetPainter(
                progress: 1,
                color: color,
                showRing: showRing,
              ),
            )
          : AnimatedBuilder(
              animation: _controller,
              builder: (context, _) => CustomPaint(
                key: const ValueKey('spartan-loader-animated'),
                painter: SpartanHelmetPainter(
                  progress: _controller.value,
                  color: color,
                  showRing: showRing,
                  looping: true,
                ),
              ),
            ),
    );

    final children = <Widget>[
      helmet,
      if (reduced && widget.size != SpartanLoaderSize.small) ...[
        const SizedBox(height: AppSpacing.md),
        SizedBox(
          width: extent,
          child: LinearProgressIndicator(
            key: const ValueKey('spartan-loader-progress'),
            minHeight: 3,
            color: color,
            backgroundColor: AppColors.surfaceLight,
          ),
        ),
      ],
      if (captions.isNotEmpty) ...[
        const SizedBox(height: AppSpacing.lg),
        AnimatedSwitcher(
          duration: AppMotion.resolve(context, AppMotion.medium),
          child: Text(
            captions[_captionIndex % captions.length],
            key: ValueKey(_captionIndex % captions.length),
            style: AppText.secondary,
            textAlign: TextAlign.center,
          ),
        ),
      ],
    ];

    final content = Semantics(
      label: widget.semanticsLabel ?? strings.loaderSemantics,
      liveRegion: widget.size == SpartanLoaderSize.fullScreen,
      container: true,
      child: ExcludeSemantics(
        child: children.length == 1
            ? helmet
            : Column(mainAxisSize: MainAxisSize.min, children: children),
      ),
    );

    if (widget.size != SpartanLoaderSize.fullScreen) return content;
    return ColoredBox(
      color: AppColors.background,
      child: Center(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(AppSpacing.xl),
          child: content,
        ),
      ),
    );
  }
}

/// Paints the helmet in a 100×100 design box scaled to the canvas.
///
/// [progress] is the loop position 0..1. With [looping] the outline draws over
/// 0–0.42 and retracts over 0.55–0.95, the crest fills over 0.28–0.58 and
/// drains over 0.68–0.98, so 0 and 1 are both empty frames. Without
/// [looping], [progress] 1 is the complete static helmet.
class SpartanHelmetPainter extends CustomPainter {
  SpartanHelmetPainter({
    required this.progress,
    required this.color,
    this.showRing = true,
    this.looping = false,
  });

  final double progress;
  final Color color;
  final bool showRing;
  final bool looping;

  static double _phase(double t, double start, double end) =>
      ((t - start) / (end - start)).clamp(0.0, 1.0);

  /// Shell: dome, brow and the two cheek guards, one closed stroke.
  static Path shellPath() => Path()
    ..moveTo(30, 80)
    ..lineTo(29, 52)
    ..cubicTo(29, 35, 38, 27, 50, 27)
    ..cubicTo(62, 27, 71, 35, 71, 52)
    ..lineTo(70, 80)
    ..lineTo(57, 84)
    ..lineTo(55, 61)
    ..lineTo(64, 58)
    ..lineTo(64, 51)
    ..lineTo(36, 51)
    ..lineTo(36, 58)
    ..lineTo(45, 61)
    ..lineTo(43, 84)
    ..close();

  /// Nose guard down the middle of the T-shaped face opening.
  static Path noseGuardPath() => Path()
    ..moveTo(50, 51)
    ..lineTo(50, 66);

  /// Crest: a crescent riding over the dome, back to front.
  static Path crestPath() => Path()
    ..moveTo(24, 44)
    ..cubicTo(26, 14, 74, 14, 76, 44)
    ..cubicTo(70, 24, 30, 24, 24, 44)
    ..close();

  @override
  void paint(Canvas canvas, Size size) {
    final scale = math.min(size.width, size.height) / 100;
    canvas.save();
    canvas.translate(
      (size.width - 100 * scale) / 2,
      (size.height - 100 * scale) / 2,
    );
    canvas.scale(scale);

    final t = progress;
    final drawIn = looping ? _phase(t, 0, 0.42) : 1.0;
    final drawOut = looping ? _phase(t, 0.55, 0.95) : 0.0;
    final fillIn = looping ? _phase(t, 0.28, 0.58) : 1.0;
    final fillOut = looping ? _phase(t, 0.68, 0.98) : 0.0;

    if (showRing) _paintRing(canvas, t);

    // Crest: faint base, then the gold sweep clipped from back to front.
    final crest = crestPath();
    canvas.drawPath(crest, Paint()..color = color.withValues(alpha: 0.14));
    final fillStart = 24 + 52 * Curves.easeInOut.transform(fillOut);
    final fillEnd = 24 + 52 * Curves.easeInOut.transform(fillIn);
    if (fillEnd > fillStart) {
      canvas.save();
      canvas.clipRect(Rect.fromLTRB(fillStart, 0, fillEnd, 100));
      canvas.drawPath(crest, Paint()..color = color);
      canvas.restore();
    }

    // Shell + nose guard: drawn and retracted along their length.
    final stroke = Paint()
      ..color = color
      ..style = PaintingStyle.stroke
      ..strokeWidth = 3.2
      ..strokeCap = StrokeCap.round
      ..strokeJoin = StrokeJoin.round;
    final ghost = Paint()
      ..color = color.withValues(alpha: 0.12)
      ..style = PaintingStyle.stroke
      ..strokeWidth = 3.2
      ..strokeJoin = StrokeJoin.round;
    for (final path in [shellPath(), noseGuardPath()]) {
      canvas.drawPath(path, ghost);
      _drawSegment(
        canvas,
        path,
        Curves.easeInOut.transform(drawOut),
        Curves.easeInOut.transform(drawIn),
        stroke,
      );
    }
    canvas.restore();
  }

  void _paintRing(Canvas canvas, double t) {
    // Two pulses per loop; sin² starts and ends at 0, so the loop is seamless.
    final pulse = looping ? math.pow(math.sin(t * 2 * math.pi), 2) : 0.5;
    final radius = 46 + 2.5 * pulse;
    canvas.drawCircle(
      const Offset(50, 54),
      radius,
      Paint()
        ..color = color.withValues(alpha: 0.18 + 0.32 * pulse)
        ..style = PaintingStyle.stroke
        ..strokeWidth = 1.6,
    );
  }

  static void _drawSegment(
    Canvas canvas,
    Path path,
    double from,
    double to,
    Paint paint,
  ) {
    if (to <= from) return;
    for (final metric in path.computeMetrics()) {
      final start = metric.length * from;
      final end = metric.length * to;
      if (end > start) canvas.drawPath(metric.extractPath(start, end), paint);
    }
  }

  @override
  bool shouldRepaint(SpartanHelmetPainter old) =>
      old.progress != progress ||
      old.color != color ||
      old.showRing != showRing ||
      old.looping != looping;
}
