@extends('layouts.app')

@section('title', 'My profile')
@section('main_class', 'wide')

{{-- A VISITOR'S PROFILE (ProfileController): who they are, their numbers,
     their preferences and every review they wrote. Saved places have their
     own page (/saved). --}}
@section('content')
    {{-- WHO: photo (or initials), name, email, member since, and the settings link --}}
    <header class="profile-head">
        <x-avatar :user="$user" size="88" class="profile-avatar" />
        <div class="profile-id">
            <h1>{{ $user->name }}</h1>
            <p class="muted">{{ $user->email }}</p>
            <p class="profile-since">Member since {{ $user->created_at->format('F Y') }}</p>
        </div>
        <a class="btn btn-outline btn-sm profile-settings" href="{{ route('account.edit') }}">
            <x-icon name="settings" size="16" /> Account settings
        </a>
    </header>

    {{-- THE NUMBERS: each one opens its list --}}
    <ul class="stat-row profile-stats" role="list" aria-label="My activity">
        <li>
            <a class="card stat stat-link" href="{{ route('saved', ['list' => 'want']) }}">
                <span class="stat-value">{{ $counts['want'] }}</span>
                <span class="stat-label"><x-icon name="heart" size="16" /> Want to go</span>
            </a>
        </li>
        <li>
            <a class="card stat stat-link" href="{{ route('saved', ['list' => 'visited']) }}">
                <span class="stat-value">{{ $counts['visited'] }}</span>
                <span class="stat-label"><x-icon name="flag" size="16" /> Been there</span>
            </a>
        </li>
        <li>
            <a class="card stat stat-link" href="#my-reviews">
                <span class="stat-value">{{ $reviews->count() }}</span>
                <span class="stat-label"><x-icon name="star" size="16" /> {{ \Illuminate\Support\Str::plural('Review', $reviews->count()) }}</span>
            </a>
        </li>
    </ul>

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

    {{-- MY REVIEWS: newest first, each with its place, Edit (on the place page) and Delete --}}
    <section id="my-reviews" class="profile-section" aria-labelledby="reviews-heading">
        <h2 id="reviews-heading">
            My reviews
            @if ($reviews->isNotEmpty())
                <span class="heading-count">({{ $reviews->count() }})</span>
            @endif
        </h2>

        @if ($reviews->isEmpty())
            <div class="empty-state">
                <x-icon name="star" size="32" />
                <h3>No reviews yet</h3>
                <p>Been somewhere in Calauan? Rate it to help other visitors.</p>
                <a class="btn btn-outline" href="{{ route('saved', ['list' => 'visited']) }}">
                    <x-icon name="flag" size="18" /> Places I've been
                </a>
            </div>
        @else
            <ul class="my-reviews" role="list">
                @foreach ($reviews as $review)
                    @php
                        $place = $review->destination;
                        $isLive = $place->isApproved();
                    @endphp
                    <li class="card my-review">
                        <div class="my-review-photo">
                            @if ($place->primaryImage)
                                <img src="{{ $place->primaryImage->url }}" alt="" loading="lazy" decoding="async" width="160" height="120">
                            @else
                                <div class="img-placeholder" aria-hidden="true"></div>
                            @endif
                        </div>

                        <div class="my-review-body">
                            <h3 class="my-review-place">
                                @if ($isLive)
                                    <a href="{{ route('destinations.show', $place) }}#reviews">{{ $place->name }}</a>
                                @else
                                    {{ $place->name }} <span class="muted">(no longer listed)</span>
                                @endif
                            </h3>
                            <p class="my-review-meta">
                                <x-stars :rating="$review->rating" />
                                <time datetime="{{ $review->created_at->toDateString() }}">{{ $review->created_at->format('M j, Y') }}</time>
                                @if ($review->updated_at->gt($review->created_at))
                                    <span>· Edited</span>
                                @endif
                            </p>
                            @if ($review->comment)
                                <p class="my-review-comment">{{ \Illuminate\Support\Str::limit($review->comment, 220) }}</p>
                            @endif

                            <div class="my-review-actions">
                                @if ($isLive)
                                    <a class="btn btn-outline btn-sm" href="{{ route('destinations.show', $place) }}#write-review">
                                        <x-icon name="pencil" size="16" /> Edit
                                    </a>
                                @endif
                                <form method="POST" action="{{ route('reviews.destroy', $place) }}"
                                      data-confirm-title="Delete your review?"
                                      data-confirm="Your review of {{ $place->name }} comes off the place for good. This can't be undone."
                                      data-confirm-button="Delete review">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="from" value="profile">
                                    <button type="submit" class="btn btn-ghost btn-danger btn-sm">
                                        <x-icon name="trash" size="16" /> Delete<span class="sr-only"> your review of {{ $place->name }}</span>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
