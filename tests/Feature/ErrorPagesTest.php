<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

// Errors show the site's own pages, in plain words, with a way to carry on.
class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_unknown_address_shows_the_404_page(): void
    {
        $this->get('/no-such-page')->assertNotFound()
            ->assertSee("We can't find that page")
            ->assertSee(route('places.index'));
    }

    public function test_the_404_page_keeps_the_login(): void
    {
        $this->actingAs(User::factory()->create(['name' => 'Maria Reyes']))
            ->get('/no-such-page')->assertNotFound()
            ->assertSee('Log out');
    }

    public function test_a_missing_place_shows_the_404_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/destinations/999999')->assertNotFound()
            ->assertSee("We can't find that page");
    }

    public function test_the_api_still_answers_json(): void
    {
        $this->getJson('/api/v1/no-such-thing')->assertNotFound()->assertJsonStructure(['message']);
        $this->get('/api/v1/places/999999')->assertStatus(401)->assertJsonStructure(['message']);
    }

    public function test_a_page_for_another_role_shows_the_403_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/admin')->assertForbidden()
            ->assertSee("This page isn't open to you")
            ->assertDontSee('This action is unauthorized');
    }

    public function test_our_own_403_explanation_is_shown(): void
    {
        Route::middleware('web')->get('/_test/closed', fn () => abort(403, 'Only the owner of this place can change it.'));

        $this->get('/_test/closed')->assertForbidden()
            ->assertSee('Only the owner of this place can change it.');
    }

    public function test_an_expired_email_link_says_so(): void
    {
        $user = User::factory()->unverified()->create();
        $expired = URL::temporarySignedRoute('verification.verify', now()->subMinute(), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);

        $this->get($expired)->assertForbidden()->assertSee('This link has expired');
    }

    public function test_an_old_form_shows_the_419_page(): void
    {
        // Tests skip the CSRF check, so the route fails the way a stale form would
        Route::middleware('web')->post('/_test/form', fn () => throw new \Illuminate\Session\TokenMismatchException);

        $this->post('/_test/form')->assertStatus(419)->assertSee('This page was open too long');
    }

    public function test_too_many_tries_shows_the_429_page(): void
    {
        $user = User::factory()->create();
        for ($i = 0; $i < 10; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertStatus(429)
            ->assertSee('Too many tries')
            ->assertSeeInOrder(['Wait ', ' seconds, then try again.']);
    }

    public function test_a_server_error_page_needs_no_database(): void
    {
        $html = view('errors.500', ['exception' => new \RuntimeException('x')])->render();

        $this->assertStringContainsString('Something went wrong on our side', $html);
        $this->assertStringContainsString('css/app.css', $html);
        $this->assertStringNotContainsString('Log in', $html);

        $html = view('errors.503', ['exception' => new \RuntimeException('x')])->render();
        $this->assertStringContainsString('Calajuan is being updated', $html);
    }
}
