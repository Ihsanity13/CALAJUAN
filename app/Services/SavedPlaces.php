<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Destination;
use App\Models\User;
use Illuminate\Support\Collection;

// A VISITOR'S SAVED PLACES, in two lists:
//   "want"    = Want to go (saved, not visited yet)
//   "visited" = Been there (visited_at is set)
// with search, a place-type filter and four sorts. The website's Saved page and
// the app's Saved tab both use this, so they always agree.
class SavedPlaces
{
    public const LISTS = ['want' => 'Want to go', 'visited' => 'Been there'];

    // "distance" needs the visitor's location; without it the list is sorted by "recent"
    public const SORTS = [
        'recent' => 'Recently saved',
        'name' => 'Name (A to Z)',
        'rating' => 'Top rated',
        'distance' => 'Nearest to me',
    ];

    /**
     * @param  array{list?: ?string, q?: ?string, category?: int|string|null, sort?: ?string, lat?: float|string|null, lng?: float|string|null}  $filters
     * @return Collection<int, Destination> each with ->pivot (created_at = saved, visited_at, note),
     *                                      ->reviewed_by_me, and ->distance_km when the location was given
     */
    public function list(User $user, array $filters = []): Collection
    {
        $list = $filters['list'] ?? null;
        $sort = array_key_exists($filters['sort'] ?? '', self::SORTS) ? $filters['sort'] : 'recent';
        $lat = isset($filters['lat'], $filters['lng']) ? (float) $filters['lat'] : null;
        $lng = isset($filters['lat'], $filters['lng']) ? (float) $filters['lng'] : null;

        $query = $user->favorites()
            ->approved()   // a place taken offline later simply drops out
            ->with(['category', 'primaryImage', 'interests'])
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            // Has this visitor reviewed it? (been-there places without a review offer "Rate it")
            ->withExists(['reviews as reviewed_by_me' => fn ($query) => $query->where('user_id', $user->id)])
            ->search($filters['q'] ?? null)
            ->ofType(isset($filters['category']) && $filters['category'] !== '' ? (int) $filters['category'] : null);

        match ($list) {
            'want' => $query->wherePivotNull('visited_at'),
            'visited' => $query->wherePivotNotNull('visited_at'),
            default => null,
        };

        match ($sort) {
            'name' => $query->orderBy('destinations.name'),
            // Unrated places last, then by name
            'rating' => $query->orderByRaw('reviews_avg_rating DESC NULLS LAST')->orderBy('destinations.name'),
            // "Recently": been-there places by when they were visited, the rest by when saved
            default => $list === 'visited'
                ? $query->orderByPivot('visited_at', 'desc')
                : $query->orderByPivot('created_at', 'desc'),
        };

        $places = $query->get();

        if ($lat !== null) {
            $places->each(fn (Destination $place) => $place->distance_km = round(
                RecommendationService::distanceKm($lat, $lng, (float) $place->latitude, (float) $place->longitude),
                1
            ));

            if ($sort === 'distance') {
                $places = $places->sortBy('distance_km')->values();
            }
        }

        return $places;
    }

    // How many in each list (for the tabs)
    public function counts(User $user): array
    {
        $saved = $user->favorites()->approved();

        return [
            'want' => (clone $saved)->wherePivotNull('visited_at')->count(),
            'visited' => (clone $saved)->wherePivotNotNull('visited_at')->count(),
        ];
    }

    // The place types among the saved places (for the filter: no empty choices)
    public function categories(User $user): Collection
    {
        return Category::whereIn(
            'id',
            $user->favorites()->approved()->whereNotNull('category_id')->pluck('category_id')
        )->orderBy('name')->get();
    }

    // Move a saved place between the lists, and/or change its note.
    // Only the keys given are changed. Returns false if the place isn't saved.
    public function update(User $user, Destination $place, array $changes): bool
    {
        $row = $user->favorites()->whereKey($place->id)->first()?->pivot;
        if (! $row) {
            return false;
        }

        $values = [];
        if (array_key_exists('visited', $changes)) {
            // Keep the first visit date when it's marked again
            $values['visited_at'] = $changes['visited'] ? ($row->visited_at ?? now()) : null;
        }
        if (array_key_exists('note', $changes)) {
            $note = trim((string) $changes['note']);
            $values['note'] = $note === '' ? null : $note;
        }

        if ($values) {
            $user->favorites()->updateExistingPivot($place->id, $values);
        }

        return true;
    }
}
