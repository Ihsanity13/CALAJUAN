{{-- "RECOMMENDED FOR YOU" (home page, visitors only).
     Rendered by HomeController (without distance) and again by RecommendationController
     (with distance), whose HTML the page's script swaps in.
     Needs: $recommendations (App\Services\Recommendation objects), $hasPreferences,
            $usedLocation, $distanceLimit (km or null). --}}
<div class="section-head section-head-row">
    <div>
        <h2 id="recs-heading">Recommended for you</h2>
        <p class="muted">Based on what you enjoy, your budget and how far you'd go.</p>
    </div>
    @if ($hasPreferences)
        <a class="see-all" href="{{ route('preferences.edit') }}">
            <x-icon name="pencil" size="18" /> Edit preferences
        </a>
    @endif
</div>

@if (! $hasPreferences)
    {{-- They skipped the setup: nothing to go on yet --}}
    <div class="pref-nudge">
        <span class="pref-nudge-icon" aria-hidden="true"><x-icon name="compass" size="28" /></span>
        <div class="pref-nudge-text">
            <h3>Tell us what you enjoy</h3>
            <p>Pick your interests, budget and distance, and we'll suggest places that fit.</p>
        </div>
        <a class="btn btn-gold" href="{{ route('preferences.edit') }}">Set preferences</a>
    </div>
@else
    {{-- LOCATION: with it, distances are shown and the distance limit applies --}}
    @if ($usedLocation)
        <p class="recs-location">
            <x-icon name="map-pin" size="16" />
            Distances are from where you are now.
        </p>
    @else
        <div class="recs-location recs-location-off">
            <x-icon name="map-pin" size="20" />
            <p>
                @if ($distanceLimit)
                    Turn on location to keep to your {{ $distanceLimit }} km limit and see how far each place is.
                @else
                    Turn on location to see how far each place is and rank closer ones higher.
                @endif
                <span class="recs-location-error" data-location-error role="alert"></span>
            </p>
            <button type="button" class="btn btn-outline btn-sm" data-use-location>Use my location</button>
        </div>
    @endif

    @if ($recommendations->isEmpty())
        <div class="empty-state">
            <x-icon name="compass" size="32" />
            <h3>Nothing fits your preferences yet</h3>
            <p>Try adding more interests{{ $distanceLimit ? ', a wider distance' : '' }} or a higher budget.</p>
            <div class="empty-actions">
                <a class="btn btn-outline" href="{{ route('preferences.edit') }}">Edit preferences</a>
                <a class="btn btn-ghost" href="{{ route('places.index') }}">Browse all places</a>
            </div>
        </div>
    @else
        <div class="dest-grid">
            @foreach ($recommendations as $rec)
                <x-destination-card :destination="$rec->destination">
                    {{-- WHY THIS PLACE: the reasons in plain words.
                         (The score only decides the order; it isn't shown.) --}}
                    <div class="why">
                        <ul class="why-list" role="list" aria-label="Why we picked it">
                            <li>
                                <x-icon name="check" size="14" />
                                Matches {{ $rec->matchedInterests->pluck('name')->join(', ', ' and ') }}
                            </li>
                            @if ($rec->distanceKm !== null)
                                <li>
                                    <x-icon name="map-pin" size="14" />
                                    {{ $rec->distanceKm < 1 ? round($rec->distanceKm * 1000, -1) . ' m' : number_format($rec->distanceKm, 1) . ' km' }} away
                                </li>
                            @endif
                            @if ($rec->matchesType)
                                <li>
                                    <x-icon name="heart" size="14" />
                                    A {{ \Illuminate\Support\Str::lower($rec->destination->category->name) }}, one of your picks
                                </li>
                            @endif
                            {{-- PRICE: always shown, so visitors can see it fits their budget --}}
                            @if ($price = $rec->destination->price())
                                <li>
                                    <x-icon name="tag" size="14" />
                                    {{ $price['symbol'] === 'Free' ? 'Free to visit' : $price['symbol'] . ' · ' . $price['label'] }}
                                </li>
                            @else
                                <li class="why-muted">
                                    <x-icon name="tag" size="14" />
                                    Price not listed yet
                                </li>
                            @endif
                        </ul>
                    </div>
                </x-destination-card>
            @endforeach
        </div>
    @endif
@endif
