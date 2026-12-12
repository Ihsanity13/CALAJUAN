@extends('layouts.app')

@section('title', $destination->name)
{{-- "full": no card around the page; it lays itself out --}}
@section('main_class', 'full')

@section('content')
@php
    // Google Maps directions from wherever the visitor is, to this place
    $directionsUrl = 'https://www.google.com/maps/dir/?api=1&destination='
        . $destination->latitude . ',' . $destination->longitude;

    // Opening hours: open right now (true/false), or null when the hours aren't listed
    $openNow = $destination->isOpenAt();
    $today = now(\App\Models\Destination::TIMEZONE)->dayOfWeek;
    $hoursByDay = $destination->hours->keyBy('day');

    $price = $destination->price();
    $hasContact = $destination->phone || $destination->email || $destination->website || $destination->facebook;
@endphp

<div class="container detail">
    {{-- Back to where they came from: visitors to Explore, admins and owners to their list --}}
    @php
        [$backUrl, $backLabel] = match (true) {
            (bool) auth()->user()?->isAdmin() => [route('admin.destinations.index'), 'Destinations'],
            (bool) auth()->user()?->isOwner() => [route('owner.places.index'), 'My places'],
            default => [route('home'), 'Explore'],
        };
    @endphp
    <a class="back-link" href="{{ $backUrl }}">
        <x-icon name="arrow-left" size="18" /> {{ $backLabel }}
    </a>

    {{-- PREVIEW: only the owner and admins can open a place that isn't approved --}}
    @unless ($destination->isApproved())
        <x-alert type="warning" class="detail-preview">
            <strong>Preview.</strong>
            @if ($destination->status === \App\Models\Destination::STATUS_REJECTED)
                This place was not approved, so visitors can't see it.
            @else
                This place is waiting for approval. Visitors can't see it yet.
            @endif
        </x-alert>
    @endunless

    {{-- PHOTOS (primary first) with the Save button over the corner --}}
    <div class="detail-media">
        <x-photo-gallery :images="$destination->images" :name="$destination->name" />

        {{-- SAVE: guests are sent to log in; visitors get the real toggle below.
             Owners and admins don't save places, so they see no button. --}}
        @guest
            <a class="save-btn" href="{{ route('login') }}">
                <x-icon name="heart" size="20" />
                <span>Save</span>
                <span class="sr-only">(log in to save places)</span>
            </a>
        @endguest

        {{-- VISITORS: one button saves / un-saves. aria-pressed tells screen readers
             whether it's on. Only live places can be saved. --}}
        @if ($isSaved !== null && $destination->isApproved())
            <form method="POST" action="{{ route('destinations.save', $destination) }}">
                @csrf
                <button type="submit" @class(['save-btn', 'is-saved' => $isSaved]) aria-pressed="{{ $isSaved ? 'true' : 'false' }}">
                    <x-icon name="heart" size="20" :fill="$isSaved ? 'currentColor' : 'none'" />
                    <span>{{ $isSaved ? 'Saved' : 'Save' }}</span>
                </button>
            </form>
        @endif
    </div>

    {{-- HEADER: category, labels, name, rating, open now, address --}}
    <header class="detail-head">
        <div class="dest-meta">
            <span class="tag">{{ $destination->category->name }}</span>
            <x-place-labels :destination="$destination" />
        </div>

        <h1>{{ $destination->name }}</h1>

        <p class="detail-rating">
            @if ($averageRating !== null)
                <x-icon name="star" size="18" fill="currentColor" class="rating-star" />
                <strong>{{ number_format($averageRating, 1) }}</strong>
                <span aria-hidden="true">·</span>
                <a href="#reviews">{{ $reviewCount }} {{ \Illuminate\Support\Str::plural('review', $reviewCount) }}</a>
            @else
                <span class="muted">No reviews yet</span>
            @endif

            {{-- Open now / Closed now (only when the hours are listed) --}}
            @if ($openNow !== null)
                <span aria-hidden="true">·</span>
                <a href="#hours-heading" @class(['open-status', 'is-open' => $openNow, 'is-closed' => ! $openNow])>
                    {{ $openNow ? 'Open now' : 'Closed now' }}
                </a>
            @endif

            @if ($price)
                <span aria-hidden="true">·</span>
                <span class="price-level">{{ $price['symbol'] }}<span class="sr-only"> ({{ $price['label'] }})</span></span>
            @endif
        </p>

        <p class="dest-address">
            <x-icon name="map-pin" size="16" />
            {{ $destination->address ?? 'Calauan, Laguna' }}
        </p>

        {{-- Opens the trip planner with this place as the first stop (visitors and guests) --}}
        @if ($destination->isApproved() && ! auth()->user()?->isAdmin() && ! auth()->user()?->isOwner())
            <a class="btn btn-outline btn-sm detail-plan" href="{{ route('planner', ['places' => [$destination->id]]) }}">
                <x-icon name="route" size="18" /> Plan a trip with this place
            </a>
        @endif
    </header>

    {{-- Desktop: About + Reviews on the left, Location on the right.
         Phones: one column, in reading order. --}}
    <div class="detail-grid">
        <div class="detail-main">
            <section class="detail-section" aria-labelledby="about-heading">
                <h2 id="about-heading">About</h2>
                @if ($destination->description)
                    {{-- nl2br(e(...)): keep the line breaks the admin typed, safely escaped --}}
                    <p class="detail-text">{!! nl2br(e($destination->description)) !!}</p>
                @else
                    <p class="muted">No description yet.</p>
                @endif

                {{-- EXPERIENCES: the place's interests (Nature, Adventure...), as visitors see them --}}
                @if ($destination->interests->isNotEmpty())
                    <h3 class="detail-subhead">Experiences</h3>
                    <ul class="interest-list" role="list">
                        @foreach ($destination->interests as $interest)
                            <x-interest-pill :interest="$interest" tag="li" />
                        @endforeach
                    </ul>
                @endif

                @php
                    // What the place itself entered for the trip planner (guesses aren't shown here)
                    $spend = $destination->spendLabel();
                    $visit = $destination->visit_minutes ? \App\Models\Destination::formatMinutes($destination->visit_minutes) : null;
                @endphp
                @if ($price || $destination->price_note || $spend || $visit)
                    <h3 class="detail-subhead">Prices</h3>
                    <p class="price-line">
                        @if ($price)
                            <strong>{{ $price['symbol'] === $price['label'] ? $price['label'] : $price['symbol'] . ' · ' . $price['label'] }}</strong>
                        @endif
                        @if ($price && $destination->price_note)
                            <span aria-hidden="true">·</span>
                        @endif
                        @if ($destination->price_note)
                            {{ $destination->price_note }}
                        @endif
                    </p>
                    @if ($spend || $visit)
                        <p class="price-line">
                            @if ($spend)
                                {{ $spend === 'Free' ? 'Usually free' : "Usually $spend per person" }}
                            @endif
                            @if ($spend && $visit)
                                <span aria-hidden="true">·</span>
                            @endif
                            @if ($visit)
                                {{ $spend ? 'most visits' : 'Most visits' }} take about {{ $visit }}
                            @endif
                        </p>
                    @endif
                @endif
            </section>

            <section class="detail-section" id="reviews" aria-labelledby="reviews-heading">
                <h2 id="reviews-heading">
                    Reviews
                    @if ($reviewCount > 0)
                        <span class="heading-count">({{ $reviewCount }})</span>
                    @endif
                </h2>

                {{-- WRITE A REVIEW (visitors who haven't reviewed this place yet) --}}
                @if ($canReview && ! $myReview)
                    <div class="review-card" id="write-review">
                        <h3>Been here? Rate it</h3>
                        @include('destinations._review-form', ['review' => null])
                    </div>
                @endif

                {{-- YOUR REVIEW, with Edit (a panel that opens the form) and Delete.
                     The panel opens by itself when the edit came back with an error. --}}
                @if ($myReview)
                    <div class="review-card review-mine" id="write-review">
                        <div class="review-head">
                            <div>
                                <h3 class="review-mine-title">Your review</h3>
                                <p class="review-date">
                                    <time datetime="{{ $myReview->created_at->toDateString() }}">{{ $myReview->created_at->format('M j, Y') }}</time>
                                    @if ($myReview->updated_at->gt($myReview->created_at))
                                        · Edited
                                    @endif
                                </p>
                            </div>
                            <x-stars :rating="$myReview->rating" class="review-stars" />
                        </div>
                        @if ($myReview->comment)
                            <p class="review-comment">{!! nl2br(e($myReview->comment)) !!}</p>
                        @endif

                        <details class="review-edit" @if ($errors->any()) open @endif>
                            <summary class="btn btn-outline btn-sm">
                                <x-icon name="pencil" size="16" /> Edit
                            </summary>
                            @include('destinations._review-form', ['review' => $myReview])
                        </details>

                        <form method="POST" action="{{ route('reviews.destroy', $destination) }}" class="review-delete"
                              data-confirm-title="Delete your review?"
                              data-confirm="Your stars and words come off this place for good. This can't be undone."
                              data-confirm-button="Delete review">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-ghost btn-danger btn-sm">
                                <x-icon name="trash" size="16" /> Delete
                            </button>
                        </form>
                    </div>
                @endif

                {{-- EVERYONE ELSE'S REVIEWS, newest first --}}
                @if ($otherReviews->isNotEmpty())
                    <ul class="review-list" role="list">
                        @foreach ($otherReviews as $review)
                            <li class="review">
                                <div class="review-head">
                                    <x-avatar :user="$review->user" size="40" class="review-avatar" />
                                    <div>
                                        <p class="review-name">{{ $review->user->name }}</p>
                                        <p class="review-date">
                                            <time datetime="{{ $review->created_at->toDateString() }}">{{ $review->created_at->format('M Y') }}</time>
                                        </p>
                                    </div>
                                    <x-stars :rating="$review->rating" class="review-stars" />
                                </div>
                                @if ($review->comment)
                                    <p class="review-comment">{!! nl2br(e($review->comment)) !!}</p>
                                @endif

                                {{-- ADMINS: take down spam or insults --}}
                                @if (auth()->user()?->isAdmin())
                                    <form method="POST" action="{{ route('admin.reviews.destroy', $review) }}" class="review-remove"
                                          data-confirm-title="Remove this review?"
                                          data-confirm="The review by {{ $review->user->name }} comes off this place for good. This can't be undone."
                                          data-confirm-button="Remove review">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-ghost btn-danger btn-sm">
                                            <x-icon name="trash" size="16" /> Remove review
                                        </button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @elseif (! $myReview)
                    <div class="empty-state">
                        <x-icon name="star" size="32" />
                        <h3>No reviews yet</h3>
                        <p>{{ $canReview ? 'Be the first to share what it was like.' : 'Been here? Reviews from visitors will show up here.' }}</p>
                    </div>
                @endif
            </section>
        </div>

        <aside class="detail-aside" aria-label="Visit information">
            {{-- OPENING HOURS: Monday first, today highlighted --}}
            <section class="card info-card" aria-labelledby="hours-heading">
                <h2 id="hours-heading">
                    <x-icon name="clock" size="20" />
                    Opening hours
                </h2>

                @if ($hoursByDay->isEmpty())
                    <p class="muted">Hours not listed yet. Contact the place before visiting.</p>
                @else
                    <p @class(['open-status', 'is-open' => $openNow, 'is-closed' => ! $openNow])>
                        {{ $openNow ? 'Open now' : 'Closed now' }}
                    </p>
                    <dl class="hours-table">
                        @foreach (\App\Models\DestinationHour::WEEK_ORDER as $day)
                            <div @class(['hours-line', 'is-today' => $day === $today])>
                                <dt>
                                    {{ \App\Models\DestinationHour::DAYS[$day] }}
                                    @if ($day === $today)
                                        <span class="sr-only">(today)</span>
                                    @endif
                                </dt>
                                <dd>{{ $hoursByDay->get($day)?->label() ?? 'Closed' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif
            </section>

            {{-- CONTACT: tap to call, email, or open the website / Facebook page --}}
            @if ($hasContact)
                <section class="card info-card" aria-labelledby="contact-heading">
                    <h2 id="contact-heading">
                        <x-icon name="phone" size="20" />
                        Contact
                    </h2>
                    <ul class="contact-list" role="list">
                        @if ($destination->phone)
                            <li>
                                {{-- tel: links need the number without spaces --}}
                                <a href="tel:{{ preg_replace('/[^0-9+]/', '', explode('/', $destination->phone)[0]) }}">
                                    <x-icon name="phone" size="18" /> {{ $destination->phone }}
                                </a>
                            </li>
                        @endif
                        @if ($destination->email)
                            <li>
                                <a href="mailto:{{ $destination->email }}">
                                    <x-icon name="mail" size="18" /> {{ $destination->email }}
                                </a>
                            </li>
                        @endif
                        @if ($destination->website)
                            <li>
                                <a href="{{ $destination->website }}" target="_blank" rel="noopener nofollow">
                                    <x-icon name="globe" size="18" /> Website
                                    <span class="sr-only">(opens in a new tab)</span>
                                </a>
                            </li>
                        @endif
                        @if ($destination->facebook)
                            <li>
                                <a href="{{ $destination->facebook }}" target="_blank" rel="noopener nofollow">
                                    <x-icon name="facebook" size="18" /> Facebook page
                                    <span class="sr-only">(opens in a new tab)</span>
                                </a>
                            </li>
                        @endif
                    </ul>
                </section>
            @endif

            {{-- Today's weather in Calauan. Hides itself if the weather service is down. --}}
            <x-weather-card />

            <section class="card location-card" aria-labelledby="location-heading">
                <h2 id="location-heading">Location</h2>

                {{-- Small read-only map with the pin (public/js/map-view.js); the route is
                     drawn on it too. Decoration for sighted users: the address, the written
                     steps and the Google Maps link carry the info. --}}
                <div class="map-view" data-map-view
                     data-lat="{{ $destination->latitude }}" data-lng="{{ $destination->longitude }}"
                     role="group" aria-label="Map showing where {{ $destination->name }} is"></div>

                <p class="dest-address">
                    <x-icon name="map-pin" size="16" />
                    {{ $destination->address ?? 'Calauan, Laguna' }}
                </p>

                {{-- DIRECTIONS inside the app (public/js/directions.js + RouteController):
                     the route from the visitor's location by car or on foot, with the time,
                     traffic and written steps. Only when a TomTom key is set up, and hidden
                     until the script runs (it needs the browser's location). --}}
                @if ($directionsEnabled)
                    <div class="directions" data-directions hidden
                         data-url="{{ route('destinations.route', $destination) }}">
                        <h3 class="directions-title">Directions</h3>

                        <fieldset class="mode-toggle">
                            <legend class="sr-only">How are you getting there?</legend>
                            <label>
                                <input type="radio" name="route-mode" value="car" class="sr-only" checked>
                                <span><x-icon name="car" size="18" /> Car</span>
                            </label>
                            <label>
                                <input type="radio" name="route-mode" value="walk" class="sr-only">
                                <span><x-icon name="walk" size="18" /> Walk</span>
                            </label>
                        </fieldset>

                        <button type="button" class="btn btn-block" data-directions-go>
                            <x-icon name="locate" size="18" />
                            <span data-directions-label>Show route from my location</span>
                        </button>

                        {{-- The summary and steps arrive here; screen readers hear the summary --}}
                        <div class="route-result" data-directions-result aria-live="polite"></div>
                    </div>
                @endif

                {{-- Live voice turn-by-turn navigation stays in Google Maps (new tab) --}}
                <a class="btn btn-block {{ $directionsEnabled ? 'btn-outline' : '' }}" href="{{ $directionsUrl }}" target="_blank" rel="noopener">
                    <x-icon name="map-pin" size="18" />
                    {{ $directionsEnabled ? 'Navigate in Google Maps' : 'Open in Google Maps' }}
                    <span class="sr-only">(opens in a new tab)</span>
                </a>
            </section>
        </aside>
    </div>
</div>

@if ($foodBanner)
    @include('partials.food-nearby', ['banner' => $foodBanner])
@endif
@endsection

{{-- Leaflet from its official CDN, same version and fingerprints as the admin map picker --}}
@push('styles')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
          integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
@endpush

@push('scripts')
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
            integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <script src="{{ asset('js/map-view.js') }}"></script>
    @if ($directionsEnabled)
        <script src="{{ asset('js/directions.js') }}"></script>
    @endif
    @if ($foodBanner)
        <script src="{{ asset('js/food-nearby.js') }}"></script>
    @endif
@endpush
