<?php

namespace App\Models;

use App\Services\TripPlanner;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

// A SAVED TRIP PLAN (Saved > Plans): the choices made in the trip planner.
// Opening it plans again (PlannerController), with the same stops in the same
// order, so the times, hours, prices and roads are those of the day it's opened.
class TripPlan extends Model
{
    // Most plans one visitor can keep
    public const MAX_PER_USER = 50;

    protected $fillable = ['name', 'place_ids', 'starts_on', 'starts_at', 'length_minutes', 'budget', 'people', 'transport'];

    protected function casts(): array
    {
        return [
            'place_ids' => 'array',
            'starts_on' => 'immutable_date',
            'length_minutes' => 'integer',
            'budget' => 'integer',
            'people' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // The name they gave it, or "Sat 12 Dec · 3 stops"
    public function title(): string
    {
        $stops = count($this->place_ids);

        return $this->name ?: $this->starts_on->format('D j M') . ' · ' . $stops . ' ' . ($stops === 1 ? 'stop' : 'stops');
    }

    public function isPast(): bool
    {
        return $this->starts_on->lt(today(Destination::TIMEZONE));
    }

    // The day to plan for: the saved day, or if it has passed, the next one on the same weekday
    public function nextDay(): CarbonImmutable
    {
        $today = CarbonImmutable::today(Destination::TIMEZONE);
        if (! $this->isPast()) {
            return $this->starts_on;
        }

        return $today->dayOfWeek === $this->starts_on->dayOfWeek ? $today : $today->next($this->starts_on->dayOfWeek);
    }

    /**
     * The stops as places, in order. A place that's gone or no longer live is null,
     * so the list can say so.
     *
     * @param  Collection<int, Destination>|null  $places  already loaded places, keyed by id
     * @return list<array{id: int, place: ?Destination}>
     */
    public function stops(?Collection $places = null): array
    {
        $places ??= Destination::approved()->whereIn('id', $this->place_ids)->get()->keyBy('id');

        return array_map(fn ($id) => ['id' => (int) $id, 'place' => $places->get((int) $id)], $this->place_ids);
    }

    // The planner's address for this plan (the stops live today only)
    public function plannerQuery(): array
    {
        return [
            'mode' => 'pick',
            'places' => array_values(array_map('intval', $this->place_ids)),
            'keep_order' => 1,
            'date' => $this->nextDay()->toDateString(),
            'time' => $this->starts_at,
            'length' => $this->length_minutes,
            'budget' => $this->budget,
            'people' => $this->people,
            'transport' => $this->transport,
            'plan' => $this->id,
        ];
    }

    public function lengthLabel(): string
    {
        return TripPlanner::LENGTHS[$this->length_minutes] ?? Destination::formatMinutes($this->length_minutes);
    }
}
