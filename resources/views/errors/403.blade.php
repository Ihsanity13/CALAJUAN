@extends('errors.page')

@php
    // A link from an email that expired or was changed (the 'signed' middleware)
    $expiredLink = $exception instanceof \Illuminate\Routing\Exceptions\InvalidSignatureException;

    // Our own explanations (abort(403, '...')) are shown; Laravel's generic ones aren't
    $said = $exception->getMessage();
    $own = $said && ! in_array($said, ['Forbidden', 'This action is unauthorized.', 'Invalid signature.'], true);
@endphp

@section('title', $expiredLink ? 'This link has expired' : "This page isn't open to you")
@section('code', '403')
@section('message', $expiredLink
    ? 'Links in our emails only work for a while. Ask for a new one and use the newest email.'
    : ($own ? $said : "It belongs to another account, or to a different kind of account than yours."))

@section('actions')
    @if ($expiredLink && auth()->check() && ! auth()->user()->hasVerifiedEmail())
        <a class="btn btn-gold" href="{{ route('verification.notice') }}">Get a new link</a>
    @elseif ($expiredLink)
        <a class="btn btn-gold" href="{{ route('login') }}">Log in</a>
    @else
        <a class="btn btn-gold" href="{{ auth()->check() ? auth()->user()->homeUrl() : route('home') }}">Go to the start page</a>
    @endif
@endsection
