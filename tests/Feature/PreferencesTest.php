<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Destination;
use App\Models\Interest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// VISITOR PREFERENCES: the setup step after signing up, editing them later,
// and what the profile shows.
class PreferencesTest extends TestCase
{
    use RefreshDatabase;

    private function visitor(): User
    {
        return User::factory()->create();
    }

    private function validForm(array $overrides = []): array
    {
        return array_merge([
            'interests' => [Interest::factory()->create()->id],
            'categories' => [],
            'budget' => '',
            'distance' => '',
        ], $overrides);
    }

    // ---- Who can open the page ----

    public function test_guests_are_sent_to_log_in(): void
    {
        $this->get('/preferences')->assertRedirect(route('login'));
    }

    public function test_owners_and_admins_cannot_open_it(): void
    {
        $this->actingAs(User::factory()->owner()->create())->get('/preferences')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get('/preferences')->assertForbidden();
    }

    // ---- Right after signing up ----

    public function test_new_visitors_go_to_the_preferences_setup(): void
    {
        $this->post('/register', [
            'name' => 'Ana',
            'email' => 'ana@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'account_type' => 'visitor',
        ])->assertRedirect(route('preferences.edit'));

        $this->get('/preferences')
            ->assertOk()
            ->assertSee('Welcome, Ana')
            ->assertSee('Skip for now');
    }

    public function test_saving_the_setup_continues_to_the_place_they_clicked(): void
    {
        $place = Destination::factory()->create();
        $user = $this->visitor();

        // They clicked a place, signed up, and are now on the setup page
        $this->actingAs($user)
            ->withSession(['url.intended' => route('destinations.show', $place)])
            ->put('/preferences', $this->validForm())
            ->assertRedirect(route('destinations.show', $place));
    }

    public function test_saving_the_setup_without_a_clicked_place_goes_home(): void
    {
        $this->actingAs($this->visitor())
            ->put('/preferences', $this->validForm())
            ->assertRedirect(route('home'));
    }

    public function test_skipping_saves_nothing_and_continues(): void
    {
        $place = Destination::factory()->create();
        $user = $this->visitor();

        $this->actingAs($user)
            ->withSession(['url.intended' => route('destinations.show', $place)])
            ->get('/preferences/skip')
            ->assertRedirect(route('destinations.show', $place));

        $this->assertFalse($user->hasPreferences());
        $this->get('/preferences/skip')->assertRedirect(route('home'));
    }

    // ---- Saving ----

    public function test_everything_is_saved(): void
    {
        $user = $this->visitor();
        [$nature, $food] = Interest::factory()->count(2)->create();
        $resort = Category::factory()->create();

        $this->actingAs($user)->put('/preferences', [
            'interests' => [$nature->id, $food->id],
            'categories' => [$resort->id],
            'budget' => '1',
            'distance' => '5',
        ])->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertEqualsCanonicalizing([$nature->id, $food->id], $user->preferredInterests->pluck('id')->all());
        $this->assertEquals([$resort->id], $user->preferredCategories->pluck('id')->all());
        $this->assertSame(1, $user->preference->max_price_level);
        $this->assertSame(5, $user->preference->max_distance_km);
    }

    public function test_any_price_and_any_distance_are_saved_as_no_limit(): void
    {
        $user = $this->visitor();

        $this->actingAs($user)->put('/preferences', $this->validForm())->assertSessionHasNoErrors();

        $this->assertNull($user->preference->max_price_level);
        $this->assertNull($user->preference->max_distance_km);
        $this->assertSame('Any price', $user->preference->budgetLabel());
        $this->assertSame('Any distance', $user->preference->distanceLabel());
    }

    public function test_editing_replaces_the_old_choices(): void
    {
        $user = $this->visitor();
        [$old, $new] = Interest::factory()->count(2)->create();
        $type = Category::factory()->create();

        $this->actingAs($user)->put('/preferences', $this->validForm([
            'interests' => [$old->id], 'categories' => [$type->id], 'budget' => '0', 'distance' => '2',
        ]));

        // Second save: the page now says "Your preferences" and saving goes back to the profile
        $this->get('/preferences')->assertSee('Your preferences')->assertDontSee('Skip for now');

        $this->put('/preferences', $this->validForm(['interests' => [$new->id], 'distance' => '10']))
            ->assertRedirect(route('user.profile'));

        $user->refresh();
        $this->assertEquals([$new->id], $user->preferredInterests->pluck('id')->all());
        $this->assertEquals([], $user->preferredCategories->pluck('id')->all());
        $this->assertNull($user->preference->max_price_level);
        $this->assertSame(10, $user->preference->max_distance_km);
        $this->assertSame(1, $user->preference()->count());   // still one row
    }

    public function test_at_least_one_interest_is_required(): void
    {
        $user = $this->visitor();

        $this->actingAs($user)
            ->from('/preferences')
            ->put('/preferences', $this->validForm(['interests' => []]))
            ->assertRedirect('/preferences')
            ->assertSessionHasErrors(['interests' => 'Pick at least one thing you enjoy.']);

        $this->assertFalse($user->hasPreferences());
    }

    public function test_made_up_values_are_rejected(): void
    {
        $this->actingAs($this->visitor());

        $this->put('/preferences', $this->validForm(['interests' => [99999]]))->assertSessionHasErrors('interests.0');
        $this->put('/preferences', $this->validForm(['categories' => [99999]]))->assertSessionHasErrors('categories.0');
        $this->put('/preferences', $this->validForm(['budget' => '3']))->assertSessionHasErrors('budget');
        $this->put('/preferences', $this->validForm(['budget' => 'cheap']))->assertSessionHasErrors('budget');
        $this->put('/preferences', $this->validForm(['distance' => '7']))->assertSessionHasErrors('distance');
    }

    public function test_the_form_shows_the_saved_choices(): void
    {
        $user = $this->visitor();
        $nature = Interest::factory()->create(['name' => 'Nature Walks']);

        $this->actingAs($user)->put('/preferences', $this->validForm(['interests' => [$nature->id], 'distance' => '5']));

        $html = $this->get('/preferences')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/value="' . $nature->id . '"\s+checked/', $html);
        $this->assertMatchesRegularExpression('/name="distance" value="5"\s+checked/', $html);
    }

    // ---- Profile ----

    public function test_the_profile_nudges_visitors_without_preferences(): void
    {
        $this->actingAs($this->visitor())
            ->get('/profile')
            ->assertOk()
            ->assertSee('Get suggestions that fit you')
            ->assertSee(route('preferences.edit'));
    }

    public function test_the_profile_shows_the_saved_preferences(): void
    {
        $user = $this->visitor();
        $nature = Interest::factory()->create(['name' => 'Nature Walks']);

        $this->actingAs($user)->put('/preferences', $this->validForm([
            'interests' => [$nature->id], 'budget' => '1', 'distance' => '2',
        ]));

        $this->get('/profile')
            ->assertOk()
            ->assertSee('Your preferences')
            ->assertSee('Nature Walks')
            ->assertSee('Up to ₱')
            ->assertSee('Within 2 km')
            ->assertSee('Open to anything')
            ->assertDontSee('Get suggestions that fit you');
    }

    public function test_deleting_a_visitor_removes_their_preferences(): void
    {
        $user = $this->visitor();
        $this->actingAs($user)->put('/preferences', $this->validForm());

        $user->delete();

        $this->assertDatabaseMissing('user_preferences', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('interest_user', ['user_id' => $user->id]);
    }
}
