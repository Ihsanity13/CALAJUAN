import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../api/models.dart';
import '../../state/app_state.dart';
import '../../theme.dart';
import '../../widgets/common.dart';
import '../../widgets/place_bits.dart';
import '../manage/manage_place_screen.dart';
import '../manage/place_form_screen.dart';

// MY PLACES: everything the owner listed, with where each one stands.
class MyPlacesScreen extends StatefulWidget {
  const MyPlacesScreen({super.key});

  @override
  State<MyPlacesScreen> createState() => _MyPlacesScreenState();
}

class _MyPlacesScreenState extends State<MyPlacesScreen> {
  bool _hasPlaces = false;

  Future<void> _add(BuildContext context) =>
      Navigator.of(context).push(MaterialPageRoute(builder: (_) => const PlaceFormScreen(role: FormRole.owner)));

  @override
  Widget build(BuildContext context) {
    final state = context.watch<AppState>();
    final theme = Theme.of(context);
    return Scaffold(
      // Hidden while the list is empty: the empty state has its own button
      floatingActionButton: _hasPlaces
          ? FloatingActionButton.extended(onPressed: () => _add(context), icon: const Icon(Icons.add), label: const Text('Add a place'))
          : null,
      body: SafeArea(
        bottom: false,
        child: Loader<List<OwnerPlace>>(
          key: ValueKey(state.placesVersion),
          load: () async {
            final body = await state.api.get('/business/places');
            final items = (body['data'] as List).map((e) => OwnerPlace.fromJson(Json.from(e))).toList();
            if (mounted) setState(() => _hasPlaces = items.isNotEmpty);
            return items;
          },
          builder: (context, items, reload) => RefreshIndicator(
            onRefresh: reload,
            child: ListView(
              padding: const EdgeInsets.fromLTRB(Space.s4, Space.s4, Space.s4, 96),
              children: [
                Text('My places', style: theme.textTheme.headlineMedium),
                const SizedBox(height: Space.s1),
                Text(
                  'Hi ${state.user?.name.split(' ').first ?? ''}. Keep your details fresh so visitors find you.',
                  style: theme.textTheme.bodyMedium?.copyWith(color: Palette.muted),
                ),
                const SizedBox(height: Space.s4),
                if (items.isEmpty)
                  EmptyState(
                    icon: Icons.storefront_outlined,
                    title: 'List your first place',
                    text: 'Add your business with photos, hours and prices. The Calajuan team checks it, then visitors can find it.',
                    action: FilledButton(onPressed: () => _add(context), child: const Text('Add a place')),
                  )
                else
                  for (final item in items) ...[
                    PlaceCard(
                      place: item.place,
                      trailing: StatusBadge(item.place.status),
                      showRating: item.place.status == 'approved',
                      extra: _note(item),
                      onTap: () => Navigator.of(context).push(
                        MaterialPageRoute(
                          builder: (_) => ManagePlaceScreen(role: FormRole.owner, placeId: item.place.id, name: item.place.name),
                        ),
                      ),
                    ),
                    const SizedBox(height: Space.s4),
                  ],
              ],
            ),
          ),
        ),
      ),
    );
  }
}

// One line under the card when there's news: a waiting change or a "no"
Widget? _note(OwnerPlace item) {
  final (icon, color, text) = item.place.status == 'rejected'
      ? (Icons.error_outline, Palette.danger, item.place.rejectionReason ?? 'Open it to see what to fix.')
      : item.pendingChange != null
      ? (Icons.pending_actions, Palette.skinText, 'Your changes are waiting for approval')
      : item.latestChangeStatus == 'rejected'
      ? (Icons.error_outline, Palette.danger, "Your last changes weren't approved")
      : (null, null, null);
  if (text == null) return null;
  return Row(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Icon(icon, size: 18, color: color),
      const SizedBox(width: Space.s2),
      Expanded(
        child: Text(
          text,
          maxLines: 2,
          overflow: TextOverflow.ellipsis,
          style: TextStyle(color: color, fontWeight: FontWeight.w600, fontSize: 13.5),
        ),
      ),
    ],
  );
}
