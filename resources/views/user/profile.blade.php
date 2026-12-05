@extends('layouts.app')

@section('title', 'My profile')
@section('main_class', 'wide')

{{-- A visitor's profile: their saved places ($saved, from SavedPlaceController) --}}
@section('content')
    <div class="page-head">
        <div>
            <h1>Hi, {{ auth()->user()->name }}</h1>
            <p class="muted">{{ auth()->user()->email }}</p>
        </div>
    </div>

    {{-- PREFERENCES: a summary with an Edit link, or a nudge if they haven't set them yet --}}
    <section class="profile-section" aria-labelledby="prefs-heading">
        @if ($user->preference)
            <div class="pref-summary">
                <div class="pref-summary-head">
                    <h2 id="prefs-heading">Your preferences</h2>
                    <a class="btn btn-outline btn-sm" href="{{ route('preferences.edit') }}">
                        <x-icon name="pencil" size="16" /> Edit
                    </a>
                </div>
                <dl class="pref-list">
                    <div>
                        <dt>Enjoys</dt>
                        <dd>
                            <ul class="interest-list" role="list">
                                @foreach ($user->preferredInterests as $interest)
                                    <x-interest-pill :interest="$interest" tag="li" />
                                @endforeach
                            </ul>
                        </dd>
                    </div>
                    <div>
                        <dt>Place types</dt>
                        <dd>{{ $user->preferredCategories->isNotEmpty() ? $user->preferredCategories->pluck('name')->join(', ', ' and ') : 'Open to anything' }}</dd>
                    </div>
                    <div>
                        <dt>Budget</dt>
                        <dd>{{ $user->preference->budgetLabel() }}</dd>
                    </div>
                    <div>
                        <dt>Distance</dt>
                        <dd>{{ $user->preference->distanceLabel() }}</dd>
                    </div>
                </dl>
            </div>
        @else
            <div class="pref-nudge">
                <span class="pref-nudge-icon" aria-hidden="true"><x-icon name="compass" size="28" /></span>
                <div class="pref-nudge-text">
                    <h2 id="prefs-heading">Get suggestions that fit you</h2>
                    <p>Tell us what you enjoy, your budget and how far you'd go. It takes a minute.</p>
                </div>
                <a class="btn btn-gold" href="{{ route('preferences.edit') }}">Set preferences</a>
            </div>
        @endif
    </section>

    {{-- id="saved": the "Saved" links in the menu jump straight here --}}
    <section id="saved" aria-labelledby="saved-heading">
        <h2 id="saved-heading">
            Saved places
            @if ($saved->isNotEmpty())
                <span class="heading-count">({{ $saved->count() }})</span>
            @endif
        </h2>

        @if ($saved->isEmpty())
            <div class="empty-state">
                <x-icon name="heart" size="32" />
                <h3>No saved places yet</h3>
                <p>Tap <strong>Save</strong> on any place to keep it here for later.</p>
                <a class="btn" href="{{ route('places.index') }}">
                    <x-icon name="compass" size="18" /> Explore places
                </a>
            </div>
        @else
            <div class="dest-grid">
                @foreach ($saved as $destination)
                    <x-destination-card :destination="$destination" />
                @endforeach
            </div>
        @endif
    </section>
@endsection
