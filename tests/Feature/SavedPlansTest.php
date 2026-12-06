<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Destination;
use App\Models\TripPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// SAVED TRIP PLANS (Saved > Plans): the planner's choices, kept to plan again later.
class SavedPlansTest extends TestCase
{
    use RefreshDatabase;

    private User $visitor;

    private Destination $grill;

    private Destination $church;

    protected function setUp(): void
    {
        parent::setUp();
        // Thursday 10 December 2026
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00', Destination::TIMEZONE));
        config(['services.tomtom.key' => null]);

        $this->visitor = User::factory()->create();
        $this->grill = Destination::factory()->create(['name' => 'Lakeside Grill', 'category_id' => Category::firstOrCreate(['name' => 'Restaurant'])->id]);
        $this->church = Destination::factory()->create(['name' => 'Old Church', 'category_id' => Category::firstOrCreate(['name' => 'Religious'])->id]);
    }

    private function fields(array $overrides = []): array
    {
        return $overrides + [
            'places' => [$this->church->id, $this->grill->id],
            'date' => '2026-12-12',
            'time' => '10:00',
            'length' => 120,
            'budget' => 1000,
            'people' => 2,
            'transport' => 'tricycle',
        ];
    }

    private function savedPlan(array $attributes = []): TripPlan
    {
        return $this->visitor->tripPlans()->create($attributes + [
            'place_ids' => [$this->church->id, $this->grill->id],
            'starts_on' => '2026-12-12',
            'starts_at' => '10:00',
            'length_minutes' => 120,
            'budget' => 1000,
            'people' => 2,
            'transport' => 'tricycle',
        ]);
    }

    public function test_a_visitor_saves_the_plan_on_screen(): void
    {
        $this->actingAs($this->visitor)
            ->post(route('plans.store'), $this->fields(['name' => '  Lola\'s birthday ']))
            ->assertRedirectContains('plan=')
            ->assertSessionHas('success');

        $plan = TripPlan::sole();
        $this->assertSame([$this->church->id, $this->grill->id], $plan->place_ids);
        $this->assertSame('2026-12-12', $plan->starts_on->toDateString());
        $this->assertSame("Lola's birthday", $plan->title());
    }

    public function test_without_a_name_it_is_named_after_the_day_and_stops(): void
    {
        $this->assertSame('Sat 12 Dec · 2 stops', $this->savedPlan()->title());
    }

    public function test_the_planner_offers_saving_to_visitors_and_log_in_to_guests(): void
    {
        $query = ['mode' => 'pick', 'date' => '2026-12-12', 'time' => '10:00', 'length' => 120, 'people' => 1, 'transport' => 'car', 'places' => [$this->grill->id]];

        $this->get(route('planner', $query))
            ->assertSee('Log in to save this plan')
            ->assertDontSee('Save plan</button>', false);

        // After logging in they land back on the same plan
        $this->actingAs($this->visitor)
            ->get(route('planner.login', $query))
            ->assertRedirect(route('planner', $query) . '#plan');

        $this->get(route('planner', $query))
            ->assertSee('Save plan')
            ->assertSee('name="places[]" value="' . $this->grill->id . '"', false);

        // Owners and admins plan, but don't save
        $this->actingAs(User::factory()->owner()->create())
            ->get(route('planner', $query))
            ->assertDontSee('Save plan')
            ->assertDontSee('Log in to save this plan');
    }

    public function test_opening_a_saved_plan_plans_it_again_in_the_same_order(): void
    {
        $plan = $this->savedPlan(['name' => 'Weekend']);

        $this->actingAs($this->visitor)
            ->get(route('plans.show', $plan))
            ->assertRedirect(route('planner', $plan->plannerQuery()) . '#plan');

        $this->get(route('planner', $plan->plannerQuery()))
            ->assertOk()
            ->assertSee('Weekend')
            ->assertSee('Save changes')
            ->assertSeeInOrder(['Old Church', 'Lakeside Grill']);
    }

    public function test_a_plan_for_a_day_that_passed_is_planned_for_the_next_same_weekday(): void
    {
        // Saturday 5 December has passed; the next Saturday is the 12th
        $plan = $this->savedPlan(['starts_on' => '2026-12-05']);

        $this->assertTrue($plan->isPast());
        $this->assertSame('2026-12-12', $plan->plannerQuery()['date']);

        $this->actingAs($this->visitor)
            ->get(route('plans.show', $plan))
            ->assertSessionHas('plan_notice', fn ($notice) => str_contains($notice, 'Saturday, 5 Dec, which has passed'));
    }

    public function test_save_changes_replaces_the_plan_and_rename_only_renames(): void
    {
        $plan = $this->savedPlan(['name' => 'Weekend']);
        $this->actingAs($this->visitor);

        $this->patch(route('plans.update', $plan), $this->fields(['places' => [$this->grill->id], 'people' => 4]));
        $plan->refresh();
        $this->assertSame([$this->grill->id], $plan->place_ids);
        $this->assertSame(4, $plan->people);
        $this->assertSame('Weekend', $plan->name);

        $this->patch(route('plans.update', $plan), ['name' => '']);
        $this->assertNull($plan->fresh()->name);
        $this->assertSame([$this->grill->id], $plan->fresh()->place_ids);
    }

    public function test_the_plans_tab_lists_them_with_their_stops(): void
    {
        $this->savedPlan(['name' => 'Coming up']);
        $this->savedPlan(['name' => 'Long ago', 'starts_on' => '2026-11-01']);
        $this->church->forceFill(['status' => Destination::STATUS_PENDING])->save();

        $this->actingAs($this->visitor)
            ->get(route('saved.plans'))
            ->assertOk()
            ->assertSeeInOrder(['Plans', '2', 'Coming up', 'No longer listed', 'Lakeside Grill', 'Long ago', 'Past']);
    }

    public function test_the_plans_tab_has_an_empty_state(): void
    {
        $this->actingAs($this->visitor)
            ->get(route('saved.plans'))
            ->assertSee('No saved plans yet');
    }

    public function test_deleting_a_plan(): void
    {
        $plan = $this->savedPlan();

        $this->actingAs($this->visitor)
            ->delete(route('plans.destroy', $plan))
            ->assertRedirect(route('saved.plans'));

        $this->assertSame(0, TripPlan::count());
    }

    public function test_other_peoples_plans_cant_be_seen_or_changed(): void
    {
        $plan = $this->savedPlan();
        $this->actingAs(User::factory()->create());

        $this->get(route('plans.show', $plan))->assertNotFound();
        $this->patch(route('plans.update', $plan), ['name' => 'Mine now'])->assertNotFound();
        $this->delete(route('plans.destroy', $plan))->assertNotFound();
        $this->assertNull($plan->fresh()->name);

        // ...and their id in the planner's address doesn't make it theirs
        $this->get(route('planner', $plan->plannerQuery()))->assertDontSee('Save changes');
    }

    public function test_there_is_a_limit_per_visitor(): void
    {
        for ($i = 0; $i < TripPlan::MAX_PER_USER; $i++) {
            $this->savedPlan();
        }

        $this->actingAs($this->visitor)
            ->post(route('plans.store'), $this->fields())
            ->assertSessionHas('plan_error');

        $this->assertSame(TripPlan::MAX_PER_USER, TripPlan::count());
    }

    public function test_only_live_places_can_be_saved(): void
    {
        $this->grill->forceFill(['status' => Destination::STATUS_PENDING])->save();

        $this->actingAs($this->visitor)
            ->post(route('plans.store'), $this->fields())
            ->assertSessionHasErrors('places.1');
    }
}
