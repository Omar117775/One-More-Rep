import 'dart:math' as math;

import 'package:flutter/material.dart';

import '../../design/tokens.dart';

/// Original vector illustrations for the 7 onboarding screens, drawn in code
/// (no image assets) in the Obsidian Gold style: graphite forms, platinum
/// linework and a single metallic-gold accent per scene (about 5% of the ink).
///
/// Every scene is composed on a [canvasSize] artboard and scaled to fit.
/// [progress] (0..1) drives the entrance (rings, path and accent reveal);
/// pass 1 for a static, reduced-motion render.
class OnboardingIllustrationPainter extends CustomPainter {
  const OnboardingIllustrationPainter(this.index, {this.progress = 1});

  /// 0-based screen number (0..6).
  final int index;
  final double progress;

  static const Size canvasSize = Size(200, 150);
  static const int sceneCount = 7;

  @override
  void paint(Canvas canvas, Size size) {
    final scale = math.min(
      size.width / canvasSize.width,
      size.height / canvasSize.height,
    );
    canvas.save();
    canvas.translate(
      (size.width - canvasSize.width * scale) / 2,
      (size.height - canvasSize.height * scale) / 2,
    );
    canvas.scale(scale);
    _backdrop(canvas);
    switch (index) {
      case 0:
        _welcome(canvas);
      case 1:
        _coach(canvas);
      case 2:
        _plans(canvas);
      case 3:
        _progress(canvas);
      case 4:
        _nutrition(canvas);
      case 5:
        _chat(canvas);
      default:
        _journey(canvas);
    }
    canvas.restore();
  }

  @override
  bool shouldRepaint(OnboardingIllustrationPainter old) =>
      old.index != index || old.progress != progress;

  // ---------------------------------------------------------------------------
  // Shared pieces
  // ---------------------------------------------------------------------------

  double get _t => Curves.easeOutCubic.transform(progress.clamp(0.0, 1.0));

  static Paint _stroke(Color color, [double width = 2]) => Paint()
    ..color = color
    ..style = PaintingStyle.stroke
    ..strokeWidth = width
    ..strokeCap = StrokeCap.round
    ..strokeJoin = StrokeJoin.round;

  static Paint _fill(Color color) => Paint()..color = color;

  static const _center = Offset(100, 75);

  void _backdrop(Canvas canvas) {
    final glow = Rect.fromCircle(center: _center, radius: 74);
    canvas.drawCircle(
      _center,
      74,
      Paint()
        ..shader = RadialGradient(
          colors: [
            AppColors.surfaceLight.withValues(alpha: 0.9),
            AppColors.transparent,
          ],
        ).createShader(glow),
    );
    canvas.drawCircle(
      _center,
      60 + 8 * _t,
      _stroke(AppColors.silverDim.withValues(alpha: 0.35), 0.8),
    );
    canvas.drawCircle(
      _center,
      72 + 2 * _t,
      _stroke(AppColors.silverDim.withValues(alpha: 0.18), 0.8),
    );
    // Floor line.
    canvas.drawLine(
      const Offset(34, 126),
      const Offset(166, 126),
      _stroke(AppColors.border, 1.2),
    );
  }

  static Path _star(Offset c, double r, {int points = 5, double inner = 0.45}) {
    final path = Path();
    for (var i = 0; i < points * 2; i++) {
      final radius = i.isEven ? r : r * inner;
      final a = -math.pi / 2 + i * math.pi / points;
      final p = Offset(
        c.dx + radius * math.cos(a),
        c.dy + radius * math.sin(a),
      );
      i == 0 ? path.moveTo(p.dx, p.dy) : path.lineTo(p.dx, p.dy);
    }
    return path..close();
  }

  static Path _sparkle(Offset c, double r) {
    final k = r * 0.22;
    return Path()
      ..moveTo(c.dx, c.dy - r)
      ..quadraticBezierTo(c.dx + k, c.dy - k, c.dx + r, c.dy)
      ..quadraticBezierTo(c.dx + k, c.dy + k, c.dx, c.dy + r)
      ..quadraticBezierTo(c.dx - k, c.dy + k, c.dx - r, c.dy)
      ..quadraticBezierTo(c.dx - k, c.dy - k, c.dx, c.dy - r)
      ..close();
  }

  /// Draws [path] only up to [fraction] of its length.
  static Path _partial(Path path, double fraction) {
    final out = Path();
    for (final metric in path.computeMetrics()) {
      out.addPath(metric.extractPath(0, metric.length * fraction), Offset.zero);
    }
    return out;
  }

  // ---------------------------------------------------------------------------
  // 1. Welcome: Spartan helmet above a barbell
  // ---------------------------------------------------------------------------

  void _welcome(Canvas canvas) {
    // Crest: tapered plumes fanning over the dome (the gold accent).
    final crest = _fill(AppColors.gold.withValues(alpha: _t));
    for (var i = -4; i <= 4; i++) {
      final a = -math.pi / 2 + i * 0.2;
      final a2 = a + 0.14;
      Offset at(double r, double angle) =>
          Offset(100 + r * math.cos(angle), 80 + r * math.sin(angle) * 1.05);
      final plume = Path()
        ..moveTo(at(40, a).dx, at(40, a).dy)
        ..lineTo(at(56, a).dx, at(56, a).dy)
        ..lineTo(at(56, a2).dx, at(56, a2).dy)
        ..lineTo(at(40, a2).dx, at(40, a2).dy)
        ..close();
      canvas.drawPath(plume, crest);
    }
    final helmet = Path()
      ..moveTo(68, 98)
      ..cubicTo(58, 62, 76, 38, 100, 38)
      ..cubicTo(124, 38, 142, 62, 132, 98)
      ..lineTo(126, 112)
      ..lineTo(113, 112)
      ..lineTo(109, 100)
      ..lineTo(91, 100)
      ..lineTo(87, 112)
      ..lineTo(74, 112)
      ..close();
    canvas.drawPath(helmet, _fill(AppColors.surfaceLight));
    canvas.drawPath(helmet, _stroke(AppColors.silver, 2.2));
    // T-shaped visor slot.
    final visor = Path()
      ..addRRect(RRect.fromLTRBR(82, 64, 118, 72, const Radius.circular(2)))
      ..addRRect(RRect.fromLTRBR(96, 64, 104, 98, const Radius.circular(2)));
    canvas.drawPath(visor, _fill(AppColors.background));
    canvas.drawPath(visor, _stroke(AppColors.silverDim, 1));
    // Barbell.
    canvas.drawLine(
      const Offset(48, 120),
      const Offset(152, 120),
      _stroke(AppColors.silverMid, 3),
    );
    for (final x in [56.0, 64.0, 136.0, 144.0]) {
      final big = x == 56 || x == 144;
      final h = big ? 22.0 : 16.0;
      final plate = RRect.fromLTRBR(
        x - 3,
        120 - h / 2,
        x + 3,
        120 + h / 2,
        const Radius.circular(2),
      );
      canvas.drawRRect(plate, _fill(AppColors.surfaceLight));
      canvas.drawRRect(plate, _stroke(AppColors.silver, 1.4));
    }
  }

  // ---------------------------------------------------------------------------
  // 2. Train with a coach: coach, trainee and a checklist
  // ---------------------------------------------------------------------------

  void _coach(Canvas canvas) {
    // Coach (left, larger).
    canvas.drawCircle(const Offset(62, 54), 11, _fill(AppColors.surfaceLight));
    canvas.drawCircle(const Offset(62, 54), 11, _stroke(AppColors.silver, 2));
    final coachBody = RRect.fromLTRBAndCorners(
      42,
      69,
      82,
      124,
      topLeft: const Radius.circular(18),
      topRight: const Radius.circular(18),
    );
    canvas.drawRRect(coachBody, _fill(AppColors.surfaceLight));
    canvas.drawRRect(coachBody, _stroke(AppColors.silver, 2));
    // Whistle cord.
    canvas.drawLine(
      const Offset(56, 70),
      const Offset(62, 84),
      _stroke(AppColors.silverDim, 1.4),
    );
    canvas.drawLine(
      const Offset(68, 70),
      const Offset(62, 84),
      _stroke(AppColors.silverDim, 1.4),
    );
    // Trainee (right, smaller).
    canvas.drawCircle(const Offset(142, 66), 9, _fill(AppColors.surface));
    canvas.drawCircle(
      const Offset(142, 66),
      9,
      _stroke(AppColors.silverMid, 2),
    );
    final traineeBody = RRect.fromLTRBAndCorners(
      125,
      79,
      159,
      124,
      topLeft: const Radius.circular(15),
      topRight: const Radius.circular(15),
    );
    canvas.drawRRect(traineeBody, _fill(AppColors.surface));
    canvas.drawRRect(traineeBody, _stroke(AppColors.silverMid, 2));
    // Checklist clipboard between them.
    final board = RRect.fromLTRBR(84, 34, 122, 96, const Radius.circular(5));
    canvas.drawRRect(board, _fill(AppColors.surfaceHigh));
    canvas.drawRRect(board, _stroke(AppColors.silver, 1.8));
    canvas.drawRRect(
      RRect.fromLTRBR(95, 30, 111, 40, const Radius.circular(3)),
      _fill(AppColors.silverMid),
    );
    for (var i = 0; i < 3; i++) {
      final y = 52.0 + i * 15;
      canvas.drawLine(
        Offset(100, y),
        Offset(114, y),
        _stroke(AppColors.silverDim, 2),
      );
      final box = Rect.fromLTWH(89, y - 4, 8, 8);
      canvas.drawRRect(
        RRect.fromRectAndRadius(box, const Radius.circular(1.5)),
        _stroke(AppColors.silverMid, 1.2),
      );
    }
    // The one gold accent: a completed check.
    final check = Path()
      ..moveTo(90.5, 52)
      ..lineTo(92.8, 54.6)
      ..lineTo(97, 49.2);
    canvas.drawPath(_partial(check, _t), _stroke(AppColors.gold, 2.2));
  }

  // ---------------------------------------------------------------------------
  // 3. Independent plans: weekly plan card with a highlighted day
  // ---------------------------------------------------------------------------

  void _plans(Canvas canvas) {
    final card = RRect.fromLTRBR(36, 26, 164, 112, const Radius.circular(8));
    canvas.drawRRect(card, _fill(AppColors.surface));
    canvas.drawRRect(card, _stroke(AppColors.silver, 1.8));
    // Title bar.
    canvas.drawLine(
      const Offset(48, 38),
      const Offset(92, 38),
      _stroke(AppColors.silverMid, 3),
    );
    // Seven days; some done, one highlighted.
    for (var d = 0; d < 7; d++) {
      final x = 50.0 + d * 16.7;
      const y = 56.0;
      if (d == 3) {
        canvas.drawCircle(Offset(x, y), 6.5, _stroke(AppColors.gold, 2));
        canvas.drawCircle(Offset(x, y), 3 * _t, _fill(AppColors.gold));
      } else if (d < 3) {
        canvas.drawCircle(Offset(x, y), 5, _fill(AppColors.silverMid));
      } else {
        canvas.drawCircle(Offset(x, y), 5, _stroke(AppColors.silverDim, 1.4));
      }
    }
    // Exercise rows.
    const lengths = [62.0, 48.0, 56.0];
    for (var r = 0; r < 3; r++) {
      final y = 76.0 + r * 11;
      canvas.drawCircle(Offset(52, y), 2.4, _fill(AppColors.silverMid));
      canvas.drawLine(
        Offset(60, y),
        Offset(60 + lengths[r], y),
        _stroke(AppColors.silverDim, 2.4),
      );
      canvas.drawLine(
        Offset(136, y),
        Offset(152, y),
        _stroke(AppColors.border, 2.4),
      );
    }
    // Dumbbell resting beneath the card.
    canvas.drawLine(
      const Offset(60, 119),
      const Offset(84, 119),
      _stroke(AppColors.silverMid, 3),
    );
    for (final x in [58.0, 86.0]) {
      final plate = RRect.fromLTRBR(
        x - 3,
        113,
        x + 3,
        125,
        const Radius.circular(2),
      );
      canvas.drawRRect(plate, _fill(AppColors.surfaceLight));
      canvas.drawRRect(plate, _stroke(AppColors.silver, 1.3));
    }
    // Add-exercise button (the gold call to action).
    const plus = Offset(144, 112);
    canvas.drawCircle(plus, 11, _fill(AppColors.gold));
    canvas.drawLine(
      plus.translate(-5, 0),
      plus.translate(5, 0),
      _stroke(AppColors.onAccent, 2.4),
    );
    canvas.drawLine(
      plus.translate(0, -5),
      plus.translate(0, 5),
      _stroke(AppColors.onAccent, 2.4),
    );
  }

  // ---------------------------------------------------------------------------
  // 4. Tracking and progress: rising bars, trend line, record star
  // ---------------------------------------------------------------------------

  void _progress(Canvas canvas) {
    final axes = Path()
      ..moveTo(40, 28)
      ..lineTo(40, 118)
      ..lineTo(168, 118);
    canvas.drawPath(axes, _stroke(AppColors.silverDim, 1.6));
    for (final y in [48.0, 78.0]) {
      canvas.drawLine(
        Offset(40, y),
        Offset(168, y),
        _stroke(AppColors.border, 1),
      );
    }
    const heights = [20.0, 32.0, 28.0, 46.0, 66.0];
    final tops = <Offset>[];
    for (var i = 0; i < heights.length; i++) {
      final h = heights[i] * _t;
      final x = 52.0 + i * 22;
      final bar = RRect.fromLTRBAndCorners(
        x,
        118 - h,
        x + 14,
        118,
        topLeft: const Radius.circular(3),
        topRight: const Radius.circular(3),
      );
      final last = i == heights.length - 1;
      canvas.drawRRect(
        bar,
        _fill(last ? AppColors.silverMid : AppColors.surfaceLight),
      );
      canvas.drawRRect(bar, _stroke(AppColors.silver, 1.4));
      tops.add(Offset(x + 7, 118 - heights[i]));
    }
    // Trend line across the bar tops.
    final trend = Path()..moveTo(tops.first.dx, tops.first.dy - 8);
    for (final p in tops.skip(1)) {
      trend.lineTo(p.dx, p.dy - 8);
    }
    canvas.drawPath(_partial(trend, _t), _stroke(AppColors.silver, 1.6));
    for (final p in tops.take(tops.length - 1)) {
      canvas.drawCircle(p.translate(0, -8), 2.4, _fill(AppColors.silver));
    }
    // Personal record: the gold star above the tallest bar.
    final star = _star(tops.last.translate(0, -22), 10 * _t);
    canvas.drawPath(star, _fill(AppColors.gold));
  }

  // ---------------------------------------------------------------------------
  // 5. Nutrition: plate with macro rings, fork and knife
  // ---------------------------------------------------------------------------

  void _nutrition(Canvas canvas) {
    const c = Offset(100, 74);
    canvas.drawCircle(c, 44, _fill(AppColors.surfaceLight));
    canvas.drawCircle(c, 44, _stroke(AppColors.silver, 2));
    canvas.drawCircle(c, 29, _fill(AppColors.surface));
    canvas.drawCircle(c, 29, _stroke(AppColors.silverDim, 1.2));
    // Macro ring: three arcs (protein, carbs, fat).
    final ring = Rect.fromCircle(center: c, radius: 37);
    final sweeps = [2.3 * _t, 1.7 * _t, 1.1 * _t];
    final colors = [AppColors.silver, AppColors.silverMid, AppColors.gold];
    var start = -math.pi / 2;
    for (var i = 0; i < 3; i++) {
      canvas.drawArc(ring, start, sweeps[i], false, _stroke(colors[i], 5));
      start += 2.3 + 0.12;
    }
    // Leaf and egg on the plate.
    final leaf = Path()
      ..moveTo(86, 84)
      ..quadraticBezierTo(84, 62, 104, 62)
      ..quadraticBezierTo(106, 82, 86, 84)
      ..close();
    canvas.drawPath(leaf, _fill(AppColors.surfaceHigh));
    canvas.drawPath(leaf, _stroke(AppColors.silver, 1.6));
    canvas.drawLine(
      const Offset(88, 82),
      const Offset(100, 68),
      _stroke(AppColors.silverDim, 1.2),
    );
    canvas.drawOval(
      Rect.fromCenter(center: const Offset(112, 82), width: 17, height: 13),
      _fill(AppColors.silverHigh),
    );
    canvas.drawCircle(const Offset(112, 82), 3.2, _fill(AppColors.silverMid));
    // Fork (left).
    canvas.drawLine(
      const Offset(40, 122),
      const Offset(40, 78),
      _stroke(AppColors.silverMid, 2.6),
    );
    for (final dx in [-5.0, 0.0, 5.0]) {
      canvas.drawLine(
        Offset(40 + dx, 78),
        Offset(40 + dx, 56),
        _stroke(AppColors.silverMid, 1.8),
      );
    }
    canvas.drawArc(
      Rect.fromLTRB(35, 70, 45, 86),
      0,
      math.pi,
      false,
      _stroke(AppColors.silverMid, 1.8),
    );
    // Knife (right).
    canvas.drawLine(
      const Offset(160, 122),
      const Offset(160, 84),
      _stroke(AppColors.silverMid, 2.6),
    );
    final blade = Path()
      ..moveTo(160, 84)
      ..lineTo(160, 52)
      ..quadraticBezierTo(170, 62, 166, 84)
      ..close();
    canvas.drawPath(blade, _fill(AppColors.surfaceLight));
    canvas.drawPath(blade, _stroke(AppColors.silverMid, 1.8));
  }

  // ---------------------------------------------------------------------------
  // 6. Spartan AI chat: two bubbles, typing dots and a spark
  // ---------------------------------------------------------------------------

  void _chat(Canvas canvas) {
    // You (right).
    final mine = Path()
      ..addRRect(RRect.fromLTRBR(88, 24, 166, 54, const Radius.circular(10)))
      ..moveTo(150, 54)
      ..lineTo(156, 64)
      ..lineTo(144, 54)
      ..close();
    canvas.drawPath(mine, _fill(AppColors.surface));
    canvas.drawPath(mine, _stroke(AppColors.silverMid, 1.8));
    canvas.drawLine(
      const Offset(98, 35),
      const Offset(150, 35),
      _stroke(AppColors.silverDim, 2.4),
    );
    canvas.drawLine(
      const Offset(98, 44),
      const Offset(130, 44),
      _stroke(AppColors.silverDim, 2.4),
    );
    // Spartan AI (left).
    final ai = Path()
      ..addRRect(RRect.fromLTRBR(34, 68, 136, 112, const Radius.circular(10)))
      ..moveTo(50, 112)
      ..lineTo(44, 124)
      ..lineTo(62, 112)
      ..close();
    canvas.drawPath(ai, _fill(AppColors.surfaceLight));
    canvas.drawPath(ai, _stroke(AppColors.silver, 2));
    // Mini helmet badge.
    final badge = Path()
      ..moveTo(44, 90)
      ..cubicTo(43, 78, 50, 74, 56, 74)
      ..cubicTo(62, 74, 69, 78, 68, 90)
      ..lineTo(65, 94)
      ..lineTo(47, 94)
      ..close();
    canvas.drawPath(badge, _fill(AppColors.surfaceHigh));
    canvas.drawPath(badge, _stroke(AppColors.silver, 1.5));
    canvas.drawLine(
      const Offset(50, 84),
      const Offset(62, 84),
      _stroke(AppColors.background, 2),
    );
    canvas.drawLine(
      const Offset(76, 82),
      const Offset(122, 82),
      _stroke(AppColors.silverMid, 2.4),
    );
    // Typing dots; the last one lights up gold.
    for (var i = 0; i < 3; i++) {
      canvas.drawCircle(
        Offset(80.0 + i * 11, 100),
        2.8,
        _fill(i == 2 ? AppColors.gold : AppColors.silverMid),
      );
    }
    // Sparkles.
    canvas.drawPath(
      _sparkle(const Offset(150, 96), 9 * _t),
      _fill(AppColors.gold),
    );
    canvas.drawPath(
      _sparkle(const Offset(164, 78), 4.5 * _t),
      _fill(AppColors.silverMid),
    );
  }

  // ---------------------------------------------------------------------------
  // 7. The journey: a winding path to a summit flag
  // ---------------------------------------------------------------------------

  void _journey(Canvas canvas) {
    // Mountain silhouettes.
    final far = Path()
      ..moveTo(24, 126)
      ..lineTo(70, 70)
      ..lineTo(96, 100)
      ..lineTo(118, 74)
      ..lineTo(176, 126)
      ..close();
    canvas.drawPath(far, _fill(AppColors.surface));
    canvas.drawPath(far, _stroke(AppColors.silverDim, 1.4));
    final near = Path()
      ..moveTo(70, 126)
      ..lineTo(134, 44)
      ..lineTo(186, 126)
      ..close();
    canvas.drawPath(near, _fill(AppColors.surfaceLight));
    canvas.drawPath(near, _stroke(AppColors.silver, 2));
    // Winding trail.
    final trail = Path()
      ..moveTo(40, 122)
      ..cubicTo(80, 122, 70, 100, 100, 98)
      ..cubicTo(130, 96, 108, 74, 132, 62)
      ..cubicTo(138, 59, 138, 54, 134, 50);
    canvas.drawPath(_partial(trail, _t), _stroke(AppColors.silverHigh, 2.2));
    // Milestones along the trail.
    final metric = trail.computeMetrics().first;
    for (final f in [0.0, 0.33, 0.66]) {
      final pos = metric.getTangentForOffset(metric.length * f)!.position;
      canvas.drawCircle(pos, 3.6, _fill(AppColors.background));
      canvas.drawCircle(pos, 3.6, _stroke(AppColors.silver, 1.6));
    }
    // Summit flag (the gold accent).
    canvas.drawLine(
      const Offset(134, 50),
      const Offset(134, 30),
      _stroke(AppColors.silver, 1.8),
    );
    final flag = Path()
      ..moveTo(134, 30)
      ..lineTo(134 + 16 * _t, 34.5)
      ..lineTo(134, 39)
      ..close();
    canvas.drawPath(flag, _fill(AppColors.gold));
  }
}
