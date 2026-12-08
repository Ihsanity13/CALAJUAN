<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;

// CONFIRM YOUR EMAIL. After signing up (or changing their email) visitors get a link.
// Until they open it they can browse, but not save places, plan or write reviews
// (the 'verified' middleware sends them to the notice page).
class EmailVerificationController extends Controller
{
    // "Check your inbox", with a button to send the link again
    public function notice(Request $request)
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect($request->user()->homeUrl());
        }

        return view('auth.verify-email');
    }

    public function send(Request $request)
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect($request->user()->homeUrl());
        }

        $request->user()->sendEmailVerificationNotification();

        return back()->with('success', 'A new link is on its way to ' . $request->user()->email . '.');
    }

    // The link from the email. It is signed (the 'signed' middleware rejects a changed
    // or expired address), so it works without logging in: on a phone's mail app, say.
    public function verify(Request $request, string $id, string $hash)
    {
        $user = User::find($id);

        // The hash is of the email the link was sent to: after changing email again,
        // an older link no longer counts.
        abort_unless($user && hash_equals(sha1($user->getEmailForVerification()), $hash), 403,
            'This link was for a different email. Use the link in the newest email we sent.');

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
        }

        $message = 'Your email is confirmed. Thank you!';

        return $request->user()?->is($user)
            ? redirect($user->homeUrl())->with('success', $message)
            : redirect()->route('login')->with('success', $message . ' Log in to continue.');
    }
}
