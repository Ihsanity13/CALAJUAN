import 'package:flutter_map/flutter_map.dart';
import 'package:latlong2/latlong.dart';
import 'package:material_ui/material_ui.dart';

import '../../config.dart';
import '../../services/location.dart';
import '../../theme.dart';
import '../../widgets/common.dart';
import '../../widgets/map_bits.dart';

// PIN A PLACE: move the map until the pin sits on the entrance, then "Use this spot".
// The pin stays in the middle of the screen. Pops with the LatLng.
class LocationPickerScreen extends StatefulWidget {
  const LocationPickerScreen({super.key, this.start});
  final LatLng? start;

  @override
  State<LocationPickerScreen> createState() => _LocationPickerScreenState();
}

class _LocationPickerScreenState extends State<LocationPickerScreen> {
  final _map = MapController();
  bool _locating = false;

  Future<void> _goToMe() async {
    setState(() => _locating = true);
    try {
      final (lat, lng) = await Location.current();
      _map.move(LatLng(lat, lng), 18);
    } on LocationProblem catch (e) {
      if (mounted) showMessage(context, e.message);
    } finally {
      if (mounted) setState(() => _locating = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Scaffold(
      appBar: AppBar(title: const Text('Pin the location')),
      body: Stack(
        children: [
          FlutterMap(
            mapController: _map,
            options: MapOptions(
              initialCenter: widget.start ?? const LatLng(Config.calauanLat, Config.calauanLng),
              initialZoom: widget.start != null ? 17 : 14,
              minZoom: 10,
              maxZoom: 19,
              interactionOptions: const InteractionOptions(flags: InteractiveFlag.all & ~InteractiveFlag.rotate),
            ),
            children: [osmTiles(), const OsmCredit()],
          ),
          // The pin's tip marks the middle of the map
          const IgnorePointer(
            child: Center(
              child: Padding(
                padding: EdgeInsets.only(bottom: 46),
                child: SizedBox(width: 40, height: 48, child: MapPin()),
              ),
            ),
          ),
          Positioned(
            left: Space.s4,
            right: Space.s4,
            top: Space.s3,
            child: Material(
              color: Palette.surface,
              elevation: 2,
              borderRadius: BorderRadius.circular(12),
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: Space.s4, vertical: Space.s3),
                child: Text('Move the map until the pin is on the entrance. Zoom in to be exact.', style: theme.textTheme.bodyMedium),
              ),
            ),
          ),
          Positioned(
            right: Space.s4,
            bottom: Space.s6 + 8,
            child: FloatingActionButton.small(
              heroTag: null,
              tooltip: 'Go to my location',
              onPressed: _locating ? null : _goToMe,
              backgroundColor: Palette.surface,
              foregroundColor: Palette.leaf700,
              child: _locating
                  ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
                  : const Icon(Icons.my_location),
            ),
          ),
        ],
      ),
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(Space.s4, Space.s3, Space.s4, Space.s3),
          child: FilledButton.icon(
            onPressed: () => Navigator.pop(context, _map.camera.center),
            icon: const Icon(Icons.check),
            label: const Text('Use this spot'),
          ),
        ),
      ),
    );
  }
}
