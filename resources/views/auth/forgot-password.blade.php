@extends('layouts.app')

@section('title', 'Forgot your password?')

@section('content')
    <div class="auth-head">
        <img class="brand-logo brand-logo-lg" src="{{ asset('images/logo-lg.png') }}" alt="" width="720" height="317">
        <h1>Forgot your password?</h1>
        <p class="muted">Enter the email you signed up with. We'll send you a link to choose a new one.</p>
    </div>

    {{-- The same message whether or not the email has an account --}}
    @if (session('status'))
        <x-alert type="success" class="form-notice">{{ session('status') }}</x-alert>
    @endif

    <form method="POST" action="{{ route('password.email') }}" novalidate>
        @csrf

        <x-input name="email" label="Email" type="email" :value="old('email')"
                 autocomplete="email" required autofocus
                 data-required="Enter the email you signed up with." />

        <button type="submit" class="btn btn-gold btn-block auth-submit">
            {{ session('status') ? 'Send the link again' : 'Send me a link' }}
        </button>
    </form>

    <p class="auth-foot">Remembered it? <a href="{{ route('login') }}">Log in</a></p>
@endsection
