import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../api/models.dart';
import '../../state/app_state.dart';
import '../../theme.dart';
import '../../widgets/common.dart';

class _Counts {
  _Counts(Json j)
    : places = Json.from(j['places'] ?? {}),
      categories = j['categories'] ?? 0,
      interests = j['interests'] ?? 0,
      waiting = j['waiting_for_approval'] ?? 0;
  final Json places;
  final int categories;
  final int interests;
  final int waiting;
  int place(String key) => (places[key] as num?)?.toInt() ?? 0;
}

// THE ADMIN'S HOME: what's waiting, and how Calajuan's directory looks today.
class DashboardScreen extends StatelessWidget {
  const DashboardScreen({super.key, required this.openApprovals, required this.openPlaces});
  final VoidCallback openApprovals;
  final void Function(String? show) openPlaces;

  @override
  Widget build(BuildContext context) {
    final state = context.watch<AppState>();
    final theme = Theme.of(context);
    return SafeArea(
      bottom: false,
      child: Loader<_Counts>(
        key: ValueKey(state.placesVersion),
        load: () async => _Counts(Json.from((await state.api.get('/admin/dashboard'))['data'])),
        builder: (context, c, reload) => RefreshIndicator(
          onRefresh: reload,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(Space.s4, Space.s4, Space.s4, Space.s6),
            children: [
              Text('Dashboard', style: theme.textTheme.headlineMedium),
              const SizedBox(height: Space.s1),
              Text(
                'Hi ${state.user?.name.split(' ').first ?? ''}. Here\'s Calajuan today.',
                style: theme.textTheme.bodyMedium?.copyWith(color: Palette.muted),
              ),
              const SizedBox(height: Space.s4),

              // What needs a decision comes first
              Material(
                color: c.waiting > 0 ? Palette.leaf900 : Palette.surface,
                borderRadius: BorderRadius.circular(16),
                clipBehavior: Clip.antiAlias,
                child: InkWell(
                  onTap: openApprovals,
                  child: Padding(
                    padding: const EdgeInsets.all(Space.s5),
                    child: Row(
                      children: [
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                c.waiting > 0 ? '${c.waiting} waiting for you' : 'Nothing waiting',
                                style: theme.textTheme.headlineSmall?.copyWith(color: c.waiting > 0 ? Colors.white : Palette.leaf900),
                              ),
                              const SizedBox(height: Space.s1),
                              Text(
                                c.waiting > 0
                                    ? 'Businesses, new places and changes to review.'
                                    : 'New submissions from owners will show up here.',
                                style: TextStyle(color: c.waiting > 0 ? Palette.leaf050 : Palette.muted),
                              ),
                            ],
                          ),
                        ),
                        Icon(Icons.arrow_forward, color: c.waiting > 0 ? Palette.fruit300 : Palette.leaf700),
                      ],
                    ),
                  ),
                ),
              ),
              const SizedBox(height: Space.s5),

              Text('Places', style: theme.textTheme.titleLarge),
              const SizedBox(height: Space.s2),
              GridView.count(
                crossAxisCount: 2,
                shrinkWrap: true,
                physics: const NeverScrollableScrollPhysics(),
                mainAxisSpacing: Space.s3,
                crossAxisSpacing: Space.s3,
                childAspectRatio: 1.7,
                children: [
                  _Stat(label: 'Live', value: c.place('live'), icon: Icons.public, onTap: () => openPlaces('live')),
                  _Stat(label: 'Waiting', value: c.place('pending'), icon: Icons.schedule, onTap: () => openPlaces('pending')),
                  _Stat(label: 'Featured', value: c.place('featured'), icon: Icons.star_outline, onTap: () => openPlaces('featured')),
                  _Stat(label: 'Hot', value: c.place('hot'), icon: Icons.local_fire_department_outlined, onTap: () => openPlaces('hot')),
                  _Stat(label: 'New', value: c.place('new'), icon: Icons.auto_awesome_outlined, onTap: () => openPlaces('new')),
                  _Stat(label: 'Types · Interests', valueText: '${c.categories} · ${c.interests}', icon: Icons.sell_outlined),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _Stat extends StatelessWidget {
  const _Stat({required this.label, this.value, this.valueText, required this.icon, this.onTap});
  final String label;
  final int? value;
  final String? valueText;
  final IconData icon;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Card(
      margin: EdgeInsets.zero,
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(Space.s4),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Row(
                children: [
                  Icon(icon, size: 18, color: Palette.leaf500),
                  const SizedBox(width: 6),
                  Expanded(
                    child: Text(label, style: theme.textTheme.bodySmall, overflow: TextOverflow.ellipsis),
                  ),
                ],
              ),
              Text(valueText ?? '${value ?? 0}', style: theme.textTheme.headlineMedium),
            ],
          ),
        ),
      ),
    );
  }
}
