<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Guessing passwords on the website's log-in form is slowed down: 10 tries a minute.
class LoginThrottleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_eleventh_login_try_in_a_minute_is_refused(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 10; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertRedirect();
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertStatus(429);
    }
}
