import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../state/app_state.dart';
import '../account_screen.dart';
import 'my_places_screen.dart';
import 'verification_screen.dart';

// THE BUSINESS OWNER'S APP: verification first; once verified, their places.
class OwnerShell extends StatefulWidget {
  const OwnerShell({super.key});

  @override
  State<OwnerShell> createState() => _OwnerShellState();
}

class _OwnerShellState extends State<OwnerShell> {
  int _tab = 0;

  @override
  Widget build(BuildContext context) {
    final verified = context.watch<AppState>().user?.isVerifiedOwner ?? false;
    return Scaffold(
      body: IndexedStack(index: _tab, children: [verified ? const MyPlacesScreen() : const VerificationScreen(), const AccountScreen()]),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _tab,
        onDestinationSelected: (i) => setState(() => _tab = i),
        destinations: [
          verified
              ? const NavigationDestination(icon: Icon(Icons.storefront_outlined), selectedIcon: Icon(Icons.storefront), label: 'My places')
              : const NavigationDestination(icon: Icon(Icons.verified_outlined), selectedIcon: Icon(Icons.verified), label: 'Verification'),
          const NavigationDestination(icon: Icon(Icons.person_outline), selectedIcon: Icon(Icons.person), label: 'Account'),
        ],
      ),
    );
  }
}
