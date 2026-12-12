<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // IDs in addresses are whole numbers the database can hold (18 digits at most).
        // Anything else (/destinations/abc) is a page that doesn't exist, not a database error.
        Route::patterns(array_fill_keys(
            ['destination', 'image', 'category', 'interest', 'review', 'change', 'verification', 'plan', 'id'],
            '[0-9]{1,18}',
        ));

        // MAIL_MAILER=brevo: emails go out through Brevo's web API
        Mail::extend('brevo', fn () => (new BrevoTransportFactory(null, HttpClient::create()))
            ->create(new Dsn('brevo+api', 'default', config('services.brevo.key'))));

        // THE TWO ACCOUNT EMAILS, in plain words. Both links point at the website,
        // so they also work for people who signed up in the phone app.
        ResetPassword::toMailUsing(fn (User $user, string $token) => (new MailMessage)
            ->subject('Reset your Calajuan password')
            ->greeting('Hi ' . $user->name . ',')
            ->line('Someone asked to reset the password of your Calajuan account. If it was you, choose a new one here:')
            ->action('Choose a new password', route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->line('The link works for ' . config('auth.passwords.users.expire') . ' minutes, once.')
            ->line("If you didn't ask for this, you can ignore this email: your password stays the same."));

        VerifyEmail::createUrlUsing(fn (User $user) => URL::temporarySignedRoute(
            'verification.verify',
            now()->addDays(3),
            ['id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification())],
        ));

        VerifyEmail::toMailUsing(fn (User $user, string $url) => (new MailMessage)
            ->subject('Confirm your email for Calajuan')
            ->greeting('Hi ' . $user->name . ',')
            ->line('Confirm that this is your email, so you can save places, write reviews and get your password back if you forget it.')
            ->action('Confirm my email', $url)
            ->line('The link works for 3 days.')
            ->line("If this wasn't you, you can ignore this email."));

        // The app's email buttons: "Forgot password?" (5 a minute from one network) and
        // "Send the link again" (6 a minute per account). Named, so their counts aren't
        // shared with the API's general limit (two unnamed throttles share one counter).
        RateLimiter::for('reset-links', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        // The app's log-in and sign-up (10 tries a minute from one network, against password
        // guessing) and directions (20 a minute per account; TomTom has a monthly limit).
        RateLimiter::for('auth-tries', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('route-lookups', fn (Request $request) => Limit::perMinute(20)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('verification-links', fn (Request $request) => Limit::perMinute(6)->by($request->user()?->id ?: $request->ip()));
    }
}
