import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../api/api_client.dart';
import '../../api/models.dart';
import '../../state/app_state.dart';
import '../../theme.dart';
import '../../widgets/avatar.dart';
import '../../widgets/common.dart';
import '../../widgets/pineapple_switch.dart';
import '../../widgets/place_bits.dart';
import '../account_settings_screen.dart';
import '../place/place_screen.dart';
import '../place/reviews_section.dart';
import 'preferences_screen.dart';

const _monthNames = [
  'January', 'February', 'March', 'April', 'May', 'June', //
  'July', 'August', 'September', 'October', 'November', 'December',
];

// PROFILE (the website's /profile): who they are, their numbers (each opens its
// list), their preferences, every review they wrote, dark mode and Log out.
// Saved places have their own tab.
class ProfileScreen extends StatelessWidget {
  const ProfileScreen({super.key, required this.onOpenSaved});
  final ValueChanged<SavedList> onOpenSaved;

  @override
  Widget build(BuildContext context) {
    final state = context.watch<AppState>();
    final user = state.user;
    if (user == null) return const SizedBox.shrink();

    return SafeArea(
      bottom: false,
      child: Loader<Profile>(
        // Saving, rating or a new photo anywhere: fresh numbers and reviews
        key: ValueKey((state.savedVersion, state.reviewsVersion)),
        load: () async => Profile.fromJson(Json.from((await state.api.get('/profile'))['data'])),
        builder: (context, profile, reload) => RefreshIndicator(
          onRefresh: reload,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(Space.s4, Space.s4, Space.s4, Space.s6),
            children: [
              _Header(user: user),
              const SizedBox(height: Space.s4),
              Row(
                children: [
                  Expanded(
                    child: _Stat(
                      value: profile.want,
                      label: 'Want to go',
                      icon: Icons.favorite_border,
                      onTap: () => onOpenSaved(SavedList.want),
                    ),
                  ),
                  const SizedBox(width: Space.s2),
                  Expanded(
                    child: _Stat(
                      value: profile.visited,
                      label: 'Been there',
                      icon: Icons.flag_outlined,
                      onTap: () => onOpenSaved(SavedList.visited),
                    ),
                  ),
                  const SizedBox(width: Space.s2),
                  Expanded(
                    child: _Stat(
                      value: profile.reviews.length,
                      label: profile.reviews.length == 1 ? 'Review' : 'Reviews',
                      icon: Icons.star_outline_rounded,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: Space.s5),
              Loader<Preferences>(
                key: ValueKey(state.preferencesVersion),
                scrollable: false,
                load: () async => Preferences.fromJson(Json.from((await state.api.get('/preferences'))['data'])),
                builder: (context, prefs, _) => _PreferencesCard(prefs),
              ),
              const SizedBox(height: Space.s6),
              SectionTitle(
                profile.reviews.isEmpty ? 'My reviews' : 'My reviews (${profile.reviews.length})',
                subtitle: profile.reviews.isEmpty ? null : 'Newest first',
              ),
              if (profile.reviews.isEmpty)
                Text(
                  'You haven\'t reviewed a place yet. Mark a saved place Been there, then rate it.',
                  style: Theme.of(context).textTheme.bodyMedium?.copyWith(color: Palette.muted),
                )
              else
                for (final mine in profile.reviews) ...[_MyReviewCard(mine), const SizedBox(height: Space.s3)],
              const SizedBox(height: Space.s5),
              const AppearanceRow(),
              const SizedBox(height: Space.s5),
              OutlinedButton.icon(
                icon: const Icon(Icons.logout),
                label: const Text('Log out'),
                onPressed: () async {
                  if (await confirm(context, title: 'Log out?', message: 'You can log in again anytime.', confirmLabel: 'Log out')) {
                    await state.logout();
                  }
                },
              ),
            ],
          ),
        ),
      ),
    );
  }
}

// Photo (or initials), name, email, member since, and the settings
class _Header extends StatelessWidget {
  const _Header({required this.user});
  final User user;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    void settings() => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const AccountSettingsScreen()));
    final since = user.createdAt;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          children: [
            UserAvatar(name: user.name, url: user.avatarUrl, size: 76),
            const SizedBox(width: Space.s4),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(user.name, style: theme.textTheme.headlineSmall, maxLines: 2, overflow: TextOverflow.ellipsis),
                  Text(user.email, style: theme.textTheme.bodySmall, overflow: TextOverflow.ellipsis),
                  if (since != null) ...[
                    const SizedBox(height: 2),
                    Text(
                      'Member since ${_monthNames[since.month - 1]} ${since.year}',
                      style: theme.textTheme.labelSmall?.copyWith(color: Palette.skinText),
                    ),
                  ],
                ],
              ),
            ),
          ],
        ),
        const SizedBox(height: Space.s4),
        OutlinedButton.icon(onPressed: settings, icon: const Icon(Icons.settings_outlined), label: const Text('Account settings')),
      ],
    );
  }
}

class _Stat extends StatelessWidget {
  const _Stat({required this.value, required this.label, required this.icon, this.onTap});
  final int value;
  final String label;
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
        child: Semantics(
          button: onTap != null,
          label: '$value $label${onTap != null ? ', open the list' : ''}',
          excludeSemantics: true,
          child: Padding(
            padding: const EdgeInsets.fromLTRB(Space.s3, Space.s3, Space.s2, Space.s3),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text('$value', style: theme.textTheme.headlineMedium?.copyWith(color: Palette.ink, height: 1.1)),
                const SizedBox(height: Space.s1),
                Row(
                  children: [
                    Icon(icon, size: 14, color: Palette.leaf700),
                    const SizedBox(width: Space.s1),
                    Flexible(
                      child: Text(
                        label,
                        style: theme.textTheme.labelMedium?.copyWith(color: Palette.muted),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

// One of their reviews: the place, the stars, the words, Edit and Delete
class _MyReviewCard extends StatelessWidget {
  const _MyReviewCard(this.mine);
  final MyReview mine;

  Future<void> _edit(BuildContext context) => showModalBottomSheet<bool>(
    context: context,
    isScrollControlled: true,
    builder: (_) => ReviewSheet(placeId: mine.place.id, placeName: mine.place.name, existing: mine.review),
  );

  Future<void> _delete(BuildContext context) async {
    if (!await confirm(
      context,
      title: 'Delete your review?',
      message: 'Your review of ${mine.place.name} will be removed. This can\'t be undone.',
      confirmLabel: 'Delete',
      danger: true,
    )) {
      return;
    }
    if (!context.mounted) return;
    final state = context.read<AppState>();
    try {
      final body = await state.api.delete('/places/${mine.place.id}/review');
      state.reviewsChanged();
      if (context.mounted) showMessage(context, body['message'] ?? 'Your review is deleted.');
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (context.mounted) showMessage(context, e.message);
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final review = mine.review;
    final place = mine.place;

    return Card(
      margin: EdgeInsets.zero,
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: mine.placeIsLive
            ? () => Navigator.of(context).push(
                MaterialPageRoute(
                  builder: (_) => PlaceScreen(placeId: place.id, name: place.name),
                ),
              )
            : null,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(Space.s3, Space.s3, Space.s3, Space.s1),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  SizedBox(
                    width: 64,
                    height: 64,
                    child: PlacePhoto(url: place.coverImage, name: place.name, radius: 8),
                  ),
                  const SizedBox(width: Space.s3),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(place.name, style: theme.textTheme.titleMedium, maxLines: 2, overflow: TextOverflow.ellipsis),
                        if (!mine.placeIsLive)
                          Text('No longer listed', style: theme.textTheme.labelSmall?.copyWith(color: Palette.skinText)),
                        const SizedBox(height: 2),
                        Row(
                          children: [
                            Stars(review.rating),
                            const SizedBox(width: Space.s2),
                            Flexible(
                              child: Text(
                                '${formatDate(review.createdAt)}${review.isEdited ? ' · Edited' : ''}',
                                style: theme.textTheme.bodySmall,
                              ),
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                ],
              ),
              if (review.comment != null && review.comment!.isNotEmpty) ...[
                const SizedBox(height: Space.s2),
                Text(review.comment!, maxLines: 4, overflow: TextOverflow.ellipsis),
              ],
              Row(
                children: [
                  if (mine.placeIsLive)
                    TextButton.icon(
                      onPressed: () => _edit(context),
                      icon: const Icon(Icons.edit_outlined, size: 18),
                      label: const Text('Edit'),
                    ),
                  TextButton.icon(
                    onPressed: () => _delete(context),
                    style: TextButton.styleFrom(foregroundColor: Palette.danger),
                    icon: const Icon(Icons.delete_outline, size: 18),
                    label: const Text('Delete'),
                  ),
                ],
              ),
            ],
          ),
        ),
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
      margin: EdgeInsets.zero,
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
