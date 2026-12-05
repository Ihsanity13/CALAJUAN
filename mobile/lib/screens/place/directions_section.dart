import 'package:flutter_map/flutter_map.dart';
import 'package:latlong2/latlong.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../api/api_client.dart';
import '../../api/models.dart';
import '../../services/location.dart';
import '../../state/app_state.dart';
import '../../theme.dart';
import '../../widgets/common.dart';
import '../../widgets/map_bits.dart';

// LOCATION AND DIRECTIONS, the same as the website's panel:
// a map with the pin; Car / Walk and "Show route from my location", which draws the
// route and shows the time, traffic and written steps. Live voice navigation is
// handed to Google Maps. Without a TomTom key on the server, only Google Maps shows.
class DirectionsSection extends StatefulWidget {
  const DirectionsSection({super.key, required this.place, required this.enabled});
  final Place place;
  final bool enabled;

  @override
  State<DirectionsSection> createState() => _DirectionsSectionState();
}

class _DirectionsSectionState extends State<DirectionsSection> {
  final _map = MapController();
  String _mode = 'car';
  (double, double)? _origin;
  TravelRoute? _route;
  String? _message; // why there's no route
  bool _canOpenSettings = false;
  bool _busy = false;
  int _request = 0;

  LatLng get _spot => LatLng(widget.place.latitude, widget.place.longitude);

  Future<void> _showRoute({bool relocate = true}) async {
    setState(() {
      _busy = true;
      _message = null;
      _canOpenSettings = false;
    });
    try {
      if (relocate || _origin == null) _origin = await Location.current();
      await _fetch();
    } on LocationProblem catch (e) {
      setState(() {
        _message = e.message;
        _canOpenSettings = e.canOpenSettings;
      });
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _fetch() async {
    final ticket = ++_request;
    final mode = _mode;
    try {
      final body = await context.read<AppState>().api.get(
        '/places/${widget.place.id}/route',
        query: {'lat': _origin!.$1.toStringAsFixed(6), 'lng': _origin!.$2.toStringAsFixed(6), 'mode': mode},
      );
      if (ticket != _request || !mounted) return;
      if (body['data'] is Map) {
        final route = TravelRoute.fromJson(Json.from(body['data']));
        setState(() => _route = route);
        _fitRoute(route);
      } else {
        // 200 with a reason: no way there from here
        setState(() {
          _route = null;
          _message = body['message'] as String? ?? 'We couldn\'t find a route.';
        });
      }
    } on ApiException catch (e) {
      if (ticket == _request && mounted) {
        setState(() {
          _route = null;
          _message = e.message;
        });
      }
    }
  }

  void _fitRoute(TravelRoute route) {
    if (route.points.length < 2) return;
    _map.fitCamera(
      CameraFit.bounds(
        bounds: LatLngBounds.fromPoints([for (final (lat, lng) in route.points) LatLng(lat, lng)]),
        padding: const EdgeInsets.all(36),
      ),
    );
  }

  Future<void> _openGoogleMaps() async {
    final base =
        widget.place.googleMapsUrl ??
        'https://www.google.com/maps/dir/?api=1&destination=${widget.place.latitude},${widget.place.longitude}';
    final url = '$base&travelmode=${_mode == 'walk' ? 'walking' : 'driving'}';
    if (!await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication) && mounted) {
      showMessage(context, 'Couldn\'t open Google Maps.');
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final route = _route;
    final points = route == null ? const <LatLng>[] : [for (final (lat, lng) in route.points) LatLng(lat, lng)];

    return Card(
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(Space.s4, Space.s4, Space.s4, Space.s3),
            child: Text('Location', style: theme.textTheme.titleLarge),
          ),
          // The map: pinch with two fingers to zoom or move, so one finger still scrolls the page
          Semantics(
            label: 'Map showing where ${widget.place.name} is',
            child: AnimatedContainer(
              duration: const Duration(milliseconds: 250),
              height: route == null ? 200 : 300,
              child: FlutterMap(
                mapController: _map,
                options: MapOptions(
                  initialCenter: _spot,
                  initialZoom: 15,
                  interactionOptions: const InteractionOptions(
                    flags: InteractiveFlag.pinchZoom | InteractiveFlag.pinchMove | InteractiveFlag.doubleTapZoom,
                  ),
                ),
                children: [
                  osmTiles(),
                  if (points.length > 1)
                    PolylineLayer(
                      polylines: [
                        Polyline(
                          points: points,
                          strokeWidth: 5,
                          color: Palette.leaf700,
                          borderColor: Colors.white,
                          borderStrokeWidth: 3,
                          pattern: route!.mode == 'walk' ? StrokePattern.dotted(spacingFactor: 2) : const StrokePattern.solid(),
                        ),
                      ],
                    ),
                  MarkerLayer(
                    markers: [
                      if (points.isNotEmpty)
                        Marker(
                          point: points.first,
                          width: 22,
                          height: 22,
                          child: Container(
                            decoration: BoxDecoration(
                              color: Palette.fruit700,
                              shape: BoxShape.circle,
                              border: Border.all(color: Colors.white, width: 3),
                            ),
                          ),
                        ),
                      Marker(point: _spot, width: 40, height: 48, alignment: Alignment.topCenter, child: const MapPin()),
                    ],
                  ),
                  // Credits, as on the website: OpenStreetMap always, TomTom while its route shows
                  OsmCredit(extra: route?.credit),
                ],
              ),
            ),
          ),
          Padding(
            padding: const EdgeInsets.all(Space.s4),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (widget.place.address != null) ...[
                  Text(widget.place.address!, style: theme.textTheme.bodyMedium?.copyWith(color: Palette.muted)),
                  const SizedBox(height: Space.s4),
                ],
                if (widget.enabled) ...[
                  Text('Directions', style: theme.textTheme.titleMedium),
                  const SizedBox(height: Space.s2),
                  SegmentedButton<String>(
                    segments: const [
                      ButtonSegment(value: 'car', label: Text('Car'), icon: Icon(Icons.directions_car_outlined)),
                      ButtonSegment(value: 'walk', label: Text('Walk'), icon: Icon(Icons.directions_walk)),
                    ],
                    selected: {_mode},
                    showSelectedIcon: false,
                    onSelectionChanged: (v) {
                      setState(() => _mode = v.first);
                      // Same location, new route
                      if (_origin != null) _showRoute(relocate: false);
                    },
                  ),
                  const SizedBox(height: Space.s3),
                  FilledButton.icon(
                    onPressed: _busy ? null : _showRoute,
                    icon: _busy
                        ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                        : const Icon(Icons.my_location),
                    label: Text(_busy ? 'Finding the route…' : (_origin == null ? 'Show route from my location' : 'Update my location')),
                  ),
                  if (_message != null) ...[
                    const SizedBox(height: Space.s3),
                    Notice(
                      text: _message!,
                      icon: Icons.info_outline,
                      action: _canOpenSettings ? TextButton(onPressed: Location.openSettings, child: const Text('Open settings')) : null,
                    ),
                  ],
                  if (route != null) ...[const SizedBox(height: Space.s4), _RouteSummary(route)],
                  const SizedBox(height: Space.s3),
                ],
                OutlinedButton.icon(
                  onPressed: _openGoogleMaps,
                  icon: const Icon(Icons.navigation_outlined),
                  label: Text(widget.enabled ? 'Navigate in Google Maps' : 'Open in Google Maps'),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

// Time, distance, traffic, arrival, and the written steps (folded)
class _RouteSummary extends StatelessWidget {
  const _RouteSummary(this.route);
  final TravelRoute route;

  static IconData _arrow(String? maneuver) {
    final m = maneuver ?? '';
    if (m.startsWith('ARRIVE')) return Icons.flag_outlined;
    if (m == 'MAKE_UTURN') return Icons.u_turn_left;
    if (m.startsWith('ROUNDABOUT')) return Icons.roundabout_right;
    if (m.contains('LEFT')) return Icons.turn_left;
    if (m.contains('RIGHT')) return Icons.turn_right;
    return Icons.straight;
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final car = route.mode == 'car';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Semantics(
          liveRegion: true,
          child: Wrap(
            crossAxisAlignment: WrapCrossAlignment.end,
            spacing: Space.s2,
            children: [
              Text(formatDuration(route.durationS), style: theme.textTheme.headlineMedium),
              Padding(
                padding: const EdgeInsets.only(bottom: 4),
                child: Text('${formatDistance(route.distanceM)} ${car ? 'by car' : 'on foot'}', style: theme.textTheme.bodySmall),
              ),
            ],
          ),
        ),
        const SizedBox(height: Space.s1),
        if (car)
          _Note(
            icon: route.trafficDelayS >= 60 ? Icons.schedule : Icons.check,
            text: route.trafficDelayS >= 60
                ? 'Includes about ${formatDuration(route.trafficDelayS)} of traffic delay'
                : 'No traffic delays right now',
            slow: route.trafficDelayS >= 60,
          )
        else if (route.durationS > 3600)
          const _Note(
            icon: Icons.info_outline,
            text: 'That\'s a long walk. A tricycle or jeepney may be easier for part of the way.',
            slow: true,
          ),
        if (route.arrival != null) Text('Leave now, arrive around ${formatTime(route.arrival!)}', style: theme.textTheme.bodySmall),
        if (route.steps.isNotEmpty) ...[
          const SizedBox(height: Space.s3),
          Container(
            decoration: BoxDecoration(
              border: Border.all(color: Palette.line),
              borderRadius: BorderRadius.circular(10),
            ),
            child: Theme(
              data: theme.copyWith(dividerColor: Colors.transparent),
              child: ExpansionTile(
                title: Text(
                  'Step-by-step directions (${route.steps.length})',
                  style: const TextStyle(fontWeight: FontWeight.w600, color: Palette.leaf700, fontSize: 15),
                ),
                childrenPadding: const EdgeInsets.fromLTRB(Space.s3, 0, Space.s3, Space.s2),
                children: [
                  for (final step in route.steps)
                    Container(
                      padding: const EdgeInsets.symmetric(vertical: Space.s2),
                      decoration: const BoxDecoration(
                        border: Border(top: BorderSide(color: Palette.line)),
                      ),
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Container(
                            width: 32,
                            height: 32,
                            decoration: const BoxDecoration(color: Palette.leaf050, shape: BoxShape.circle),
                            child: Icon(_arrow(step.maneuver), size: 18, color: Palette.leaf700),
                          ),
                          const SizedBox(width: Space.s3),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                const SizedBox(height: 5),
                                Text(step.text),
                                if (step.distanceM != null && step.distanceM! > 0)
                                  Text(formatDistance(step.distanceM!), style: theme.textTheme.bodySmall),
                              ],
                            ),
                          ),
                        ],
                      ),
                    ),
                ],
              ),
            ),
          ),
        ],
      ],
    );
  }
}

class _Note extends StatelessWidget {
  const _Note({required this.icon, required this.text, required this.slow});
  final IconData icon;
  final String text;
  final bool slow;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(bottom: 2),
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Icon(icon, size: 16, color: slow ? Palette.skinText : Palette.leaf700),
        const SizedBox(width: 6),
        Expanded(
          child: Text(
            text,
            style: TextStyle(fontWeight: FontWeight.w600, fontSize: 14, color: slow ? Palette.skinText : Palette.leaf700),
          ),
        ),
      ],
    ),
  );
}
