@extends('errors.page')

@section('title', "We can't find that page")
@section('code', '404')
@section('message', 'The link may be old, or the place may no longer be listed. Try the directory instead.')

@section('actions')
    @if (auth()->check() && auth()->user()->role !== 'user')
        <a class="btn btn-gold" href="{{ auth()->user()->homeUrl() }}">Go to the start page</a>
    @else
        <a class="btn btn-gold" href="{{ route('places.index') }}">Explore places</a>
        <a class="btn btn-outline" href="{{ route('home') }}">Home</a>
    @endif
@endsection
