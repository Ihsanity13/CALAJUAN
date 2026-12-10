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

    // The app gets the same 10 tries. (Its limit sits inside the API's general limit;
    // two unnamed limits share one counter, which used to count each try twice.)
    public function test_the_app_also_gets_ten_login_tries_a_minute(): void
    {
        $user = User::factory()->create();

        for ($i = 1; $i <= 10; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong'])
                ->assertStatus(422, "Try {$i} should still be allowed");
        }

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong'])->assertStatus(429);
    }

    public function test_the_app_gets_twenty_route_lookups_a_minute(): void
    {
        $user = User::factory()->create();
        $place = \App\Models\Destination::factory()->create();
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response([], 500)]);

        for ($i = 1; $i <= 20; $i++) {
            $status = $this->actingAs($user, 'sanctum')
                ->getJson("/api/v1/places/{$place->id}/route?lat=14.15&lng=121.31&mode=car")->status();
            $this->assertNotSame(429, $status, "Lookup {$i} should still be allowed");
        }

        $this->getJson("/api/v1/places/{$place->id}/route?lat=14.15&lng=121.31&mode=car")->assertStatus(429);
    }
}
