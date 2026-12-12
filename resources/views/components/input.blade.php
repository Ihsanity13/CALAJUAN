{{-- FORM FIELD: a label, the input, an optional hint, and the error message
     under the field when validation fails. Used by every form.

     Usage:
       <x-input name="email" label="Email" type="email" :value="old('email')" required autofocus />
       <x-input name="description" label="Description" type="textarea" optional rows="4" />

     Anything else you add (required, autofocus, autocomplete, step...) goes onto the input itself.
     aria-invalid + aria-describedby make screen readers read out the error with the field. --}}
@props([
    'name',
    'label',
    'type' => 'text',
    'value' => null,
    'hint' => null,
    'optional' => false,
    // person, words, phone, email, password, registration: App\Support\FormRules in the browser
    'check' => null,
])

@php
    $id = $attributes->get('id', $name);
    $hasError = $errors->has($name);

    // Link the input to its hint and error text, so they're read out together
    $describedBy = collect([
        $hint ? $id . '-hint' : null,
        $hasError ? $id . '-error' : null,
    ])->filter()->implode(' ');

    [$pattern, $patternMessage] = $check ? \App\Support\FormRules::browser($check) : [null, null];

    $inputAttributes = $attributes->except('id')->merge([
        'id' => $id,
        'name' => $name,
        'pattern' => $type === 'textarea' ? null : $pattern,
        'data-pattern-message' => $patternMessage,
        'aria-invalid' => $hasError ? 'true' : null,
        'aria-describedby' => $describedBy ?: null,
    ]);
@endphp

<div class="field">
    <label for="{{ $id }}">
        {{ $label }}
        @if ($optional)
            <span class="optional">(optional)</span>
        @endif
    </label>

    @if ($type === 'textarea')
        <textarea {{ $inputAttributes }}>{{ $value }}</textarea>
    @elseif ($type === 'password')
        {{-- SHOW / HIDE: the eye button switches the field between dots and letters,
             so people can check what they typed (handy on phones). It stays hidden
             without JavaScript (js/forms.js reveals it), since it would do nothing.
             The value is never sent back to the page. --}}
        <div class="password-field">
            <input type="password" {{ $inputAttributes }}>
            <button type="button" class="password-toggle" data-password-toggle
                    aria-controls="{{ $id }}" aria-pressed="false" aria-label="Show password" hidden>
                <x-icon name="eye" size="20" class="when-hidden" />
                <x-icon name="eye-off" size="20" class="when-shown" />
            </button>
        </div>
    @else
        {{-- Password fields never get their value sent back to the page --}}
        <input type="{{ $type }}" {{ $inputAttributes }}
               @if ($value !== null && $type !== 'password') value="{{ $value }}" @endif>
    @endif

    @if ($hint)
        <p class="field-hint" id="{{ $id }}-hint">{{ $hint }}</p>
    @endif

    @error($name)
        <p class="field-error" id="{{ $id }}-error">
            <x-icon name="alert" size="16" />
            {{ $message }}
        </p>
    @enderror
</div>
