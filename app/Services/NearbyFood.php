<?php

namespace App\Services;

use App\Models\Destination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

// FOOD NEAR A PLACE: on the page of a place you don't go to for food (a landmark,
// a spring, a church...), the live food spots within a short ride, nearest first.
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
     * @return Collection<int, Destination> each with ->distance_km and ->open_now
     *                                      (empty for a food place itself)
     */
    public function near(Destination $place): Collection
    {
        if ($this->isFood($place) || $place->latitude === null || $place->longitude === null) {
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
            ->with(['category', 'primaryImage', 'hours'])
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->get()
            ->each(function (Destination $food) use ($lat, $lng) {
                $food->distance_km = RecommendationService::distanceKm($lat, $lng, (float) $food->latitude, (float) $food->longitude);
                $food->open_now = $food->isOpenAt();
            })
            ->filter(fn (Destination $food) => $food->distance_km <= self::RADIUS_KM)
            ->sortBy('distance_km')
            ->take(self::LIMIT)
            ->values();
    }
}
