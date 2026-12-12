import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../api/api_client.dart';
import '../../api/models.dart';
import '../../state/app_state.dart';
import '../../theme.dart';
import '../../widgets/avatar.dart';
import '../../widgets/common.dart';
import '../../widgets/place_bits.dart';

// REVIEWS: the visitor's own review (Edit / Delete) or "Been here? Rate it",
// then everyone else's, newest first. Admins can remove any review.
class ReviewsSection extends StatefulWidget {
  const ReviewsSection({super.key, required this.place, required this.meta, required this.isAdmin, required this.onChanged});
  final Place place;
  final PlaceMeta meta;
  final bool isAdmin;
  final Future<void> Function() onChanged; // reload the place (rating, my review)

  @override
  State<ReviewsSection> createState() => _ReviewsSectionState();
}

class _ReviewsSectionState extends State<ReviewsSection> {
  final List<Review> _reviews = [];
  int _page = 0;
  int _lastPage = 1;
  bool _loading = false;
  ApiException? _error;

  @override
  void initState() {
    super.initState();
    _loadMore();
  }

  @override
  void didUpdateWidget(ReviewsSection old) {
    super.didUpdateWidget(old);
    // The place was reloaded after a change: start the list over
    if (old.meta != widget.meta) {
      _reviews.clear();
      _page = 0;
      _lastPage = 1;
      _loadMore();
    }
  }

  Future<void> _loadMore() async {
    if (_loading || _page >= _lastPage) return;
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final body = await context.read<AppState>().api.get('/places/${widget.place.id}/reviews', query: {'page': _page + 1});
      final page = Paged.fromJson(body, Review.fromJson);
      if (!mounted) return;
      setState(() {
        _reviews.addAll(page.items);
        _page = page.page;
        _lastPage = page.lastPage;
      });
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (mounted) setState(() => _error = e);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _write([Review? existing]) async {
    final saved = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      builder: (_) => ReviewSheet(placeId: widget.place.id, placeName: widget.place.name, existing: existing),
    );
    if (saved == true) await widget.onChanged();
  }

  Future<void> _deleteMine() async {
    if (!await confirm(context, title: 'Delete your review?', message: 'This can\'t be undone.', confirmLabel: 'Delete', danger: true)) {
      return;
    }
    if (!mounted) return;
    try {
      final state = context.read<AppState>();
      final body = await state.api.delete('/places/${widget.place.id}/review');
      state.reviewsChanged();
      if (mounted) showMessage(context, body['message'] ?? 'Your review is deleted.');
      await widget.onChanged();
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (mounted) showMessage(context, e.message);
    }
  }

  Future<void> _remove(Review review) async {
    if (!await confirm(
      context,
      title: 'Remove this review?',
      message: 'The review by ${review.authorName} will be deleted for everyone.',
      confirmLabel: 'Remove',
      danger: true,
    )) {
      return;
    }
    if (!mounted) return;
    try {
      final body = await context.read<AppState>().api.delete('/admin/reviews/${review.id}');
      if (mounted) showMessage(context, body['message'] ?? 'Review removed.');
      await widget.onChanged();
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (mounted) showMessage(context, e.message);
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final mine = widget.meta.myReview;
    final others = _reviews.where((r) => !r.isMine).toList();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text('Reviews', style: theme.textTheme.headlineSmall),
        const SizedBox(height: Space.s1),
        RatingLine(average: widget.place.ratingAverage, count: widget.place.ratingCount, large: true),
        const SizedBox(height: Space.s4),
        if (mine != null) ...[
          _ReviewCard(
            review: mine,
            title: 'Your review',
            actions: [
              TextButton.icon(onPressed: () => _write(mine), icon: const Icon(Icons.edit_outlined, size: 18), label: const Text('Edit')),
              TextButton.icon(
                onPressed: _deleteMine,
                style: TextButton.styleFrom(foregroundColor: Palette.danger),
                icon: const Icon(Icons.delete_outline, size: 18),
                label: const Text('Delete'),
              ),
            ],
          ),
          const SizedBox(height: Space.s4),
        ] else if (widget.meta.canReview) ...[
          Container(
            padding: const EdgeInsets.all(Space.s4),
            decoration: BoxDecoration(color: Palette.surfaceAlt, borderRadius: BorderRadius.circular(16)),
            // Words above the button, so neither gets squeezed on small phones
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text('Been here? Rate it', style: theme.textTheme.titleMedium),
                Text('Help other visitors decide.', style: theme.textTheme.bodySmall),
                const SizedBox(height: Space.s3),
                FilledButton.icon(
                  onPressed: () => _write(),
                  icon: const Icon(Icons.star_outline, size: 20),
                  label: const Text('Write a review'),
                ),
              ],
            ),
          ),
          const SizedBox(height: Space.s4),
        ],
        // Nothing to list: say so, unless the "Rate it" box above already invites the first review
        if (others.isEmpty && !_loading && _error == null && !(mine == null && widget.meta.canReview))
          Text(
            mine == null ? 'No reviews yet.' : 'No other reviews yet.',
            style: theme.textTheme.bodyMedium?.copyWith(color: Palette.muted),
          ),
        for (final review in others) ...[
          _ReviewCard(
            review: review,
            actions: [
              if (widget.isAdmin)
                TextButton.icon(
                  onPressed: () => _remove(review),
                  style: TextButton.styleFrom(foregroundColor: Palette.danger),
                  icon: const Icon(Icons.remove_circle_outline, size: 18),
                  label: const Text('Remove review'),
                ),
            ],
          ),
          const SizedBox(height: Space.s3),
        ],
        if (_loading) const LoadingView(),
        if (_error != null)
          Notice(
            text: _error!.message,
            action: TextButton(onPressed: _loadMore, child: const Text('Try again')),
          ),
        if (!_loading && _error == null && _page < _lastPage)
          Center(
            child: OutlinedButton(onPressed: _loadMore, child: const Text('Show more reviews')),
          ),
      ],
    );
  }
}

class _ReviewCard extends StatelessWidget {
  const _ReviewCard({required this.review, this.title, this.actions = const []});
  final Review review;
  final String? title;
  final List<Widget> actions;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Card(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(Space.s4, Space.s4, Space.s4, Space.s2),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (title != null) ...[
              Text(title!, style: theme.textTheme.labelMedium?.copyWith(color: Palette.skinText)),
              const SizedBox(height: Space.s1),
            ],
            Row(
              children: [
                UserAvatar(name: review.authorName, url: review.authorAvatarUrl, size: 36),
                const SizedBox(width: Space.s3),
                Expanded(child: Text(review.authorName, style: theme.textTheme.titleMedium)),
                Text(formatDate(review.createdAt), style: theme.textTheme.bodySmall),
              ],
            ),
            const SizedBox(height: 2),
            Stars(review.rating),
            if (review.comment != null && review.comment!.isNotEmpty) ...[const SizedBox(height: Space.s2), Text(review.comment!)],
            if (actions.isEmpty) const SizedBox(height: Space.s2) else Row(children: actions),
          ],
        ),
      ),
    );
  }
}

// WRITE OR EDIT A REVIEW: 1 to 5 stars (required) and words (optional)
class ReviewSheet extends StatefulWidget {
  const ReviewSheet({super.key, required this.placeId, required this.placeName, this.existing});
  final int placeId;
  final String placeName;
  final Review? existing;

  @override
  State<ReviewSheet> createState() => _ReviewSheetState();
}

class _ReviewSheetState extends State<ReviewSheet> {
  static const _words = ['Terrible', 'Poor', 'Okay', 'Good', 'Excellent'];
  late int _rating = widget.existing?.rating ?? 0;
  late final _comment = TextEditingController(text: widget.existing?.comment ?? '');
  bool _busy = false;
  ApiException? _error;

  @override
  void dispose() {
    _comment.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_rating == 0) {
      setState(() => _error = ApiException('Pick a star rating from 1 to 5.', fieldErrors: {'rating': 'Pick a star rating from 1 to 5.'}));
      return;
    }
    final state = context.read<AppState>();
    final api = state.api;
    final data = {'rating': _rating, 'comment': _comment.text.trim().isEmpty ? null : _comment.text.trim()};
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final body = widget.existing == null
          ? await api.post('/places/${widget.placeId}/review', data)
          : await api.put('/places/${widget.placeId}/review', data);
      state.reviewsChanged();
      if (!mounted) return;
      showMessage(context, body['message'] ?? 'Saved.');
      Navigator.pop(context, true);
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (mounted) setState(() => _error = e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Padding(
      padding: EdgeInsets.fromLTRB(Space.s5, 0, Space.s5, MediaQuery.viewInsetsOf(context).bottom + Space.s5),
      child: SingleChildScrollView(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(widget.existing == null ? 'Rate ${widget.placeName}' : 'Edit your review', style: theme.textTheme.headlineSmall),
            const SizedBox(height: Space.s4),
            Text('Your rating', style: theme.textTheme.titleMedium),
            const SizedBox(height: Space.s1),
            Row(
              children: [
                for (var i = 1; i <= 5; i++)
                  Semantics(
                    button: true,
                    selected: _rating == i,
                    label: '$i ${i == 1 ? 'star' : 'stars'}, ${_words[i - 1]}',
                    excludeSemantics: true,
                    child: IconButton(
                      onPressed: () => setState(() => _rating = i),
                      iconSize: 38,
                      padding: EdgeInsets.zero,
                      constraints: const BoxConstraints(minWidth: 48, minHeight: 48),
                      icon: Icon(
                        i <= _rating ? Icons.star_rounded : Icons.star_outline_rounded,
                        color: i <= _rating ? Palette.skin : Palette.lineStrong,
                      ),
                    ),
                  ),
                const SizedBox(width: Space.s2),
                if (_rating > 0)
                  Text(
                    _words[_rating - 1],
                    style: TextStyle(fontWeight: FontWeight.w700, color: Palette.skinText),
                  ),
              ],
            ),
            if (_error?.field('rating') != null)
              Text(
                _error!.field('rating')!,
                style: TextStyle(color: Palette.danger, fontWeight: FontWeight.w600),
              ),
            const SizedBox(height: Space.s4),
            TextField(
              controller: _comment,
              maxLines: 5,
              maxLength: 1000,
              textCapitalization: TextCapitalization.sentences,
              decoration: InputDecoration(
                labelText: 'Your review (optional)',
                hintText: 'What was it like? Any tips for other visitors?',
                alignLabelWithHint: true,
                errorText: _error?.field('comment'),
              ),
            ),
            if (_error != null && _error!.fieldErrors.isEmpty) ...[
              Notice(text: _error!.message, tone: NoticeTone.danger, icon: Icons.error_outline),
              const SizedBox(height: Space.s3),
            ],
            const SizedBox(height: Space.s2),
            SizedBox(
              width: double.infinity,
              child: FilledButton(
                onPressed: _busy ? null : _submit,
                child: Text(_busy ? 'Saving…' : (widget.existing == null ? 'Post review' : 'Save changes')),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
