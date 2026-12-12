<?php

namespace App\Http\Controllers\Auth;

use App\Support\FormRules;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

// FORGOT PASSWORD (website): ask for a link by email, then choose a new password.
// Laravel's password broker makes the one-time token, keeps only its hash in
// password_reset_tokens, and lets it work for 60 minutes (config/auth.php).
class PasswordResetController extends Controller
{
    // The neutral answer, the same whether or not the email has an account,
    // so nobody can use this page to find out who is signed up.
    public const SENT = 'If that email has a Calajuan account, a link to choose a new password is on its way. It works for 60 minutes.';

    public function request()
    {
        return view('auth.forgot-password');
    }

    public function email(Request $request)
    {
        $request->validate(['email' => ['required', 'email']], [
            'email.required' => 'Enter the email you signed up with.',
            'email.email' => 'Enter a valid email, like name@example.com.',
        ]);

        // Sends the email (AppServiceProvider words it). A second request within
        // a minute is held back (RESET_THROTTLED), but we still answer the same way.
        // If the email service is down the error is logged, and the answer stays the same.
        try {
            Password::sendResetLink($request->only('email'));
        } catch (\Throwable $e) {
            report($e);
        }

        return back()->with('status', self::SENT);
    }

    public function edit(Request $request, string $token)
    {
        return view('auth.reset-password', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed', FormRules::newPassword()],
        ], [
            'password.confirmed' => 'The two passwords are different.',
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                // The link reached their inbox, so the email is theirs: count it as confirmed.
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ])->save();

                // Log out every phone and every browser: old tokens and sessions stop working
                $user->tokens()->delete();
                DB::table('sessions')->where('user_id', $user->id)->delete();

                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))->withErrors([
                'email' => 'This link has expired or was already used. Ask for a new one below.',
            ]);
        }

        return redirect()->route('login')->with('success', 'Your password is changed. Log in with the new one.');
    }
}
