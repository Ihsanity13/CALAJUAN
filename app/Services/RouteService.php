<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

// ROUTES from the visitor to a place, by car or on foot, from the TomTom Routing API
// (https://docs.tomtom.com/routing-api/documentation/tomtom-maps/calculate-route).
//
// The API key lives in .env as TOMTOM_API_KEY. Without a key the place page simply
// doesn't offer in-app directions; the "Open in Google Maps" button always works.
//
// route() returns one of:
//   ['ok' => true, 'distance_m' => 6400, 'duration_s' => 840, 'traffic_delay_s' => 120,
//    'points' => [[14.14, 121.31], ...], 'steps' => [['text' => 'Turn left onto ...',
//    'maneuver' => 'TURN_LEFT', 'distance_m' => 350], ...]]
//   ['ok' => false, 'reason' => 'no_route']      TomTom found no way there
//   ['ok' => false, 'reason' => 'unavailable']   no key, TomTom down, slow or refused us
class RouteService
{
    public const MODES = [
        // our word => TomTom's travelMode
        'car' => 'car',
        'walk' => 'pedestrian',
    ];

    private const URL = 'https://api.tomtom.com/routing/1/calculateRoute/%s/json';

    // Traffic changes quickly, a footpath doesn't
    private const CACHE_MINUTES = ['car' => 5, 'walk' => 60];

    public function isConfigured(): bool
    {
        return filled(config('services.tomtom.key'));
    }

    public function route(float $fromLat, float $fromLng, float $toLat, float $toLng, string $mode): array
    {
        if (! $this->isConfigured() || ! isset(self::MODES[$mode])) {
            return ['ok' => false, 'reason' => 'unavailable'];
        }

        // Starting points are rounded to about 10 meters, so a visitor who asks again
        // (or switches back from walking) gets the saved answer instead of a new request.
        // The free plan has a monthly request limit.
        $from = round($fromLat, 4) . ',' . round($fromLng, 4);
        $to = round($toLat, 6) . ',' . round($toLng, 6);
        $cacheKey = "route:v1:$mode:$from:$to";

        if (($cached = Cache::get($cacheKey)) !== null) {
            return $cached;
        }

        $result = $this->ask("$from:$to", $mode);

        // "No route" is a real answer worth remembering; an outage isn't
        if ($result['ok'] || $result['reason'] === 'no_route') {
            Cache::put($cacheKey, $result, now()->addMinutes(self::CACHE_MINUTES[$mode]));
        }

        return $result;
    }

    /**
     * One route through several points in order (the trip planner's stops), in one request.
     * departAt: when they leave; a time in the future uses the usual traffic for then.
     *
     * @param  list<array{0: float, 1: float}>  $stops  [[lat, lng], ...], at least 2
     * @return array{ok: true, legs: list<array{distance_m: int, duration_s: int, traffic_delay_s: int}>, points: list<array{0: float, 1: float}>}|array{ok: false, reason: string}
     */
    public function trip(array $stops, string $mode, ?CarbonInterface $departAt = null): array
    {
        if (! $this->isConfigured() || ! isset(self::MODES[$mode]) || count($stops) < 2) {
            return ['ok' => false, 'reason' => 'unavailable'];
        }

        $locations = implode(':', array_map(fn (array $p) => round($p[0], 5) . ',' . round($p[1], 5), $stops));
        // TomTom refuses a departure in the past: then it's "now"
        $depart = $departAt && $departAt->isFuture() ? $departAt->copy()->startOfMinute() : null;
        // Plans for the same hour share the usual traffic, so they share the answer
        $cacheKey = 'trip:v1:' . $mode . ':' . md5($locations) . ':' . ($depart ? $depart->format('Y-m-d-H') : 'now');

        if (($cached = Cache::get($cacheKey)) !== null) {
            return $cached;
        }

        $result = $this->ask($locations, $mode, [
            'departAt' => $depart?->toIso8601String(),
            'instructionsType' => null,   // no written steps: only the line and the times
        ]);

        if ($result['ok']) {
            $result = ['ok' => true, 'legs' => $result['legs'], 'points' => $result['points']];
        }
        if ($result['ok'] || $result['reason'] === 'no_route') {
            Cache::put($cacheKey, $result, now()->addMinutes($depart ? 60 : self::CACHE_MINUTES[$mode]));
        }

        return $result;
    }

    private function ask(string $locations, string $mode, array $extra = []): array
    {
        try {
            $response = Http::connectTimeout(5)
                ->timeout(10)
                ->acceptJson()
                ->get(sprintf(self::URL, $locations), array_filter([
                    'key' => config('services.tomtom.key'),
                    'travelMode' => self::MODES[$mode],
                    'traffic' => $mode === 'car' ? 'true' : 'false',
                    'routeType' => 'fastest',
                    'instructionsType' => 'text',   // written steps ("Turn left onto ...")
                    'language' => 'en-US',
                    ...$extra,
                ], fn ($value) => $value !== null));
        } catch (Throwable $e) {
            Log::warning('TomTom route request failed: ' . $e->getMessage());

            return ['ok' => false, 'reason' => 'unavailable'];
        }

        // TomTom answers a route it can't make (an island, no road) with an error code
        // like NO_ROUTE_FOUND or MAP_MATCHING_FAILURE (the start isn't near any road)
        $errorCode = $response->json('detailedError.code');
        if (in_array($errorCode, ['NO_ROUTE_FOUND', 'MAP_MATCHING_FAILURE'], true)) {
            return ['ok' => false, 'reason' => 'no_route'];
        }

        $route = $response->successful() ? $response->json('routes.0') : null;
        if (! is_array($route) || ! isset($route['summary']['lengthInMeters'], $route['summary']['travelTimeInSeconds'])) {
            Log::warning('TomTom route: unexpected answer', ['status' => $response->status(), 'error' => $errorCode]);

            return ['ok' => false, 'reason' => 'unavailable'];
        }

        return [
            'ok' => true,
            'distance_m' => (int) $route['summary']['lengthInMeters'],
            'duration_s' => (int) $route['summary']['travelTimeInSeconds'],
            'traffic_delay_s' => $mode === 'car' ? (int) ($route['summary']['trafficDelayInSeconds'] ?? 0) : 0,
            'points' => $this->points($route),
            'steps' => $this->steps($route['guidance']['instructions'] ?? []),
            // Each part between two points (one for a plain A to B route)
            'legs' => array_map(fn (array $leg) => [
                'distance_m' => (int) ($leg['summary']['lengthInMeters'] ?? 0),
                'duration_s' => (int) ($leg['summary']['travelTimeInSeconds'] ?? 0),
                'traffic_delay_s' => $mode === 'car' ? (int) ($leg['summary']['trafficDelayInSeconds'] ?? 0) : 0,
            ], $route['legs'] ?? []),
        ];
    }

    // The line to draw: [[lat, lng], ...], 5 decimals (about 1 m) to keep the answer small
    private function points(array $route): array
    {
        $points = [];
        foreach ($route['legs'] ?? [] as $leg) {
            foreach ($leg['points'] ?? [] as $point) {
                if (isset($point['latitude'], $point['longitude'])) {
                    $points[] = [round($point['latitude'], 5), round($point['longitude'], 5)];
                }
            }
        }

        return $points;
    }

    // Written steps. Each one's distance is how far it is to the NEXT step
    // (TomTom gives each instruction's distance from the start).
    private function steps(array $instructions): array
    {
        $instructions = array_values(array_filter(
            $instructions,
            fn ($i) => filled($i['message'] ?? null) && isset($i['routeOffsetInMeters'])
        ));

        $steps = [];
        foreach ($instructions as $n => $instruction) {
            $next = $instructions[$n + 1] ?? null;
            $steps[] = [
                'text' => $instruction['message'],
                'maneuver' => $instruction['maneuver'] ?? null,
                'distance_m' => $next ? max(0, (int) ($next['routeOffsetInMeters'] - $instruction['routeOffsetInMeters'])) : null,
            ];
        }

        return $steps;
    }
}
