import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../state/app_state.dart';
import '../../theme.dart';
import '../account_screen.dart';
import 'admin_places_screen.dart';
import 'approvals_screen.dart';
import 'catalog_screen.dart';
import 'dashboard_screen.dart';

// THE CALAJUAN TEAM'S APP: dashboard, approvals, every place, and the account
// (with the place types and interests).
class AdminShell extends StatefulWidget {
  const AdminShell({super.key});

  @override
  State<AdminShell> createState() => _AdminShellState();
}

class _AdminShellState extends State<AdminShell> {
  final _places = GlobalKey<AdminPlacesScreenState>();
  int _tab = 0;
  int _waiting = 0;
  int? _countedAt; // the placesVersion the badge was counted for

  Future<void> _count(AppState state) async {
    _countedAt = state.placesVersion;
    try {
      final body = await state.api.get('/admin/dashboard');
      final waiting = (body['data']?['waiting_for_approval'] as num?)?.toInt() ?? 0;
      if (mounted) setState(() => _waiting = waiting);
    } catch (_) {
      // The badge is a nicety; the Approvals tab shows the real list
    }
  }

  // "Restaurant, Resort, Landmark…"
  static String _examples(Iterable<String> names) =>
      names.isEmpty ? 'Add, rename or delete' : '${names.take(3).join(', ')}${names.length > 3 ? '…' : ''}';

  @override
  Widget build(BuildContext context) {
    final state = context.watch<AppState>();
    if (_countedAt != state.placesVersion) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _count(state));
      _countedAt = state.placesVersion;
    }

    return Scaffold(
      body: IndexedStack(
        index: _tab,
        children: [
          DashboardScreen(
            openApprovals: () => setState(() => _tab = 1),
            openPlaces: (show) {
              setState(() => _tab = 2);
              _places.currentState?.show(show);
            },
          ),
          const ApprovalsScreen(),
          AdminPlacesScreen(key: _places),
          AccountScreen(
            children: [
              const SizedBox(height: 24),
              Text('Directory', style: Theme.of(context).textTheme.titleLarge),
              const SizedBox(height: 8),
              Card(
                clipBehavior: Clip.antiAlias,
                child: Column(
                  children: [
                    ListTile(
                      leading: const Icon(Icons.category_outlined, color: Palette.leaf700),
                      title: const Text('Place types'),
                      subtitle: Text(_examples(state.categories.map((c) => c.name))),
                      trailing: const Icon(Icons.chevron_right),
                      onTap: () =>
                          Navigator.of(context).push(MaterialPageRoute(builder: (_) => const CatalogScreen(kind: CatalogKind.types))),
                    ),
                    const Divider(height: 1),
                    ListTile(
                      leading: const Icon(Icons.interests_outlined, color: Palette.leaf700),
                      title: const Text('Interests'),
                      subtitle: Text(_examples(state.interests.map((i) => i.name))),
                      trailing: const Icon(Icons.chevron_right),
                      onTap: () =>
                          Navigator.of(context).push(MaterialPageRoute(builder: (_) => const CatalogScreen(kind: CatalogKind.interests))),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ],
      ),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _tab,
        onDestinationSelected: (i) => setState(() => _tab = i),
        destinations: [
          const NavigationDestination(icon: Icon(Icons.dashboard_outlined), selectedIcon: Icon(Icons.dashboard), label: 'Dashboard'),
          NavigationDestination(
            icon: Badge(isLabelVisible: _waiting > 0, label: Text('$_waiting'), child: const Icon(Icons.fact_check_outlined)),
            selectedIcon: Badge(isLabelVisible: _waiting > 0, label: Text('$_waiting'), child: const Icon(Icons.fact_check)),
            label: 'Approvals',
          ),
          const NavigationDestination(icon: Icon(Icons.place_outlined), selectedIcon: Icon(Icons.place), label: 'Places'),
          const NavigationDestination(icon: Icon(Icons.person_outline), selectedIcon: Icon(Icons.person), label: 'Account'),
        ],
      ),
    );
  }
}
