<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\PasswordResetController;
use App\Models\Destination;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

// FORGOT PASSWORD and CONFIRM YOUR EMAIL, on the website and in the app's API.
class AccountEmailsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    // ---- Forgot password ----

    public function test_the_login_page_links_to_forgot_password(): void
    {
        $this->get('/login')->assertOk()->assertSee(route('password.request'));
        $this->get('/forgot-password')->assertOk()->assertSee('Forgot your password?');
    }

    public function test_a_known_email_gets_a_reset_link(): void
    {
        $user = User::factory()->create(['email' => 'maria@example.com']);

        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'maria@example.com'])
            ->assertRedirect('/forgot-password')
            ->assertSessionHas('status', PasswordResetController::SENT);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $mail) use ($user) {
            $message = $mail->toMail($user);

            return $message->subject === 'Reset your Calajuan password'
                && str_contains($message->actionUrl, '/reset-password/' . $mail->token)
                && str_contains($message->actionUrl, 'email=maria%40example.com');
        });
    }

    public function test_an_unknown_email_gets_the_same_answer_and_no_email(): void
    {
        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'nobody@example.com'])
            ->assertSessionHas('status', PasswordResetController::SENT);

        Notification::assertNothingSent();
    }

    public function test_the_email_is_checked_before_sending(): void
    {
        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'not-an-email'])
            ->assertSessionHasErrors(['email' => 'Enter a valid email, like name@example.com.']);
    }

    public function test_the_link_sets_a_new_password_and_logs_out_everywhere(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'maria@example.com']);
        $user->createToken('Phone');
        $token = Password::createToken($user);

        $this->get('/reset-password/' . $token . '?email=maria@example.com')
            ->assertOk()->assertSee('Choose a new password')->assertSee('maria@example.com');

        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'maria@example.com',
            'password' => 'a-new-password',
            'password_confirmation' => 'a-new-password',
        ])->assertRedirect('/login')->assertSessionHas('success');

        $user->refresh();
        $this->assertTrue(Hash::check('a-new-password', $user->password));
        $this->assertSame(0, $user->tokens()->count());
        // The link reached their inbox, so the email counts as confirmed
        $this->assertTrue($user->hasVerifiedEmail());

        // The link works once
        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'maria@example.com',
            'password' => 'another-password',
            'password_confirmation' => 'another-password',
        ])->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('a-new-password', $user->fresh()->password));
    }

    public function test_a_wrong_token_changes_nothing(): void
    {
        $user = User::factory()->create(['email' => 'maria@example.com']);

        $this->from('/reset-password/wrong')->post('/reset-password', [
            'token' => 'wrong',
            'email' => 'maria@example.com',
            'password' => 'a-new-password',
            'password_confirmation' => 'a-new-password',
        ])->assertRedirect('/reset-password/wrong')->assertSessionHasErrors('email');

        $this->assertFalse(Hash::check('a-new-password', $user->fresh()->password));
    }

    public function test_the_link_expires_after_60_minutes(): void
    {
        $user = User::factory()->create(['email' => 'maria@example.com']);
        $token = Password::createToken($user);

        $this->travel(61)->minutes();

        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'maria@example.com',
            'password' => 'a-new-password',
            'password_confirmation' => 'a-new-password',
        ])->assertSessionHasErrors('email');
    }

    public function test_the_app_can_ask_for_a_reset_link(): void
    {
        $user = User::factory()->create(['email' => 'maria@example.com']);

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'maria@example.com'])
            ->assertOk()->assertJson(['message' => PasswordResetController::SENT]);
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com'])
            ->assertOk()->assertJson(['message' => PasswordResetController::SENT]);
        $this->postJson('/api/v1/auth/forgot-password', [])->assertUnprocessable()->assertJsonValidationErrors('email');

        Notification::assertSentToTimes($user, ResetPassword::class, 1);
    }

    // ---- Confirm your email ----

    public function test_signing_up_sends_a_confirmation_link(): void
    {
        $this->post('/register', [
            'name' => 'Maria Reyes',
            'email' => 'maria@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'account_type' => 'visitor',
        ])->assertRedirect(route('preferences.edit'));

        $user = User::where('email', 'maria@example.com')->first();
        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_signing_up_in_the_app_sends_a_confirmation_link(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Maria Reyes',
            'email' => 'maria@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertCreated()->assertJsonPath('user.email_verified', false);

        Notification::assertSentTo(User::where('email', 'maria@example.com')->first(), VerifyEmail::class);
    }

    public function test_unconfirmed_visitors_can_browse_but_not_save_or_review(): void
    {
        $user = User::factory()->unverified()->create();
        $place = Destination::factory()->create();

        $this->actingAs($user)->get(route('destinations.show', $place))
            ->assertOk()->assertSee('Confirm your email');

        $this->post(route('destinations.save', $place))->assertRedirect(route('verification.notice'));
        $this->post(route('reviews.store', $place), ['rating' => 5])->assertRedirect(route('verification.notice'));
        $this->assertSame(0, $user->favorites()->count());

        $this->get(route('verification.notice'))->assertOk()->assertSee($user->email);
    }

    public function test_unconfirmed_visitors_get_403_in_the_app(): void
    {
        $user = User::factory()->unverified()->create();
        $place = Destination::factory()->create();

        $this->actingAs($user, 'sanctum')->putJson('/api/v1/places/' . $place->id . '/save')
            ->assertForbidden()->assertJson(['message' => 'Your email address is not verified.']);
        $this->getJson('/api/v1/me')->assertJsonPath('data.email_verified', false);
    }

    public function test_the_link_confirms_the_email_without_logging_in(): void
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addDays(3), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);

        $this->get($url)->assertRedirect('/login')->assertSessionHas('success');

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_a_changed_or_expired_link_is_refused(): void
    {
        $user = User::factory()->unverified()->create();

        $wrongHash = URL::temporarySignedRoute('verification.verify', now()->addDays(3), [
            'id' => $user->id, 'hash' => sha1('someone-else@example.com'),
        ]);
        $this->get($wrongHash)->assertForbidden();

        $expired = URL::temporarySignedRoute('verification.verify', now()->subMinute(), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);
        $this->get($expired)->assertForbidden();

        $this->get('/email/verify/' . $user->id . '/' . sha1($user->email))->assertForbidden();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_the_email_link_is_the_signed_confirm_address(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->post(route('verification.send'))->assertSessionHas('success');

        Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $mail) use ($user) {
            $message = $mail->toMail($user);

            return $message->subject === 'Confirm your email for Calajuan'
                && str_contains($message->actionUrl, '/email/verify/' . $user->id . '/')
                && str_contains($message->actionUrl, 'signature=');
        });
    }

    public function test_changing_email_asks_to_confirm_the_new_one(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/account', ['name' => $user->name, 'email' => 'new@example.com'])
            ->assertSessionHas('success');

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_changing_only_the_name_keeps_the_email_confirmed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/account', ['name' => 'New Name', 'email' => $user->email]);

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        Notification::assertNothingSent();
    }

    public function test_confirmed_visitors_see_no_reminder(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/')->assertDontSee('Confirm your email');
        $this->get(route('verification.notice'))->assertRedirect($user->homeUrl());
    }

    public function test_a_failing_email_service_does_not_stop_sign_up(): void
    {
        // Real notifications, through a mailer that always fails (nothing leaves the test)
        Notification::swap(app(ChannelManager::class));
        Mail::extend('down', fn () => throw new \RuntimeException('Email service down'));
        config(['mail.mailers.down' => ['transport' => 'down'], 'mail.default' => 'down']);

        $this->post('/register', [
            'name' => 'Maria Reyes',
            'email' => 'maria@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'account_type' => 'visitor',
        ])->assertRedirect(route('preferences.edit'));

        $this->assertDatabaseHas('users', ['email' => 'maria@example.com']);
    }

    public function test_accounts_from_before_count_as_confirmed(): void
    {
        $user = User::factory()->unverified()->create(['created_at' => '2026-11-20 10:00:00']);

        $migration = require database_path('migrations/2026_12_09_000000_count_existing_accounts_as_confirmed.php');
        $migration->up();

        $this->assertSame('2026-11-20 10:00:00', DB::table('users')->where('id', $user->id)->value('email_verified_at'));
    }
}
