import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../api/models.dart';
import '../../state/app_state.dart';
import '../../theme.dart';
import '../../widgets/common.dart';
import '../../widgets/place_bits.dart';
import '../manage/manage_place_screen.dart';
import '../manage/place_form_screen.dart';

// EVERY PLACE (admins), with the website's filters and a quick search by name.
class AdminPlacesScreen extends StatefulWidget {
  const AdminPlacesScreen({super.key});

  @override
  State<AdminPlacesScreen> createState() => AdminPlacesScreenState();
}

class AdminPlacesScreenState extends State<AdminPlacesScreen> {
  static const filters = <String?, String>{
    null: 'All',
    'live': 'Live',
    'pending': 'Waiting',
    'rejected': 'Not approved',
    'featured': 'Featured',
    'hot': 'Hot',
    'new': 'New',
  };

  String? _show;
  String _search = '';

  // The dashboard's tiles open this tab with a filter
  void show(String? filter) => setState(() => _show = filter);

  Future<void> _add() => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const PlaceFormScreen(role: FormRole.admin)));

  @override
  Widget build(BuildContext context) {
    final state = context.watch<AppState>();
    final theme = Theme.of(context);
    return Scaffold(
      floatingActionButton: FloatingActionButton.extended(onPressed: _add, icon: const Icon(Icons.add), label: const Text('Add a place')),
      body: SafeArea(
        bottom: false,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(Space.s4, Space.s4, Space.s4, Space.s3),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text('Places', style: theme.textTheme.headlineMedium),
                  const SizedBox(height: Space.s3),
                  TextField(
                    onChanged: (v) => setState(() => _search = v.trim().toLowerCase()),
                    decoration: const InputDecoration(hintText: 'Find a place by name', prefixIcon: Icon(Icons.search)),
                  ),
                ],
              ),
            ),
            SizedBox(
              height: 44,
              child: ListView(
                scrollDirection: Axis.horizontal,
                padding: const EdgeInsets.symmetric(horizontal: Space.s4),
                children: [
                  for (final f in filters.entries)
                    Padding(
                      padding: const EdgeInsets.only(right: Space.s2),
                      child: ChoiceChip(label: Text(f.value), selected: _show == f.key, onSelected: (_) => setState(() => _show = f.key)),
                    ),
                ],
              ),
            ),
            const SizedBox(height: Space.s2),
            Expanded(
              child: Loader<List<Place>>(
                key: ValueKey('${state.placesVersion}-$_show'),
                load: () async {
                  final body = await state.api.get('/admin/places', query: {'show': ?_show});
                  return (body['data'] as List).map((e) => Place.fromJson(Json.from(e))).toList();
                },
                builder: (context, places, reload) {
                  final shown = _search.isEmpty ? places : places.where((p) => p.name.toLowerCase().contains(_search)).toList();
                  return RefreshIndicator(
                    onRefresh: reload,
                    child: ListView(
                      padding: const EdgeInsets.fromLTRB(Space.s4, Space.s2, Space.s4, 96),
                      children: [
                        if (shown.isEmpty)
                          EmptyState(
                            icon: Icons.search_off,
                            title: _search.isNotEmpty ? 'No place matches "$_search"' : 'No places here',
                            text: _show != null ? 'Try another filter.' : null,
                          )
                        else ...[
                          Text('${shown.length} ${shown.length == 1 ? 'place' : 'places'}', style: theme.textTheme.bodySmall),
                          const SizedBox(height: Space.s2),
                          Card(
                            clipBehavior: Clip.antiAlias,
                            child: Column(
                              children: [
                                for (final (i, p) in shown.indexed) ...[
                                  if (i > 0) const Divider(height: 1, indent: 84),
                                  _PlaceRow(place: p),
                                ],
                              ],
                            ),
                          ),
                        ],
                      ],
                    ),
                  );
                },
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _PlaceRow extends StatelessWidget {
  const _PlaceRow({required this.place});
  final Place place;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final labels = [if (place.featured) 'Featured', if (place.hot) 'Hot', if (place.isNew) 'New'];
    return InkWell(
      onTap: () => Navigator.of(context).push(
        MaterialPageRoute(
          builder: (_) => ManagePlaceScreen(role: FormRole.admin, placeId: place.id, name: place.name),
        ),
      ),
      child: Padding(
        padding: const EdgeInsets.all(Space.s3),
        child: Row(
          children: [
            SizedBox(
              width: 60,
              height: 60,
              child: ClipRRect(
                borderRadius: BorderRadius.circular(10),
                child: PlacePhoto(url: place.coverImage, name: place.name),
              ),
            ),
            const SizedBox(width: Space.s3),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(place.name, style: theme.textTheme.titleMedium, maxLines: 1, overflow: TextOverflow.ellipsis),
                  Text(
                    [place.category?.name, ...labels].whereType<String>().join(' · '),
                    style: theme.textTheme.bodySmall,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                  const SizedBox(height: 4),
                  Wrap(
                    spacing: Space.s2,
                    runSpacing: 4,
                    children: [
                      if (place.status != 'approved') StatusBadge(place.status),
                      if (place.hasPendingChange) const _Tag(icon: Icons.pending_actions, text: 'Changes waiting'),
                      if (place.status == 'approved') RatingLine(average: place.ratingAverage, count: place.ratingCount),
                    ],
                  ),
                ],
              ),
            ),
            const Icon(Icons.chevron_right, color: Palette.muted),
          ],
        ),
      ),
    );
  }
}

class _Tag extends StatelessWidget {
  const _Tag({required this.icon, required this.text});
  final IconData icon;
  final String text;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
    decoration: BoxDecoration(color: const Color(0xFFFBF0DC), borderRadius: BorderRadius.circular(999)),
    child: Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(icon, size: 14, color: Palette.skinText),
        const SizedBox(width: 4),
        Text(
          text,
          style: const TextStyle(color: Palette.skinText, fontSize: 12.5, fontWeight: FontWeight.w700),
        ),
      ],
    ),
  );
}
