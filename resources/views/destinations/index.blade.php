@extends('layouts.app')

@section('title', 'Places')
@section('main_class', 'full')

{{-- THE PLACES DIRECTORY (DestinationController@index).
     The whole page is ONE form that sends GET /places?q=...&type=...,
     so it works even without JavaScript (the "Show results" button submits it).
     With JavaScript (bottom of the page), results update as soon as a filter changes,
     without reloading the page, and on phones the filters open as a bottom sheet. --}}
@section('content')
@php
    $total = $places->total();
    $placesWord = \Illuminate\Support\Str::plural('place', $total);
@endphp

<form class="container directory" id="place-filters" method="GET" action="{{ route('places.index') }}" role="search" aria-label="Places">

    {{-- ---- TITLE + SEARCH ---- --}}
    <header class="dir-head">
        <p class="eyebrow">
            <x-icon name="map-pin" size="16" />
            Calauan, Laguna
        </p>
        <h1>Places to go</h1>
        <p class="dir-lead">
            Cafés, resorts, landmarks and more around town.
            @guest
                <a href="{{ route('login') }}">Log in</a> or <a href="{{ route('register') }}">create a free account</a> to open a place's details.
            @endguest
        </p>

        <div class="search-bar">
            <label class="sr-only" for="place-search">Search places</label>
            <x-icon name="search" size="20" class="search-icon" />
            <input type="search" id="place-search" name="q" value="{{ $filters['q'] }}"
                   placeholder="Search places" maxlength="100"
                   autocomplete="off" enterkeyhint="search">
            <button type="submit" class="btn">Search</button>
        </div>
    </header>

    {{-- ---- PLACE TYPE: pick one, shown as a row of chips (radio buttons underneath) ---- --}}
    @if ($types->isNotEmpty())
        <fieldset class="type-filter">
            <legend class="sr-only">Place type</legend>
            <div class="chip-row type-chips">
                <label class="chip">
                    <input type="radio" name="type" value="" class="sr-only" @checked($filters['type'] === null)>
                    All places
                </label>
                @foreach ($types as $type)
                    <label class="chip">
                        <input type="radio" name="type" value="{{ $type->id }}" class="sr-only" @checked($filters['type'] === $type->id)>
                        {{ $type->name }}
                    </label>
                @endforeach
            </div>
        </fieldset>
    @endif

    <div class="dir-layout">
        {{-- ---- FILTER PANEL ----
             A <dialog>, rendered open: on desktop (and without JavaScript) it's a
             normal sidebar. On phones the script closes it and opens it as a
             bottom sheet; the browser then handles focus and the Esc key. --}}
        <dialog class="dir-filters" id="filter-panel" aria-labelledby="filter-title" open>
            <div class="sheet-head">
                <h2 id="filter-title" class="filter-panel-title">Filters</h2>
                <button type="button" class="btn btn-ghost btn-icon" data-close-filters aria-label="Close filters">
                    <x-icon name="x" />
                </button>
            </div>

            <div class="sheet-body">
                @if ($interests->isNotEmpty())
                    <fieldset class="filter-group">
                        <legend class="filter-title">Experiences</legend>
                        <p class="filter-hint" id="interest-hint">Shows places with any you pick</p>
                        <div class="check-chips" aria-describedby="interest-hint">
                            @foreach ($interests as $interest)
                                <label class="check-chip">
                                    <input type="checkbox" name="interests[]" value="{{ $interest->id }}"
                                           @checked(in_array($interest->id, $filters['interests'], true))>
                                    {{ $interest->name }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endif

                <fieldset class="filter-group">
                    <legend class="filter-title">Budget</legend>
                    <div class="radio-list">
                        <label class="radio-row">
                            <input type="radio" name="budget" value="" @checked($filters['budget'] === null)>
                            <span>Any price</span>
                        </label>
                        @foreach (\App\Http\Controllers\DestinationController::BUDGETS as $level => [$label, $hint])
                            <label class="radio-row">
                                <input type="radio" name="budget" value="{{ $level }}" @checked($filters['budget'] === $level)>
                                <span>{{ $label }} <small>{{ $hint }}</small></span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            </div>

            {{-- Without JavaScript: submits the form. On phones: closes the sheet
                 (the results are already updated behind it). Hidden in the desktop sidebar. --}}
            <div class="sheet-foot">
                <button type="submit" class="btn btn-block" data-show-results>
                    <span data-swap="show-label">Show {{ $total }} {{ $placesWord }}</span>
                </button>
            </div>
        </dialog>

        {{-- ---- RESULTS ----
             The parts marked data-swap are replaced after each change; the sort
             menu and Filters button stay put, so keyboard focus isn't lost. --}}
        <section class="dir-results" id="results" aria-labelledby="results-heading">
            <div class="results-bar">
                {{-- aria-live: screen readers announce the new count after each change --}}
                <h2 id="results-heading" class="results-count" aria-live="polite" data-swap="count">
                    @if ($total === 0)
                        No places found
                    @elseif ($places->hasPages())
                        {{ $places->firstItem() }}–{{ $places->lastItem() }} of {{ $total }} places
                    @else
                        {{ $total }} {{ $placesWord }}
                    @endif
                </h2>

                <div class="results-tools">
                    {{-- Phones only (the script shows it): opens the filter sheet --}}
                    <button type="button" class="btn btn-outline btn-sm filters-toggle" hidden
                            aria-controls="filter-panel" aria-haspopup="dialog">
                        <x-icon name="sliders" size="18" />
                        Filters
                        <span data-swap="filter-count">@if ($panelFilterCount > 0)<span class="filters-count">{{ $panelFilterCount }}<span class="sr-only"> on</span></span>@endif</span>
                    </button>

                    <div class="sort">
                        <label for="sort">Sort by</label>
                        <select id="sort" name="sort">
                            @foreach (\App\Http\Controllers\DestinationController::SORTS as $value => $label)
                                <option value="{{ $value }}" @selected($filters['sort'] === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            {{-- WHAT'S FILTERED: each chip is a link to the same search without it --}}
            <div data-swap="active">
                @if ($activeFilters !== [])
                    <ul class="active-filters" role="list" aria-label="Active filters">
                        @foreach ($activeFilters as $chip)
                            <li>
                                <a class="active-filter" href="{{ $chip['url'] }}">
                                    {{ $chip['label'] }}
                                    <x-icon name="x" size="14" />
                                    <span class="sr-only">(remove filter)</span>
                                </a>
                            </li>
                        @endforeach
                        <li>
                            <a class="clear-filters" href="{{ route('places.index', $filters['sort'] !== 'name' ? ['sort' => $filters['sort']] : []) }}">Clear all</a>
                        </li>
                    </ul>
                @endif
            </div>

            <div class="results-list" data-swap="list">
                @if ($places->isNotEmpty())
                    <div class="dest-grid">
                        @foreach ($places as $destination)
                            <x-destination-card :destination="$destination" />
                        @endforeach
                    </div>

                    {{ $places->onEachSide(1)->links('partials.pagination') }}
                @elseif ($activeFilters !== [])
                    <div class="empty-state">
                        <x-icon name="search" size="32" />
                        <h3>No places match</h3>
                        <p>Try different words or fewer filters.</p>
                        <a class="btn btn-outline" href="{{ route('places.index') }}">Clear all filters</a>
                    </div>
                @else
                    <div class="empty-state">
                        <img class="empty-logo" src="{{ asset('images/icon-512.png') }}" alt="" width="64" height="64">
                        <h3>No places yet</h3>
                        <p>Our team is still checking places around Calauan. Check back soon.</p>
                    </div>
                @endif
            </div>
        </section>
    </div>
</form>
@endsection

@push('scripts')
<script>
    // INSTANT FILTERS + PHONE SHEET. Without this script the page still works:
    // the filters show as a normal panel and the form submits normally.
    (() => {
        const form = document.getElementById('place-filters');
        const panel = document.getElementById('filter-panel');
        const results = document.getElementById('results');
        const search = document.getElementById('place-search');
        const toggle = form.querySelector('.filters-toggle');
        const phone = window.matchMedia('(max-width: 899px)');
        let controller = null;   // lets a newer request cancel an older, slower one
        let typingTimer = null;

        // The CSS uses this class to hide the "Show results" button in the desktop sidebar
        form.classList.add('is-live');

        // The form as a short URL: empty values and the defaults are left out
        function currentUrl() {
            const params = new URLSearchParams();
            for (const [key, value] of new FormData(form)) {
                const clean = key === 'q' ? value.trim() : value;
                if (clean === '' || (key === 'sort' && clean === 'name')) continue;
                params.append(key, clean);
            }
            const query = params.toString();
            return form.action + (query ? '?' + query : '');
        }

        async function update() {
            const url = currentUrl();

            controller?.abort();
            controller = new AbortController();
            results.setAttribute('aria-busy', 'true');

            try {
                const response = await fetch(url, {
                    signal: controller.signal,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (!response.ok) throw new Error(response.status);

                // Copy each data-swap part from the new page into this one
                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                page.querySelectorAll('[data-swap]').forEach((fresh) => {
                    const current = form.querySelector(`[data-swap="${fresh.dataset.swap}"]`);
                    if (current) current.innerHTML = fresh.innerHTML;
                });

                history.replaceState(null, '', url);
                results.removeAttribute('aria-busy');
            } catch (error) {
                if (error.name === 'AbortError') return;
                window.location.href = url;   // something went wrong: load the page normally
            }
        }

        // Checkboxes, radio buttons and the sort menu: update right away
        form.addEventListener('change', (event) => {
            if (event.target !== search) update();
        });

        // Typing: wait until the person pauses, so we don't search on every letter
        search.addEventListener('input', () => {
            clearTimeout(typingTimer);
            typingTimer = setTimeout(update, 350);
        });

        // Enter in the search box, "Search", or "Show N places" in the sheet
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            clearTimeout(typingTimer);
            update();
            if (panel.matches(':modal')) panel.close();
        });

        // ---- PHONES: the filter panel becomes a bottom sheet ----
        function fitToScreen() {
            toggle.hidden = !phone.matches;
            if (phone.matches) {
                panel.close();   // folded away until "Filters" is tapped
            } else if (!panel.open || panel.matches(':modal')) {
                panel.close();
                panel.show();    // a plain, always-open sidebar
            }
        }

        toggle.addEventListener('click', () => panel.showModal());
        form.querySelector('[data-close-filters]').addEventListener('click', () => panel.close());

        // Tapping the dark backdrop (outside the sheet) closes it too
        panel.addEventListener('click', (event) => {
            if (event.target === panel) panel.close();
        });

        fitToScreen();
        phone.addEventListener('change', fitToScreen);
    })();
</script>
@endpush
