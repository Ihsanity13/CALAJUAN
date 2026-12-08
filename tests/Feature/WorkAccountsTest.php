<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Destination;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// OWNERS' AND ADMINS' ACCOUNTS ARE FOR THEIR WORK: no Explore or trip planner,
// and a place page without the visitor extras. Owners open only their own places.
class WorkAccountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_owners_and_admins_are_sent_from_the_visitor_pages_to_their_own(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->get(route('places.index'))->assertRedirect(route('admin.dashboard'));
        $this->get(route('planner'))->assertRedirect(route('admin.dashboard'));

        $this->actingAs(User::factory()->verifiedOwner()->create());
        $this->get(route('places.index'))->assertRedirect(route('owner.places.index'));
        $this->get(route('planner'))->assertRedirect(route('owner.places.index'));
    }

    public function test_guests_get_explore_and_visitors_also_the_planner(): void
    {
        $this->get(route('places.index'))
            ->assertOk()
            ->assertDontSee('Plan a trip')
            ->assertSee('href="' . route('login') . '"', false);
        $this->get(route('planner'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create());
        $this->get(route('places.index'))->assertOk()->assertSee('Plan a trip');
        $this->get(route('planner'))->assertOk();
    }

    public function test_the_menus_leave_out_explore_and_the_planner_for_work_accounts(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.dashboard'))
            ->assertDontSee(route('places.index'))
            ->assertDontSee(route('planner'))
            ->assertDontSee('Plan a trip');

        $this->actingAs(User::factory()->verifiedOwner()->create())
            ->get(route('owner.places.index'))
            ->assertDontSee(route('places.index'))
            ->assertDontSee('Plan a trip');
    }

    public function test_owners_open_only_their_own_places(): void
    {
        $owner = User::factory()->verifiedOwner()->create();
        $mine = Destination::factory()->create(['owner_id' => $owner->id]);
        $someoneElses = Destination::factory()->create();

        $this->actingAs($owner);
        $this->get(route('destinations.show', $mine))->assertOk()->assertSee('My places');
        $this->get(route('destinations.show', $someoneElses))->assertRedirect(route('owner.places.index'));
    }

    public function test_admins_open_places_from_the_destinations_list(): void
    {
        $live = Destination::factory()->create(['name' => 'Live Spring']);
        $waiting = Destination::factory()->pending()->create(['name' => 'New Cafe']);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.destinations.index'))
            ->assertSee('href="' . route('destinations.show', $live) . '"', false)
            ->assertSee('View Live Spring')
            ->assertSee('Preview New Cafe');
    }

    public function test_the_place_page_has_no_visitor_extras_for_work_accounts(): void
    {
        $restaurant = Category::firstOrCreate(['name' => 'Restaurant']);
        $landmark = Category::firstOrCreate(['name' => 'Landmark']);
        $church = Destination::factory()->create(['category_id' => $landmark->id, 'latitude' => 14.15, 'longitude' => 121.30]);
        Destination::factory()->create(['category_id' => $restaurant->id, 'latitude' => 14.151, 'longitude' => 121.30]);

        // A visitor gets the food pop-up and the planner button...
        $this->actingAs(User::factory()->create())
            ->get(route('destinations.show', $church))
            ->assertSee('data-food-pop', false)
            ->assertSee('Plan a trip with this place');

        // ...an admin doesn't, and goes back to the destinations list
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('destinations.show', $church))
            ->assertOk()
            ->assertDontSee('data-food-pop', false)
            ->assertDontSee('Plan a trip with this place')
            ->assertSee(route('admin.destinations.index'));
    }
}
