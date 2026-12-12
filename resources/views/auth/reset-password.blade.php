@extends('layouts.app')

@section('title', 'Choose a new password')

@section('content')
    <div class="auth-head">
        <img class="brand-logo brand-logo-lg" src="{{ asset('images/logo-lg.png') }}" alt="" width="720" height="317">
        <h1>Choose a new password</h1>
        <p class="muted">This logs you out everywhere else, including the app. Log in again there with the new one.</p>
    </div>

    <form method="POST" action="{{ route('password.update') }}" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <x-input name="email" label="Email" type="email" :value="old('email', $email)"
                 autocomplete="username" required />

        <x-input name="password" label="New password" check="password" type="password"
                 hint="At least 8 characters." autocomplete="new-password" required minlength="8" autofocus />

        <x-input name="password_confirmation" label="Confirm new password" type="password"
                 autocomplete="new-password" required data-match="password"
                 data-required="Type the new password again." />

        <button type="submit" class="btn btn-gold btn-block auth-submit">Save new password</button>
    </form>

    <p class="auth-foot">Link expired? <a href="{{ route('password.request') }}">Get a new one</a></p>
@endsection
