<?php

namespace App\Services;

use App\Models\Destination;
use App\Models\DestinationHour;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

// THE TRIP PLANNER: fits stops into the time and budget a visitor has.
//
//   build  "A meal, then coffee, then sightseeing": picks a place for each kind of
//          stop, in that order, choosing the mix that fits best (open when they
//          arrive, within the time and budget), then their preferences and ratings.
//   pick   "These places": puts them in the order with the least travel that still
//          fits (or keeps the visitor's order), and checks the same things.
//
// Each stop gets an arrival and leaving time, its cost for the whole group and
// any problem (closed when they get there, closes before they leave). When the
// plan doesn't fit, it suggests swaps and stops to skip.
//
// Travel is estimated from the straight-line distance (no map service calls):
// roads aren't straight, so it's stretched by ROAD_FACTOR, then divided by a
// usual speed. Visit lengths and costs come from VisitEstimate.
final class TripPlanner
{
    public function __construct(private readonly RouteService $routes) {}

    // Estimated rides are multiplied by this: how much slower (or faster) the real
    // roads of this trip were than the estimate, so swaps are judged like the plan
    private float $travelScale = 1.0;

    // Kinds of stops for "Build it for me". Place types as the admins named them.
    public const KINDS = [
        'meal' => ['label' => 'A meal', 'hint' => 'Restaurants', 'icon' => 'utensils', 'types' => ['Restaurant']],
        'cafe' => ['label' => 'Coffee or a snack', 'hint' => 'Cafés', 'icon' => 'coffee', 'types' => ['Café']],
        'sights' => ['label' => 'Sightseeing', 'hint' => 'Landmarks, churches, tourist spots', 'icon' => 'camera', 'types' => ['Landmark', 'Religious', 'Tourist Spot']],
        'outdoors' => ['label' => 'Swim or play', 'hint' => 'Springs, resorts, recreation', 'icon' => 'sun', 'types' => ['Tourist Spot', 'Resort', 'Recreation']],
    ];

    // Ways of getting around. kmh: usual speed in town; wait: minutes to find a ride.
    // A regular tricycle ride is shared and paid per person; a "special" ride is
    // the whole tricycle for your group.
    public const TRANSPORT = [
        'tricycle' => ['label' => 'Tricycle', 'hint' => '₱15 a person for each ride', 'icon' => 'tricycle', 'kmh' => 20, 'wait' => 5],
        'special' => ['label' => 'Special ride', 'hint' => '₱60 a tricycle for each ride, just your group', 'icon' => 'tricycle', 'kmh' => 20, 'wait' => 5],
        'car' => ['label' => 'Own car', 'hint' => 'Fuel and parking not counted', 'icon' => 'car', 'kmh' => 30, 'wait' => 0],
        'walk' => ['label' => 'Walking', 'hint' => 'Free, but slow for far places', 'icon' => 'walk', 'kmh' => 4.5, 'wait' => 0],
    ];

    // How long they have
    public const LENGTHS = [
        60 => '1 hour', 90 => '1½ hours', 120 => '2 hours', 180 => '3 hours',
        240 => '4 hours', 360 => '6 hours', 480 => '8 hours', 600 => '10 hours',
    ];

    public const MAX_STOPS = 5;

    // Roads are about a third longer than a straight line
    public const ROAD_FACTOR = 1.3;

    // Tricycle fares in Calauan, the same for any ride in town:
    // a regular ride per person, a special ride per tricycle (up to 4 riders each).
    public const FARE_REGULAR = 15;

    public const FARE_SPECIAL = 60;

    public const RIDERS_PER_TRICYCLE = 4;

    // A plan waits for a place to open if it opens within this many minutes
    public const MAX_WAIT = 45;

    // Places tried per stop when building (6 per stop, 5 stops = 7,776 mixes at most)
    private const CANDIDATES = 6;

    private Collection $places;

    /** @var array<int, VisitEstimate> */
    private array $estimates = [];

    /** @var array<int, int> place id => how well it fits the visitor's preferences */
    private array $liking = [];

    // Accommodation isn't a stop on an outing
    private const NOT_A_STOP = ['Accommodation'];

    /**
     * The places a visitor can choose from in "I already know where", by type.
     *
     * @return Collection<string, Collection<int, Destination>>
     */
    public static function choosablePlaces(): Collection
    {
        return Destination::approved()
            ->with('category')
            ->orderBy('name')
            ->get(['id', 'name', 'category_id'])
            ->groupBy(fn (Destination $place) => $place->category?->name ?? 'Other')
            ->sortKeys();
    }

    /**
     * @return array{
     *     stops: list<array<string, mixed>>, missing: list<string>, start: CarbonImmutable, end: CarbonImmutable,
     *     used_minutes: int, over_time: int, travel_minutes: int, fares: int,
     *     cost_min: int, cost_max: int, cost_typical: int, cost_unknown: bool, over_budget: int, might_go_over: bool,
     *     problems: int, skips: list<array<string, mixed>>, kinds: ?list<string>
     * }|null  null: nothing to plan (no places found)
     */
    public function plan(TripOptions $options, ?User $user = null, bool $roads = true): ?array
    {
        $this->load($user);
        $this->travelScale = 1.0;

        if ($options->mode === 'build') {
            [$places, $kinds, $missing] = $this->build($options);
        } else {
            $places = $this->bestOrder($this->chosen($options), $options);
            $kinds = null;
            $missing = [];
        }

        if ($places === []) {
            return null;
        }

        // The places and order were chosen with quick estimates; now the real roads.
        // One TomTom request for the whole trip. Without it (no key, TomTom down,
        // too many plans), the estimates stay.
        $estimated = $this->simulate($places, $options);
        $road = $roads ? $this->roadLegs($places, $options) : null;
        $plan = $road ? $this->simulate($places, $options, $road['legs']) : $estimated;
        if ($road && $estimated['travel_minutes'] > 0) {
            $this->travelScale = max(0.5, min(3.0, $plan['travel_minutes'] / $estimated['travel_minutes']));
            $estimated = $this->simulate($places, $options);
        }
        $plan['road'] = $road ? ['points' => $road['points'], 'traffic_delay_minutes' => $road['traffic_delay_minutes']] : null;
        $plan['missing'] = $missing;
        $plan['kinds'] = $kinds;

        // Swaps are worked out with the estimates (it would take a request each),
        // compared with this plan estimated the same way
        if ($plan['problems'] > 0) {
            $this->suggest($plan, $estimated, $places, $kinds, $options);
        }

        return $plan;
    }

    /**
     * The ride to each stop by road, from TomTom, keyed by stop number (no ride to
     * the first stop without a starting point). null: no road route.
     *
     * @return array{legs: array<int, array{km: float, minutes: int, fare: int}>, points: list<array{0: float, 1: float}>, traffic_delay_minutes: int}|null
     */
    private function roadLegs(array $places, TripOptions $options): ?array
    {
        $stops = array_map(fn (Destination $p) => [(float) $p->latitude, (float) $p->longitude], $places);
        if ($options->hasOrigin()) {
            array_unshift($stops, [$options->lat, $options->lng]);
        }
        if (count($stops) < 2) {
            return null;
        }

        $route = $this->routes->trip($stops, $options->transport === 'walk' ? 'walk' : 'car', $options->start);
        $firstStop = $options->hasOrigin() ? 0 : 1;
        if (! $route['ok'] || count($route['legs']) !== count($stops) - 1) {
            return null;
        }

        $legs = [];
        foreach ($route['legs'] as $i => $leg) {
            $legs[$i + $firstStop] = $this->rideFor($leg['distance_m'] / 1000, $leg['duration_s'] / 60, $options);
        }

        return [
            'legs' => $legs,
            'points' => $route['points'],
            'traffic_delay_minutes' => (int) round(array_sum(array_column($route['legs'], 'traffic_delay_s')) / 60),
        ];
    }

    // ---- Choosing places ----

    private function load(?User $user): void
    {
        $this->places = Destination::approved()
            ->with(['category', 'interests', 'hours', 'primaryImage'])
            ->withAvg('reviews', 'rating')
            ->get()
            ->keyBy('id');

        $this->estimates = $this->places->map(fn (Destination $place) => VisitEstimate::for($place))->all();

        // Their favorite types count double, each thing they enjoy once
        $types = $user?->role === 'user' && $user->preference ? $user->preferredCategories->pluck('id') : collect();
        $enjoys = $user?->role === 'user' && $user->preference ? $user->preferredInterests->pluck('id') : collect();
        $this->liking = $this->places->map(fn (Destination $place) => ($types->contains($place->category_id) ? 2 : 0)
            + $place->interests->whereIn('id', $enjoys)->count())->all();
    }

    /** @return list<Destination> the places they chose that are live, in their order */
    private function chosen(TripOptions $options): array
    {
        return collect($options->placeIds)
            ->unique()
            ->map(fn (int $id) => $this->places->get($id))
            ->filter()
            ->take(self::MAX_STOPS)
            ->values()
            ->all();
    }

    /** @return Collection<int, Destination> the places that can be a stop of this kind, best liked and rated first */
    private function ofKind(string $kind): Collection
    {
        $types = self::KINDS[$kind]['types'];

        return $this->places
            ->filter(fn (Destination $place) => in_array($place->category?->name, $types, true)
                // A meal can also be at a place tagged "Food" (a market, a floating restaurant)
                || ($kind === 'meal' && ! in_array($place->category?->name, ['Café', ...self::NOT_A_STOP], true)
                    && $place->interests->contains('name', NearbyFood::FOOD_INTEREST)))
            ->sortBy([
                fn ($a, $b) => $this->liking[$b->id] <=> $this->liking[$a->id],
                fn ($a, $b) => ($b->reviews_avg_rating ?? 0) <=> ($a->reviews_avg_rating ?? 0),
            ])
            ->values();
    }

    /** @return array{0: list<Destination>, 1: list<string>, 2: list<string>} places, their kinds, kinds with no place */
    private function build(TripOptions $options): array
    {
        $slots = [];
        $missing = [];
        foreach (array_slice($options->kinds, 0, self::MAX_STOPS) as $kind) {
            $candidates = $this->ofKind($kind)->take(self::CANDIDATES)->all();
            if ($candidates === []) {
                $missing[] = self::KINDS[$kind]['label'];
            } else {
                $slots[] = ['kind' => $kind, 'places' => $candidates];
            }
        }

        // Every mix of one place per stop (no place twice); the best one wins
        $best = null;
        $bestKey = null;
        $walk = function (int $i, array $picked) use (&$walk, &$best, &$bestKey, $slots, $options) {
            if ($i === count($slots)) {
                $plan = $this->simulate($picked, $options);
                $key = [
                    $plan['problems'], $plan['over_budget'], $plan['over_time'],
                    -array_sum(array_map(fn (Destination $p) => $this->liking[$p->id], $picked)),
                    -array_sum(array_map(fn (Destination $p) => $p->reviews_avg_rating ?? 0, $picked)),
                    $plan['travel_minutes'],
                ];
                if ($bestKey === null || $key < $bestKey) {
                    [$best, $bestKey] = [$picked, $key];
                }

                return;
            }
            foreach ($slots[$i]['places'] as $place) {
                if (! in_array($place, $picked, true)) {
                    $walk($i + 1, [...$picked, $place]);
                }
            }
        };
        $walk(0, []);

        $kinds = array_column($slots, 'kind');

        // More stops of a kind than places of it: fill what can be filled
        if ($best === null && $slots !== []) {
            [$best, $kinds] = [[], []];
            foreach ($slots as $slot) {
                $free = array_values(array_filter($slot['places'], fn ($p) => ! in_array($p, $best, true)));
                if ($free === []) {
                    $missing[] = self::KINDS[$slot['kind']]['label'];
                } else {
                    $best[] = $free[0];
                    $kinds[] = $slot['kind'];
                }
            }
        }

        return [$best ?? [], $kinds, $missing];
    }

    /**
     * Their places in the order that fits best with the least travel (at most 5! = 120 orders),
     * or as they are when they asked to keep their order.
     *
     * @param  list<Destination>  $places
     * @return list<Destination>
     */
    private function bestOrder(array $places, TripOptions $options): array
    {
        if ($options->keepOrder || count($places) < 2) {
            return $places;
        }

        $best = $places;
        $bestKey = null;
        foreach (self::orders($places) as $order) {
            $plan = $this->simulate($order, $options);
            $key = [$plan['problems'], $plan['over_time'], $plan['travel_minutes']];
            if ($bestKey === null || $key < $bestKey) {
                [$best, $bestKey] = [$order, $key];
            }
        }

        return $best;
    }

    /** Every order of a short list */
    private static function orders(array $items): \Generator
    {
        if (count($items) <= 1) {
            yield $items;

            return;
        }
        foreach ($items as $i => $item) {
            $rest = $items;
            unset($rest[$i]);
            foreach (self::orders(array_values($rest)) as $order) {
                yield [$item, ...$order];
            }
        }
    }

    // ---- Timing and costs ----

    /** The trip, stop by stop, with its totals. See plan() for the shape. */
    private function simulate(array $places, TripOptions $options, ?array $roadLegs = null): array
    {
        $time = $options->start;
        $from = $options->hasOrigin() ? [$options->lat, $options->lng] : null;
        $stops = [];
        $travel = 0;
        $fares = 0;
        [$costMin, $costMax, $costTypical, $unknown] = [0, 0, 0, false];

        foreach ($places as $n => $place) {
            $leg = $from ? ($roadLegs[$n] ?? $this->leg($from, $place, $options)) : null;
            if ($leg) {
                $time = $time->addMinutes($leg['minutes']);
                $travel += $leg['minutes'];
                $fares += $leg['fare'];
            }

            // Closed when they get there: wait if it opens soon
            $arrive = $time;
            $wait = 0;
            $openNow = $place->isOpenAt($arrive);
            $status = $openNow === null ? 'unknown' : ($openNow ? 'open' : 'closed');
            $opensAt = null;
            if ($status === 'closed') {
                $opensAt = $this->opensLater($place, $arrive);
                if ($opensAt && $arrive->diffInMinutes($opensAt) <= self::MAX_WAIT) {
                    $wait = (int) $arrive->diffInMinutes($opensAt);
                    $time = $opensAt;
                    $status = 'waits';
                }
            }

            $estimate = $this->estimates[$place->id];
            $leave = $time->addMinutes($estimate->minutes);
            $closesAt = in_array($status, ['open', 'waits'], true) ? $this->closesAt($place, $time) : null;
            $closesEarly = $closesAt !== null && $closesAt < $leave;

            $cost = $estimate->spendMin === null ? null : [
                'min' => $estimate->spendMin * $options->people,
                'max' => $estimate->spendMax * $options->people,
                'typical' => $estimate->spendTypical() * $options->people,
            ];
            if ($cost) {
                $costMin += $cost['min'];
                $costMax += $cost['max'];
                $costTypical += $cost['typical'];
            } else {
                $unknown = true;
            }

            $stops[] = [
                'place' => $place,
                'estimate' => $estimate,
                'leg' => $leg,
                'arrive' => $arrive,
                'wait' => $wait,
                'start' => $time,
                'leave' => $leave,
                'status' => $status,          // open, waits (opens soon), closed, unknown (hours not listed)
                'opens_at' => $opensAt,       // when closed: the next opening today, if any
                'closes_at' => $closesAt,
                'closes_early' => $closesEarly,
                'cost' => $cost,              // whole group; null = unknown
                'liked' => ($this->liking[$place->id] ?? 0) > 0,
                'swaps' => [],
            ];

            $time = $leave;
            $from = [(float) $place->latitude, (float) $place->longitude];
        }

        $used = (int) $options->start->diffInMinutes($time);
        $costMin += $fares;
        $costMax += $fares;
        $costTypical += $fares;
        $overTime = max(0, $used - $options->minutes);
        $overBudget = $options->budget === null ? 0 : max(0, $costTypical - $options->budget);

        $problems = count(array_filter($stops, fn ($stop) => $stop['status'] === 'closed' || $stop['closes_early']))
            + ($overTime > 0 ? 1 : 0)
            + ($overBudget > 0 ? 1 : 0);

        return [
            'stops' => $stops,
            'start' => $options->start,
            'end' => $time,
            'used_minutes' => $used,
            'over_time' => $overTime,
            'travel_minutes' => $travel,
            'fares' => $fares,
            'cost_min' => $costMin,
            'cost_max' => $costMax,
            'cost_typical' => $costTypical,
            'cost_unknown' => $unknown,
            'over_budget' => $overBudget,
            // Fits on the usual spend, but not if everyone spends the most
            'might_go_over' => $options->budget !== null && $overBudget === 0 && $costMax > $options->budget,
            'problems' => $problems,
            'skips' => [],
        ];
    }

    /** @return array{km: float, minutes: int, fare: int} the ride from a point to a place */
    // An estimated ride: the straight line, stretched for the roads
    private function leg(array $from, Destination $place, TripOptions $options): array
    {
        $km = RecommendationService::distanceKm($from[0], $from[1], (float) $place->latitude, (float) $place->longitude) * self::ROAD_FACTOR;

        return $this->rideFor($km, null, $options);
    }

    // Regular and special rides are both tricycles: same pace, same wait
    public static function isTricycle(string $transport): bool
    {
        return $transport === 'tricycle' || $transport === 'special';
    }

    /**
     * A ride of $km. $roadMinutes: TomTom's time by car or on foot (null = estimate it).
     * A tricycle is slower than a car: TomTom's car time, or the tricycle's usual
     * speed if that's slower, plus the wait for one.
     *
     * @return array{km: float, minutes: int, fare: int}
     */
    private function rideFor(float $km, ?float $roadMinutes, TripOptions $options): array
    {
        $transport = self::TRANSPORT[$options->transport];

        // Next door: just walk over, whatever the transport
        if ($km < 0.2) {
            return ['km' => round($km, 1), 'minutes' => max(1, (int) ceil($km / 4.5 * 60)), 'fare' => 0];
        }

        $usual = $km / $transport['kmh'] * 60;
        $minutes = match (true) {
            $roadMinutes === null => $usual * $this->travelScale,
            self::isTricycle($options->transport) => max($roadMinutes, $usual),
            default => $roadMinutes,
        };

        $fare = match ($options->transport) {
            'tricycle' => $options->people * self::FARE_REGULAR,
            'special' => (int) ceil($options->people / self::RIDERS_PER_TRICYCLE) * self::FARE_SPECIAL,
            default => 0,
        };

        return [
            'km' => round($km, 1),
            'minutes' => (int) ceil($minutes) + $transport['wait'],
            'fare' => $fare,
        ];
    }

    // The next time it opens later the same day (null: not again today)
    private function opensLater(Destination $place, CarbonImmutable $at): ?CarbonImmutable
    {
        $time = $place->hours
            ->filter(fn (DestinationHour $hour) => $hour->day === $at->dayOfWeek && ! $hour->isAllDay() && $hour->opensAt() > $at->format('H:i'))
            ->map(fn (DestinationHour $hour) => $hour->opensAt())
            ->sort()
            ->first();

        return $time ? $at->setTimeFromTimeString($time) : null;
    }

    // When it closes, while it's open at $at (null: open all day)
    private function closesAt(Destination $place, CarbonImmutable $at): ?CarbonImmutable
    {
        $yesterday = $at->subDay()->dayOfWeek;
        foreach ($place->hours as $hour) {
            if (! in_array($hour->day, [$at->dayOfWeek, $yesterday], true) || ! $hour->covers($at)) {
                continue;
            }
            if ($hour->isAllDay()) {
                return null;
            }
            $closes = $at->setTimeFromTimeString($hour->closesAt());

            // Opened today and closes after midnight
            return $hour->day === $at->dayOfWeek && $hour->isOvernight() ? $closes->addDay() : $closes;
        }

        return null;
    }

    // ---- When it doesn't fit ----

    /**
     * Fills in each stop's 'swaps' (other places of the same kind that make the plan fit
     * better) and the plan's 'skips' (stops to leave out when it's over the time or budget).
     */
    private function suggest(array &$plan, array $estimated, array $places, ?array $kinds, TripOptions $options): void
    {
        $current = $this->rank($estimated);
        $inPlan = array_map(fn (Destination $p) => $p->id, $places);

        foreach ($places as $i => $place) {
            $stop = $plan['stops'][$i];
            $ownProblem = $stop['status'] === 'closed' || $stop['closes_early'];
            if (! $ownProblem && $plan['over_budget'] === 0 && $plan['over_time'] === 0) {
                continue;
            }

            // Same kind of stop (build), or the same type of place (pick)
            $pool = $kinds !== null
                ? $this->ofKind($kinds[$i])
                : $this->places->where('category_id', $place->category_id)->values();

            $better = [];
            foreach ($pool as $other) {
                if (in_array($other->id, $inPlan, true)) {
                    continue;
                }
                $swapped = $places;
                $swapped[$i] = $other;
                $result = $this->simulate($swapped, $options);
                if ($this->rank($result) < $current) {
                    $better[] = ['place' => $other, 'result' => $result, 'swapped' => $swapped];
                }
            }

            usort($better, fn ($a, $b) => $this->rank($a['result']) <=> $this->rank($b['result']));
            $plan['stops'][$i]['swaps'] = array_map(fn ($swap) => [
                'place' => $swap['place'],
                'place_ids' => array_map(fn (Destination $p) => $p->id, $swap['swapped']),
                'why' => $this->why($estimated, $swap['result'], $i),
            ], array_slice($better, 0, 2));
        }

        // Over the time or budget: which stop to leave out
        if (($plan['over_time'] > 0 || $plan['over_budget'] > 0) && count($places) > 1) {
            $skips = [];
            foreach ($places as $i => $place) {
                $without = $places;
                unset($without[$i]);
                $without = array_values($without);
                $result = $this->simulate($without, $options);
                if ($this->rank($result) < $current) {
                    $skips[] = [
                        'place' => $place,
                        'place_ids' => array_map(fn (Destination $p) => $p->id, $without),
                        'kinds' => $kinds === null ? null : array_values(array_diff_key($kinds, [$i => true])),
                        'saves_minutes' => $estimated['used_minutes'] - $result['used_minutes'],
                        'saves_pesos' => $estimated['cost_typical'] - $result['cost_typical'],
                        'rank' => [...$this->rank($result), ($this->liking[$place->id] ?? 0)],
                    ];
                }
            }
            usort($skips, fn ($a, $b) => $a['rank'] <=> $b['rank']);
            $plan['skips'] = array_slice($skips, 0, 2);
        }
    }

    // Lower is better: fewer problems, then less over the budget and time
    private function rank(array $plan): array
    {
        return [$plan['problems'], $plan['over_budget'], $plan['over_time']];
    }

    /** @return list<string> what a swap improves, e.g. ["Open when you get there", "₱250 less"] */
    private function why(array $before, array $after, int $i): array
    {
        $reasons = [];
        $was = $before['stops'][$i];
        $now = $after['stops'][$i];

        if (($was['status'] === 'closed' || $was['closes_early']) && ! ($now['status'] === 'closed' || $now['closes_early'])) {
            $reasons[] = $now['status'] === 'unknown' ? 'Hours not listed' : 'Open while you\'re there';
        }
        $pesos = $before['cost_typical'] - $after['cost_typical'];
        if ($pesos >= 20) {
            $reasons[] = '₱' . number_format($pesos) . ' less';
        }
        $minutes = $before['used_minutes'] - $after['used_minutes'];
        if ($minutes >= 5) {
            $reasons[] = Destination::formatMinutes($minutes) . ' shorter';
        }

        return $reasons;
    }
}
