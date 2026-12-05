@extends('layouts.app')

@section('title', $isSetup ? 'Set your preferences' : 'Your preferences')
@section('main_class', 'form-wide')

{{-- A VISITOR'S PREFERENCES (PreferenceController).
     $isSetup: first time, right after signing up. The page then welcomes them
     and offers "Skip for now"; later it's a plain edit page reached from the profile.
     old(...) refills the form after a validation error; otherwise the saved choices ($chosen) show. --}}
@section('content')
@php
    // The ticked boxes and radios. old() comes back as strings, so compare as strings.
    $pickedInterests = array_map('strval', (array) old('interests', $chosen['interests']));
    $pickedCategories = array_map('strval', (array) old('categories', $chosen['categories']));
    $pickedBudget = (string) old('budget', $chosen['budget']);
    $pickedDistance = (string) old('distance', $chosen['distance']);
@endphp

    <div class="page-head pref-head">
        <div>
            @if ($isSetup)
                <p class="eyebrow">Welcome, {{ auth()->user()->name }}</p>
                <h1>What are you into?</h1>
                <p class="muted">Tell us a little about how you like to explore, and we'll suggest places around Calauan that fit. It takes a minute, and you can change it anytime.</p>
            @else
                <a class="back-link" href="{{ route('user.profile') }}">
                    <x-icon name="arrow-left" size="18" /> My profile
                </a>
                <h1>Your preferences</h1>
                <p class="muted">We use these to suggest places for you.</p>
            @endif
        </div>
    </div>

    <form method="POST" action="{{ route('preferences.update') }}" class="pref-form" novalidate>
        @csrf
        @method('PUT')

        {{-- 1. INTERESTS (required) --}}
        <fieldset class="pref-section" @error('interests') aria-describedby="interests-error" @enderror>
            <legend class="pref-title">What do you enjoy?</legend>
            <p class="pref-hint">Pick at least one. Places that match more of these rank higher.</p>
            <div class="check-chips">
                @foreach ($interests as $interest)
                    <label class="check-chip">
                        <input type="checkbox" name="interests[]" value="{{ $interest->id }}"
                               @checked(in_array((string) $interest->id, $pickedInterests, true))>
                        {{ $interest->name }}
                    </label>
                @endforeach
            </div>
            @if ($errors->has('interests') || $errors->has('interests.*'))
                <p class="field-error" id="interests-error">
                    <x-icon name="alert" size="16" />
                    {{ $errors->first('interests') ?: $errors->first('interests.*') }}
                </p>
            @endif
        </fieldset>

        {{-- 2. PLACE TYPES (optional) --}}
        <fieldset class="pref-section">
            <legend class="pref-title">Places you like to go <span class="optional">(optional)</span></legend>
            <p class="pref-hint">Leave these empty if you're open to anything.</p>
            <div class="check-chips">
                @foreach ($categories as $category)
                    <label class="check-chip">
                        <input type="checkbox" name="categories[]" value="{{ $category->id }}"
                               @checked(in_array((string) $category->id, $pickedCategories, true))>
                        {{ $category->name }}
                    </label>
                @endforeach
            </div>
            @error('categories.*')
                <p class="field-error"><x-icon name="alert" size="16" /> {{ $message }}</p>
            @enderror
        </fieldset>

        {{-- 3. BUDGET: a ceiling, like the budget filter on /places --}}
        <fieldset class="pref-section">
            <legend class="pref-title">Your budget</legend>
            <p class="pref-hint">We'll leave out places above it.</p>
            <div class="choice-cards pref-choices">
                <label class="choice-card">
                    <input type="radio" name="budget" value="" @checked($pickedBudget === '')>
                    <span class="choice-text">
                        <strong>Any price</strong>
                        <small>Show me everything</small>
                    </span>
                </label>
                @foreach (\App\Models\Destination::BUDGET_CHOICES as $level => [$label, $hint])
                    <label class="choice-card">
                        <input type="radio" name="budget" value="{{ $level }}" @checked($pickedBudget === (string) $level)>
                        <span class="choice-text">
                            <strong>{{ $label }}</strong>
                            <small>{{ $hint }}</small>
                        </span>
                    </label>
                @endforeach
            </div>
            @error('budget')
                <p class="field-error"><x-icon name="alert" size="16" /> {{ $message }}</p>
            @enderror
        </fieldset>

        {{-- 4. DISTANCE --}}
        <fieldset class="pref-section">
            <legend class="pref-title">How far would you go?</legend>
            <p class="pref-hint">Measured from where you are when you ask for suggestions. Your browser will ask before sharing your location.</p>
            <div class="choice-cards pref-choices">
                <label class="choice-card">
                    <input type="radio" name="distance" value="" @checked($pickedDistance === '')>
                    <span class="choice-text">
                        <strong>Any distance</strong>
                        <small>Distance doesn't matter</small>
                    </span>
                </label>
                @foreach (\App\Models\UserPreference::DISTANCES as $km => [$label, $hint])
                    <label class="choice-card">
                        <input type="radio" name="distance" value="{{ $km }}" @checked($pickedDistance === (string) $km)>
                        <span class="choice-text">
                            <strong>{{ $label }}</strong>
                            <small>{{ $hint }}</small>
                        </span>
                    </label>
                @endforeach
            </div>
            @error('distance')
                <p class="field-error"><x-icon name="alert" size="16" /> {{ $message }}</p>
            @enderror
        </fieldset>

        <div class="form-actions pref-actions">
            @if ($isSetup)
                <button type="submit" class="btn btn-gold">Save preferences</button>
                <a class="btn btn-ghost" href="{{ route('preferences.skip') }}">Skip for now</a>
            @else
                <button type="submit" class="btn">Save changes</button>
                <a class="btn btn-ghost" href="{{ route('user.profile') }}">Cancel</a>
            @endif
        </div>
    </form>
@endsection
