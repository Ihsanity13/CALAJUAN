<?php

namespace App\Services;

use App\Models\Destination;
use App\Models\User;
use Illuminate\Support\Collection;

// RECOMMENDATIONS: places that fit a visitor's preferences, best first.
//
// STEP 1, FILTER. A place is only considered if it:
//   - is approved,
//   - has at least one of the visitor's interests,
//   - fits their budget (places with no price listed are kept, but ranked a little lower),
//   - is within their distance limit (only when we know where they are).
//
// STEP 2, SCORE. Each remaining place gets a score from 0 to 100:
//   interests  45%  how many of the visitor's interests it has
//   closeness  25%  nearer = higher (skipped when we don't know where they are)
//   rating     20%  its average review (places with no reviews count as 3 out of 5)
//   place type 10%  one of their preferred types (skipped if they didn't pick any)
// A skipped factor's weight is shared out among the others, so every score
// still runs from 0 to 100. Places with no price listed lose 10%.
//
// STEP 3, RANK. Highest score first; ties go to the better rating, then the name.
class RecommendationService
{
    public const WEIGHTS = [
        'interests' => 45,
        'closeness' => 25,
        'rating' => 20,
        'type' => 10,
    ];

    // Unreviewed places count as this rating (out of 5): middle of the road,
    // so new places aren't buried, but they don't beat well-reviewed ones either
    public const NEUTRAL_RATING = 3.0;

    // With no distance limit ("Any distance"), closeness falls to 0 at this distance
    public const CLOSENESS_RANGE_KM = 10;

    // A place with no price listed keeps this share of its score
    public const UNKNOWN_PRICE_FACTOR = 0.9;

    /**
     * The top places for this visitor. Empty if they haven't set preferences.
     * $latitude / $longitude: where the visitor is now (from the browser), or null.
     *
     * @return Collection<int, Recommendation>
     */
    public function for(User $user, ?float $latitude = null, ?float $longitude = null, int $limit = 6): Collection
    {
        $user->loadMissing(['preference', 'preferredInterests', 'preferredCategories']);
        $preference = $user->preference;

        if ($preference === null || $user->preferredInterests->isEmpty()) {
            return collect();
        }

        $interestIds = $user->preferredInterests->pluck('id')->all();
        $typeIds = $user->preferredCategories->pluck('id')->all();
        $budget = $preference->max_price_level;
        $knowsLocation = $latitude !== null && $longitude !== null;

        // ---- STEP 1: FILTER (interests and budget in the database query) ----
        $candidates = Destination::with(['category', 'primaryImage', 'interests'])
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->approved()
            ->withAnyInterest($interestIds)
            ->withinBudget($budget, includeUnpriced: true)
            ->get();

        return $candidates
            ->map(function (Destination $place) use ($interestIds, $typeIds, $budget, $knowsLocation, $latitude, $longitude, $preference) {
                $distance = $knowsLocation
                    ? self::distanceKm($latitude, $longitude, (float) $place->latitude, (float) $place->longitude)
                    : null;

                // ---- STEP 1 (continued): the distance limit ----
                if ($distance !== null && $preference->max_distance_km !== null && $distance > $preference->max_distance_km) {
                    return null;
                }

                $matched = $place->interests->whereIn('id', $interestIds)->values();
                $priceUnknown = $budget !== null && $place->price_level === null;

                // ---- STEP 2: SCORE each factor from 0 to 1 (null = skipped) ----
                $factors = [
                    'interests' => $matched->count() / count($interestIds),
                    'closeness' => $distance === null ? null
                        : max(0, 1 - $distance / ($preference->max_distance_km ?? self::CLOSENESS_RANGE_KM)),
                    'rating' => ($place->reviews_avg_rating ?? self::NEUTRAL_RATING) / 5,
                    'type' => $typeIds === [] ? null : (in_array($place->category_id, $typeIds, true) ? 1 : 0),
                ];

                $score = self::weightedScore($factors) * ($priceUnknown ? self::UNKNOWN_PRICE_FACTOR : 1);

                return new Recommendation(
                    destination: $place,
                    score: (int) round($score * 100),
                    matchedInterests: $matched,
                    distanceKm: $distance,
                    matchesType: $factors['type'] === 1,
                    priceUnknown: $priceUnknown,
                );
            })
            ->filter()
            // ---- STEP 3: RANK ----
            ->sort(fn (Recommendation $a, Recommendation $b) => [$b->score, $b->destination->reviews_avg_rating ?? 0, $a->destination->name]
                <=> [$a->score, $a->destination->reviews_avg_rating ?? 0, $b->destination->name])
            ->take($limit)
            ->values();
    }

    // The weighted average of the factors that apply (0 to 1).
    // Skipped factors (null) don't count, so their weight goes to the rest.
    private static function weightedScore(array $factors): float
    {
        $total = 0;
        $weights = 0;

        foreach ($factors as $name => $value) {
            if ($value !== null) {
                $total += self::WEIGHTS[$name] * $value;
                $weights += self::WEIGHTS[$name];
            }
        }

        return $weights > 0 ? $total / $weights : 0;
    }

    // HAVERSINE FORMULA: the distance in km between two points on Earth,
    // following its curve (a straight line on a flat map would be wrong).
    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadiusKm = 6371;

        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $earthRadiusKm * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
