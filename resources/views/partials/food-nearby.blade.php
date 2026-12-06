{{-- "HUNGRY?" On a place you don't visit for food, a banner slides up with the food
     spots within a short ride (NearbyFood), in a row that scrolls by itself.
     public/js/food-nearby.js shows it, moves it, and closes it into a small button.
     When the visitor's location is already allowed and they're at the place, it
     says so ("You're at ..."). It never asks for the location itself.

     Expects: $destination, $foods (from NearbyFood::near) --}}
@php
    $away = fn (float $km) => $km < 1 ? max(10, round($km * 1000, -1)) . ' m' : number_format($km, 1) . ' km';
@endphp

<section class="food-pop" id="food-pop" aria-labelledby="food-pop-title" hidden
         data-food-pop
         data-place-id="{{ $destination->id }}"
         data-place-name="{{ $destination->name }}"
         data-lat="{{ $destination->latitude }}"
         data-lng="{{ $destination->longitude }}">
    <div class="food-pop-head">
        <span class="food-pop-icon" aria-hidden="true"><x-icon name="utensils" size="20" /></span>
        <div class="food-pop-heading">
            <h2 class="food-pop-title" id="food-pop-title" data-food-title>Hungry?</h2>
            @php $spots = $foods->count() === 1 ? 'A food spot' : $foods->count() . ' food spots'; @endphp
            <p class="food-pop-sub" data-food-sub>{{ $spots }} within {{ (int) \App\Services\NearbyFood::RADIUS_KM }} km of {{ $destination->name }}</p>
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
</section>

{{-- After closing: a small button brings the list back --}}
<button type="button" class="food-pill" aria-controls="food-pop" hidden data-food-open>
    <x-icon name="utensils" size="18" />
    Food nearby
    <span class="food-pill-count">{{ $foods->count() }}</span>
</button>
