import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../api/models.dart';
import '../../state/app_state.dart';
import '../../theme.dart';
import '../../widgets/common.dart';
import '../../widgets/place_bits.dart';
import '../account_card.dart';
import 'preferences_screen.dart';
import '../../widgets/pineapple_switch.dart';

// PROFILE: the visitor's preferences at a glance (with Edit), and their account.
class ProfileScreen extends StatelessWidget {
  const ProfileScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final state = context.watch<AppState>();
    final theme = Theme.of(context);

    return SafeArea(
      bottom: false,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(Space.s4, Space.s4, Space.s4, Space.s6),
        children: [
          Text('Profile', style: theme.textTheme.headlineMedium),
          const SizedBox(height: Space.s4),
          const AccountCard(),
          const SizedBox(height: Space.s3),
          const AppearanceRow(),
          const SizedBox(height: Space.s5),
          Loader<Preferences>(
            key: ValueKey(state.preferencesVersion),
            scrollable: false,
            load: () async => Preferences.fromJson(Json.from((await state.api.get('/preferences'))['data'])),
            builder: (context, prefs, _) => _PreferencesCard(prefs),
          ),
        ],
      ),
    );
  }
}

class _PreferencesCard extends StatelessWidget {
  const _PreferencesCard(this.prefs);
  final Preferences prefs;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    void edit() => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const PreferencesScreen()));

    if (!prefs.isSet) {
      return Notice(
        title: 'Get better recommendations',
        text: 'Tell us what you enjoy, your budget and how far you\'d go.',
        icon: Icons.tune,
        tone: NoticeTone.success,
        action: FilledButton(onPressed: edit, child: const Text('Set my preferences')),
      );
    }

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(Space.s4),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(child: Text('My preferences', style: theme.textTheme.titleLarge)),
                TextButton.icon(onPressed: edit, icon: const Icon(Icons.edit_outlined, size: 18), label: const Text('Edit')),
              ],
            ),
            const SizedBox(height: Space.s2),
            Text('I enjoy', style: theme.textTheme.labelMedium?.copyWith(color: Palette.muted)),
            const SizedBox(height: Space.s2),
            InterestPills(prefs.interests),
            if (prefs.categories.isNotEmpty) ...[
              const SizedBox(height: Space.s4),
              Text('Favorite types', style: theme.textTheme.labelMedium?.copyWith(color: Palette.muted)),
              const SizedBox(height: 2),
              Text(prefs.categories.map((c) => c.name).join(', ')),
            ],
            const SizedBox(height: Space.s4),
            Row(
              children: [
                Expanded(
                  child: _Fact(icon: Icons.payments_outlined, label: 'Budget', value: prefs.budgetLabel),
                ),
                Expanded(
                  child: _Fact(icon: Icons.near_me_outlined, label: 'Distance', value: prefs.distanceLabel),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class _Fact extends StatelessWidget {
  const _Fact({required this.icon, required this.label, required this.value});
  final IconData icon;
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Row(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Icon(icon, size: 18, color: Palette.leaf700),
      const SizedBox(width: Space.s2),
      Expanded(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(label, style: Theme.of(context).textTheme.bodySmall),
            Text(value, style: const TextStyle(fontWeight: FontWeight.w600)),
          ],
        ),
      ),
    ],
  );
}
