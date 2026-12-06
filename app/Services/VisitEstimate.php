<?php

namespace App\Services;

use App\Models\Destination;

// HOW MUCH A VISIT COSTS AND HOW LONG IT TAKES, for the trip planner.
// What the owner or admin entered comes first (spend_min / spend_max /
// visit_minutes); anything missing is guessed from the place's type and price
// level, and marked as a guess so the planner can say "about".
//
// The defaults are per person, in pesos. They're rough on purpose: a starting
// point until each place fills in its own numbers.
final class VisitEstimate
{
    // Type name => usual visit in minutes
    public const MINUTES = [
        'Restaurant' => 60,
        'Café' => 30,
        'Landmark' => 30,
        'Religious' => 30,
        'Tourist Spot' => 120,
        'Recreation' => 120,
        'Resort' => 240,
    ];

    public const DEFAULT_MINUTES = 60;

    // Type name => [price level => [from, up to]] ('' = price level not set)
    public const SPEND = [
        'Restaurant' => [0 => [0, 0], 1 => [100, 250], 2 => [250, 500], 3 => [500, 1000], '' => [150, 350]],
        'Café' => [0 => [0, 0], 1 => [80, 180], 2 => [180, 350], 3 => [350, 600], '' => [120, 250]],
        'Landmark' => ['' => [0, 0]],
        'Religious' => ['' => [0, 0]],
        'Resort' => [1 => [100, 300], 2 => [300, 800], 3 => [800, 2000], '' => [200, 600]],
    ];

    // Any other type, by price level
    public const DEFAULT_SPEND = [0 => [0, 0], 1 => [50, 200], 2 => [200, 500], 3 => [500, 1000]];

    private function __construct(
        public readonly ?int $spendMin,   // null = no idea (no amounts, no price level)
        public readonly ?int $spendMax,
        public readonly int $minutes,
        public readonly bool $spendGuessed,
        public readonly bool $minutesGuessed,
    ) {}

    public static function for(Destination $place): self
    {
        $place->loadMissing('category');
        $type = $place->category?->name;

        // Entered by the place: one amount alone counts for both ends
        if ($place->spend_min !== null || $place->spend_max !== null) {
            $min = $place->spend_min ?? $place->spend_max;
            $max = $place->spend_max ?? $place->spend_min;
            $spendGuessed = false;
        } else {
            // This type at this level; else any type at this level (a landmark with an
            // entrance fee); else this type with no level set (a church: free)
            $level = $place->price_level;
            $byType = self::SPEND[$type] ?? [];
            [$min, $max] = ($level !== null ? ($byType[$level] ?? self::DEFAULT_SPEND[$level] ?? null) : null)
                ?? $byType[''] ?? [null, null];
            $spendGuessed = true;
        }

        $minutes = $place->visit_minutes ?? self::MINUTES[$type] ?? self::DEFAULT_MINUTES;

        return new self($min, $max, $minutes, $spendGuessed, $place->visit_minutes === null);
    }

    // The middle of the range, to add up a plan's cost (null = unknown)
    public function spendTypical(): ?int
    {
        return $this->spendMin === null ? null : (int) round(($this->spendMin + $this->spendMax) / 2);
    }

    // "₱150–300", "Free", "₱200", or null; with "about" when guessed
    public function spendLabel(): ?string
    {
        $label = Destination::formatSpend($this->spendMin, $this->spendMax);

        return $label !== null && $this->spendGuessed && $label !== 'Free' ? 'about ' . $label : $label;
    }

    public function minutesLabel(): string
    {
        return ($this->minutesGuessed ? 'about ' : '') . Destination::formatMinutes($this->minutes);
    }
}
