import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../api/models.dart';
import '../../state/app_state.dart';
import '../../theme.dart';
import '../../widgets/common.dart';
import '../../widgets/place_bits.dart';
import '../place/place_screen.dart';
import 'approval_details.dart';
import 'decision.dart';

class _Queue {
  _Queue(this.owners, this.places, this.changes);
  final List<Verification> owners;
  final List<Place> places;
  final List<PlaceChange> changes;
  int get total => owners.length + places.length + changes.length;
}

// APPROVALS: businesses to verify, new places and changes to live places,
// oldest first, like the website's queue.
class ApprovalsScreen extends StatelessWidget {
  const ApprovalsScreen({super.key});

  Future<void> _open(BuildContext context, Widget screen) => Navigator.of(context).push(MaterialPageRoute(builder: (_) => screen));

  @override
  Widget build(BuildContext context) {
    final state = context.watch<AppState>();
    final theme = Theme.of(context);
    return SafeArea(
      bottom: false,
      child: Loader<_Queue>(
        key: ValueKey(state.placesVersion),
        load: () async {
          final body = await state.api.get('/admin/approvals');
          final d = Json.from(body['data']);
          return _Queue(
            (d['owners'] as List).map((e) => Verification.fromJson(Json.from(e))).toList(),
            (d['places'] as List).map((e) => Place.fromJson(Json.from(e))).toList(),
            (d['changes'] as List).map((e) => PlaceChange.fromJson(Json.from(e))).toList(),
          );
        },
        builder: (context, q, reload) => RefreshIndicator(
          onRefresh: reload,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(Space.s4, Space.s4, Space.s4, Space.s6),
            children: [
              Text('Approvals', style: theme.textTheme.headlineMedium),
              const SizedBox(height: Space.s1),
              Text(
                q.total == 0 ? 'Nothing is waiting.' : '${q.total} waiting, oldest first.',
                style: theme.textTheme.bodyMedium?.copyWith(color: Palette.muted),
              ),
              const SizedBox(height: Space.s4),
              if (q.total == 0)
                const EmptyState(
                  icon: Icons.task_alt,
                  title: 'All caught up',
                  text: 'New businesses, places and changes from owners will show up here.',
                ),
              if (q.owners.isNotEmpty)
                _Group(
                  title: 'Businesses to verify',
                  count: q.owners.length,
                  children: [
                    for (final v in q.owners)
                      _Row(
                        leading: const _IconBox(Icons.storefront_outlined),
                        title: v.businessName ?? 'A business',
                        subtitle: [
                          v.userName,
                          v.categoryName,
                          if (v.updatedAt != null) 'sent ${formatDate(v.updatedAt)}',
                        ].whereType<String>().join(' · '),
                        onTap: () => _open(context, OwnerApprovalScreen(id: v.id, name: v.businessName)),
                      ),
                  ],
                ),
              if (q.places.isNotEmpty)
                _Group(
                  title: 'New places',
                  count: q.places.length,
                  children: [
                    for (final p in q.places)
                      _Row(
                        leading: _Thumb(p.coverImage, p.name),
                        title: p.name,
                        subtitle: [p.category?.name, if (p.ownerName != null) 'by ${p.ownerName}'].whereType<String>().join(' · '),
                        onTap: () => _open(
                          context,
                          PlaceScreen(
                            placeId: p.id,
                            name: p.name,
                            bottomBar: DecisionBar(kind: Waiting.place, id: p.id, name: p.name),
                          ),
                        ),
                      ),
                  ],
                ),
              if (q.changes.isNotEmpty)
                _Group(
                  title: 'Changes to live places',
                  count: q.changes.length,
                  children: [
                    for (final c in q.changes)
                      _Row(
                        leading: _Thumb(c.placeCover, c.placeName ?? ''),
                        title: c.placeName ?? 'A place',
                        subtitle: [
                          if (c.changed.isNotEmpty) c.changed.join(', '),
                          if (c.submittedAt != null) 'sent ${formatDate(c.submittedAt)}',
                        ].join(' · '),
                        onTap: () => _open(context, ChangeApprovalScreen(id: c.id, name: c.placeName)),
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

class _Group extends StatelessWidget {
  const _Group({required this.title, required this.count, required this.children});
  final String title;
  final int count;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: Space.s5),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Text(title, style: theme.textTheme.titleLarge),
              const SizedBox(width: Space.s2),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 1),
                decoration: BoxDecoration(color: Palette.fruit100, borderRadius: BorderRadius.circular(999)),
                child: Text(
                  '$count',
                  style: const TextStyle(fontWeight: FontWeight.w700, color: Palette.ink, fontSize: 13),
                ),
              ),
            ],
          ),
          const SizedBox(height: Space.s2),
          Card(
            clipBehavior: Clip.antiAlias,
            child: Column(
              children: [
                for (final (i, child) in children.indexed) ...[if (i > 0) const Divider(height: 1, indent: 84), child],
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _Row extends StatelessWidget {
  const _Row({required this.leading, required this.title, required this.subtitle, required this.onTap});
  final Widget leading;
  final String title;
  final String subtitle;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsets.all(Space.s3),
        child: Row(
          children: [
            leading,
            const SizedBox(width: Space.s3),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(title, style: theme.textTheme.titleMedium, maxLines: 1, overflow: TextOverflow.ellipsis),
                  if (subtitle.isNotEmpty) Text(subtitle, style: theme.textTheme.bodySmall, maxLines: 2, overflow: TextOverflow.ellipsis),
                ],
              ),
            ),
            const Icon(Icons.chevron_right, color: Palette.muted),
          ],
        ),
      ),
    );
  }
}

class _Thumb extends StatelessWidget {
  const _Thumb(this.url, this.name);
  final String? url;
  final String name;

  @override
  Widget build(BuildContext context) => SizedBox(
    width: 60,
    height: 60,
    child: ClipRRect(
      borderRadius: BorderRadius.circular(10),
      child: PlacePhoto(url: url, name: name),
    ),
  );
}

class _IconBox extends StatelessWidget {
  const _IconBox(this.icon);
  final IconData icon;

  @override
  Widget build(BuildContext context) => Container(
    width: 60,
    height: 60,
    decoration: BoxDecoration(color: Palette.leaf050, borderRadius: BorderRadius.circular(10)),
    child: Icon(icon, color: Palette.leaf700, size: 28),
  );
}
