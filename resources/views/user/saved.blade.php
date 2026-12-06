@extends('layouts.app')

@section('title', 'Saved places')
@section('main_class', 'full')

{{-- SAVED PLACES (SavedPlaceController@index): two lists, "Want to go" and
     "Been there", with search, a type filter, sorting, and a private note on
     each place. The filters are one GET form, so it works without JavaScript;
     the script at the bottom applies a filter as soon as it changes. --}}
@section('content')
@php
    $list = $filters['list'];
    $filtered = filled($filters['q'] ?? null) || filled($filters['category'] ?? null);
    $sort = $filters['sort'] ?? 'recent';
    $placesWord = \Illuminate\Support\Str::plural('place', $places->count());
@endphp

<div class="container saved-page">
    <header class="dir-head">
        <p class="eyebrow">
            <x-icon name="heart" size="16" />
            My trip list
        </p>
        <h1>Saved places</h1>
        <p class="dir-lead">Places you want to visit, and the ones you've been to. Your notes are private.</p>
    </header>

    {{-- THE TWO LISTS --}}
    <nav class="list-tabs" aria-label="Saved lists">
        @foreach (\App\Services\SavedPlaces::LISTS as $key => $label)
            <a class="list-tab" href="{{ route('saved', ['list' => $key]) }}" @if ($list === $key) aria-current="page" @endif>
                <x-icon :name="$key === 'want' ? 'heart' : 'flag'" size="18" />
                {{ $label }}
                <span class="list-tab-count">{{ $counts[$key] }}</span>
            </a>
        @endforeach
    </nav>

    @if ($counts['want'] + $counts['visited'] === 0)
        <div class="empty-state">
            <x-icon name="heart" size="32" />
            <h2 class="h3">No saved places yet</h2>
            <p>Tap <strong>Save</strong> on any place to keep it here for later.</p>
            <a class="btn" href="{{ route('places.index') }}">
                <x-icon name="compass" size="18" /> Explore places
            </a>
        </div>
    @else
        {{-- SEARCH, TYPE AND SORT --}}
        <form class="saved-tools" id="saved-tools" method="GET" action="{{ route('saved') }}" role="search" aria-label="Saved places">
            <input type="hidden" name="list" value="{{ $list }}">
            {{-- Filled in by the script when "Nearest to me" is picked --}}
            <input type="hidden" name="lat" value="{{ $filters['lat'] ?? '' }}" data-lat>
            <input type="hidden" name="lng" value="{{ $filters['lng'] ?? '' }}" data-lng>

            <div class="search-bar">
                <label class="sr-only" for="saved-search">Search my saved places</label>
                <x-icon name="search" size="20" class="search-icon" />
                <input type="search" id="saved-search" name="q" value="{{ $filters['q'] ?? '' }}"
                       placeholder="Search my saved places" maxlength="100" autocomplete="off" enterkeyhint="search">
                <button type="submit" class="btn">Search</button>
            </div>

            <div class="saved-selects">
                @if ($categories->count() > 1)
                    <div class="sort">
                        <label for="saved-type">Type</label>
                        <select id="saved-type" name="category" data-auto-submit>
                            <option value="">All types</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected((string) ($filters['category'] ?? '') === (string) $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="sort">
                    <label for="saved-sort">Sort by</label>
                    <select id="saved-sort" name="sort" data-auto-submit>
                        @foreach (\App\Services\SavedPlaces::SORTS as $value => $label)
                            <option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <noscript><button type="submit" class="btn btn-outline btn-sm">Apply</button></noscript>
            </div>
        </form>

        @if ($sortIgnored)
            <x-alert type="info">To sort by distance, allow this site to use your location. For now they're sorted by when you saved them.</x-alert>
        @endif

        {{-- aria-live: the new count is read out after a filter changes --}}
        <p class="results-count saved-count" aria-live="polite">
            @if ($filtered)
                {{ $places->count() }} {{ $placesWord }} match
                <a class="clear-filters" href="{{ route('saved', array_filter(['list' => $list, 'sort' => $sort !== 'recent' ? $sort : null])) }}">Clear filters</a>
            @else
                {{ $places->count() }} {{ $placesWord }}
            @endif
        </p>

        @if ($places->isEmpty())
            <div class="empty-state">
                @if ($filtered)
                    <x-icon name="search" size="32" />
                    <h2 class="h3">No saved places match</h2>
                    <p>Try other words or another type.</p>
                @elseif ($list === 'want')
                    <x-icon name="heart" size="32" />
                    <h2 class="h3">Nothing left to visit</h2>
                    <p>You've been to every place you saved. Find somewhere new?</p>
                    <a class="btn" href="{{ route('places.index') }}"><x-icon name="compass" size="18" /> Explore places</a>
                @else
                    <x-icon name="flag" size="32" />
                    <h2 class="h3">No places marked yet</h2>
                    <p>After you visit a saved place, tap <strong>Been there</strong> on it to keep track.</p>
                @endif
            </div>
        @else
            <div class="dest-grid">
                @foreach ($places as $destination)
                    @php
                        $row = $destination->pivot;
                        $visited = $row->visited_at !== null;
                        $noteId = 'note-' . $destination->id;
                    @endphp
                    <x-destination-card :destination="$destination">
                        <div class="saved-extra">
                            <p class="saved-when">
                                @if ($visited)
                                    <x-icon name="flag" size="16" />
                                    Been there since {{ $row->visited_at->format('M j, Y') }}
                                @else
                                    <x-icon name="heart" size="16" />
                                    Saved {{ $row->created_at->format('M j, Y') }}
                                @endif
                                @isset($destination->distance_km)
                                    <span>· {{ $destination->distance_km < 1 ? 'Under 1 km' : number_format($destination->distance_km, 1) . ' km' }} away</span>
                                @endisset
                            </p>

                            @if ($row->note)
                                <p class="saved-note">
                                    <x-icon name="note" size="16" />
                                    <span><span class="sr-only">My note: </span>{{ $row->note }}</span>
                                </p>
                            @endif

                            <div class="saved-actions">
                                {{-- Been there and not reviewed yet: ask for a rating first --}}
                                @if ($visited && ! $destination->reviewed_by_me)
                                    <a class="btn btn-gold btn-sm" href="{{ route('destinations.show', $destination) }}#write-review">
                                        <x-icon name="star" size="16" /> Rate it<span class="sr-only">: {{ $destination->name }}</span>
                                    </a>
                                @endif

                                <form method="POST" action="{{ route('saved.update', $destination) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="visited" value="{{ $visited ? 0 : 1 }}">
                                    <button type="submit" class="btn btn-outline btn-sm">
                                        @if ($visited)
                                            <x-icon name="heart" size="16" /> Move to Want to go
                                        @else
                                            <x-icon name="flag" size="16" /> Been there
                                        @endif
                                        <span class="sr-only">: {{ $destination->name }}</span>
                                    </button>
                                </form>
                            </div>

                            {{-- Quieter: the private note (its form opens in place) and Remove --}}
                            <div class="saved-secondary">
                                <details class="saved-note-edit">
                                    <summary class="btn btn-ghost btn-sm">
                                        <x-icon name="note" size="16" /> {{ $row->note ? 'Edit note' : 'Add a note' }}
                                    </summary>
                                    <form method="POST" action="{{ route('saved.update', $destination) }}">
                                        @csrf
                                        @method('PATCH')
                                        <label class="sr-only" for="{{ $noteId }}">My note about {{ $destination->name }}</label>
                                        <textarea id="{{ $noteId }}" name="note" rows="3" maxlength="500"
                                                  placeholder="Only you can see this. E.g. go on a weekday, try the tilapia">{{ $row->note }}</textarea>
                                        <div class="saved-note-actions">
                                            <button type="submit" class="btn btn-sm">Save note</button>
                                            @if ($row->note)
                                                <button type="submit" class="btn btn-ghost btn-sm" name="note" value="">Delete note</button>
                                            @endif
                                        </div>
                                    </form>
                                </details>

                                <form method="POST" action="{{ route('destinations.save', $destination) }}" class="saved-remove"
                                      onsubmit="return confirm(@js('Remove ' . $destination->name . ' from your saved places? Your note goes too.'))">
                                    @csrf
                                    <button type="submit" class="btn btn-ghost btn-danger btn-sm">
                                        <x-icon name="trash" size="16" /> Remove<span class="sr-only"> {{ $destination->name }}</span>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </x-destination-card>
                @endforeach
            </div>
        @endif
    @endif
</div>
@endsection

@push('scripts')
{{-- Apply a filter as soon as it changes. "Nearest to me" asks for the location first;
     if it's refused, the page loads anyway and explains. --}}
<script>
    (function () {
        var form = document.getElementById('saved-tools');
        if (!form) return;
        var lat = form.querySelector('[data-lat]');
        var lng = form.querySelector('[data-lng]');

        // Empty location fields stay out of the address
        function send() {
            if (!lat.value) { lat.disabled = true; lng.disabled = true; }
            form.submit();
        }

        form.querySelectorAll('[data-auto-submit]').forEach(function (select) {
            select.addEventListener('change', function () {
                if (select.name === 'sort' && select.value === 'distance' && !lat.value && navigator.geolocation) {
                    select.disabled = true;
                    navigator.geolocation.getCurrentPosition(function (position) {
                        lat.value = position.coords.latitude.toFixed(6);
                        lng.value = position.coords.longitude.toFixed(6);
                        select.disabled = false;
                        send();
                    }, function () {
                        select.disabled = false;
                        send();
                    }, { timeout: 10000, maximumAge: 300000 });
                    return;
                }
                send();
            });
        });

        form.addEventListener('submit', function () {
            if (!lat.value) { lat.disabled = true; lng.disabled = true; }
        });
    })();
</script>
@endpush
