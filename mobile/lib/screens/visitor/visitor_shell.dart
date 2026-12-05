import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../state/app_state.dart';
import 'explore_screen.dart';
import 'home_screen.dart';
import 'preferences_screen.dart';
import 'profile_screen.dart';
import 'saved_screen.dart';

// THE VISITOR'S APP: four tabs. Each tab keeps its scroll position when you switch.
class VisitorShell extends StatefulWidget {
  const VisitorShell({super.key});

  @override
  State<VisitorShell> createState() => VisitorShellState();
}

class VisitorShellState extends State<VisitorShell> {
  int _tab = 0;

  // Other screens can switch tabs ("Explore places" on an empty Saved tab)
  void openTab(int index) => setState(() => _tab = index);

  @override
  void initState() {
    super.initState();
    // Just signed up and no preferences yet: offer the setup once (they can skip)
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final state = context.read<AppState>();
      if (state.justRegistered && state.user?.hasPreferences == false) {
        state.justRegistered = false;
        Navigator.of(context).push(MaterialPageRoute(builder: (_) => const PreferencesScreen(setup: true)));
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: IndexedStack(
        index: _tab,
        children: [
          HomeScreen(onExplore: () => openTab(1)),
          const ExploreScreen(),
          SavedScreen(onExplore: () => openTab(1)),
          const ProfileScreen(),
        ],
      ),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _tab,
        onDestinationSelected: openTab,
        destinations: const [
          NavigationDestination(icon: Icon(Icons.home_outlined), selectedIcon: Icon(Icons.home_rounded), label: 'Home'),
          NavigationDestination(icon: Icon(Icons.explore_outlined), selectedIcon: Icon(Icons.explore), label: 'Explore'),
          NavigationDestination(icon: Icon(Icons.favorite_border), selectedIcon: Icon(Icons.favorite), label: 'Saved'),
          NavigationDestination(icon: Icon(Icons.person_outline), selectedIcon: Icon(Icons.person), label: 'Profile'),
        ],
      ),
    );
  }
}
