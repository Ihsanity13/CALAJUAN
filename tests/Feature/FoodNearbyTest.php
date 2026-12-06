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

    public function test_food_places_and_lonely_places_have_no_banner(): void
    {
        $restaurant = $this->place('Isdaan', $this->restaurant, 0);
        $this->place('Other Eatery', $this->restaurant, 0.5);
        $this->get(route('destinations.show', $restaurant))->assertOk()->assertDontSee('Hungry?');

        $lonely = $this->place('Mountain Peak', $this->landmark, 20);
        $this->get(route('destinations.show', $lonely))
            ->assertOk()
            ->assertDontSee('Hungry?')
            ->assertDontSee('js/food-nearby.js');
    }
}
