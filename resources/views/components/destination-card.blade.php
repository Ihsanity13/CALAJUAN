{{-- DESTINATION CARD: used on the home page, /places and Saved.
     Usage: <x-destination-card :destination="$destination" />
     or with extra lines at the bottom: <x-destination-card :destination="$d">...</x-destination-card>
     Expects the destination loaded with: category, primaryImage, interests,
     withAvg('reviews', 'rating'), withCount('reviews'). --}}
@props(['destination'])

@php
    // reviews_avg_rating is null when nobody has reviewed the place yet
    $avg = $destination->reviews_avg_rating;
    $count = $destination->reviews_count ?? 0;
@endphp

<article {{ $attributes->merge(['class' => 'card card-lift dest-card']) }}>
    <div class="dest-media">
        {{-- The primary photo, or the gold lattice placeholder when there's none.
             loading="lazy": the browser only downloads the photo when the card
             gets near the screen. width/height stop the page jumping while it loads.
             The placeholder is decoration, so screen readers skip it. --}}
        @if ($destination->primaryImage)
            <img src="{{ $destination->primaryImage->url }}"
                 alt="Photo of {{ $destination->name }}"
                 loading="lazy" decoding="async" width="800" height="600">
        @else
            <div class="img-placeholder" aria-hidden="true"></div>
        @endif

        <span class="tag">{{ $destination->category->name }}</span>
    </div>

    <div class="dest-body">
        {{-- The name is the link. CSS (.dest-link::after) stretches its click area
             over the whole card, so tapping anywhere on the card opens the page. --}}
        <h3>
            <a class="dest-link" href="{{ route('destinations.show', $destination) }}">{{ $destination->name }}</a>
        </h3>

        <div class="dest-meta">
            {{-- 🔥 Hot / ✨ New badges (nothing when the place has neither) --}}
            <x-place-labels :destination="$destination" />

            @if ($avg)
                {{-- The visible "4.5 (12)" is short; screen readers hear the full sentence --}}
                <span class="rating">
                    <x-icon name="star" size="16" fill="currentColor" />
                    <span aria-hidden="true">{{ number_format($avg, 1) }} ({{ $count }})</span>
                    <span class="sr-only">Rated {{ number_format($avg, 1) }} out of 5 from {{ $count }} {{ \Illuminate\Support\Str::plural('review', $count) }}</span>
                </span>
            @else
                <span class="rating rating-none">No reviews yet</span>
            @endif

            @if ($price = $destination->price())
                <span class="price-level" title="{{ $price['label'] }}">
                    <span aria-hidden="true">{{ $price['symbol'] }}</span>
                    <span class="sr-only">Price: {{ $price['label'] }}</span>
                </span>
            @endif
        </div>

        <p class="dest-address">
            <x-icon name="map-pin" size="16" />
            {{ $destination->address ?? 'Calauan, Laguna' }}
        </p>

        {{-- EXPERIENCES: up to 3 colored pills, then "+2" for the rest --}}
        @if ($destination->relationLoaded('interests') && $destination->interests->isNotEmpty())
            <ul class="interest-list interest-list-sm" role="list" aria-label="Experiences">
                @foreach ($destination->interests->take(3) as $interest)
                    <x-interest-pill :interest="$interest" tag="li" />
                @endforeach
                @if ($destination->interests->count() > 3)
                    <li class="interest-pill interest-more">+{{ $destination->interests->count() - 3 }}<span class="sr-only"> more</span></li>
                @endif
            </ul>
        @endif

        @if ($destination->description)
            <p class="dest-desc">{{ \Illuminate\Support\Str::limit($destination->description, 110) }}</p>
        @endif

        {{-- EXTRA LINES at the bottom of the card, from the page using it
             (the recommendations put "why this place" here). Nothing by default. --}}
        @if ($slot->isNotEmpty())
            <div class="dest-extra">{{ $slot }}</div>
        @endif
    </div>
</article>
