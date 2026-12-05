<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Destination;
use App\Models\Interest;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// BROWSING IN THE APP: the directory, featured places, one place in full,
// reviews, directions, and the lists forms need.
class PlacesApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_directory_lists_live_places_only(): void
    {
        Destination::factory()->create(['name' => 'Live Spring']);
        Destination::factory()->pending()->create(['name' => 'Waiting Place']);
        Destination::factory()->rejected()->create(['name' => 'Rejected Place']);

        $this->getJson('/api/v1/places')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Live Spring')
            ->assertJsonStructure([
                'data' => [['id', 'name', 'category' => ['id', 'name'], 'cover_image', 'interests', 'price', 'rating' => ['average', 'count'], 'labels']],
                'meta' => ['current_page', 'last_page', 'total'],
                'links',
            ]);
    }

    public function test_the_directory_filters_like_the_website(): void
    {
        $resort = Category::factory()->create(['name' => 'Spa Resort']);
        $nature = Interest::factory()->create(['name' => 'Wildlife']);

        $match = Destination::factory()->create(['name' => 'Hidden Café Lagoon', 'category_id' => $resort->id, 'price_level' => 1]);
        $match->interests()->attach($nature);
        Destination::factory()->create(['name' => 'Lagoon Too Pricey', 'category_id' => $resort->id, 'price_level' => 3])->interests()->attach($nature);
        Destination::factory()->create(['name' => 'Other Type Lagoon', 'price_level' => 1])->interests()->attach($nature);

        // "cafe" finds "Café" (accents ignored), plus type, interest and budget
        $this->getJson('/api/v1/places?' . http_build_query([
            'q' => 'cafe', 'type' => $resort->id, 'interests' => [$nature->id], 'budget' => 1,
        ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $match->id);
    }

    public function test_sorting_by_rating_puts_unrated_places_last(): void
    {
        $good = Destination::factory()->create(['name' => 'Zeta Good']);
        Destination::factory()->create(['name' => 'Alpha Unrated']);
        $okay = Destination::factory()->create(['name' => 'Beta Okay']);
        Review::create(['user_id' => User::factory()->create()->id, 'destination_id' => $good->id, 'rating' => 5]);
        Review::create(['user_id' => User::factory()->create()->id, 'destination_id' => $okay->id, 'rating' => 3]);

        $this->getJson('/api/v1/places?sort=rating')
            ->assertJsonPath('data.*.name', ['Zeta Good', 'Beta Okay', 'Alpha Unrated'])
            ->assertJsonPath('data.0.rating', ['average' => 5, 'count' => 1]);
    }

    public function test_bad_filters_are_explained(): void
    {
        $this->getJson('/api/v1/places?budget=9&sort=random&interests=nature')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['budget', 'sort', 'interests']);
    }

    public function test_featured_places(): void
    {
        Destination::factory()->create(['name' => 'Picked', 'is_featured' => true]);
        Destination::factory()->create(['name' => 'Not picked']);
        Destination::factory()->pending()->create(['name' => 'Picked but waiting', 'is_featured' => true]);

        $this->getJson('/api/v1/places/featured')->assertJsonPath('data.*.name', ['Picked']);
    }

    // ---- One place ----

    public function test_a_place_in_full_needs_a_login(): void
    {
        $this->getJson('/api/v1/places/' . Destination::factory()->create()->id)->assertUnauthorized();
    }

    public function test_a_visitor_sees_the_place_and_their_own_status_with_it(): void
    {
        $place = Destination::factory()->create(['phone' => '0917 111 2222']);
        $place->hours()->create(['day' => 1, 'opens_at' => '08:00', 'closes_at' => '17:00']);
        $visitor = User::factory()->create();
        $visitor->favorites()->attach($place);
        Sanctum::actingAs($visitor);

        $this->getJson("/api/v1/places/{$place->id}")
            ->assertOk()
            ->assertJsonPath('data.contact.phone', '0917 111 2222')
            ->assertJsonPath('data.hours.0', [
                'day' => 1, 'day_name' => 'Monday', 'opens_at' => '08:00', 'closes_at' => '17:00', 'label' => '8:00 AM – 5:00 PM',
            ])
            ->assertJsonPath('meta.is_saved', true)
            ->assertJsonPath('meta.can_review', true)
            ->assertJsonPath('meta.my_review', null)
            ->assertJsonMissingPath('data.status');   // approval details are for owners and admins
    }

    public function test_after_reviewing_the_visitor_gets_their_review_instead_of_the_form(): void
    {
        $place = Destination::factory()->create();
        $visitor = User::factory()->create();
        Review::create(['user_id' => $visitor->id, 'destination_id' => $place->id, 'rating' => 4, 'comment' => 'Nice']);
        Sanctum::actingAs($visitor);

        $this->getJson("/api/v1/places/{$place->id}")
            ->assertJsonPath('meta.can_review', false)
            ->assertJsonPath('meta.my_review.rating', 4)
            ->assertJsonPath('meta.my_review.is_mine', true);
    }

    public function test_places_that_arent_live_only_exist_for_their_owner_and_admins(): void
    {
        $owner = User::factory()->verifiedOwner()->create();
        $place = Destination::factory()->pending()->create(['owner_id' => $owner->id]);

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/v1/places/{$place->id}")->assertNotFound();

        Sanctum::actingAs($owner);
        $this->getJson("/api/v1/places/{$place->id}")->assertOk()->assertJsonPath('data.status', 'pending');

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->getJson("/api/v1/places/{$place->id}")->assertOk()->assertJsonPath('data.owner.id', $owner->id);
    }

    public function test_reviews_newest_first(): void
    {
        $place = Destination::factory()->create();
        foreach ([2, 5] as $rating) {
            Review::create(['user_id' => User::factory()->create()->id, 'destination_id' => $place->id, 'rating' => $rating]);
        }
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/v1/places/{$place->id}/reviews")
            ->assertOk()
            ->assertJsonPath('data.*.rating', [5, 2])
            ->assertJsonPath('data.0.is_mine', false)
            ->assertJsonPath('meta.total', 2);
    }

    // ---- Directions ----

    public function test_directions_as_data_for_the_app_to_draw(): void
    {
        config(['services.tomtom.key' => 'test-key']);
        Http::fake(['api.tomtom.com/*' => Http::response(['routes' => [[
            'summary' => ['lengthInMeters' => 6420, 'travelTimeInSeconds' => 840, 'trafficDelayInSeconds' => 120],
            'legs' => [['points' => [['latitude' => 14.15, 'longitude' => 121.31], ['latitude' => 14.14, 'longitude' => 121.32]]]],
            'guidance' => ['instructions' => [
                ['routeOffsetInMeters' => 0, 'maneuver' => 'DEPART', 'message' => 'Leave'],
                ['routeOffsetInMeters' => 6420, 'maneuver' => 'ARRIVE', 'message' => 'Arrive'],
            ]],
        ]]])]);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/places/' . Destination::factory()->create()->id . '/route?lat=14.15&lng=121.31&mode=car')
            ->assertOk()
            ->assertJsonPath('data.distance_m', 6420)
            ->assertJsonPath('data.duration_s', 840)
            ->assertJsonPath('data.traffic_delay_s', 120)
            ->assertJsonPath('data.points', [[14.15, 121.31], [14.14, 121.32]])
            ->assertJsonPath('data.steps.0', ['text' => 'Leave', 'maneuver' => 'DEPART', 'distance_m' => 6420])
            ->assertJsonStructure(['data' => ['arrival', 'credit']]);
    }

    public function test_without_a_key_directions_say_to_use_google_maps(): void
    {
        config(['services.tomtom.key' => null]);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/places/' . Destination::factory()->create()->id . '/route?lat=14.15&lng=121.31&mode=walk')
            ->assertStatus(503)
            ->assertJsonPath('reason', 'unavailable');
    }

    // ---- Lists for forms and filters ----

    public function test_the_choices_the_app_needs(): void
    {
        $this->getJson('/api/v1/options')
            ->assertOk()
            ->assertJsonPath('data.price_levels.1', ['level' => 1, 'symbol' => '₱', 'label' => 'Budget-friendly'])
            ->assertJsonPath('data.distances.0.km', 2)
            ->assertJsonPath('data.days.0', ['day' => 1, 'name' => 'Monday'])
            ->assertJsonPath('data.route_modes', ['car', 'walk'])
            ->assertJsonStructure(['data' => ['budgets', 'sorts', 'interest_colors', 'registration_types', 'applicant_roles', 'directions_enabled']]);

        Category::factory()->create(['name' => 'Zz Type']);
        $this->getJson('/api/v1/categories')->assertOk()->assertJsonFragment(['name' => 'Zz Type']);
        $this->getJson('/api/v1/interests')->assertOk();
    }

    public function test_weather_is_null_when_the_service_is_down(): void
    {
        Http::fake(['api.open-meteo.com/*' => Http::response('', 503)]);

        $this->getJson('/api/v1/weather')->assertOk()->assertExactJson(['data' => null]);
    }
}
