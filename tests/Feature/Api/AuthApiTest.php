<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\OwnerVerification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// THE APP'S LOGIN: signing up, logging in and out with Sanctum tokens.
class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    private function visitorForm(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Ana Cruz',
            'email' => 'ana@example.com',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
            'device_name' => 'Ana\'s Pixel',
        ];
    }

    public function test_a_visitor_signs_up_and_gets_a_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->visitorForm())
            ->assertCreated()
            ->assertJsonPath('user.role', 'user')
            ->assertJsonPath('user.has_preferences', false)
            ->assertJsonMissingPath('user.password');

        $this->assertNotEmpty($response->json('token'));
        $this->assertSame('Ana\'s Pixel', User::firstWhere('email', 'ana@example.com')->tokens()->first()->name);

        // The token works right away
        $this->withToken($response->json('token'))->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'ana@example.com');
    }

    public function test_a_business_owner_signs_up_with_the_basics(): void
    {
        $type = Category::factory()->create();

        $this->postJson('/api/v1/auth/register', $this->visitorForm([
            'account_type' => 'owner',
            'business_name' => 'Ana\'s Café',
            'category_id' => $type->id,
            'business_phone' => '0917 123 4567',
        ]))
            ->assertCreated()
            ->assertJsonPath('user.role', 'owner')
            ->assertJsonPath('user.verification_status', OwnerVerification::STATUS_DRAFT);
    }

    public function test_nobody_can_sign_up_as_an_admin(): void
    {
        $this->postJson('/api/v1/auth/register', $this->visitorForm(['account_type' => 'admin', 'role' => 'admin']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('account_type');

        $this->postJson('/api/v1/auth/register', $this->visitorForm(['role' => 'admin']))->assertCreated();
        $this->assertSame('user', User::firstWhere('email', 'ana@example.com')->role);
    }

    public function test_sign_up_uses_the_websites_rules(): void
    {
        User::factory()->create(['email' => 'ana@example.com']);

        $this->postJson('/api/v1/auth/register', $this->visitorForm(['password_confirmation' => 'different']))
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_logging_in(): void
    {
        $user = User::factory()->create(['email' => 'ben@example.com']);   // password: "password"

        $this->postJson('/api/v1/auth/login', ['email' => 'ben@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'role']]);

        $this->assertSame('Mobile app', $user->tokens()->first()->name);   // no device name sent
    }

    public function test_a_wrong_password_or_unknown_email_gets_the_same_answer(): void
    {
        User::factory()->create(['email' => 'ben@example.com']);

        foreach ([['ben@example.com', 'wrong'], ['nobody@example.com', 'password']] as [$email, $password]) {
            $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => $password])
                ->assertUnprocessable()
                ->assertJsonPath('errors.email.0', 'These credentials do not match our records.');
        }
    }

    public function test_logging_out_ends_only_this_phones_token(): void
    {
        $user = User::factory()->create();
        $phone = $user->createToken('Phone')->plainTextToken;
        $tablet = $user->createToken('Tablet')->plainTextToken;

        $this->withToken($phone)->postJson('/api/v1/auth/logout')->assertOk();

        $this->assertSame(['Tablet'], $user->tokens()->pluck('name')->all());
        $this->app['auth']->forgetGuards();
        $this->withToken($phone)->getJson('/api/v1/me')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($tablet)->getJson('/api/v1/me')->assertOk();
    }

    public function test_without_a_token_the_answer_is_401_json(): void
    {
        // even without "Accept: application/json"
        $this->get('/api/v1/me')->assertUnauthorized()->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_login_is_rate_limited(): void
    {
        User::factory()->create(['email' => 'ben@example.com']);

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'ben@example.com', 'password' => 'guess' . $i]);
        }

        $this->postJson('/api/v1/auth/login', ['email' => 'ben@example.com', 'password' => 'password'])->assertTooManyRequests();
    }
}
