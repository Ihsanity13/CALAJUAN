import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../api/api_client.dart';
import '../../api/models.dart';
import '../../services/location.dart';
import '../../state/app_state.dart';
import '../../theme.dart';
import '../../widgets/common.dart';
import '../../widgets/confirm_email_notice.dart';
import '../../widgets/place_bits.dart';
import '../../widgets/weather_card.dart';
import '../place/place_screen.dart';
import 'preferences_screen.dart';

// HOME: the weather with the next days, "Recommended for you" (with the reasons
// each place was picked) and the places the Calajuan team featured.
class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key, required this.onExplore});
  final VoidCallback onExplore;

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  List<Recommendation>? _recs;
  bool _hasPreferences = true;
  bool _usedLocation = false;
  bool _locating = false;
  String? _locationNote;
  ApiException? _recError;

  List<Place>? _featured;
  int _seenPreferences = -1;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    // Reload the recommendations when the preferences change
    final version = context.watch<AppState>().preferencesVersion;
    if (version != _seenPreferences) {
      _seenPreferences = version;
      _loadRecommendations();
    }
  }

  @override
  void initState() {
    super.initState();
    _loadFeatured();
  }

  // Pulling down also checks the account again (e.g. the email was just confirmed)
  Future<void> _refresh() => Future.wait([_loadRecommendations(), _loadFeatured(), _refreshUser()]);

  Future<void> _refreshUser() async {
    try {
      await context.read<AppState>().refreshUser();
    } catch (_) {
      // Offline: keep what we have
    }
  }

  Future<void> _loadFeatured() async {
    try {
      final body = await context.read<AppState>().api.get('/places/featured');
      if (mounted) setState(() => _featured = (body['data'] as List).map((e) => Place.fromJson(Json.from(e))).toList());
    } catch (_) {
      if (mounted) setState(() => _featured ??= []);
    }
  }

  // Without a location first; then, if location is already allowed, again with it
  Future<void> _loadRecommendations({bool askForLocation = false}) async {
    (double, double)? here;
    if (askForLocation || await Location.isAllowed()) {
      setState(() => _locating = true);
      try {
        here = await Location.current();
        _locationNote = null;
      } on LocationProblem catch (e) {
        _locationNote = askForLocation ? e.message : null;
      }
    }
    if (!mounted) return;

    try {
      final body = await context.read<AppState>().api.get(
        '/recommendations',
        query: {if (here != null) 'lat': here.$1, if (here != null) 'lng': here.$2},
      );
      final meta = Json.from(body['meta'] ?? {});
      if (!mounted) return;
      setState(() {
        _recs = (body['data'] as List).map((e) => Recommendation.fromJson(Json.from(e))).toList();
        _hasPreferences = meta['has_preferences'] == true;
        _usedLocation = meta['used_location'] == true;
        _recError = null;
      });
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (mounted) setState(() => _recError = e);
    } finally {
      if (mounted) setState(() => _locating = false);
    }
  }

  void _open(Place place) => Navigator.of(context).push(
    MaterialPageRoute(
      builder: (_) => PlaceScreen(placeId: place.id, name: place.name),
    ),
  );

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final user = context.watch<AppState>().user;
    final firstName = (user?.name ?? '').split(' ').first;

    return SafeArea(
      bottom: false,
      child: RefreshIndicator(
        onRefresh: _refresh,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(Space.s4, Space.s4, Space.s4, Space.s6),
          children: [
            Row(
              children: [
                Image.asset('assets/images/logo.png', height: 34, semanticLabel: 'Calajuan'),
                const Spacer(),
              ],
            ),
            const SizedBox(height: Space.s5),
            Text(firstName.isEmpty ? 'Find where to go' : 'Hi, $firstName', style: theme.textTheme.displaySmall),
            const SizedBox(height: Space.s1),
            Text('Places to visit in Calauan, Laguna.', style: theme.textTheme.bodyLarge?.copyWith(color: Palette.muted)),
            const SizedBox(height: Space.s5),
            const ConfirmEmailNotice(),
            const WeatherCard(forecast: true),
            const SizedBox(height: Space.s6),
            ..._recommendations(theme),
            const SizedBox(height: Space.s6),
            SectionTitle(
              'Featured places',
              subtitle: 'Picked by the Calajuan team',
              trailing: TextButton(onPressed: widget.onExplore, child: const Text('See all')),
            ),
            if (_featured == null)
              const LoadingView()
            else if (_featured!.isEmpty)
              const Text('No featured places right now.')
            else
              for (final place in _featured!) ...[PlaceCard(place: place, onTap: () => _open(place)), const SizedBox(height: Space.s4)],
          ],
        ),
      ),
    );
  }

  List<Widget> _recommendations(ThemeData theme) {
    final header = SectionTitle(
      'Recommended for you',
      subtitle: _usedLocation ? 'Based on what you enjoy and where you are' : 'Based on what you enjoy',
    );

    if (_recs == null && _recError == null) return [header, const LoadingView()];
    if (_recError != null) {
      return [
        header,
        Notice(
          text: _recError!.message,
          icon: Icons.cloud_off_outlined,
          action: OutlinedButton(onPressed: _loadRecommendations, child: const Text('Try again')),
        ),
      ];
    }

    return [
      header,
      if (!_hasPreferences) ...[
        Notice(
          title: 'Tell us what you enjoy',
          text: 'Pick a few interests and we\'ll suggest places that fit you.',
          icon: Icons.tune,
          tone: NoticeTone.success,
          action: FilledButton(
            onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const PreferencesScreen())),
            child: const Text('Set my preferences'),
          ),
        ),
        const SizedBox(height: Space.s4),
      ],
      if (!_usedLocation) ...[
        _LocationBar(locating: _locating, note: _locationNote, onUse: () => _loadRecommendations(askForLocation: true)),
        const SizedBox(height: Space.s4),
      ],
      if (_recs!.isEmpty)
        const Notice(text: 'No places match yet. Try widening your budget or distance in your preferences.')
      else
        for (final rec in _recs!) ...[
          PlaceCard(place: rec.place, onTap: () => _open(rec.place), extra: _Reasons(rec)),
          const SizedBox(height: Space.s4),
        ],
    ];
  }
}

// "Use my location" for distances, with the reason if it didn't work
class _LocationBar extends StatelessWidget {
  const _LocationBar({required this.locating, required this.note, required this.onUse});
  final bool locating;
  final String? note;
  final VoidCallback onUse;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: Space.s4, vertical: Space.s3),
      decoration: BoxDecoration(color: Palette.surfaceAlt, borderRadius: BorderRadius.circular(12)),
      // The button sits under the words, so neither gets squeezed on small phones
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Padding(
            padding: EdgeInsets.only(top: 2),
            child: Icon(Icons.near_me_outlined, size: 20, color: Palette.leaf700),
          ),
          const SizedBox(width: Space.s3),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(note ?? 'Add your location to see how far each place is.', style: const TextStyle(fontSize: 14)),
                TextButton(
                  onPressed: locating ? null : onUse,
                  style: TextButton.styleFrom(padding: const EdgeInsets.symmetric(horizontal: 0), minimumSize: const Size(0, 40)),
                  child: locating
                      ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
                      : const Text('Use my location'),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

// WHY THIS PLACE: matched interests, distance, type and price (no score)
class _Reasons extends StatelessWidget {
  const _Reasons(this.rec);
  final Recommendation rec;

  @override
  Widget build(BuildContext context) {
    final lines = <(IconData, String)>[
      if (rec.matchedInterests.isNotEmpty) (Icons.check_circle_outline, 'Matches ${rec.matchedInterests.map((i) => i.name).join(', ')}'),
      if (rec.distanceKm != null) (Icons.near_me_outlined, formatAway(rec.distanceKm!)),
      if (rec.matchesType && rec.place.category != null)
        (Icons.category_outlined, 'One of your favorite types: ${rec.place.category!.name}'),
      if (rec.place.price != null)
        (Icons.payments_outlined, rec.place.price!.text)
      else if (rec.priceUnknown)
        (Icons.payments_outlined, 'Price not listed yet'),
    ];
    if (lines.isEmpty) return const SizedBox.shrink();

    return Container(
      padding: const EdgeInsets.only(top: Space.s3),
      decoration: BoxDecoration(
        border: Border(top: BorderSide(color: Palette.line)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          for (final (icon, text) in lines)
            Padding(
              padding: const EdgeInsets.only(bottom: 4),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Icon(icon, size: 16, color: Palette.leaf700),
                  const SizedBox(width: 6),
                  Expanded(
                    child: Text(text, style: TextStyle(fontSize: 13.5, color: Palette.ink)),
                  ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}
