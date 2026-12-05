import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../state/app_state.dart';
import '../theme.dart';
import '../widgets/common.dart';

// WHO'S LOGGED IN, with Log out. On every role's account tab.
class AccountCard extends StatelessWidget {
  const AccountCard({super.key});

  @override
  Widget build(BuildContext context) {
    final state = context.watch<AppState>();
    final user = state.user;
    if (user == null) return const SizedBox.shrink();
    final theme = Theme.of(context);
    final initials = user.name.trim().split(RegExp(r'\s+')).take(2).map((w) => w.isEmpty ? '' : w[0].toUpperCase()).join();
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
                CircleAvatar(
                  radius: 26,
                  backgroundColor: Palette.leaf700,
                  child: Text(
                    initials,
                    style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 18),
                  ),
                ),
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
