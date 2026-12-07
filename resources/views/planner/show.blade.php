@extends('layouts.app')

@section('title', 'Plan a trip')
@section('main_class', 'full')

{{-- THE TRIP PLANNER (PlannerController, App\Services\TripPlanner).
     Left: the form, sent with GET so a plan is a link. Right (below on phones): the plan.
     Two ways to plan: "Build it for me" (kinds of stops) and "I know where" (chosen places).
     Without JavaScript both lists are sent and the chosen mode decides; with it
     (public/js/planner.js), stops can be added and removed, and the location is filled in. --}}
@section('content')
@use('App\Services\TripPlanner')
@use('App\Models\Destination')
@php
    $minutes = fn (int $m) => Destination::formatMinutes($m);
    $pesos = fn (int $p) => '₱' . number_format($p);
    $clock = fn ($t) => $t->format('g:i A');

    // A link to this same plan with other places (swaps, skips, "choose these myself")
    $planLink = fn (array $ids) => route('planner', array_merge(
        request()->except(['mode', 'stops', 'places', 'keep_order']),
        ['mode' => 'pick', 'places' => $ids, 'keep_order' => 1],
    )) . '#plan';

    // The filled rows plus an empty one to fill (planner.js removes the spare one
    // and adds rows with "Add a stop" instead)
    $withSpare = fn (array $rows) => count($rows) < TripPlanner::MAX_STOPS ? [...$rows, ''] : $rows;
    $stopRows = $withSpare($form['stops']);
    $placeRows = $withSpare($form['places']);
@endphp

<div class="container planner">
    <header class="dir-head planner-head">
        <p class="eyebrow"><x-icon name="route" size="16" /> Trip planner</p>
        <h1>Plan your outing</h1>
        <p class="dir-lead">Tell us how much time and money you have and what you'd like to do. We'll line up the stops, check they're open, and add up the cost.</p>
    </header>

    <div class="planner-layout">
        {{-- ================= THE FORM ================= --}}
        <form class="card planner-form" method="GET" action="{{ route('planner') }}#plan" novalidate data-planner-form>
            @if ($savedPlan)
                <input type="hidden" name="plan" value="{{ $savedPlan->id }}">
            @endif
            {{-- 1. HOW TO PLAN --}}
            <fieldset class="mode-toggle planner-mode">
                <legend class="sr-only">How should we plan?</legend>
                <label>
                    <input type="radio" name="mode" value="build" class="sr-only" @checked($form['mode'] === 'build') data-mode>
                    <span>Build it for me</span>
                </label>
                <label>
                    <input type="radio" name="mode" value="pick" class="sr-only" @checked($form['mode'] === 'pick') data-mode>
                    <span>I know where</span>
                </label>
            </fieldset>

            {{-- 2a. KINDS OF STOPS --}}
            <fieldset class="planner-section" data-panel="build">
                <legend class="planner-label">What would you like to do?</legend>
                <p class="planner-hint">In order. We'll pick a place for each.</p>
                <ol class="plan-rows" role="list" data-rows="stops">
                    @foreach ($stopRows as $i => $kind)
                        <li class="plan-row">
                            <span class="plan-row-num" aria-hidden="true">{{ $i + 1 }}</span>
                            <label class="sr-only" for="stop-{{ $i }}">Stop {{ $i + 1 }}</label>
                            <select id="stop-{{ $i }}" name="stops[]">
                                <option value="">Choose…</option>
                                @foreach (TripPlanner::KINDS as $key => $k)
                                    <option value="{{ $key }}" @selected($kind === $key)>{{ $k['label'] }}</option>
                                @endforeach
                            </select>
                            <button type="button" class="plan-row-remove" data-remove-row hidden>
                                <x-icon name="x" size="18" /><span class="sr-only">Remove stop {{ $i + 1 }}</span>
                            </button>
                        </li>
                    @endforeach
                </ol>
                <button type="button" class="btn btn-ghost btn-sm plan-add" data-add-row="stops" hidden>
                    <x-icon name="plus" size="18" /> Add a stop
                </button>
                @if ($errors->has('stops') || $errors->has('stops.*'))
                    <p class="field-error"><x-icon name="alert" size="16" /> {{ $errors->first('stops') ?: $errors->first('stops.*') }}</p>
                @endif
            </fieldset>

            {{-- 2b. CHOSEN PLACES --}}
            <fieldset class="planner-section" data-panel="pick">
                <legend class="planner-label">Where do you want to go?</legend>
                <p class="planner-hint">Up to {{ TripPlanner::MAX_STOPS }} places.</p>
                <ol class="plan-rows" role="list" data-rows="places">
                    @foreach ($placeRows as $i => $placeId)
                        <li class="plan-row">
                            <span class="plan-row-num" aria-hidden="true">{{ $i + 1 }}</span>
                            <label class="sr-only" for="place-{{ $i }}">Place {{ $i + 1 }}</label>
                            <select id="place-{{ $i }}" name="places[]">
                                <option value="">Choose a place…</option>
                                @foreach ($choosable as $type => $places)
                                    <optgroup label="{{ $type }}">
                                        @foreach ($places as $place)
                                            <option value="{{ $place->id }}" @selected((int) $placeId === $place->id)>{{ $place->name }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                            <button type="button" class="plan-row-remove" data-remove-row hidden>
                                <x-icon name="x" size="18" /><span class="sr-only">Remove place {{ $i + 1 }}</span>
                            </button>
                        </li>
                    @endforeach
                </ol>
                <button type="button" class="btn btn-ghost btn-sm plan-add" data-add-row="places" hidden>
                    <x-icon name="plus" size="18" /> Add a place
                </button>
                @if ($errors->has('places') || $errors->has('places.*'))
                    <p class="field-error"><x-icon name="alert" size="16" /> {{ $errors->first('places') ?: $errors->first('places.*') }}</p>
                @endif
                <label class="check planner-check">
                    <input type="checkbox" name="keep_order" value="1" @checked($form['keep_order'])>
                    <span class="check-text">
                        Keep my order
                        <small>Otherwise we'll go in the order with the least travel.</small>
                    </span>
                </label>
            </fieldset>

            {{-- 3. WHEN --}}
            <fieldset class="planner-section">
                <legend class="planner-label">When</legend>
                <div class="planner-pair">
                    <x-input name="date" label="Day" type="date" :value="$form['date']"
                             min="{{ now(Destination::TIMEZONE)->toDateString() }}" />
                    <x-input name="time" label="Start" type="time" :value="$form['time']" step="300" />
                </div>
                <div class="field">
                    <label for="length">Time you have</label>
                    <select id="length" name="length">
                        @foreach (TripPlanner::LENGTHS as $value => $label)
                            <option value="{{ $value }}" @selected((int) $form['length'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </fieldset>

            {{-- 4. BUDGET AND GROUP --}}
            <fieldset class="planner-section">
                <legend class="planner-label">Budget</legend>
                <div class="planner-pair planner-pair-wide">
                    <div class="field">
                        <label for="budget">Total <span class="optional">(optional)</span></label>
                        <div class="peso-input">
                            <span aria-hidden="true">₱</span>
                            <input type="text" id="budget" name="budget" inputmode="numeric" maxlength="9" autocomplete="off"
                                   value="{{ $form['budget'] }}" aria-describedby="budget-hint{{ $errors->has('budget') ? ' budget-error' : '' }}"
                                   @error('budget') aria-invalid="true" @enderror>
                        </div>
                        <p class="field-hint" id="budget-hint">For everyone, rides included.</p>
                        @error('budget')
                            <p class="field-error" id="budget-error"><x-icon name="alert" size="16" /> {{ $message }}</p>
                        @enderror
                    </div>
                    <x-input name="people" label="People" type="number" :value="$form['people']" min="1" max="30" inputmode="numeric" />
                </div>
            </fieldset>

            {{-- 5. GETTING AROUND --}}
            <fieldset class="planner-section">
                <legend class="planner-label">Getting around</legend>
                <div class="ride-options">
                    @foreach (TripPlanner::TRANSPORT as $key => $ride)
                        <label class="ride-option">
                            <input type="radio" name="transport" value="{{ $key }}" class="sr-only" @checked($form['transport'] === $key)>
                            <x-icon :name="$ride['icon']" size="22" />
                            <span class="ride-name">{{ $ride['label'] }}</span>
                        </label>
                    @endforeach
                </div>
                <p class="planner-hint planner-ride-hint">
                    @foreach (TripPlanner::TRANSPORT as $key => $ride)
                        <span data-ride-hint="{{ $key }}">{{ $ride['label'] }}: {{ mb_strtolower($ride['hint']) }}.</span>
                    @endforeach
                </p>

                {{-- Where they start. Without it, the ride to the first stop isn't counted. --}}
                <label class="check planner-check" data-from-here hidden>
                    <input type="checkbox" name="from_here" value="1" @checked($form['from_here'] && $form['lat'])>
                    <span class="check-text">
                        Start from where I am
                        <small data-from-here-status>Counts the ride to the first stop.</small>
                    </span>
                </label>
                <input type="hidden" name="lat" value="{{ $form['lat'] }}" data-lat>
                <input type="hidden" name="lng" value="{{ $form['lng'] }}" data-lng>
                @if ($errors->has('lat') || $errors->has('lng'))
                    <p class="field-error"><x-icon name="alert" size="16" /> {{ $errors->first('lat') ?: $errors->first('lng') }}</p>
                @endif
            </fieldset>

            <button type="submit" class="btn btn-block btn-gold planner-submit">
                <x-icon name="route" size="20" /> {{ $plan ? 'Plan again' : 'Plan my trip' }}
            </button>
        </form>

        {{-- ================= THE PLAN ================= --}}
        <section class="planner-result" id="plan" aria-labelledby="plan-heading" tabindex="-1">
            @if (session('plan_notice'))
                <x-alert type="info" class="plan-alert">{{ session('plan_notice') }}</x-alert>
            @endif
            @if (session('plan_error'))
                <x-alert type="error" class="plan-alert">{{ session('plan_error') }}</x-alert>
            @endif
            @if (! $sent || ($sent && $errors->any()))
                <div class="plan-empty">
                    <span class="plan-empty-icon" aria-hidden="true"><x-icon name="route" size="28" /></span>
                    <h2 id="plan-heading">{{ $errors->any() ? 'Almost there' : 'Your plan shows up here' }}</h2>
                    <p>
                        @if ($errors->any())
                            Fix the highlighted fields, then plan again.
                        @else
                            You'll get the times for each stop, the cost for your group, and a warning if a place is closed or it runs over.
                        @endif
                    </p>
                </div>
            @elseif (! $plan)
                <div class="plan-empty">
                    <span class="plan-empty-icon" aria-hidden="true"><x-icon name="map-pin" size="28" /></span>
                    <h2 id="plan-heading">No places found for that</h2>
                    <p>There's no place listed yet for {{ \Illuminate\Support\Arr::join(array_map(fn ($k) => mb_strtolower(TripPlanner::KINDS[$k]['label'] ?? $k), array_unique($form['stops'])), ', ', ' or ') }}. Try other kinds of stops.</p>
                </div>
            @else
                @php
                    $stops = $plan['stops'];
                    $fits = $plan['problems'] === 0;
                    $budget = $form['budget'] !== '' && $form['budget'] !== null ? (int) $form['budget'] : null;
                    $people = (int) $form['people'];
                    $timeShare = min(100, round($plan['used_minutes'] / max(1, (int) $form['length']) * 100));
                    $costShare = $budget ? min(100, round($plan['cost_typical'] / max(1, $budget) * 100)) : null;
                    $ride = TripPlanner::TRANSPORT[$form['transport']];

                    // Google Maps with every stop on the way
                    $points = collect($stops)->map(fn ($s) => $s['place']->latitude . ',' . $s['place']->longitude);
                    $origin = $form['lat'] ? $form['lat'] . ',' . $form['lng'] : $points->first();
                    $mapsUrl = 'https://www.google.com/maps/dir/?api=1&origin=' . $origin
                        . '&destination=' . $points->last()
                        . ($points->count() > 2 || ($form['lat'] && $points->count() > 1) ? '&waypoints=' . urlencode($points->slice($form['lat'] ? 0 : 1, -1)->implode('|')) : '')
                        . '&travelmode=' . ($form['transport'] === 'walk' ? 'walking' : 'driving');

                    $road = $plan['road'];
                    $mapData = [
                        // The real road line when TomTom gave one; else straight lines between the pins
                        'line' => $road['points'] ?? null,
                        'origin' => $form['lat'] ? [(float) $form['lat'], (float) $form['lng']] : null,
                        'stops' => collect($stops)->map(fn ($s) => [
                            'lat' => (float) $s['place']->latitude,
                            'lng' => (float) $s['place']->longitude,
                            'name' => $s['place']->name,
                        ])->all(),
                    ];
                @endphp

                <header class="plan-head">
                    <div>
                        @if ($savedPlan)
                            <p class="plan-saved-as"><x-icon name="heart" size="14" /> Saved plan</p>
                        @endif
                        <h2 id="plan-heading">{{ $savedPlan ? $savedPlan->title() : 'Your plan' }}</h2>
                        <p class="plan-when">
                            {{ $plan['start']->format('l, j M') }} ·
                            {{ $clock($plan['start']) }} – {{ $clock($plan['end']) }}
                        </p>
                    </div>
                    <span @class(['plan-status', 'is-ok' => $fits, 'is-warn' => ! $fits])>
                        <x-icon :name="$fits ? 'check' : 'alert'" size="16" />
                        {{ $fits ? 'Fits your time' . ($budget !== null ? ' and budget' : '') : ($plan['problems'] === 1 ? '1 thing to fix' : $plan['problems'] . ' things to fix') }}
                    </span>
                </header>

                {{-- TIME AND MONEY --}}
                <div class="plan-meters">
                    <div @class(['plan-meter', 'is-over' => $plan['over_time'] > 0])>
                        <p class="plan-meter-label"><x-icon name="clock" size="16" /> Time</p>
                        <p class="plan-meter-value">{{ $minutes($plan['used_minutes']) }}</p>
                        <p class="plan-meter-of">of {{ TripPlanner::LENGTHS[(int) $form['length']] }}</p>
                        <div class="plan-bar" aria-hidden="true"><span style="--share: {{ $timeShare }}%"></span></div>
                    </div>
                    <div @class(['plan-meter', 'is-over' => $plan['over_budget'] > 0])>
                        <p class="plan-meter-label"><x-icon name="wallet" size="16" /> Cost{{ $people > 1 ? " for $people" : '' }}</p>
                        <p class="plan-meter-value">{{ $plan['cost_typical'] === 0 && ! $plan['cost_unknown'] ? 'Free' : 'about ' . $pesos($plan['cost_typical']) }}</p>
                        <p class="plan-meter-of">
                            @if ($budget !== null)
                                of {{ $pesos($budget) }}
                            @else
                                No budget set
                            @endif
                            @if ($plan['cost_max'] > $plan['cost_min'])
                                · {{ $pesos($plan['cost_min']) }}–{{ number_format($plan['cost_max']) }}
                            @endif
                        </p>
                        @if ($costShare !== null)
                            <div class="plan-bar" aria-hidden="true"><span style="--share: {{ $costShare }}%"></span></div>
                        @endif
                    </div>
                </div>

                {{-- WHAT DOESN'T FIT --}}
                @php
                    $notes = [];
                    if ($plan['over_time'] > 0) {
                        $notes[] = 'It runs ' . $minutes($plan['over_time']) . ' over your ' . TripPlanner::LENGTHS[(int) $form['length']] . '.';
                    }
                    if ($plan['over_budget'] > 0) {
                        $notes[] = 'It\'s about ' . $pesos($plan['over_budget']) . ' over your ' . $pesos($budget) . ' budget.';
                    }
                    $troubled = collect($stops)->filter(fn ($s) => $s['status'] === 'closed' || $s['closes_early'])->count();
                    if ($troubled > 0) {
                        $notes[] = $troubled === 1 ? 'One place isn\'t open for your whole visit. See below.' : "$troubled places aren't open for your whole visit. See below.";
                    }
                @endphp
                @if ($notes)
                    <x-alert type="warning" class="plan-alert">
                        <ul role="list">
                            @foreach ($notes as $note)
                                <li>{{ $note }}</li>
                            @endforeach
                        </ul>
                    </x-alert>
                @endif
                @if ($plan['missing'])
                    <x-alert type="info" class="plan-alert">
                        No place listed for {{ \Illuminate\Support\Arr::join(array_map('mb_strtolower', $plan['missing']), ', ', ' or ') }} yet, so we left {{ count($plan['missing']) === 1 ? 'it' : 'them' }} out.
                    </x-alert>
                @endif
                @if ($plan['might_go_over'])
                    <p class="plan-aside">If everyone spends at the high end, it could reach {{ $pesos($plan['cost_max']) }}.</p>
                @endif

                {{-- STOP TO SKIP --}}
                @if ($plan['skips'])
                    <div class="plan-skips">
                        <p class="plan-skips-title">Or leave one out</p>
                        <ul role="list">
                            @foreach ($plan['skips'] as $skip)
                                <li>
                                    <span>
                                        Skip <strong>{{ $skip['place']->name }}</strong>
                                        <small>
                                            @if ($skip['saves_minutes'] > 0) saves {{ $minutes($skip['saves_minutes']) }} @endif
                                            @if ($skip['saves_minutes'] > 0 && $skip['saves_pesos'] > 0) and @endif
                                            @if ($skip['saves_pesos'] > 0) about {{ $pesos($skip['saves_pesos']) }} @endif
                                        </small>
                                    </span>
                                    <a class="btn btn-outline btn-sm" href="{{ $planLink($skip['place_ids']) }}">Skip it<span class="sr-only">: {{ $skip['place']->name }}</span></a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                {{-- THE TIMELINE --}}
                <ol class="plan-timeline" role="list">
                    @if ($form['lat'])
                        <li class="plan-point">
                            <span class="plan-time">{{ $clock($plan['start']) }}</span>
                            <span class="plan-dot" aria-hidden="true"></span>
                            <span class="plan-point-text">Start from where you are</span>
                        </li>
                    @endif

                    @foreach ($stops as $n => $stop)
                        @php
                            $place = $stop['place'];
                            $estimate = $stop['estimate'];
                            $hasTrouble = $stop['status'] === 'closed' || $stop['closes_early'];
                        @endphp

                        @if ($stop['leg'])
                            <li class="plan-leg">
                                <span class="plan-time" aria-hidden="true"></span>
                                <span class="plan-leg-line" aria-hidden="true"></span>
                                <span class="plan-leg-text">
                                    <x-icon :name="$stop['leg']['fare'] === 0 && $stop['leg']['km'] < 0.2 ? 'walk' : $ride['icon']" size="16" />
                                    @if ($stop['leg']['km'] < 0.2)
                                        Next door, a short walk
                                    @else
                                        {{ $stop['leg']['km'] }} km · about {{ $minutes($stop['leg']['minutes']) }}
                                        @if ($stop['leg']['fare'] > 0) · {{ $pesos($stop['leg']['fare']) }} fare @endif
                                    @endif
                                </span>
                            </li>
                        @endif

                        <li @class(['plan-stop', 'has-trouble' => $hasTrouble])>
                            <span class="plan-time">{{ $clock($stop['start']) }}</span>
                            <span class="plan-num" aria-hidden="true">{{ $n + 1 }}</span>
                            <article class="plan-card">
                                <div class="plan-card-main">
                                    <span class="plan-photo">
                                        @if ($place->primaryImage)
                                            <img src="{{ $place->primaryImage->url }}" alt="" width="72" height="72" loading="lazy">
                                        @else
                                            <x-icon name="map-pin" size="22" />
                                        @endif
                                    </span>
                                    <div class="plan-card-text">
                                        <p class="plan-card-type">
                                            {{ $place->category?->name }}
                                            @if ($plan['kinds'])
                                                <span aria-hidden="true">·</span> {{ TripPlanner::KINDS[$plan['kinds'][$n]]['label'] }}
                                            @endif
                                        </p>
                                        <h3 class="plan-card-name">
                                            <a href="{{ route('destinations.show', $place) }}">{{ $place->name }}</a>
                                        </h3>
                                        <p class="plan-card-facts">
                                            <span>Stay {{ $estimate->minutesLabel() }}, until {{ $clock($stop['leave']) }}</span>
                                            <span>
                                                @if (! $stop['cost'])
                                                    Cost not listed
                                                @elseif ($stop['cost']['max'] === 0)
                                                    Free
                                                @else
                                                    {{ $estimate->spendGuessed ? 'about ' : '' }}{{ $stop['cost']['min'] === $stop['cost']['max'] ? $pesos($stop['cost']['min']) : $pesos($stop['cost']['min']) . '–' . number_format($stop['cost']['max']) }}{{ $people > 1 ? ' for ' . $people : '' }}
                                                @endif
                                            </span>
                                        </p>
                                        <p @class(['plan-open', 'is-open' => in_array($stop['status'], ['open', 'waits']) && ! $stop['closes_early'], 'is-closed' => $hasTrouble])>
                                            @switch(true)
                                                @case($stop['status'] === 'closed')
                                                    Closed when you arrive at {{ $clock($stop['arrive']) }}{{ $stop['opens_at'] ? ', opens ' . $clock($stop['opens_at']) : '' }}
                                                    @break
                                                @case($stop['closes_early'])
                                                    Closes at {{ $clock($stop['closes_at']) }}, before your visit ends
                                                    @break
                                                @case($stop['status'] === 'waits')
                                                    Opens {{ $clock($stop['start']) }}, so you wait {{ $minutes($stop['wait']) }}
                                                    @break
                                                @case($stop['status'] === 'open')
                                                    {{ $stop['closes_at'] ? 'Open until ' . $clock($stop['closes_at']) : 'Open 24 hours' }}
                                                    @break
                                                @default
                                                    Hours not listed. Check before you go.
                                            @endswitch
                                        </p>
                                        @if ($stop['liked'])
                                            <p class="plan-liked"><x-icon name="heart" size="14" /> Fits what you like</p>
                                        @endif
                                    </div>
                                </div>

                                @if ($stop['swaps'])
                                    <div class="plan-swaps">
                                        <p class="plan-swaps-title">Try instead</p>
                                        <ul role="list">
                                            @foreach ($stop['swaps'] as $swap)
                                                <li>
                                                    <span>
                                                        <strong>{{ $swap['place']->name }}</strong>
                                                        @if ($swap['why'])
                                                            <small>{{ implode(' · ', $swap['why']) }}</small>
                                                        @endif
                                                    </span>
                                                    <a class="btn btn-outline btn-sm" href="{{ $planLink($swap['place_ids']) }}">Swap<span class="sr-only">: {{ $place->name }} for {{ $swap['place']->name }}</span></a>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif
                            </article>
                        </li>
                    @endforeach

                    <li class="plan-point">
                        <span class="plan-time">{{ $clock($plan['end']) }}</span>
                        <span class="plan-dot" aria-hidden="true"></span>
                        <span class="plan-point-text">Done{{ $plan['over_time'] === 0 && $plan['used_minutes'] < (int) $form['length'] ? ', with ' . $minutes((int) $form['length'] - $plan['used_minutes']) . ' to spare' : '' }}</span>
                    </li>
                </ol>

                {{-- MAP: numbered pins in order (public/js/planner-map.js). The list above carries the info. --}}
                <div class="plan-map" data-plan-map data-plan='@json($mapData)' role="img"
                     aria-label="Map of the {{ count($stops) }} stops in order"></div>

                {{-- SAVE: visitors save it (or the changes to a saved one); guests log in first --}}
                @php
                    $planFields = [
                        'places' => collect($stops)->map(fn ($s) => $s['place']->id)->all(),
                        'date' => $plan['start']->toDateString(),
                        'time' => $plan['start']->format('H:i'),
                        'length' => (int) $form['length'],
                        'budget' => $budget,
                        'people' => $people,
                        'transport' => $form['transport'],
                    ];
                @endphp
                @if (auth()->user()?->role === 'user')
                    <div class="plan-save">
                        @if ($savedPlan)
                            <form method="POST" action="{{ route('plans.update', $savedPlan) }}">
                                @csrf
                                @method('PATCH')
                                @include('planner._plan-fields', ['fields' => $planFields])
                                <button type="submit" class="btn btn-gold"><x-icon name="check" size="18" /> Save changes</button>
                            </form>
                            <form method="POST" action="{{ route('plans.store') }}">
                                @csrf
                                @include('planner._plan-fields', ['fields' => $planFields])
                                <button type="submit" class="btn btn-ghost">Save as a new plan</button>
                            </form>
                            <a class="plan-save-link" href="{{ route('saved.plans') }}">My saved plans</a>
                        @else
                            <form method="POST" action="{{ route('plans.store') }}" class="plan-save-form">
                                @csrf
                                @include('planner._plan-fields', ['fields' => $planFields])
                                <div class="plan-save-name">
                                    <label for="plan-name">Name <span class="optional">(optional)</span></label>
                                    <input type="text" id="plan-name" name="name" maxlength="80" autocomplete="off"
                                           placeholder="{{ $plan['start']->format('D j M') }} · {{ count($stops) }} {{ count($stops) === 1 ? 'stop' : 'stops' }}">
                                </div>
                                <button type="submit" class="btn btn-gold"><x-icon name="heart" size="18" /> Save plan</button>
                            </form>
                        @endif
                    </div>
                @elseif (! auth()->check())
                    <div class="plan-save">
                        <a class="btn btn-gold" href="{{ route('planner.login', request()->query()) }}">
                            <x-icon name="heart" size="18" /> Log in to save this plan
                        </a>
                    </div>
                @endif

                <div class="plan-actions">
                    <a class="btn" href="{{ $mapsUrl }}" target="_blank" rel="noopener">
                        <x-icon name="map-pin" size="18" /> Open the route in Google Maps
                        <span class="sr-only">(opens in a new tab)</span>
                    </a>
                    <button type="button" class="btn btn-outline" data-copy-link hidden>
                        <x-icon name="note" size="18" /> <span data-copy-label>Copy link to this plan</span>
                    </button>
                    @if ($plan['kinds'])
                        <a class="btn btn-ghost" href="{{ $planLink(collect($stops)->map(fn ($s) => $s['place']->id)->all()) }}">Change the places myself</a>
                    @endif
                </div>

                <p class="plan-small">
                    Costs are estimates{{ $people > 1 ? ' for ' . $people . ' people' : '' }}. “About” means the place hasn't listed its usual spend or visit length, so we guessed from its type.
                    @if ($road)
                        Rides follow the roads{{ $form['transport'] === 'car' ? ', with the usual traffic for that time' : '' }}{{ TripPlanner::isTricycle($form['transport']) ? ", at a tricycle's pace" : '' }}.
                        @if ($form['transport'] !== 'walk' && $road['traffic_delay_minutes'] > 0)
                            That includes about {{ $minutes($road['traffic_delay_minutes']) }} of traffic.
                        @endif
                    @else
                        Rides are worked out from the distance, so they're rough.
                    @endif
                    {{ $form['transport'] === 'car' ? "Fuel and parking aren't counted." : '' }}
                    @if ($form['transport'] === 'tricycle')
                        Fares are ₱{{ TripPlanner::FARE_REGULAR }} a person for each ride.
                    @elseif ($form['transport'] === 'special')
                        Fares are ₱{{ TripPlanner::FARE_SPECIAL }} a tricycle for each ride, {{ TripPlanner::RIDERS_PER_TRICYCLE }} people to a tricycle.
                    @endif
                    {{ $form['lat'] ? '' : "The ride to the first stop isn't counted." }}
                </p>
            @endif
        </section>
    </div>
</div>

{{-- Empty rows for "Add a stop" / "Add a place" (planner.js copies them) --}}
<template data-row-template="stops">
    <li class="plan-row">
        <span class="plan-row-num" aria-hidden="true"></span>
        <label class="sr-only" for="">Stop</label>
        <select name="stops[]">
            <option value="">Choose…</option>
            @foreach (TripPlanner::KINDS as $key => $k)
                <option value="{{ $key }}">{{ $k['label'] }}</option>
            @endforeach
        </select>
        <button type="button" class="plan-row-remove" data-remove-row>
            <x-icon name="x" size="18" /><span class="sr-only">Remove stop</span>
        </button>
    </li>
</template>
<template data-row-template="places">
    <li class="plan-row">
        <span class="plan-row-num" aria-hidden="true"></span>
        <label class="sr-only" for="">Place</label>
        <select name="places[]">
            <option value="">Choose a place…</option>
            @foreach ($choosable as $type => $places)
                <optgroup label="{{ $type }}">
                    @foreach ($places as $place)
                        <option value="{{ $place->id }}">{{ $place->name }}</option>
                    @endforeach
                </optgroup>
            @endforeach
        </select>
        <button type="button" class="plan-row-remove" data-remove-row>
            <x-icon name="x" size="18" /><span class="sr-only">Remove place</span>
        </button>
    </li>
</template>
@endsection

@push('styles')
    @if ($plan)
        <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
              integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    @endif
@endpush

@push('scripts')
    @if ($plan)
        <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
                integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    @endif
    <script src="{{ asset('js/planner.js') }}"></script>
@endpush
