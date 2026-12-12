@extends('errors.page')

@section('title', 'This changed while you were here')
@section('code', '409')
@section('message', $exception->getMessage() ?: 'Someone else got there first. Go back, reload the page and try again.')

@section('actions')
    <a class="btn btn-gold" href="{{ auth()->check() ? auth()->user()->homeUrl() : route('home') }}">Go to the start page</a>
@endsection
