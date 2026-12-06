<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Destination;
use App\Models\DestinationChange;
use App\Models\User;
use App\Services\VisitEstimate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// TRIP PLANNER DETAILS on a place: usual spend per person and usual visit length,
// entered by the owner or admin, or guessed from the type and price level.
class TripDetailsTest extends TestCase
{
    use RefreshDatabase;

    private function placeForm(array $overrides = []): array
    {
        return $overrides + [
            'category_id' => Category::factory()->create()->id,
            'name' => 'Lakeside Grill',
            'latitude' => 14.15,
            'longitude' => 121.31,
        ];
    }

    private function place(string $type, array $attributes = []): Destination
    {
        return Destination::factory()->create([
            'category_id' => Category::firstOrCreate(['name' => $type])->id,
            'price_level' => null,
            'spend_min' => null,
            'spend_max' => null,
            'visit_minutes' => null,
            ...$attributes,
        ]);
    }

    // ---- Saving ----

    public function test_an_owner_can_send_the_spend_and_visit_length(): void
    {
        Sanctum::actingAs(User::factory()->verifiedOwner()->create());

        $this->postJson('/api/v1/business/places', $this->placeForm([
            'spend_min' => '₱1,500',
            'spend_max' => '2 000',
            'visit_minutes' => 90,
        ]))->assertCreated();

        $place = Destination::firstWhere('name', 'Lakeside Grill');
        $this->assertSame(1500, $place->spend_min);
        $this->assertSame(2000, $place->spend_max);
        $this->assertSame(90, $place->visit_minutes);
    }

    public function test_the_spend_range_cant_run_backwards(): void
    {
        Sanctum::actingAs(User::factory()->verifiedOwner()->create());

        $this->postJson('/api/v1/business/places', $this->placeForm(['spend_min' => 300, 'spend_max' => 150]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['spend_max']);
    }

    public function test_only_the_listed_visit_lengths_are_allowed(): void
    {
        Sanctum::actingAs(User::factory()->verifiedOwner()->create());

        $this->postJson('/api/v1/business/places', $this->placeForm(['visit_minutes' => 7, 'spend_min' => 'a lot']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['visit_minutes', 'spend_min']);
    }

    public function test_an_owners_change_lists_the_new_details_in_words(): void
    {
        $owner = User::factory()->verifiedOwner()->create();
        $place = Destination::factory()->create(['owner_id' => $owner->id, 'spend_min' => 100, 'spend_max' => 200]);
        Sanctum::actingAs($owner);

        $this->putJson("/api/v1/business/places/{$place->id}", $this->placeForm([
            'name' => $place->name,
            'category_id' => $place->category_id,
            'latitude' => $place->latitude,
            'longitude' => $place->longitude,
            'spend_min' => 150,
            'spend_max' => 200,
            'visit_minutes' => 90,
        ]))->assertOk();

        $rows = collect(DestinationChange::sole()->differences())->keyBy('label');
        $this->assertSame('₱100', $rows['Usual spend per person (from)']['current']);
        $this->assertSame('₱150', $rows['Usual spend per person (from)']['proposed']);
        $this->assertSame('1 hr 30 min', $rows['Usual visit length']['proposed']);
        $this->assertArrayNotHasKey('Usual spend per person (up to)', $rows->all());
    }

    // ---- Estimates ----

    public function test_entered_values_win_and_one_amount_counts_for_both_ends(): void
    {
        $estimate = VisitEstimate::for($this->place('Restaurant', ['price_level' => 3, 'spend_min' => 200, 'visit_minutes' => 45]));

        $this->assertSame([200, 200, 45], [$estimate->spendMin, $estimate->spendMax, $estimate->minutes]);
        $this->assertFalse($estimate->spendGuessed);
        $this->assertFalse($estimate->minutesGuessed);
        $this->assertSame('₱200', $estimate->spendLabel());
        $this->assertSame('45 min', $estimate->minutesLabel());
    }

    public function test_gaps_are_guessed_from_the_type_and_price_level(): void
    {
        $cafe = VisitEstimate::for($this->place('Café', ['price_level' => 2]));
        $this->assertSame([180, 350, 30], [$cafe->spendMin, $cafe->spendMax, $cafe->minutes]);
        $this->assertSame('about ₱180–350', $cafe->spendLabel());
        $this->assertSame(265, $cafe->spendTypical());

        // A church is free; a landmark with an entrance fee isn't
        $this->assertSame('Free', VisitEstimate::for($this->place('Religious'))->spendLabel());
        $this->assertSame([50, 200], (fn ($e) => [$e->spendMin, $e->spendMax])(VisitEstimate::for($this->place('Landmark', ['price_level' => 1]))));

        // An unknown type with no level: no idea about the cost, an hour's visit
        $unknown = VisitEstimate::for($this->place('Something Else'));
        $this->assertNull($unknown->spendLabel());
        $this->assertNull($unknown->spendTypical());
        $this->assertSame('about 1 hr', $unknown->minutesLabel());
    }

    // ---- Showing ----

    public function test_the_place_page_shows_what_the_place_entered(): void
    {
        $place = $this->place('Restaurant', ['spend_min' => 150, 'spend_max' => 300, 'visit_minutes' => 60]);
        $this->actingAs(User::factory()->create());

        $this->get(route('destinations.show', $place))
            ->assertOk()
            ->assertSee('Usually ₱150–300 per person')
            ->assertSee('most visits take about 1 hr');
    }

    public function test_the_api_gives_the_entered_values_and_the_estimate(): void
    {
        $place = $this->place('Café', ['price_level' => 1, 'visit_minutes' => 60]);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/v1/places/{$place->id}")
            ->assertOk()
            ->assertJsonPath('data.spend_min', null)
            ->assertJsonPath('data.visit_minutes', 60)
            ->assertJsonPath('data.visit_estimate.spend_min', 80)
            ->assertJsonPath('data.visit_estimate.spend_guessed', true)
            ->assertJsonPath('data.visit_estimate.minutes', 60)
            ->assertJsonPath('data.visit_estimate.minutes_guessed', false);
    }
}
