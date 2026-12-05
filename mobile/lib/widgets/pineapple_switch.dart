import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../state/theme_controller.dart';
import '../theme.dart';

// THE PINEAPPLE SWITCH, the same one as in the website's header.
// Left, on a pale-gold track = light. Right, on a night-green track = dark.
// The empty side shows where it goes: a moon by day, a sun by night.
// The pineapple rolls across.
class PineappleSwitch extends StatelessWidget {
  const PineappleSwitch({super.key});

  static const _width = 62.0;
  static const _height = 34.0;

  @override
  Widget build(BuildContext context) {
    final look = context.watch<ThemeController>();
    final dark = look.dark;

    return Semantics(
      label: 'Dark mode',
      toggled: dark,
      excludeSemantics: true,
      onTap: () => look.setDark(!dark),
      child: Tooltip(
        message: dark ? 'Switch to light mode' : 'Switch to dark mode',
        child: InkResponse(
          onTap: () => look.setDark(!dark),
          radius: 36,
          // At least 48 tall to tap
          child: SizedBox(
            width: _width + 8,
            height: 48,
            child: Center(
              child: TweenAnimationBuilder<double>(
                tween: Tween(end: dark ? 1 : 0),
                duration: MediaQuery.of(context).disableAnimations ? Duration.zero : const Duration(milliseconds: 520),
                curve: Curves.easeOutBack,
                builder: (context, t, _) => CustomPaint(size: const Size(_width, _height), painter: _SwitchPainter(t)),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

// A card row for the Profile / Account tab: "Dark mode" with the switch
class AppearanceRow extends StatelessWidget {
  const AppearanceRow({super.key});

  @override
  Widget build(BuildContext context) {
    final dark = context.watch<ThemeController>().dark;
    final theme = Theme.of(context);
    return Card(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(Space.s4, Space.s2, Space.s2, Space.s2),
        child: Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('Dark mode', style: theme.textTheme.titleMedium),
                  Text(dark ? 'On. Easier on the eyes at night.' : 'Off', style: theme.textTheme.bodySmall),
                ],
              ),
            ),
            const PineappleSwitch(),
          ],
        ),
      ),
    );
  }
}

class _SwitchPainter extends CustomPainter {
  _SwitchPainter(this.t);
  final double t; // 0 = light (left), 1 = dark (right); overshoots a little

  @override
  void paint(Canvas canvas, Size size) {
    final p = t.clamp(0.0, 1.0);
    final track = RRect.fromRectAndRadius(Offset.zero & size, Radius.circular(size.height / 2));

    // Day track: pale gold
    canvas.drawRRect(
      track,
      Paint()
        ..shader = const LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: [Color(0xFFFBF3C6), Color(0xFFF1E09A), Color(0xFFE9CB68)],
        ).createShader(Offset.zero & size),
    );

    // Night track fades in over it
    if (p > 0) {
      canvas.drawRRect(
        track,
        Paint()
          ..shader = LinearGradient(
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
            colors: [
              const Color(0xFF1D3320).withValues(alpha: p),
              const Color(0xFF0F1D12).withValues(alpha: p),
            ],
          ).createShader(Offset.zero & size),
      );
      canvas.drawRRect(
        track.deflate(0.5),
        Paint()
          ..style = PaintingStyle.stroke
          ..color = const Color(0xFFE9CB68).withValues(alpha: 0.4 * p),
      );
      // A sun on the empty left: "slide back here for day". It turns in as it appears.
      final sun = const Color(0xFFF1CF5A).withValues(alpha: p);
      final c = Offset(17, size.height / 2);
      canvas.save();
      canvas.translate(c.dx, c.dy);
      canvas.rotate((1 - p) * -math.pi / 4);
      canvas.drawCircle(Offset.zero, 4, Paint()..color = sun);
      final ray = Paint()
        ..color = sun
        ..strokeWidth = 1.6
        ..strokeCap = StrokeCap.round;
      for (var i = 0; i < 8; i++) {
        final a = i * math.pi / 4;
        final d = Offset(math.cos(a), math.sin(a));
        canvas.drawLine(d * 6.2, d * 8.2, ray);
      }
      canvas.restore();
    } else {
      canvas.drawRRect(
        track.deflate(0.5),
        Paint()
          ..style = PaintingStyle.stroke
          ..color = const Color(0x407A4510),
      );
    }

    // A faint moon on the empty right of the day track: "slide here for night"
    if (p < 1) {
      final c = Offset(size.width - 16, size.height / 2);
      final moon = Path()
        ..addOval(Rect.fromCircle(center: c, radius: 7))
        ..fillType = PathFillType.evenOdd;
      final bite = Path()..addOval(Rect.fromCircle(center: c.translate(-3, -2), radius: 6.2));
      canvas.drawPath(
        Path.combine(PathOperation.difference, moon, bite),
        Paint()..color = const Color(0xFF7A4510).withValues(alpha: 0.6 * (1 - p)),
      );
    }

    // The knob, rolling: 3px in from each end, one turn across
    const inset = 3.0;
    final r = size.height / 2 - inset;
    final x = inset + r + (size.width - 2 * (inset + r)) * t;
    final centre = Offset(x, size.height / 2);
    canvas.drawCircle(
      centre.translate(0, 1.5),
      r,
      Paint()
        ..color = Colors.black.withValues(alpha: 0.28)
        ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 2.5),
    );
    canvas.drawCircle(centre, r, Paint()..color = Color.lerp(const Color(0xFFFFFDF3), const Color(0xFFF4ECD2), p)!);

    canvas.save();
    canvas.translate(centre.dx, centre.dy);
    canvas.rotate(t * 2 * math.pi);
    const s = 26.0 / 24; // the 24-unit drawing, 26px wide
    canvas.scale(s);
    canvas.translate(-12, -12);
    _pineapple(canvas);
    canvas.restore();
  }

  // The same little pineapple as the website's switch (24 x 24 units)
  static void _pineapple(Canvas canvas) {
    final leafDark = Paint()..color = const Color(0xFF4F7D2C);
    final leaf = Paint()..color = const Color(0xFF6C8C40);
    canvas.drawPath(
      Path()
        ..moveTo(12, 1.6)
        ..cubicTo(13.3, 3.9, 13.4, 6.4, 12, 9)
        ..cubicTo(10.6, 6.4, 10.7, 3.9, 12, 1.6)
        ..close(),
      leafDark,
    );
    canvas.drawPath(
      Path()
        ..moveTo(11.5, 9)
        ..cubicTo(9.4, 8.5, 7.6, 6.9, 6.6, 4.6)
        ..cubicTo(8.8, 5.1, 10.6, 6.7, 11.5, 9)
        ..close(),
      leaf,
    );
    canvas.drawPath(
      Path()
        ..moveTo(12.5, 9)
        ..cubicTo(14.6, 8.5, 16.4, 6.9, 17.4, 4.6)
        ..cubicTo(15.2, 5.1, 13.4, 6.7, 12.5, 9)
        ..close(),
      leaf,
    );

    final fruit = Rect.fromCenter(center: const Offset(12, 15.4), width: 10.4, height: 12.8);
    canvas.drawOval(fruit, Paint()..color = const Color(0xFFEAA634));
    canvas.save();
    canvas.clipPath(Path()..addOval(fruit));
    final lattice = Paint()
      ..color = const Color(0xFFAC671E).withValues(alpha: 0.75)
      ..strokeWidth = 0.8
      ..strokeCap = StrokeCap.round;
    for (final (a, b) in const [
      (Offset(8, 11.4), Offset(14.6, 20.4)),
      (Offset(9.6, 9.6), Offset(16.6, 18.9)),
      (Offset(7.1, 14.6), Offset(11.5, 20.9)),
      (Offset(16, 11.4), Offset(9.4, 20.4)),
      (Offset(14.4, 9.6), Offset(7.4, 18.9)),
      (Offset(16.9, 14.6), Offset(12.5, 20.9)),
    ]) {
      canvas.drawLine(a, b, lattice);
    }
    canvas.restore();
  }

  @override
  bool shouldRepaint(_SwitchPainter old) => old.t != t;
}
