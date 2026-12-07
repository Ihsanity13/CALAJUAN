{{-- THE REVIEW FORM, for writing a new review or editing your own.
     @include('destinations._review-form', ['destination' => $d, 'review' => $myReview])
     $review: null = new review (POST), a Review = editing it (PUT).
     The stars are 5 radio buttons; CSS colors the chosen star and the ones before it
     (and previews on hover). Keyboard: Tab to the stars, then the arrow keys. --}}
@php
    $editing = $review !== null;
    $words = [1 => 'Terrible', 2 => 'Poor', 3 => 'Okay', 4 => 'Good', 5 => 'Excellent'];
    $chosen = (int) old('rating', $review?->rating);
    // a unique start for the ids, in case the page ever shows two forms
    $id = $editing ? 'edit-review' : 'new-review';
@endphp

<form method="POST" action="{{ route($editing ? 'reviews.update' : 'reviews.store', $destination) }}" class="review-form" novalidate>
    @csrf
    @if ($editing)
        @method('PUT')
    @endif

    <fieldset class="star-input" id="{{ $id }}-rating" @error('rating') aria-describedby="{{ $id }}-rating-error" @enderror>
        <legend class="field-label">Your rating</legend>
        <div class="star-choices">
            @foreach ($words as $value => $word)
                <input type="radio" class="sr-only" id="{{ $id }}-{{ $value }}" name="rating" value="{{ $value }}"
                       @checked($chosen === $value) @if ($value === 1) required @endif>
                <label for="{{ $id }}-{{ $value }}" title="{{ $word }}">
                    <x-icon name="star" size="32" fill="currentColor" />
                    <span class="sr-only">{{ $value }} {{ \Illuminate\Support\Str::plural('star', $value) }}, {{ $word }}</span>
                </label>
            @endforeach
            {{-- "Good", "Excellent"... filled in by CSS for the chosen star (screen readers get the label above) --}}
            <span class="star-word" aria-hidden="true"></span>
        </div>
        @error('rating')
            <p class="field-error" id="{{ $id }}-rating-error"><x-icon name="alert" size="16" /> {{ $message }}</p>
        @enderror
    </fieldset>

    <x-input name="comment" type="textarea" rows="4" optional maxlength="1000"
             id="{{ $id }}-comment" label="Your review"
             :value="old('comment', $review?->comment)"
             placeholder="What was it like? Any tips for other visitors?"
             hint="Up to 1,000 characters." />

    <div class="review-form-actions">
        <button type="submit" class="btn">{{ $editing ? 'Save changes' : 'Post review' }}</button>
        @if ($editing)
            {{-- Closes the Edit panel (the <details> around this form) without saving --}}
            <button type="button" class="btn btn-ghost" onclick="this.closest('details').open = false">Cancel</button>
        @endif
    </div>
</form>
