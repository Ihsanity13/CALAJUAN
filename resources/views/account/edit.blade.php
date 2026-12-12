@extends('layouts.app')

@section('title', 'Account settings')
@section('main_class', 'form-wide')

{{-- ACCOUNT SETTINGS (AccountController), for everyone logged in:
     profile photo, name and email, password; visitors can delete their account.
     Each part is its own form, so saving one never touches the others. --}}
@section('content')
    <div class="page-head">
        <div>
            @if ($user->role === 'user')
                <a class="back-link" href="{{ route('user.profile') }}">
                    <x-icon name="arrow-left" size="18" /> My profile
                </a>
            @endif
            <h1>Account settings</h1>
        </div>
    </div>

    {{-- PROFILE PHOTO --}}
    <section class="settings-section" aria-labelledby="photo-heading">
        <h2 id="photo-heading">Profile photo</h2>
        <div class="photo-setting">
            <x-avatar :user="$user" size="96" class="profile-avatar" />
            <div class="photo-setting-forms">
                <form method="POST" action="{{ route('account.photo') }}" enctype="multipart/form-data" novalidate>
                    @csrf
                    <div class="field">
                        <label for="photo">{{ $user->avatar_path ? 'Change photo' : 'Add a photo' }}</label>
                        <input type="file" id="photo" name="photo" data-max-mb="2" accept="image/jpeg,image/png,image/webp"
                               aria-describedby="photo-hint{{ $errors->has('photo') ? ' photo-error' : '' }}"
                               @error('photo') aria-invalid="true" @enderror>
                        <p class="field-hint" id="photo-hint">JPG, PNG or WebP, up to 2 MB. Shown on your profile and next to your reviews.</p>
                        @error('photo')
                            <p class="field-error" id="photo-error"><x-icon name="alert" size="16" /> {{ $message }}</p>
                        @enderror
                    </div>
                    <div class="photo-buttons">
                        <button type="submit" class="btn btn-sm"><x-icon name="camera" size="16" /> Upload photo</button>
                        @if ($user->avatar_path)
                            {{-- Sends the form below (forms can't be nested) --}}
                            <button type="submit" form="remove-photo" class="btn btn-ghost btn-danger btn-sm">
                                <x-icon name="trash" size="16" /> Remove photo
                            </button>
                        @endif
                    </div>
                </form>

                @if ($user->avatar_path)
                    <form method="POST" action="{{ route('account.photo.destroy') }}" id="remove-photo" hidden>
                        @csrf
                        @method('DELETE')
                    </form>
                @endif
            </div>
        </div>
    </section>

    {{-- NAME AND EMAIL --}}
    <section class="settings-section" aria-labelledby="details-heading">
        <h2 id="details-heading">Name and email</h2>
        <form method="POST" action="{{ route('account.update') }}" novalidate>
            @csrf
            @method('PUT')
            <x-input name="name" label="Name" check="person" maxlength="100" :value="old('name', $user->name)" required autocomplete="name" />
            <x-input name="email" label="Email" check="email" maxlength="255" type="email" :value="old('email', $user->email)" required autocomplete="email"
                     hint="You log in with this email." />
            <div class="form-actions">
                <button type="submit" class="btn"><x-icon name="check" size="18" /> Save</button>
            </div>
        </form>
    </section>

    {{-- PASSWORD --}}
    <section class="settings-section" aria-labelledby="password-heading">
        <h2 id="password-heading">Password</h2>
        <form method="POST" action="{{ route('account.password') }}" novalidate>
            @csrf
            @method('PUT')
            <x-input name="current_password" label="Current password" type="password" required autocomplete="current-password" />
            <x-input name="password" label="New password" check="password" type="password" required minlength="8" autocomplete="new-password"
                     hint="At least 8 characters. You'll need to log in again on the phone app." />
            <x-input name="password_confirmation" label="New password again" type="password" required autocomplete="new-password"
                     data-match="password" data-required="Type the new password again." />
            <div class="form-actions">
                <button type="submit" class="btn"><x-icon name="lock" size="18" /> Change password</button>
            </div>
        </form>
    </section>

    {{-- DELETE ACCOUNT (visitors). Business owners and admins ask the team. --}}
    @if ($user->role === 'user')
        @php $deleteErrors = $errors->deleteAccount; @endphp
        <section class="settings-section settings-danger" aria-labelledby="delete-heading">
            <h2 id="delete-heading">Delete my account</h2>
            <p>This removes your account for good, with your reviews, saved places, notes and preferences. It can't be undone.</p>

            <details class="delete-account" @if ($deleteErrors->any()) open @endif>
                <summary class="btn btn-outline btn-danger btn-sm">Delete my account…</summary>
                <form method="POST" action="{{ route('account.destroy') }}" novalidate
                      data-confirm-title="Delete your account?"
                      data-confirm="Your reviews, saved places and plans are deleted with it. This can't be undone."
                      data-confirm-button="Delete my account">
                    @csrf
                    @method('DELETE')
                    <div class="field">
                        <label for="delete-password">Type your password to confirm</label>
                        <input type="password" id="delete-password" name="password" required autocomplete="current-password"
                               data-required="Type your password to delete the account."
                               @if ($deleteErrors->has('password')) aria-invalid="true" aria-describedby="delete-password-error" @endif>
                        @if ($deleteErrors->has('password'))
                            <p class="field-error" id="delete-password-error"><x-icon name="alert" size="16" /> {{ $deleteErrors->first('password') }}</p>
                        @endif
                    </div>
                    <button type="submit" class="btn btn-danger">
                        <x-icon name="trash" size="18" /> Delete my account for good
                    </button>
                </form>
            </details>
        </section>
    @else
        <section class="settings-section" aria-labelledby="delete-heading">
            <h2 id="delete-heading">Closing your account</h2>
            <p class="muted">{{ $user->isOwner() ? 'Your account is linked to your places.' : 'Admin accounts are managed by the team.' }}
                To close it, contact the Calajuan team.</p>
        </section>
    @endif
@endsection
