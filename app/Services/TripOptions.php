<?php

namespace App\Services;

use Carbon\CarbonImmutable;

// WHAT THE VISITOR ASKED THE TRIP PLANNER FOR (see TripPlanner).
final class TripOptions
{
    /**
     * @param  'build'|'pick'  $mode  build: kinds of stops ("a meal, then coffee"); pick: chosen places
     * @param  list<string>  $kinds  TripPlanner::KINDS keys, in the visitor's order (build)
     * @param  list<int>  $placeIds  Destination ids (pick)
     */
    public function __construct(
        public readonly string $mode,
        public readonly CarbonImmutable $start,
        public readonly int $minutes,          // time available
        public readonly ?int $budget,          // pesos for the whole group; null = no limit
        public readonly int $people,
        public readonly string $transport,     // TripPlanner::TRANSPORT key
        public readonly ?float $lat = null,    // where they start; null = travel to the first stop isn't counted
        public readonly ?float $lng = null,
        public readonly array $kinds = [],
        public readonly array $placeIds = [],
        public readonly bool $keepOrder = false,
    ) {}

    public function hasOrigin(): bool
    {
        return $this->lat !== null && $this->lng !== null;
    }
}
