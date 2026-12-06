<?php

namespace App\Services;

use App\Models\Destination;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

// FOOD NEAR A PLACE, for the pop-up banner on a place's page:
//
//   near()          on a place you don't go to for food (a landmark, a spring...):
//                   "Hungry?" the food spots within a short ride, nearest first.
//   alternatives()  on a food place: other food nearby that fits the visitor's
//                   preferences (budget, distance limit, favorite types, things
//                   they enjoy). No preferences, or nothing fits: the nearest food.
//
// A food spot is a place of a food type (FOOD_TYPES) or one tagged with the
// "Food" experience. The names are matched as the admins wrote them; renaming
// those types or that experience means changing them here too.
class NearbyFood
{
    public const FOOD_TYPES = ['Restaurant', 'Café'];

    public const FOOD_INTEREST = 'Food';

    // About a short tricycle ride in Calauan
    public const RADIUS_KM = 3.0;

    public const LIMIT = 8;

    public function isFood(Destination $place): bool
    {
        $place->loadMissing(['category', 'interests']);

        return in_array($place->category?->name, self::FOOD_TYPES, true)
            || $place->interests->contains('name', self::FOOD_INTEREST);
    }

    /**
     * Food near a place that isn't for food (empty for a food place).
     *
     * @return Collection<int, Destination> each with ->distance_km and ->open_now
     */
    public function near(Destination $place): Collection
    {
        if ($this->isFood($place)) {
            return collect();
        }

        return $this->foodAround($place, self::RADIUS_KM)->take(self::LIMIT)->values();
    }

    /**
     * Other food near a food place, picked for this visitor.
     * matched = true: every place fits their budget and distance limit, the ones
     * of their favorite types or sharing what they enjoy first, each with
     * ->match_reasons ("Café", "Family-friendly", "Fits your budget").
     * matched = false: no preferences, or nothing fits; the nearest food instead.
     *
     * radius_km = null: they chose "Any distance" (no limit, the nearest still first).
     *
     * @return array{places: Collection<int, Destination>, matched: bool, radius_km: ?float, has_preferences: bool}
     */
    public function alternatives(Destination $food, ?User $user): array
    {
        $none = ['places' => collect(), 'matched' => false, 'radius_km' => self::RADIUS_KM, 'has_preferences' => false];
        if (! $this->isFood($food)) {
            return $none;
        }

        $preference = $user?->role === 'user' ? $user->preference : null;

        if ($preference) {
            // "Any distance" means no limit
            $radius = $preference->max_distance_km !== null ? (float) $preference->max_distance_km : null;
            $budget = $preference->max_price_level;
            $typeIds = $user->preferredCategories->pluck('id');
            // "Food" itself says nothing here: every food spot has it
            $enjoys = $user->preferredInterests->where('name', '!=', self::FOOD_INTEREST)->pluck('name', 'id');

            $fits = $this->foodAround($food, $radius)
                // Unknown prices stay in: they might fit
                ->filter(fn (Destination $place) => $budget === null || $place->price_level === null || $place->price_level <= $budget)
                ->each(function (Destination $place) use ($typeIds, $enjoys, $budget) {
                    $sameType = $place->category && $typeIds->contains($place->category->id);
                    $shared = $place->interests->whereIn('id', $enjoys->keys())->pluck('name');

                    $place->match_score = ($sameType ? 2 : 0) + $shared->count();
                    $place->match_reasons = collect()
                        ->when($sameType, fn ($reasons) => $reasons->push($place->category->name))
                        ->merge($shared->take(2))
                        ->when($budget !== null && $place->price_level !== null, fn ($reasons) => $reasons->push('Fits your budget'))
                        ->all();
                })
                // Best match first; the same match, the nearest first
                ->sortBy([['match_score', 'desc'], ['distance_km', 'asc']])
                ->take(self::LIMIT)
                ->values();

            if ($fits->isNotEmpty()) {
                return ['places' => $fits, 'matched' => true, 'radius_km' => $radius, 'has_preferences' => true];
            }
        }

        return [
            'places' => $this->foodAround($food, self::RADIUS_KM)->take(self::LIMIT)->values(),
            'matched' => false,
            'radius_km' => self::RADIUS_KM,
            'has_preferences' => $preference !== null,
        ];
    }

    // The live food spots within $radiusKm of a place (null = any distance; not the place itself), nearest first
    private function foodAround(Destination $place, ?float $radiusKm): Collection
    {
        if ($place->latitude === null || $place->longitude === null) {
            return collect();
        }

        $lat = (float) $place->latitude;
        $lng = (float) $place->longitude;

        // Calauan has a few dozen places, so the distance is worked out here
        // rather than in SQL (the same formula as the recommendations)
        return Destination::approved()
            ->whereKeyNot($place->id)
            ->where(fn (Builder $query) => $query
                ->whereHas('category', fn (Builder $q) => $q->whereIn('name', self::FOOD_TYPES))
                ->orWhereHas('interests', fn (Builder $q) => $q->where('name', self::FOOD_INTEREST)))
            ->with(['category', 'primaryImage', 'hours', 'interests'])
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->get()
            ->each(function (Destination $food) use ($lat, $lng) {
                $food->distance_km = RecommendationService::distanceKm($lat, $lng, (float) $food->latitude, (float) $food->longitude);
                $food->open_now = $food->isOpenAt();
            })
            ->filter(fn (Destination $food) => $radiusKm === null || $food->distance_km <= $radiusKm)
            ->sortBy('distance_km')
            ->values();
    }
}
