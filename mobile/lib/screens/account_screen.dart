import 'package:material_ui/material_ui.dart';

import '../theme.dart';
import 'account_card.dart';
import '../widgets/pineapple_switch.dart';

// THE ACCOUNT TAB for owners and admins: who's logged in, plus any links
// the role needs (the admin's place types and interests).
class AccountScreen extends StatelessWidget {
  const AccountScreen({super.key, this.children = const []});
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return SafeArea(
      bottom: false,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(Space.s4, Space.s4, Space.s4, Space.s6),
        children: [
          Text('Account', style: theme.textTheme.headlineMedium),
          const SizedBox(height: Space.s4),
          const AccountCard(),
          const SizedBox(height: Space.s3),
          const AppearanceRow(),
          ...children,
          const SizedBox(height: Space.s6),
          Center(child: Image.asset('assets/images/logo.png', height: 36, semanticLabel: 'Calajuan')),
          const SizedBox(height: Space.s2),
          Center(child: Text('A tourism guide for Calauan, Laguna', style: theme.textTheme.bodySmall)),
        ],
      ),
    );
  }
}
