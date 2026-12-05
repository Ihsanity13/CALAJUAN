import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../api/models.dart';
import '../../state/app_state.dart';
import '../../theme.dart';
import '../../widgets/common.dart';
import '../../widgets/place_bits.dart';
import '../place/place_screen.dart';

// SAVED: the places the visitor saved, newest first. Reloads when a place is
// saved or un-saved anywhere in the app.
class SavedScreen extends StatelessWidget {
  const SavedScreen({super.key, required this.onExplore});
  final VoidCallback onExplore;

  @override
  Widget build(BuildContext context) {
    final state = context.watch<AppState>();
    return SafeArea(
      bottom: false,
      child: Loader<List<Place>>(
        key: ValueKey(state.savedVersion),
        load: () async {
          final body = await state.api.get('/saved');
          return (body['data'] as List).map((e) => Place.fromJson(Json.from(e))).toList();
        },
        builder: (context, places, reload) => RefreshIndicator(
          onRefresh: reload,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(Space.s4, Space.s4, Space.s4, Space.s6),
            children: [
              Text('Saved places', style: Theme.of(context).textTheme.headlineMedium),
              const SizedBox(height: Space.s4),
              if (places.isEmpty)
                EmptyState(
                  icon: Icons.favorite_border,
                  title: 'Nothing saved yet',
                  text: 'Tap Save on a place to keep it here for later.',
                  action: FilledButton(onPressed: onExplore, child: const Text('Explore places')),
                )
              else
                for (final place in places) ...[
                  PlaceCard(
                    place: place,
                    onTap: () => Navigator.of(context).push(
                      MaterialPageRoute(
                        builder: (_) => PlaceScreen(placeId: place.id, name: place.name),
                      ),
                    ),
                  ),
                  const SizedBox(height: Space.s4),
                ],
            ],
          ),
        ),
      ),
    );
  }
}
