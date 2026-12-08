@extends('errors.page')

@php
    // How long until they may try again (sent by the throttle middleware)
    $wait = (int) ($exception->getHeaders()['Retry-After'] ?? 60);
    $wait = $wait > 90 ? ceil($wait / 60) . ' minutes' : ($wait > 1 ? $wait . ' seconds' : 'a moment');
@endphp

@section('title', 'Too many tries')
@section('code', '429')
@section('message', 'To keep accounts safe, we slow things down after many tries in a row. Wait ' . $wait . ', then try again.')

@section('actions')
    <a class="btn btn-gold" href="{{ url()->previous() }}">Go back</a>
@endsection
