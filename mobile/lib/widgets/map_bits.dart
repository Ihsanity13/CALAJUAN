import 'package:flutter_map/flutter_map.dart';
import 'package:material_ui/material_ui.dart';
import 'package:url_launcher/url_launcher.dart';

import '../theme.dart';

// MAP PIECES shared by the place page, the directions and the place form.

// OpenStreetMap's tiles. Their policy asks apps to name themselves.
// In dark mode they're dimmed a little so they don't glare (like the website).
TileLayer osmTiles() => TileLayer(
  urlTemplate: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
  userAgentPackageName: 'ph.calajuan.calajuan',
  tileBuilder: Palette.dark ? (context, tile, _) => ColorFiltered(colorFilter: _dim, child: tile) : null,
);

// 80% brightness, a touch less color
const _dim = ColorFilter.matrix([
  0.74, 0.05, 0.01, 0, 0, //
  0.03, 0.76, 0.01, 0, 0, //
  0.03, 0.05, 0.72, 0, 0, //
  0, 0, 0, 1, 0, //
]);

// Map markings stay in day colors in both modes: they sit on the (light) map
const mapGreen = Color(0xFF3F633B);
const mapGold = Color(0xFFEA9E30);

// "© OpenStreetMap contributors" in the corner (required by OpenStreetMap)
class OsmCredit extends StatelessWidget {
  const OsmCredit({super.key, this.extra});
  final String? extra; // e.g. "Route © TomTom"

  @override
  Widget build(BuildContext context) => SimpleAttributionLayer(
    backgroundColor: Palette.surface.withValues(alpha: 0.85),
    builder: (context) => GestureDetector(
      onTap: () => launchUrl(Uri.parse('https://www.openstreetmap.org/copyright')),
      child: Text('© OpenStreetMap contributors${extra != null ? ' | $extra' : ''}', style: TextStyle(fontSize: 11, color: Palette.ink)),
    ),
  );
}

// The green and gold pin from the website
class MapPin extends StatelessWidget {
  const MapPin({super.key});

  @override
  Widget build(BuildContext context) => const Stack(
    alignment: Alignment.topCenter,
    children: [
      Icon(
        Icons.location_on,
        size: 46,
        color: mapGreen,
        shadows: [Shadow(color: Colors.white, blurRadius: 4)],
      ),
      Positioned(
        top: 11,
        child: SizedBox(
          width: 14,
          height: 14,
          child: DecoratedBox(
            decoration: BoxDecoration(
              color: mapGold,
              shape: BoxShape.circle,
              border: Border.fromBorderSide(BorderSide(color: Colors.white, width: 2)),
            ),
          ),
        ),
      ),
    ],
  );
}
