import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../api/api_client.dart';
import '../../api/models.dart';
import '../../state/app_state.dart';
import '../../theme.dart';
import '../../widgets/common.dart';
import '../../widgets/place_bits.dart';
import '../place/place_screen.dart';
import 'place_form_screen.dart';

// ONE PLACE, FROM BEHIND THE COUNTER (owners and admins): where it stands in the
// approval queue, its photos (cover / delete), Edit, Preview and Delete.
class ManagePlaceScreen extends StatefulWidget {
  const ManagePlaceScreen({super.key, required this.role, required this.placeId, this.name});
  final FormRole role;
  final int placeId;
  final String? name;

  @override
  State<ManagePlaceScreen> createState() => _ManagePlaceScreenState();
}

class _ManagePlaceScreenState extends State<ManagePlaceScreen> {
  OwnerPlace? _data;
  ApiException? _error;

  @override
  void initState() {
    super.initState();
    _reload(notify: false);
  }

  bool get _isAdmin => widget.role == FormRole.admin;
  String get _base => _isAdmin ? '/admin/places/${widget.placeId}' : '/business/places/${widget.placeId}';

  Future<OwnerPlace> _load() async {
    final body = await context.read<AppState>().api.get(_base);
    final data = Json.from(body['data']);
    // Owners get { place, pending_change, latest_change }; admins get the place itself
    return _isAdmin ? OwnerPlace(place: Place.fromJson(data)) : OwnerPlace.fromJson(data);
  }

  // notify: tell the lists behind this screen that something changed
  Future<void> _reload({bool notify = true}) async {
    try {
      final data = await _load();
      if (!mounted) return;
      setState(() {
        _data = data;
        _error = null;
      });
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e);
    }
    if (notify && mounted) context.read<AppState>().placesChanged();
  }

  // Runs an action, shows the server's message, then reloads
  Future<void> _run(Future<Json> Function(ApiClient api) action) async {
    try {
      final body = await action(context.read<AppState>().api);
      if (!mounted) return;
      showMessage(context, body['message'] ?? 'Done.');
      await _reload();
    } on ApiException catch (e) {
      if (mounted) showMessage(context, e.message);
    }
  }

  Future<void> _edit(OwnerPlace data) async {
    final saved = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => PlaceFormScreen(role: widget.role, place: data.place, change: data.pendingChange),
      ),
    );
    if (saved == true) await _reload();
  }

  Future<void> _withdraw() async {
    if (!await confirm(
      context,
      title: 'Withdraw your changes?',
      message: 'The Calajuan team won\'t review them, and any new photos in them are deleted. The live page stays as it is.',
      confirmLabel: 'Withdraw',
      danger: true,
    )) {
      return;
    }
    if (mounted) await _run((api) => api.delete('$_base/pending-change'));
  }

  Future<void> _delete(Place place) async {
    final ok = await confirm(
      context,
      title: 'Delete ${place.name}?',
      message: _isAdmin
          ? 'The place, its photos and its reviews are deleted for everyone. This can\'t be undone.'
          : 'Your submission and its photos are deleted. This can\'t be undone.',
      confirmLabel: 'Delete',
      danger: true,
    );
    if (!ok || !mounted) return;
    final state = context.read<AppState>();
    try {
      final body = await state.api.delete(_base);
      state.placesChanged();
      if (!mounted) return;
      showMessage(context, body['message'] ?? 'Deleted.');
      Navigator.pop(context);
    } on ApiException catch (e) {
      if (mounted) showMessage(context, e.message);
    }
  }

  Future<void> _photoMenu(PlaceImage image) async {
    final action = await showModalBottomSheet<String>(
      context: context,
      builder: (context) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            if (!image.isPrimary)
              ListTile(
                leading: const Icon(Icons.star_outline),
                title: const Text('Make this the cover'),
                onTap: () => Navigator.pop(context, 'cover'),
              ),
            ListTile(
              leading: const Icon(Icons.delete_outline, color: Palette.danger),
              title: const Text('Delete photo', style: TextStyle(color: Palette.danger)),
              onTap: () => Navigator.pop(context, 'delete'),
            ),
          ],
        ),
      ),
    );
    if (!mounted || action == null) return;
    if (action == 'cover') {
      await _run((api) => api.patch('$_base/images/${image.id}/cover'));
    } else if (await confirm(
      context,
      title: 'Delete this photo?',
      message: 'It\'s removed from the place right away.',
      confirmLabel: 'Delete',
      danger: true,
    )) {
      if (mounted) await _run((api) => api.delete('$_base/images/${image.id}'));
    }
  }

  @override
  Widget build(BuildContext context) {
    final data = _data;
    if (data == null) {
      return Scaffold(
        appBar: AppBar(title: Text(widget.name ?? '')),
        body: _error != null ? ErrorView(message: _error!.message, onRetry: () => _reload(notify: false)) : const LoadingView(),
      );
    }
    final theme = Theme.of(context);
    final place = data.place;
    final live = place.status == 'approved';
    final change = data.pendingChange;
    final canDelete = _isAdmin || !live;

    return Scaffold(
      appBar: AppBar(
        title: Text(place.name, overflow: TextOverflow.ellipsis),
        actions: [
          if (canDelete)
            PopupMenuButton<String>(
              onSelected: (_) => _delete(place),
              itemBuilder: (_) => [
                PopupMenuItem(
                  value: 'delete',
                  child: Text(_isAdmin ? 'Delete place' : 'Delete submission', style: const TextStyle(color: Palette.danger)),
                ),
              ],
            ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: _reload,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(Space.s4, Space.s2, Space.s4, Space.s6),
          children: [
            ClipRRect(
              borderRadius: BorderRadius.circular(16),
              child: AspectRatio(
                aspectRatio: 16 / 9,
                child: PlacePhoto(url: place.coverImage, name: place.name),
              ),
            ),
            const SizedBox(height: Space.s4),
            if (place.category != null)
              Text(place.category!.name.toUpperCase(), style: theme.textTheme.labelSmall?.copyWith(color: Palette.skinText)),
            Text(place.name, style: theme.textTheme.headlineMedium),
            const SizedBox(height: Space.s2),
            Wrap(
              spacing: Space.s2,
              runSpacing: Space.s2,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                // Not live yet: the notice below says it in words, so no badge too
                if (live) ...[const StatusBadge('approved'), RatingLine(average: place.ratingAverage, count: place.ratingCount)],
              ],
            ),
            if (_isAdmin && place.ownerName != null) ...[
              const SizedBox(height: Space.s2),
              Text('Listed by ${place.ownerName}', style: theme.textTheme.bodySmall),
            ],
            const SizedBox(height: Space.s4),

            // Where it stands
            ..._story(data),

            // Actions
            Row(
              children: [
                Expanded(
                  child: FilledButton.icon(
                    onPressed: () => _edit(data),
                    icon: const Icon(Icons.edit_outlined, size: 20),
                    label: Text(change != null ? 'Edit changes' : 'Edit details'),
                  ),
                ),
                const SizedBox(width: Space.s3),
                Expanded(
                  child: OutlinedButton.icon(
                    onPressed: () => Navigator.of(context).push(
                      MaterialPageRoute(
                        builder: (_) => PlaceScreen(placeId: place.id, name: place.name),
                      ),
                    ),
                    icon: const Icon(Icons.visibility_outlined, size: 20),
                    label: Text(live ? 'Public page' : 'Preview'),
                  ),
                ),
              ],
            ),
            const SizedBox(height: Space.s6),

            // Photos
            SectionTitle(
              'Photos',
              subtitle: place.images.isEmpty
                  ? null
                  : 'Tap a photo to make it the cover or delete it. ${place.images.length} of $maxPhotos.',
            ),
            const SizedBox(height: Space.s3),
            if (place.images.isEmpty)
              EmptyState(
                icon: Icons.photo_library_outlined,
                title: 'No photos yet',
                text: 'Places with photos get far more visitors.',
                action: OutlinedButton(onPressed: () => _edit(data), child: const Text('Add photos')),
              )
            else
              _PhotoGrid(images: place.images, onTap: _photoMenu),
            if (change != null && change.images.isNotEmpty) ...[
              const SizedBox(height: Space.s5),
              SectionTitle('New photos waiting', subtitle: 'They go live when your changes are approved.'),
              const SizedBox(height: Space.s3),
              _PhotoGrid(images: change.images),
            ],
          ],
        ),
      ),
    );
  }

  // The notices about approval, newest news first
  List<Widget> _story(OwnerPlace data) {
    final place = data.place;
    final change = data.pendingChange;
    final notices = <Widget>[];

    if (place.status == 'rejected') {
      notices.add(
        Notice(
          tone: NoticeTone.danger,
          icon: Icons.error_outline,
          title: 'Not approved',
          text:
              '${place.rejectionReason ?? 'The Calajuan team didn\'t approve this place.'}'
              '${_isAdmin ? '' : '\n\nFix the details and save to send it again.'}',
        ),
      );
    } else if (place.status == 'pending') {
      notices.add(
        Notice(
          tone: NoticeTone.warning,
          icon: Icons.schedule,
          title: 'Waiting for approval',
          text: _isAdmin
              ? 'Approve or reject it from the Approvals tab.'
              : 'The Calajuan team will check it soon. You can still edit it while you wait.',
        ),
      );
    }

    if (change != null) {
      notices.add(
        Notice(
          tone: NoticeTone.warning,
          icon: Icons.pending_actions,
          title: 'Changes waiting for approval',
          text: 'Sent ${formatDate(change.submittedAt)}. Visitors see the current version until the Calajuan team approves them.',
          action: TextButton(onPressed: _withdraw, child: const Text('Withdraw changes')),
        ),
      );
    } else if (_isAdmin && place.hasPendingChange) {
      notices.add(
        const Notice(
          tone: NoticeTone.warning,
          icon: Icons.pending_actions,
          text: 'The owner sent changes to this place. Review them in the Approvals tab.',
        ),
      );
    } else if (data.latestChangeStatus == 'rejected') {
      notices.add(
        Notice(
          tone: NoticeTone.danger,
          icon: Icons.error_outline,
          title: 'Your last changes weren\'t approved',
          text: data.latestChangeReason ?? 'The Calajuan team didn\'t approve them.',
        ),
      );
    }

    return [
      for (final n in notices) ...[n, const SizedBox(height: Space.s3)],
      if (notices.isNotEmpty) const SizedBox(height: Space.s2),
    ];
  }
}

class _PhotoGrid extends StatelessWidget {
  const _PhotoGrid({required this.images, this.onTap});
  final List<PlaceImage> images;
  final ValueChanged<PlaceImage>? onTap;

  @override
  Widget build(BuildContext context) {
    return GridView.count(
      crossAxisCount: 3,
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      mainAxisSpacing: Space.s2,
      crossAxisSpacing: Space.s2,
      children: [
        for (final image in images)
          Semantics(
            button: onTap != null,
            label: image.isPrimary ? 'Cover photo' : 'Photo',
            child: InkWell(
              borderRadius: BorderRadius.circular(10),
              onTap: onTap == null ? null : () => onTap!(image),
              child: Stack(
                fit: StackFit.expand,
                children: [
                  ClipRRect(
                    borderRadius: BorderRadius.circular(10),
                    child: PlacePhoto(url: image.url, name: ''),
                  ),
                  if (image.isPrimary)
                    Positioned(
                      left: 4,
                      bottom: 4,
                      child: Container(
                        padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                        decoration: BoxDecoration(color: Palette.leaf900.withValues(alpha: 0.85), borderRadius: BorderRadius.circular(6)),
                        child: const Text(
                          'Cover',
                          style: TextStyle(color: Colors.white, fontSize: 11, fontWeight: FontWeight.w700),
                        ),
                      ),
                    ),
                ],
              ),
            ),
          ),
      ],
    );
  }
}
