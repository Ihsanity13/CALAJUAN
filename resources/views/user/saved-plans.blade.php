@extends('layouts.app')

@section('title', 'Saved plans')
@section('main_class', 'full')

{{-- SAVED TRIP PLANS (TripPlanController@index), the third tab of the Saved page.
     Each plan shows its day, time and choices, and its stops in order. "Open"
     plans it again in the planner with today's hours, prices and roads. --}}
@section('content')
@php
    $rides = \App\Services\TripPlanner::TRANSPORT;
@endphp

<div class="container saved-page">
    @include('user._saved-head', ['active' => 'plans'])

    @if ($plans->isEmpty())
        <div class="empty-state">
            <x-icon name="route" size="32" />
            <h2 class="h3">No saved plans yet</h2>
            <p>Plan an outing, then tap <strong>Save plan</strong> to keep it here.</p>
            <a class="btn" href="{{ route('planner') }}"><x-icon name="route" size="18" /> Plan a trip</a>
        </div>
    @else
        <p class="results-count saved-count">
            {{ $plans->count() }} {{ \Illuminate\Support\Str::plural('plan', $plans->count()) }}
            <a class="clear-filters" href="{{ route('planner') }}">Plan another</a>
        </p>

        <ul class="trip-list" role="list">
            @foreach ($plans as $plan)
                @php
                    $stops = $plan->stops($places);
                    $past = $plan->isPast();
                    $renameId = 'rename-' . $plan->id;
                @endphp
                <li>
                    <article @class(['card', 'trip-card', 'is-past' => $past]) aria-labelledby="plan-{{ $plan->id }}">
                        {{-- The day, like a calendar page --}}
                        <div class="trip-day" aria-hidden="true">
                            <span class="trip-day-month">{{ $plan->starts_on->format('M') }}</span>
                            <span class="trip-day-num">{{ $plan->starts_on->format('j') }}</span>
                            <span class="trip-day-week">{{ $plan->starts_on->format('D') }}</span>
                        </div>

                        <div class="trip-body">
                            <h2 class="trip-title" id="plan-{{ $plan->id }}">
                                <a href="{{ route('plans.show', $plan) }}">{{ $plan->title() }}</a>
                                @if ($past)
                                    <span class="trip-past">Past</span>
                                @endif
                            </h2>
                            <p class="trip-meta">
                                <span>{{ $plan->starts_on->format('l, j M Y') }}</span>
                                <span>{{ \App\Models\DestinationHour::format($plan->starts_at) }}</span>
                                <span>{{ $plan->lengthLabel() }}</span>
                            </p>
                            <p class="trip-meta">
                                <span>{{ $plan->people }} {{ $plan->people === 1 ? 'person' : 'people' }}</span>
                                <span>{{ $plan->budget !== null ? '₱' . number_format($plan->budget) . ' budget' : 'No budget set' }}</span>
                                <span>{{ $rides[$plan->transport]['label'] ?? $plan->transport }}</span>
                            </p>

                            <ol class="trip-stops" role="list" aria-label="Stops">
                                @foreach ($stops as $n => $stop)
                                    <li @class(['is-gone' => ! $stop['place']])>
                                        <span class="trip-stop-num" aria-hidden="true">{{ $n + 1 }}</span>
                                        @if ($stop['place'])
                                            {{ $stop['place']->name }}
                                        @else
                                            No longer listed
                                        @endif
                                    </li>
                                @endforeach
                            </ol>

                            <div class="trip-actions">
                                <a class="btn btn-sm" href="{{ route('plans.show', $plan) }}">
                                    <x-icon name="route" size="16" /> Open<span class="sr-only"> {{ $plan->title() }}</span>
                                </a>

                                <details class="trip-rename">
                                    <summary class="btn btn-ghost btn-sm">
                                        <x-icon name="pencil" size="16" /> Rename<span class="sr-only"> {{ $plan->title() }}</span>
                                    </summary>
                                    <form method="POST" action="{{ route('plans.update', $plan) }}">
                                        @csrf
                                        @method('PATCH')
                                        <label class="sr-only" for="{{ $renameId }}">New name</label>
                                        <input type="text" id="{{ $renameId }}" name="name" value="{{ $plan->name }}" maxlength="80"
                                               placeholder="{{ $plan->starts_on->format('D j M') }} · {{ count($plan->place_ids) }} {{ count($plan->place_ids) === 1 ? 'stop' : 'stops' }}">
                                        <button type="submit" class="btn btn-sm">Save</button>
                                    </form>
                                </details>

                                <form method="POST" action="{{ route('plans.destroy', $plan) }}" class="trip-delete"
                                      data-confirm-title="Delete &ldquo;{{ $plan->title() }}&rdquo;?"
                                      data-confirm="The plan comes off your Saved page. The places in it aren't affected."
                                      data-confirm-button="Delete plan">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-ghost btn-danger btn-sm">
                                        <x-icon name="trash" size="16" /> Delete<span class="sr-only"> {{ $plan->title() }}</span>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </article>
                </li>
            @endforeach
        </ul>
    @endif
</div>
@endsection
