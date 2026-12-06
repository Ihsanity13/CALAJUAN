import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../state/app_state.dart';
import '../theme.dart';
import '../widgets/avatar.dart';
import '../widgets/common.dart';
import 'account_settings_screen.dart';

// WHO'S LOGGED IN, with Account settings and Log out. On the owner's and admin's
// account tab (visitors have their own profile header).
class AccountCard extends StatelessWidget {
  const AccountCard({super.key});

  @override
  Widget build(BuildContext context) {
    final state = context.watch<AppState>();
    final user = state.user;
    if (user == null) return const SizedBox.shrink();
    final theme = Theme.of(context);
    final role = switch (user.role) {
      'admin' => 'Calajuan team',
      'owner' => 'Business owner',
      _ => 'Visitor',
    };

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(Space.s4),
        child: Column(
          children: [
            Row(
              children: [
                UserAvatar(name: user.name, url: user.avatarUrl, size: 52),
                const SizedBox(width: Space.s3),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(user.name, style: theme.textTheme.titleMedium),
                      Text(user.email, style: theme.textTheme.bodySmall, overflow: TextOverflow.ellipsis),
                      const SizedBox(height: 2),
                      Text(role, style: theme.textTheme.labelSmall?.copyWith(color: Palette.skinText)),
                    ],
                  ),
                ),
              ],
            ),
            const SizedBox(height: Space.s4),
            SizedBox(
              width: double.infinity,
              child: OutlinedButton.icon(
                icon: const Icon(Icons.settings_outlined),
                label: const Text('Account settings'),
                onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const AccountSettingsScreen())),
              ),
            ),
            const SizedBox(height: Space.s2),
            SizedBox(
              width: double.infinity,
              child: TextButton.icon(
                icon: const Icon(Icons.logout),
                label: const Text('Log out'),
                onPressed: () async {
                  if (await confirm(context, title: 'Log out?', message: 'You can log in again anytime.', confirmLabel: 'Log out')) {
                    await state.logout();
                  }
                },
              ),
            ),
          ],
        ),
      ),
    );
  }
}
