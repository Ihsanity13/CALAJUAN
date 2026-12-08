@extends('layouts.app')

@section('title', 'Confirm your email')

@section('content')
    <div class="auth-head">
        <span class="auth-icon" aria-hidden="true"><x-icon name="mail" size="28" /></span>
        <h1>Confirm your email</h1>
        <p class="muted">
            We sent a link to <strong>{{ auth()->user()->email }}</strong>.
            Open it to start saving places, planning trips and writing reviews.
        </p>
    </div>

    <ul class="auth-steps">
        <li>It can take a minute or two to arrive.</li>
        <li>Not there? Look in Spam or Promotions.</li>
        <li>The link works for 3 days.</li>
    </ul>

    <form method="POST" action="{{ route('verification.send') }}">
        @csrf
        <button type="submit" class="btn btn-gold btn-block auth-submit">Send the link again</button>
    </form>

    <p class="auth-foot">
        Wrong email? <a href="{{ route('account.edit') }}">Change it in your account</a>
    </p>
@endsection
