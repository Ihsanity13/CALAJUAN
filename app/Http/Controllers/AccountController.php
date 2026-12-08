<?php

namespace App\Http\Controllers;

use App\Http\Requests\AccountDetailsRequest;
use App\Http\Requests\DeleteAccountRequest;
use App\Http\Requests\PasswordUpdateRequest;
use App\Services\AvatarService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

// ACCOUNT SETTINGS, for everyone logged in: profile photo, name and email,
// password. Visitors can also delete their account here.
class AccountController extends Controller
{
    public function edit(Request $request): View
    {
        return view('account.edit', ['user' => $request->user()]);
    }

    public function update(AccountDetailsRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->update($request->validated());

        // A new email has to be confirmed again (User::booted sends the link)
        return back()->with('success', $user->wasChanged('email')
            ? 'Saved. We sent a link to ' . $user->email . ': open it to confirm your new email.'
            : 'Your name and email are saved.');
    }

    public function updatePassword(PasswordUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->update(['password' => $request->validated('password')]);

        // Log out every phone and every other browser (they'll ask for the new
        // password); this browser stays logged in with a fresh session.
        $user->tokens()->delete();
        $request->session()->regenerate();
        DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();

        return back()->with('success', 'Your password is changed.');
    }

    public function updatePhoto(Request $request, AvatarService $avatars): RedirectResponse
    {
        $request->validate(['photo' => AvatarService::RULES], AvatarService::MESSAGES);
        $avatars->replace($request->user(), $request->file('photo'));

        return back()->with('success', 'Your profile photo is updated.');
    }

    public function destroyPhoto(Request $request, AvatarService $avatars): RedirectResponse
    {
        $avatars->remove($request->user());

        return back()->with('success', 'Your profile photo is removed.');
    }

    // Visitors only (DeleteAccountRequest). Their reviews, saved places and
    // preferences go with the account (the tables cascade); the photo too (User::booted).
    public function destroy(DeleteAccountRequest $request): RedirectResponse
    {
        $user = $request->user();

        Auth::logout();
        $user->tokens()->delete();
        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('success', 'Your account is deleted. Thanks for using Calajuan.');
    }
}
