{{-- PROFILE PHOTO in a circle, or the person's initials when they have none.
     Usage: <x-avatar :user="$user" />  or  <x-avatar :user="$review->user" size="40" />
     Decorative: the name is always written next to it. --}}
@props(['user', 'size' => 40])

@if ($user->avatar_url)
    <img {{ $attributes->merge(['class' => 'avatar']) }} src="{{ $user->avatar_url }}" alt=""
         width="{{ $size }}" height="{{ $size }}" style="--avatar-size: {{ $size }}px" loading="lazy" decoding="async">
@else
    <span {{ $attributes->merge(['class' => 'avatar avatar-initials']) }} style="--avatar-size: {{ $size }}px" aria-hidden="true">{{ $user->initials() }}</span>
@endif
