import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../api/api_client.dart';
import '../../api/models.dart';
import '../../state/app_state.dart';
import '../../theme.dart';
import '../../widgets/common.dart';
import '../../widgets/place_bits.dart';
import 'directions_section.dart';
import 'reviews_section.dart';

// ONE PLACE IN FULL: photos, the essentials, what it's good for, opening hours,
// contact, the map with directions, and reviews.
// Visitors can save it and review it. Admins can remove reviews.
// [bottomBar]: extra actions under the page (the admin's Approve / Reject).
class PlaceScreen extends StatefulWidget {
  const PlaceScreen({super.key, required this.placeId, this.name, this.bottomBar});
  final int placeId;
  final String? name; // shown in the bar while loading
  final Widget? bottomBar;

  @override
  State<PlaceScreen> createState() => _PlaceScreenState();
}

class _PlaceScreenState extends State<PlaceScreen> {
  Place? _place;
  PlaceMeta? _meta;
  ApiException? _error;
  bool? _saved;
  bool _saving = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _error = null);
    try {
      final body = await context.read<AppState>().api.get('/places/${widget.placeId}');
      if (!mounted) return;
      setState(() {
        _place = Place.fromJson(Json.from(body['data']));
        _meta = PlaceMeta.fromJson(Json.from(body['meta'] ?? {}));
        _saved = _meta!.isSaved;
      });
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e);
    }
  }

  Future<void> _toggleSave() async {
    final state = context.read<AppState>();
    final place = _place!;
    final save = !(_saved ?? false);
    setState(() {
      _saving = true;
      _saved = save; // show it right away; undone below if it fails
    });
    try {
      if (save) {
        await state.api.put('/places/${place.id}/save');
      } else {
        await state.api.delete('/places/${place.id}/save');
      }
      state.savedChanged();
      if (mounted) showMessage(context, save ? 'Saved. Find it in your Saved tab.' : 'Removed from your saved places.');
    } on ApiException catch (e) {
      if (mounted) {
        setState(() => _saved = !save);
        showMessage(context, e.message);
      }
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_place == null) {
      return Scaffold(
        appBar: AppBar(title: Text(widget.name ?? '')),
        body: _error != null ? ErrorView(message: _error!.message, onRetry: _load) : const LoadingView(),
      );
    }

    final place = _place!;
    final theme = Theme.of(context);
    final user = context.watch<AppState>().user;

    return Scaffold(
      bottomNavigationBar: widget.bottomBar,
      body: RefreshIndicator(
        onRefresh: _load,
        child: CustomScrollView(
          slivers: [
            SliverAppBar(
              pinned: true,
              expandedHeight: 280,
              backgroundColor: Palette.page,
              foregroundColor: Palette.ink,
              leading: const _RoundButton(child: BackButton()),
              actions: [
                if (_saved != null)
                  _RoundButton(
                    child: IconButton(
                      tooltip: _saved! ? 'Remove from saved' : 'Save',
                      onPressed: _saving ? null : _toggleSave,
                      icon: Icon(_saved! ? Icons.favorite : Icons.favorite_border, color: _saved! ? Palette.danger : Palette.ink),
                    ),
                  ),
                const SizedBox(width: Space.s2),
              ],
              flexibleSpace: FlexibleSpaceBar(background: _Gallery(place: place)),
            ),
            SliverPadding(
              padding: const EdgeInsets.fromLTRB(Space.s4, Space.s4, Space.s4, Space.s6),
              sliver: SliverList.list(
                children: [
                  if (place.status != null && place.status != 'approved') ...[
                    Notice(
                      title: place.status == 'pending' ? 'Waiting for approval' : 'Not approved',
                      text: place.status == 'pending'
                          ? (user?.isAdmin == true
                                ? 'Visitors can\'t see this page until it\'s approved.'
                                : 'Only you and the Calajuan team can see this page until it\'s approved.')
                          : (place.rejectionReason ?? 'This place wasn\'t approved.'),
                      icon: place.status == 'pending' ? Icons.schedule : Icons.error_outline,
                      tone: place.status == 'pending' ? NoticeTone.warning : NoticeTone.danger,
                    ),
                    const SizedBox(height: Space.s4),
                  ],
                  if (place.category != null)
                    Text(place.category!.name.toUpperCase(), style: theme.textTheme.labelSmall?.copyWith(color: Palette.skinText)),
                  const SizedBox(height: Space.s1),
                  Text(place.name, style: theme.textTheme.headlineMedium),
                  const SizedBox(height: Space.s2),
                  Wrap(
                    spacing: Space.s4,
                    runSpacing: Space.s2,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: [
                      RatingLine(average: place.ratingAverage, count: place.ratingCount, large: true),
                      if (place.openNow != null) _OpenNow(place.openNow!),
                      if (place.price != null) Text(place.price!.text, style: const TextStyle(fontWeight: FontWeight.w600)),
                    ],
                  ),
                  if (place.address != null) ...[
                    const SizedBox(height: Space.s3),
                    _IconLine(icon: Icons.place_outlined, text: place.address!),
                  ],
                  if (place.priceNote != null && place.priceNote!.isNotEmpty) ...[
                    const SizedBox(height: Space.s2),
                    _IconLine(icon: Icons.payments_outlined, text: place.priceNote!),
                  ],
                  if (place.interests.isNotEmpty) ...[const SizedBox(height: Space.s4), InterestPills(place.interests)],
                  if (place.description != null && place.description!.isNotEmpty) ...[
                    const SizedBox(height: Space.s6),
                    Text('About', style: theme.textTheme.headlineSmall),
                    const SizedBox(height: Space.s2),
                    Text(place.description!, style: theme.textTheme.bodyLarge),
                  ],
                  const SizedBox(height: Space.s6),
                  _Hours(place.hours),
                  if (place.hasContact) ...[const SizedBox(height: Space.s6), _Contact(place)],
                  const SizedBox(height: Space.s6),
                  DirectionsSection(place: place, enabled: _meta?.directionsEnabled ?? false),
                  const SizedBox(height: Space.s6),
                  ReviewsSection(place: place, meta: _meta!, isAdmin: user?.isAdmin ?? false, onChanged: _load),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

// A white circle behind the app bar's buttons, so they show over any photo
class _RoundButton extends StatelessWidget {
  const _RoundButton({required this.child});
  final Widget child;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.all(6),
    child: DecoratedBox(
      decoration: BoxDecoration(color: Colors.white.withValues(alpha: 0.92), shape: BoxShape.circle),
      child: child,
    ),
  );
}

// Swipe through the photos; "2 / 5" in the corner
class _Gallery extends StatefulWidget {
  const _Gallery({required this.place});
  final Place place;

  @override
  State<_Gallery> createState() => _GalleryState();
}

class _GalleryState extends State<_Gallery> {
  int _index = 0;

  @override
  Widget build(BuildContext context) {
    final images = widget.place.images;
    if (images.isEmpty) return PlacePhoto(url: widget.place.coverImage, name: widget.place.name);

    return Stack(
      fit: StackFit.expand,
      children: [
        PageView.builder(
          itemCount: images.length,
          onPageChanged: (i) => setState(() => _index = i),
          itemBuilder: (_, i) => PlacePhoto(url: images[i].url, name: widget.place.name),
        ),
        if (images.length > 1)
          Positioned(
            right: Space.s3,
            bottom: Space.s3,
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
              decoration: BoxDecoration(color: Colors.black.withValues(alpha: 0.6), borderRadius: BorderRadius.circular(999)),
              child: Text(
                '${_index + 1} / ${images.length}',
                style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w600, fontSize: 13),
              ),
            ),
          ),
      ],
    );
  }
}

class _OpenNow extends StatelessWidget {
  const _OpenNow(this.open);
  final bool open;

  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    children: [
      Container(
        width: 8,
        height: 8,
        decoration: BoxDecoration(shape: BoxShape.circle, color: open ? Palette.leaf500 : Palette.danger),
      ),
      const SizedBox(width: 6),
      Text(
        open ? 'Open now' : 'Closed now',
        style: TextStyle(fontWeight: FontWeight.w600, color: open ? Palette.leaf700 : Palette.danger),
      ),
    ],
  );
}

class _IconLine extends StatelessWidget {
  const _IconLine({required this.icon, required this.text});
  final IconData icon;
  final String text;

  @override
  Widget build(BuildContext context) => Row(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Padding(
        padding: const EdgeInsets.only(top: 2),
        child: Icon(icon, size: 18, color: Palette.muted),
      ),
      const SizedBox(width: Space.s2),
      Expanded(
        child: Text(text, style: const TextStyle(color: Palette.muted)),
      ),
    ],
  );
}

// Opening hours, Monday first, today in bold. Missing days are closed.
class _Hours extends StatelessWidget {
  const _Hours(this.hours);
  final List<OpeningHour> hours;

  static const _week = [(1, 'Monday'), (2, 'Tuesday'), (3, 'Wednesday'), (4, 'Thursday'), (5, 'Friday'), (6, 'Saturday'), (0, 'Sunday')];

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final today = DateTime.now().weekday % 7; // Dart: Monday 1 ... Sunday 7 -> 0

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(Space.s4),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                const Icon(Icons.schedule, size: 20, color: Palette.leaf700),
                const SizedBox(width: Space.s2),
                Text('Opening hours', style: theme.textTheme.titleLarge),
              ],
            ),
            const SizedBox(height: Space.s3),
            if (hours.isEmpty)
              Text(
                'Hours not listed yet. Contact the place before visiting.',
                style: theme.textTheme.bodyMedium?.copyWith(color: Palette.muted),
              )
            else
              for (final (day, name) in _week)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 3),
                  child: DefaultTextStyle.merge(
                    style: TextStyle(fontWeight: day == today ? FontWeight.w700 : FontWeight.w400),
                    child: Row(
                      children: [
                        SizedBox(width: 112, child: Text(day == today ? '$name (today)' : name)),
                        Expanded(
                          child: Text(
                            hours.where((h) => h.day == day).map((h) => h.label).firstOrNull ?? 'Closed',
                            textAlign: TextAlign.right,
                            style: TextStyle(color: hours.any((h) => h.day == day) ? Palette.ink : Palette.muted),
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
          ],
        ),
      ),
    );
  }
}

// Call, email, website, Facebook: each opens the phone's own app
class _Contact extends StatelessWidget {
  const _Contact(this.place);
  final Place place;

  @override
  Widget build(BuildContext context) {
    final items = <(IconData, String, String)>[
      if (place.phone?.isNotEmpty == true) (Icons.call_outlined, place.phone!, 'tel:${place.phone!.replaceAll(RegExp(r'[^0-9+]'), '')}'),
      if (place.email?.isNotEmpty == true) (Icons.mail_outline, place.email!, 'mailto:${place.email}'),
      if (place.website?.isNotEmpty == true) (Icons.language, 'Website', place.website!),
      if (place.facebook?.isNotEmpty == true) (Icons.facebook, 'Facebook page', place.facebook!),
    ];

    return Card(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(Space.s4, Space.s4, Space.s4, Space.s1),
            child: Text('Contact', style: Theme.of(context).textTheme.titleLarge),
          ),
          for (final (icon, label, url) in items)
            ListTile(
              leading: Icon(icon, color: Palette.leaf700),
              title: Text(label, style: const TextStyle(fontWeight: FontWeight.w600)),
              trailing: const Icon(Icons.open_in_new, size: 18, color: Palette.muted),
              onTap: () async {
                if (!await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication) && context.mounted) {
                  showMessage(context, 'No app on this phone can open that.');
                }
              },
            ),
          const SizedBox(height: Space.s2),
        ],
      ),
    );
  }
}
