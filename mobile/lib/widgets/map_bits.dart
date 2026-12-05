import 'package:flutter_map/flutter_map.dart';
import 'package:material_ui/material_ui.dart';
import 'package:url_launcher/url_launcher.dart';

import '../theme.dart';

// MAP PIECES shared by the place page, the directions and the place form.

// OpenStreetMap's tiles. Their policy asks apps to name themselves.
TileLayer osmTiles() =>
    TileLayer(urlTemplate: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', userAgentPackageName: 'ph.calajuan.calajuan');

// "© OpenStreetMap contributors" in the corner (required by OpenStreetMap)
class OsmCredit extends StatelessWidget {
  const OsmCredit({super.key, this.extra});
  final String? extra; // e.g. "Route © TomTom"

  @override
  Widget build(BuildContext context) => SimpleAttributionLayer(
    backgroundColor: Colors.white.withValues(alpha: 0.85),
    builder: (context) => GestureDetector(
      onTap: () => launchUrl(Uri.parse('https://www.openstreetmap.org/copyright')),
      child: Text(
        '© OpenStreetMap contributors${extra != null ? ' | $extra' : ''}',
        style: const TextStyle(fontSize: 11, color: Palette.ink),
      ),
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
        color: Palette.leaf700,
        shadows: [Shadow(color: Colors.white, blurRadius: 4)],
      ),
      Positioned(
        top: 11,
        child: SizedBox(
          width: 14,
          height: 14,
          child: DecoratedBox(
            decoration: BoxDecoration(
              color: Palette.fruit500,
              shape: BoxShape.circle,
              border: Border.fromBorderSide(BorderSide(color: Colors.white, width: 2)),
            ),
          ),
        ),
      ),
    ],
  );
}
