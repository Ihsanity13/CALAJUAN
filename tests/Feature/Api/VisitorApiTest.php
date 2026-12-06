<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Destination;
use App\Models\Interest;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// VISITORS IN THE APP: saving places, preferences, recommendations and reviews.
class VisitorApiTest extends TestCase
{
    use RefreshDatabase;

    private User $visitor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->visitor = User::factory()->create();
        Sanctum::actingAs($this->visitor);
    }

    // ---- Saved places ----

    public function test_saving_and_unsaving_can_be_repeated_safely(): void
    {
        $place = Destination::factory()->create();

        $this->putJson("/api/v1/places/{$place->id}/save")->assertOk()->assertJsonPath('is_saved', true);
        $this->putJson("/api/v1/places/{$place->id}/save")->assertOk();   // a double tap
        $this->assertSame(1, $this->visitor->favorites()->count());

        $this->getJson('/api/v1/saved')->assertJsonPath('data.0.id', $place->id);

        $this->deleteJson("/api/v1/places/{$place->id}/save")->assertOk()->assertJsonPath('is_saved', false);
        $this->deleteJson("/api/v1/places/{$place->id}/save")->assertOk();
        $this->assertSame(0, $this->visitor->favorites()->count());
    }

    public function test_only_live_places_can_be_saved_or_listed(): void
    {
        $this->putJson('/api/v1/places/' . Destination::factory()->pending()->create()->id . '/save')->assertNotFound();

        // Saved earlier, taken offline later: it drops out of the list
        $place = Destination::factory()->create();
        $this->visitor->favorites()->attach($place);
        $place->forceFill(['status' => Destination::STATUS_PENDING])->save();

        $this->getJson('/api/v1/saved')->assertJsonCount(0, 'data');
    }

    public function test_the_saved_lists_filters_and_counts(): void
    {
        $want = Destination::factory()->create(['name' => 'Dampalit Falls', 'latitude' => 14.15, 'longitude' => 121.30]);
        $been = Destination::factory()->create(['name' => 'Bunot Lake', 'latitude' => 14.20, 'longitude' => 121.30]);
        $this->visitor->favorites()->attach($want, ['note' => 'Bring a towel']);
        $this->visitor->favorites()->attach($been, ['visited_at' => now()]);

        $this->getJson('/api/v1/saved')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.counts', ['want' => 1, 'visited' => 1])
            ->assertJsonCount(2, 'meta.categories');

        $this->getJson('/api/v1/saved?list=want')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.saved.note', 'Bring a towel')
            ->assertJsonPath('data.0.saved.visited_at', null)
            ->assertJsonPath('data.0.saved.reviewed', false);

        $this->getJson('/api/v1/saved?list=visited&q=bunot')->assertJsonPath('data.0.id', $been->id);
        $this->getJson('/api/v1/saved?q=nothing-like-this')->assertJsonCount(0, 'data');

        $this->getJson('/api/v1/saved?sort=distance&lat=14.21&lng=121.30')
            ->assertJsonPath('data.0.id', $been->id)
            ->assertJsonPath('data.1.id', $want->id);
        $this->assertNotNull($this->getJson('/api/v1/saved?lat=14.21&lng=121.30')->json('data.0.saved.distance_km'));

        $this->getJson('/api/v1/saved?sort=sideways')->assertUnprocessable();
    }

    public function test_moving_between_lists_and_writing_notes(): void
    {
        $place = Destination::factory()->create();
        $this->visitor->favorites()->attach($place);

        $this->patchJson("/api/v1/saved/{$place->id}", ['visited' => true])
            ->assertOk()
            ->assertJsonPath('message', 'Moved to Been there.')
            ->assertJsonPath('meta.counts', ['want' => 0, 'visited' => 1]);
        $this->assertNotNull($this->visitor->favorites()->first()->pivot->visited_at);

        $this->patchJson("/api/v1/saved/{$place->id}", ['note' => 'Go early'])
            ->assertOk()
            ->assertJsonPath('data.saved.note', 'Go early');

        $this->patchJson("/api/v1/saved/{$place->id}", ['note' => null])->assertJsonPath('data.saved.note', null);

        // Not saved: nothing to change
        $this->patchJson('/api/v1/saved/' . Destination::factory()->create()->id, ['visited' => true])->assertNotFound();
    }

    // ---- Preferences ----

    public function test_setting_preferences(): void
    {
        $food = Interest::factory()->create(['name' => 'Street food']);
        $type = Category::factory()->create(['name' => 'Food park']);

        $this->getJson('/api/v1/preferences')->assertJsonPath('data.is_set', false)->assertJsonPath('data.budget_label', 'Any price');

        $this->putJson('/api/v1/preferences', ['interests' => [$food->id], 'categories' => [$type->id], 'budget' => 1, 'distance' => 5])
            ->assertOk()
            ->assertJsonPath('data.is_set', true)
            ->assertJsonPath('data.interests.0.name', 'Street food')
            ->assertJsonPath('data.categories.0.name', 'Food park')
            ->assertJsonPath('data.budget_label', 'Up to ₱')
            ->assertJsonPath('data.distance_label', 'Within 5 km');

        $this->getJson('/api/v1/me')->assertJsonPath('data.has_preferences', true);
    }

    public function test_preferences_need_at_least_one_interest(): void
    {
        $this->putJson('/api/v1/preferences', ['interests' => [], 'distance' => 7])
            ->assertJsonValidationErrors(['interests' => 'Pick at least one thing you enjoy.', 'distance']);
    }

    // ---- Recommendations ----

    public function test_recommendations_come_with_their_reasons(): void
    {
        $food = Interest::factory()->create();
        $this->visitor->preference()->create(['max_price_level' => null, 'max_distance_km' => null]);
        $this->visitor->preferredInterests()->attach($food);
        $place = Destination::factory()->create(['latitude' => 14.1467, 'longitude' => 121.3167]);
        $place->interests()->attach($food);

        $this->getJson('/api/v1/recommendations?lat=14.1467&lng=121.3167')
            ->assertOk()
            ->assertJsonPath('data.0.place.id', $place->id)
            ->assertJsonPath('data.0.reasons.matched_interests.0.id', $food->id)
            ->assertJsonPath('data.0.reasons.distance_km', 0)
            ->assertJsonPath('meta.has_preferences', true)
            ->assertJsonPath('meta.used_location', true);

        // A latitude alone isn't a location
        $this->getJson('/api/v1/recommendations?lat=14.1')->assertJsonValidationErrors('lng');
    }

    // ---- Reviews ----

    public function test_writing_editing_and_deleting_a_review(): void
    {
        $place = Destination::factory()->create();
        $url = "/api/v1/places/{$place->id}/review";

        $this->postJson($url, ['rating' => 5, 'comment' => 'Lovely'])
            ->assertCreated()
            ->assertJsonPath('data.rating', 5)
            ->assertJsonPath('data.author.name', $this->visitor->name);

        $this->postJson($url, ['rating' => 1])->assertStatus(409);   // one review per place

        $this->putJson($url, ['rating' => 4, 'comment' => null])->assertOk()->assertJsonPath('data.rating', 4);
        $this->assertNull(Review::first()->comment);

        $this->deleteJson($url)->assertOk();
        $this->assertSame(0, Review::count());
    }

    public function test_review_rules_match_the_website(): void
    {
        $place = Destination::factory()->create();

        $this->postJson("/api/v1/places/{$place->id}/review", ['rating' => 6])
            ->assertJsonValidationErrors(['rating' => 'Pick a star rating from 1 to 5.']);

        $this->postJson('/api/v1/places/' . Destination::factory()->pending()->create()->id . '/review', ['rating' => 5])
            ->assertNotFound();

        // Editing someone else's review isn't possible: you only ever reach your own
        Review::create(['user_id' => User::factory()->create()->id, 'destination_id' => $place->id, 'rating' => 2]);
        $this->putJson("/api/v1/places/{$place->id}/review", ['rating' => 5])->assertNotFound();
        $this->assertSame(2, Review::first()->rating);
    }

    // ---- Roles ----

    public function test_owners_and_admins_cant_use_visitor_features(): void
    {
        $place = Destination::factory()->create();

        foreach ([User::factory()->verifiedOwner()->create(), User::factory()->admin()->create()] as $user) {
            Sanctum::actingAs($user);
            $this->putJson("/api/v1/places/{$place->id}/save")->assertForbidden();
            $this->postJson("/api/v1/places/{$place->id}/review", ['rating' => 5])->assertForbidden();
            $this->getJson('/api/v1/recommendations')->assertForbidden();
        }
    }
}
