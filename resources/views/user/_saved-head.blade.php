{{-- THE SAVED PAGE'S TITLE AND TABS: "Want to go" and "Been there" (saved places,
     SavedPlaceController) and "Plans" (saved trip plans, TripPlanController).
     Expects $active ('want', 'visited' or 'plans') and $counts (the same keys). --}}
<header class="dir-head">
    <p class="eyebrow">
        <x-icon name="heart" size="16" />
        My trip list
    </p>
    <h1>Saved</h1>
    <p class="dir-lead">Places you want to visit, the ones you've been to, and your trip plans. Your notes are private.</p>
</header>

<nav class="list-tabs" aria-label="Saved lists">
    @foreach (\App\Services\SavedPlaces::LISTS as $key => $label)
        <a class="list-tab" href="{{ route('saved', ['list' => $key]) }}" @if ($active === $key) aria-current="page" @endif>
            <x-icon :name="$key === 'want' ? 'heart' : 'flag'" size="18" />
            {{ $label }}
            <span class="list-tab-count">{{ $counts[$key] }}</span>
        </a>
    @endforeach
    <a class="list-tab" href="{{ route('saved.plans') }}" @if ($active === 'plans') aria-current="page" @endif>
        <x-icon name="route" size="18" />
        Plans
        <span class="list-tab-count">{{ $counts['plans'] }}</span>
    </a>
</nav>
