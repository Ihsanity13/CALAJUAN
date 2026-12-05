<?php

namespace App\Services;

use App\Models\Destination;
use App\Models\Interest;
use Illuminate\Support\Collection;

// ONE RECOMMENDED PLACE: the place, its score, and the reasons it was picked
// (so the card can say "Matches Nature, Food · 1.2 km away").
// "readonly": once made, it can't be changed.
final readonly class Recommendation
{
    /**
     * @param  Collection<int, Interest>  $matchedInterests  the visitor's interests this place has
     */
    public function __construct(
        public Destination $destination,
        public int $score,                  // 0 to 100; decides the order (not shown to visitors)
        public Collection $matchedInterests,
        public ?float $distanceKm,          // null when we don't know where the visitor is
        public bool $matchesType,           // one of the visitor's preferred place types
        public bool $priceUnknown,          // the visitor has a budget but this place has no price listed
    ) {}
}
