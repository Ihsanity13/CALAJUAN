{{-- ERROR PAGES (404, 403, 419, 429): the site's own header and footer, so people
     can carry on from here. Each code's file fills in the sections below.
     Server errors (5xx) use plain.blade.php instead, which needs no database. --}}
@extends('layouts.app')

@section('content')
    <div class="error-page">
        <p class="error-code" aria-hidden="true">@yield('code')</p>
        <h1>@yield('title')</h1>
        <p class="error-message">@yield('message')</p>

        <div class="error-actions">
            @hasSection('actions')
                @yield('actions')
            @else
                <a class="btn btn-gold" href="{{ auth()->check() ? auth()->user()->homeUrl() : route('home') }}">Go to the start page</a>
            @endif
        </div>
    </div>
@endsection
