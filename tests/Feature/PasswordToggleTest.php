<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Every password field has an eye button to show what was typed.
class PasswordToggleTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_fields_have_a_show_button(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('data-password-toggle', false)
            ->assertSee('aria-controls="password"', false)
            ->assertSee('aria-label="Show password"', false);

        // Sign-up: the password and its repeat
        $register = $this->get('/register')->getContent();
        $this->assertSame(2, substr_count($register, 'data-password-toggle'));

        // Account settings: current, new, and new again
        $account = $this->actingAs(User::factory()->create())->get('/account')->getContent();
        $this->assertSame(3, substr_count($account, 'data-password-toggle'));
    }

    public function test_the_typed_password_is_never_sent_back(): void
    {
        $this->from('/login')->post('/login', ['email' => 'x@example.com', 'password' => 'secret-typed']);

        $this->get('/login')->assertDontSee('secret-typed');
    }
}
