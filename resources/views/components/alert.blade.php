{{-- ALERT: a message box. type = success | error | warning | info
     Usage: <x-alert type="error">Something went wrong.</x-alert>
     role="status" is read out politely by screen readers; role="alert" interrupts,
     so it's only used for errors.
     dismissible: adds a close button, and the message tidies itself away after a few
     seconds (public/js/flash.js), unless the pointer or the focus is on it. --}}
@props(['type' => 'success', 'dismissible' => false])

<div {{ $attributes->merge([
    'class' => 'alert alert-' . $type,
    'role' => $type === 'error' ? 'alert' : 'status',
    'data-flash' => $dismissible ? true : null,
]) }}>
    <x-icon :name="match ($type) { 'error', 'warning' => 'alert', 'info' => 'clock', default => 'check' }" size="20" />
    <div class="alert-body">{{ $slot }}</div>
    @if ($dismissible)
        <button type="button" class="alert-close" aria-label="Close this message" data-flash-close>
            <x-icon name="x" size="18" />
        </button>
    @endif
</div>
