<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Destination;
use App\Models\Interest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// THE "HUNGRY?" BANNER: on a place you don't go to for food, the food spots
// within 3 km, nearest first. Food places themselves don't get it.
class FoodNearbyTest extends TestCase
{
    use RefreshDatabase;

    private Category $restaurant;

    private Category $landmark;

    protected function setUp(): void
    {
        parent::setUp();
        $this->restaurant = Category::factory()->create(['name' => 'Restaurant']);
        $this->landmark = Category::factory()->create(['name' => 'Landmark']);
        $this->actingAs(User::factory()->create());
    }

    // ~0.009 degrees of latitude is about 1 km
    private function place(string $name, Category $type, float $kmNorth, array $attributes = []): Destination
    {
        return Destination::factory()->create([
            'name' => $name,
            'category_id' => $type->id,
            'latitude' => 14.15 + $kmNorth * 0.009,
            'longitude' => 121.30,
            ...$attributes,
        ]);
    }

    public function test_a_landmark_shows_food_spots_nearby_nearest_first(): void
    {
        $church = $this->place('San Isidro Church', $this->landmark, 0);
        $this->place('Far Grill', $this->restaurant, 2.5);
        $this->place('Near Eatery', $this->restaurant, 0.5);
        $this->place('Too Far Diner', $this->restaurant, 6);
        $this->place('Waiting Kitchen', $this->restaurant, 1, ['status' => Destination::STATUS_PENDING]);
        $this->place('Old Plaza', $this->landmark, 0.2);

        $this->get(route('destinations.show', $church))
            ->assertOk()
            ->assertSee('Hungry?')
            ->assertSee('2 food spots within 3 km of San Isidro Church')
            ->assertSeeInOrder(['Near Eatery', 'Far Grill'])
            ->assertSee('500 m away')
            ->assertDontSee('Too Far Diner')
            ->assertDontSee('Waiting Kitchen')
            ->assertSee('js/food-nearby.js');
    }

    public function test_places_tagged_food_count_as_food_spots(): void
    {
        $food = Interest::factory()->create(['name' => 'Food']);
        $church = $this->place('San Isidro Church', $this->landmark, 0);
        $market = $this->place('Night Market', Category::factory()->create(['name' => 'Market']), 1);
        $market->interests()->attach($food);

        $this->get(route('destinations.show', $church))->assertSee('Night Market');

        // ...and so a food-tagged place doesn't get the banner itself
        $this->place('Isdaan', $this->restaurant, 1.2);
        $this->get(route('destinations.show', $market))->assertDontSee('Hungry?');
    }

    public function test_lonely_places_have_no_banner(): void
    {
        $peak = $this->place('Mountain Peak', $this->landmark, 20);
        $this->get(route('destinations.show', $peak))
            ->assertOk()
            ->assertDontSee('Hungry?')
            ->assertDontSee('js/food-nearby.js');

        $loneDiner = $this->place('Lone Diner', $this->restaurant, 40);
        $this->get(route('destinations.show', $loneDiner))->assertOk()->assertDontSee('food-pop');
    }

    // ---- On a food place: other food, picked for the visitor ----

    public function test_a_food_place_suggests_other_food_that_fits_the_preferences(): void
    {
        $cafe = Category::firstOrCreate(['name' => 'Café']);
        $family = Interest::factory()->create(['name' => 'Family-friendly']);
        $visitor = User::factory()->create();
        $visitor->preference()->create(['max_price_level' => 1, 'max_distance_km' => 5]);
        $visitor->preferredCategories()->attach($cafe);
        $visitor->preferredInterests()->attach($family);

        $isdaan = $this->place('Isdaan', $this->restaurant, 0);
        $this->place('Kape Uno', $cafe, 1, ['price_level' => 1]);
        $this->place('Kape Dos', $cafe, 4, ['price_level' => null]);
        $this->place('Family Grill', $this->restaurant, 0.5, ['price_level' => 1])->interests()->attach($family);
        $this->place('Pricey Steakhouse', $this->restaurant, 0.3, ['price_level' => 2]);
        $this->place('Far Eatery', $this->restaurant, 6, ['price_level' => 0]);

        $this->actingAs($visitor)->get(route('destinations.show', $isdaan))
            ->assertOk()
            ->assertSee('More food you&#039;d like', false)
            ->assertSee('3 spots within 5 km that fit your preferences')
            // favorite type first (nearest of those first), then what they enjoy
            ->assertSeeInOrder(['Kape Uno', 'Kape Dos', 'Family Grill'])
            ->assertSee('Café · Fits your budget')
            ->assertSee('Family-friendly · Fits your budget')
            ->assertDontSee('Pricey Steakhouse')
            ->assertDontSee('Far Eatery')
            ->assertDontSee('Set your preferences');
    }

    public function test_any_distance_means_no_limit(): void
    {
        $visitor = User::factory()->create();
        $visitor->preference()->create(['max_price_level' => null, 'max_distance_km' => null]);

        $isdaan = $this->place('Isdaan', $this->restaurant, 0);
        $this->place('Night Market', $this->restaurant, 3.3);

        $this->actingAs($visitor)->get(route('destinations.show', $isdaan))
            ->assertSee('More food you&#039;d like', false)
            ->assertSee('A spot that fits your preferences')
            ->assertSee('Night Market');
    }

    public function test_without_preferences_it_shows_the_nearest_food_and_asks_for_them(): void
    {
        $isdaan = $this->place('Isdaan', $this->restaurant, 0);
        $this->place('Far Grill', $this->restaurant, 2);
        $this->place('Near Eatery', $this->restaurant, 0.4);

        $this->get(route('destinations.show', $isdaan))
            ->assertOk()
            ->assertSee('Other food nearby')
            ->assertSeeInOrder(['Near Eatery', 'Far Grill'])
            ->assertSee('Set your preferences')
            ->assertDontSee('Hungry?');
    }

    public function test_when_nothing_fits_it_says_so_and_shows_the_nearest(): void
    {
        $visitor = User::factory()->create();
        $visitor->preference()->create(['max_price_level' => 0, 'max_distance_km' => 2]);

        $isdaan = $this->place('Isdaan', $this->restaurant, 0);
        $this->place('Pricey Steakhouse', $this->restaurant, 1, ['price_level' => 2]);

        $this->actingAs($visitor)->get(route('destinations.show', $isdaan))
            ->assertSee('Other food nearby')
            ->assertSee('Pricey Steakhouse')
            ->assertSee('None fit your preferences, so here are the nearest.');
    }
}
