import 'package:material_ui/material_ui.dart';

import '../api/models.dart';
import '../theme.dart';

// THE PIECES OF A PLACE: experience pills, stars, the photo (or a calm
// placeholder when there's none) and the card used in every list.

class InterestPill extends StatelessWidget {
  const InterestPill(this.interest, {super.key, this.dense = false});
  final Interest interest;
  final bool dense;

  @override
  Widget build(BuildContext context) {
    final (bg, fg) = Palette.interest[interest.color] ?? Palette.interest['gray']!;
    return Container(
      padding: EdgeInsets.symmetric(horizontal: dense ? 8 : 12, vertical: dense ? 3 : 5),
      decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(999)),
      child: Text(
        interest.name,
        style: TextStyle(color: fg, fontWeight: FontWeight.w600, fontSize: dense ? 12 : 13.5),
      ),
    );
  }
}

// Up to [max] pills, then "+2"
class InterestPills extends StatelessWidget {
  const InterestPills(this.interests, {super.key, this.max = 99, this.dense = false});
  final List<Interest> interests;
  final int max;
  final bool dense;

  @override
  Widget build(BuildContext context) {
    final shown = interests.take(max).toList();
    final more = interests.length - shown.length;
    return Wrap(
      spacing: 6,
      runSpacing: 6,
      children: [
        for (final i in shown) InterestPill(i, dense: dense),
        if (more > 0)
          Container(
            padding: EdgeInsets.symmetric(horizontal: dense ? 8 : 12, vertical: dense ? 3 : 5),
            decoration: BoxDecoration(
              border: Border.all(color: Palette.line),
              borderRadius: BorderRadius.circular(999),
            ),
            child: Text(
              '+$more',
              style: TextStyle(color: Palette.muted, fontWeight: FontWeight.w600, fontSize: dense ? 12 : 13.5),
            ),
          ),
      ],
    );
  }
}

// ★ 4.5 (12) — or "No reviews yet"
class RatingLine extends StatelessWidget {
  const RatingLine({super.key, required this.average, required this.count, this.large = false});
  final double? average;
  final int count;
  final bool large;

  @override
  Widget build(BuildContext context) {
    if (average == null || count == 0) {
      return Text(
        'No reviews yet',
        style: TextStyle(color: Palette.muted, fontSize: large ? 15 : 13.5),
      );
    }
    return Semantics(
      label: 'Rated ${average!.toStringAsFixed(1)} out of 5 from $count ${count == 1 ? 'review' : 'reviews'}',
      excludeSemantics: true,
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(Icons.star_rounded, color: Palette.skin, size: large ? 22 : 18),
          const SizedBox(width: 3),
          Text(
            average!.toStringAsFixed(1),
            style: TextStyle(fontWeight: FontWeight.w700, fontSize: large ? 16 : 14),
          ),
          const SizedBox(width: 4),
          Text(
            '($count)',
            style: TextStyle(color: Palette.muted, fontSize: large ? 15 : 13.5),
          ),
        ],
      ),
    );
  }
}

class Stars extends StatelessWidget {
  const Stars(this.rating, {super.key, this.size = 18});
  final int rating;
  final double size;

  @override
  Widget build(BuildContext context) => Semantics(
    label: '$rating out of 5 stars',
    excludeSemantics: true,
    child: Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        for (var i = 1; i <= 5; i++)
          Icon(
            i <= rating ? Icons.star_rounded : Icons.star_outline_rounded,
            size: size,
            color: i <= rating ? Palette.skin : Palette.lineStrong,
          ),
      ],
    ),
  );
}

// The photo, or a quiet pineapple-gradient placeholder with the place type's initial
class PlacePhoto extends StatelessWidget {
  const PlacePhoto({super.key, required this.url, required this.name, this.radius = 0});
  final String? url;
  final String name;
  final double radius;

  @override
  Widget build(BuildContext context) {
    final placeholder = Container(
      decoration: BoxDecoration(
        gradient: LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight, colors: [Palette.leaf050, Palette.fruit100]),
      ),
      alignment: Alignment.center,
      child: Icon(Icons.landscape_outlined, color: Palette.leaf500.withValues(alpha: 0.7), size: 40),
    );

    return ClipRRect(
      borderRadius: BorderRadius.circular(radius),
      child: url == null
          ? placeholder
          : Image.network(
              url!,
              fit: BoxFit.cover,
              semanticLabel: 'Photo of $name',
              errorBuilder: (_, _, _) => placeholder,
              loadingBuilder: (context, child, progress) => progress == null ? child : placeholder,
            ),
    );
  }
}

// Featured / Hot / New, small and readable over a photo
class PlaceLabels extends StatelessWidget {
  const PlaceLabels(this.place, {super.key});
  final Place place;

  @override
  Widget build(BuildContext context) {
    final labels = [
      if (place.featured) ('Featured', Icons.star_rounded),
      if (place.hot) ('Popular', Icons.local_fire_department_rounded),
      if (place.isNew) ('New', Icons.auto_awesome_rounded),
    ];
    if (labels.isEmpty) return const SizedBox.shrink();
    return Wrap(
      spacing: 6,
      children: [
        for (final (text, icon) in labels)
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
            decoration: BoxDecoration(color: Colors.white.withValues(alpha: 0.94), borderRadius: BorderRadius.circular(999)),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(icon, size: 13, color: const Color(0xFFAC671E)), // on the white label, both modes
                const SizedBox(width: 3),
                Text(
                  text,
                  style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: Palette.onBright),
                ),
              ],
            ),
          ),
      ],
    );
  }
}

// THE PLACE CARD used in every list. [extra] goes under the details
// (the recommendation reasons, an owner's status...).
class PlaceCard extends StatelessWidget {
  const PlaceCard({super.key, required this.place, required this.onTap, this.extra, this.trailing, this.showRating = true});
  final Place place;
  final VoidCallback onTap;
  final Widget? extra;
  final Widget? trailing; // top-right of the details (e.g. a status badge)
  final bool showRating; // false for places that aren't live (no reviews possible)

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            AspectRatio(
              aspectRatio: 16 / 9,
              child: Stack(
                fit: StackFit.expand,
                children: [
                  PlacePhoto(url: place.coverImage, name: place.name),
                  Positioned(left: 10, top: 10, right: 10, child: PlaceLabels(place)),
                ],
              ),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(Space.s4, Space.s3, Space.s4, Space.s4),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  // The type and the badge share a line, so the name gets the full width
                  Row(
                    crossAxisAlignment: CrossAxisAlignment.center,
                    children: [
                      Expanded(
                        child: place.category == null
                            ? const SizedBox.shrink()
                            : Text(
                                place.category!.name.toUpperCase(),
                                style: theme.textTheme.labelSmall?.copyWith(color: Palette.skinText),
                              ),
                      ),
                      if (trailing != null) ...[const SizedBox(width: Space.s2), trailing!],
                    ],
                  ),
                  SizedBox(height: trailing != null ? Space.s1 : 2),
                  Text(place.name, style: theme.textTheme.titleLarge, maxLines: 2, overflow: TextOverflow.ellipsis),
                  if (showRating || place.price != null) const SizedBox(height: Space.s2),
                  Row(
                    children: [
                      if (showRating) RatingLine(average: place.ratingAverage, count: place.ratingCount),
                      if (place.price != null) ...[
                        if (showRating) const _Dot(),
                        Text(
                          place.price!.symbol,
                          style: TextStyle(fontWeight: FontWeight.w600, color: Palette.ink),
                        ),
                      ],
                    ],
                  ),
                  if (place.interests.isNotEmpty) ...[
                    const SizedBox(height: Space.s3),
                    InterestPills(place.interests, max: 3, dense: true),
                  ],
                  if (extra != null) ...[const SizedBox(height: Space.s3), extra!],
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _Dot extends StatelessWidget {
  const _Dot();

  @override
  Widget build(BuildContext context) => Padding(
    padding: EdgeInsets.symmetric(horizontal: 8),
    child: Text(
      '·',
      style: TextStyle(color: Palette.muted, fontWeight: FontWeight.w700),
    ),
  );
}
