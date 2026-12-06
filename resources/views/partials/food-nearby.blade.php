{{-- THE FOOD POP-UP on a place's page (NearbyFood), in a row that scrolls by itself.
       mode "hungry":       a place you don't visit for food: "Hungry?" and the food nearby.
       mode "alternatives": a food place: other food nearby that fits the visitor's
                            preferences (matched), or else the nearest food.
     public/js/food-nearby.js shows it, moves it, and closes it into a small button.
     When the visitor's location is already allowed and they're at the place, the
     heading says so ("You're at ..."). It never asks for the location itself.

     Expects: $destination, $banner (from DestinationController::foodBanner) --}}
@php
    $foods = $banner['places'];
    $count = $foods->count();
    // null radius: the visitor chose "Any distance"
    $within = $banner['radius_km'] === null ? '' : ' within ' . rtrim(rtrim(number_format($banner['radius_km'], 1), '0'), '.') . ' km';
    $away = fn (float $km) => $km < 1 ? max(10, round($km * 1000, -1)) . ' m' : number_format($km, 1) . ' km';
    $spots = $count === 1 ? 'A food spot' : "$count food spots";
    $name = $destination->name;

    // [title, line under it, title when they're there, line when they're there]
    [$title, $sub, $hereTitle, $hereSub] = match (true) {
        $banner['mode'] === 'hungry' => [
            'Hungry?', "$spots$within of $name",
            "You're at $name. Hungry?", 'Food spots near you, nearest first',
        ],
        $banner['matched'] => [
            'More food you\'d like', $count === 1 ? "A spot$within that fits your preferences" : "$count spots$within that fit your preferences",
            "You're at $name. Want other options?", 'Picked for you, near you',
        ],
        default => [
            'Other food nearby', "$spots$within of $name",
            "You're at $name. Other food nearby", 'Nearest first',
        ],
    };

    // No match: say why, and how to get better picks
    $nudge = match (true) {
        $banner['mode'] !== 'alternatives' || $banner['matched'] || auth()->user()?->role !== 'user' => null,
        $banner['has_preferences'] => 'None fit your preferences, so here are the nearest.',
        default => 'set',
    };
@endphp

<section class="food-pop" id="food-pop" aria-labelledby="food-pop-title" hidden
         data-food-pop
         data-place-id="{{ $destination->id }}"
         data-here-title="{{ $hereTitle }}"
         data-here-sub="{{ $hereSub }}"
         data-lat="{{ $destination->latitude }}"
         data-lng="{{ $destination->longitude }}">
    <div class="food-pop-head">
        <span class="food-pop-icon" aria-hidden="true"><x-icon name="utensils" size="20" /></span>
        <div class="food-pop-heading">
            <h2 class="food-pop-title" id="food-pop-title" data-food-title>{{ $title }}</h2>
            <p class="food-pop-sub" data-food-sub>{{ $sub }}</p>
        </div>
        <button type="button" class="food-pop-btn" data-food-pause hidden aria-pressed="false">
            <x-icon name="pause" size="18" data-food-icon-pause />
            <x-icon name="play" size="18" data-food-icon-play hidden />
            <span class="sr-only">Pause the moving list</span>
        </button>
        <button type="button" class="food-pop-btn" data-food-close>
            <x-icon name="x" size="18" />
            <span class="sr-only">Close the food list</span>
        </button>
    </div>

    <div class="food-pop-viewport" data-food-viewport>
        <ul class="food-pop-track" role="list" data-food-track>
            @foreach ($foods as $food)
                <li class="food-item">
                    <a class="food-item-link" href="{{ route('destinations.show', $food) }}">
                        <span class="food-item-photo">
                            @if ($food->primaryImage)
                                <img src="{{ $food->primaryImage->url }}" alt="" loading="lazy" width="160" height="96">
                            @else
                                <x-icon name="utensils" size="26" />
                            @endif
                        </span>
                        <span class="food-item-name">{{ $food->name }}</span>
                        <span class="food-item-meta">
                            <span>{{ $away($food->distance_km) }} away</span>
                            @if ($food->reviews_count > 0)
                                <span class="food-item-rating">
                                    <x-icon name="star" size="13" />
                                    {{ number_format($food->reviews_avg_rating, 1) }}
                                    <span class="sr-only">out of 5</span>
                                </span>
                            @endif
                        </span>
                        @if (! empty($food->match_reasons))
                            <span class="food-item-why"><span class="sr-only">Matches: </span>{{ implode(' · ', array_slice($food->match_reasons, 0, 3)) }}</span>
                        @endif
                        @if ($food->open_now !== null)
                            <span @class(['food-item-open', 'is-closed' => ! $food->open_now])>
                                {{ $food->open_now ? 'Open now' : 'Closed now' }}
                            </span>
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>
    </div>

    @if ($nudge === 'set')
        <p class="food-pop-note">
            <a href="{{ route('preferences.edit') }}">Set your preferences</a> for picks that fit your budget and taste.
        </p>
    @elseif ($nudge)
        <p class="food-pop-note">{{ $nudge }} <a href="{{ route('preferences.edit') }}">Change preferences</a></p>
    @endif
</section>

{{-- After closing: a small button brings the list back --}}
<button type="button" class="food-pill" aria-controls="food-pop" hidden data-food-open>
    <x-icon name="utensils" size="18" />
    {{ $banner['mode'] === 'hungry' ? 'Food nearby' : 'Other food nearby' }}
    <span class="food-pill-count">{{ $count }}</span>
</button>
