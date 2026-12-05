{{-- THE ROUTE PANEL's result: travel time, distance, traffic and the written steps,
     or why there's no route. Rendered by RouteController for the place page's script.
     $route: RouteService::route()'s answer. $mode: 'car' or 'walk'. --}}
@php
    $byMode = $mode === 'car' ? 'by car' : 'on foot';

    // 840 => "14 min", 3900 => "1 hr 5 min"
    $duration = function (int $seconds): string {
        $minutes = max(1, (int) round($seconds / 60));
        if ($minutes < 60) {
            return $minutes . ' min';
        }

        return intdiv($minutes, 60) . ' hr' . ($minutes % 60 ? ' ' . ($minutes % 60) . ' min' : '');
    };

    // 347 => "350 m", 6420 => "6.4 km", 123456 => "123 km"
    $distance = function (int $meters): string {
        if ($meters < 1000) {
            return max(10, (int) round($meters, -1)) . ' m';
        }

        return number_format($meters / 1000, $meters < 100000 ? 1 : 0) . ' km';
    };

    // TomTom's maneuver names => our arrow icons
    $arrow = fn (?string $maneuver): string => match (true) {
        $maneuver === null => 'arrow-up',
        str_starts_with($maneuver, 'ARRIVE') => 'flag',
        $maneuver === 'MAKE_UTURN' => 'u-turn',
        str_starts_with($maneuver, 'ROUNDABOUT') => 'roundabout',
        str_contains($maneuver, 'LEFT') => 'turn-left',
        str_contains($maneuver, 'RIGHT') => 'turn-right',
        default => 'arrow-up',
    };
@endphp

@if ($route['ok'])
    <div class="route-summary">
        <p class="route-time">
            <strong>{{ $duration($route['duration_s']) }}</strong>
            <span>{{ $distance($route['distance_m']) }} {{ $byMode }}</span>
        </p>

        @if ($mode === 'car')
            {{-- TomTom's delay = extra time compared with empty roads --}}
            @if ($route['traffic_delay_s'] >= 60)
                <p class="route-note route-note-slow">
                    <x-icon name="clock" size="16" />
                    Includes about {{ $duration($route['traffic_delay_s']) }} of traffic delay
                </p>
            @else
                <p class="route-note">
                    <x-icon name="check" size="16" />
                    No traffic delays right now
                </p>
            @endif
        @elseif ($route['duration_s'] > 3600)
            <p class="route-note route-note-slow">
                <x-icon name="alert" size="16" />
                That's a long walk. A tricycle or jeepney may be easier for part of the way.
            </p>
        @endif

        <p class="route-arrive">Leave now, arrive around {{ now(\App\Models\Destination::TIMEZONE)->addSeconds($route['duration_s'])->format('g:i A') }}</p>
    </div>

    @if ($route['steps'])
        <details class="route-steps">
            <summary>Step-by-step directions <span class="route-step-count">({{ count($route['steps']) }})</span></summary>
            <ol>
                @foreach ($route['steps'] as $step)
                    <li>
                        <span class="route-step-icon"><x-icon :name="$arrow($step['maneuver'])" size="18" /></span>
                        <span class="route-step-text">
                            {{ $step['text'] }}
                            @if ($step['distance_m'])
                                <span class="route-step-distance">{{ $distance($step['distance_m']) }}</span>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ol>
        </details>
    @endif

    <p class="route-credit">{{ $mode === 'car' ? 'Route and traffic' : 'Route' }} from TomTom. Check road signs as you go.</p>
@elseif ($route['reason'] === 'no_route')
    <p class="route-message">
        <x-icon name="alert" size="18" />
        <span>We couldn't find a way {{ $byMode === 'by car' ? 'to drive' : 'to walk' }} there from where you are. Google Maps may know another route.</span>
    </p>
@else
    <p class="route-message">
        <x-icon name="alert" size="18" />
        <span>Directions aren't available right now. Google Maps still works.</span>
    </p>
@endif
