<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Destination;
use App\Models\User;
use App\Models\UserPreference;
use App\Services\TripOptions;
use App\Services\TripPlanner;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// THE TRIP PLANNER: stops fitted into a visitor's time and budget, with the
// opening hours checked at each arrival, and swaps when it doesn't fit.
class TripPlannerTest extends TestCase
{
    use RefreshDatabase;

    // Saturday 12 December 2026 (day 6), 10:00 AM in Calauan
    private const SATURDAY = '2026-12-12';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00', Destination::TIMEZONE));
        // No TomTom unless a test sets it up: rides are estimated
        config(['services.tomtom.key' => null]);
    }

    // ~0.009 degrees of latitude is about 1 km
    private function place(string $name, string $type, float $kmNorth, array $attributes = [], ?array $saturdayHours = null): Destination
    {
        $place = Destination::factory()->create([
            'name' => $name,
            'category_id' => Category::firstOrCreate(['name' => $type])->id,
            'latitude' => 14.15 + $kmNorth * 0.009,
            'longitude' => 121.30,
            'price_level' => null,
            ...$attributes,
        ]);
        if ($saturdayHours) {
            $place->hours()->create(['day' => 6, 'opens_at' => $saturdayHours[0], 'closes_at' => $saturdayHours[1]]);
        }

        return $place;
    }

    private function trip(array $overrides = []): TripOptions
    {
        return new TripOptions(...$overrides + [
            'mode' => 'pick',
            'start' => CarbonImmutable::parse(self::SATURDAY . ' 10:00', Destination::TIMEZONE),
            'minutes' => 180,
            'budget' => null,
            'people' => 1,
            'transport' => 'car',
        ]);
    }

    private function names(array $plan): array
    {
        return array_map(fn ($stop) => $stop['place']->name, $plan['stops']);
    }

    // ---- Order and timing ----

    public function test_chosen_places_go_in_the_order_with_the_least_travel(): void
    {
        $far = $this->place('Far Spring', 'Tourist Spot', 3);
        $near = $this->place('Near Church', 'Religious', 0.2);
        $middle = $this->place('Middle Grill', 'Restaurant', 1);

        $plan = app(TripPlanner::class)->plan($this->trip([
            'placeIds' => [$far->id, $near->id, $middle->id], 'lat' => 14.15, 'lng' => 121.30,
        ]));

        $this->assertSame(['Near Church', 'Middle Grill', 'Far Spring'], $this->names($plan));

        // ...unless they keep their own order
        $kept = app(TripPlanner::class)->plan($this->trip([
            'placeIds' => [$far->id, $near->id, $middle->id], 'keepOrder' => true,
        ]));
        $this->assertSame(['Far Spring', 'Near Church', 'Middle Grill'], $this->names($kept));
    }

    public function test_times_add_up_the_rides_and_visits(): void
    {
        $grill = $this->place('Grill', 'Restaurant', 0, ['visit_minutes' => 60]);
        $cafe = $this->place('Cafe', 'Café', 3, ['visit_minutes' => 30]);

        $plan = app(TripPlanner::class)->plan($this->trip(['placeIds' => [$grill->id, $cafe->id], 'keepOrder' => true]));

        // 3 km straight = 3.9 km of road; by car at 30 km/h = 8 minutes
        [$first, $second] = $plan['stops'];
        $this->assertSame('11:00', $first['leave']->format('H:i'));
        $this->assertSame(8, $second['leg']['minutes']);
        $this->assertSame('11:08', $second['arrive']->format('H:i'));
        $this->assertSame('11:38', $plan['end']->format('H:i'));
        $this->assertSame(98, $plan['used_minutes']);
        $this->assertSame(0, $plan['problems']);
    }

    // ---- Opening hours ----

    public function test_it_waits_a_little_for_a_place_that_opens_soon(): void
    {
        $cafe = $this->place('Late Cafe', 'Café', 0, [], ['10:30', '20:00']);

        $stop = app(TripPlanner::class)->plan($this->trip(['placeIds' => [$cafe->id]]))['stops'][0];

        $this->assertSame('waits', $stop['status']);
        $this->assertSame(30, $stop['wait']);
        $this->assertSame('10:30', $stop['start']->format('H:i'));
    }

    public function test_a_closed_place_is_a_problem_and_an_open_one_is_offered_instead(): void
    {
        $closed = $this->place('Dinner House', 'Restaurant', 0, [], ['17:00', '22:00']);
        $this->place('Lunch House', 'Restaurant', 1, [], ['09:00', '15:00']);

        $plan = app(TripPlanner::class)->plan($this->trip(['placeIds' => [$closed->id]]));
        $stop = $plan['stops'][0];

        $this->assertSame('closed', $stop['status']);
        $this->assertSame('17:00', $stop['opens_at']->format('H:i'));
        $this->assertSame(1, $plan['problems']);
        $this->assertSame('Lunch House', $stop['swaps'][0]['place']->name);
        $this->assertContains('Open while you\'re there', $stop['swaps'][0]['why']);
    }

    public function test_closing_before_the_visit_ends_is_flagged(): void
    {
        $spring = $this->place('Short Spring', 'Tourist Spot', 0, ['visit_minutes' => 120], ['08:00', '11:00']);

        $stop = app(TripPlanner::class)->plan($this->trip(['placeIds' => [$spring->id]]))['stops'][0];

        $this->assertTrue($stop['closes_early']);
        $this->assertSame('11:00', $stop['closes_at']->format('H:i'));
    }

    // ---- Money ----

    public function test_costs_are_for_the_whole_group_with_tricycle_fares(): void
    {
        $grill = $this->place('Grill', 'Restaurant', 0, ['spend_min' => 100, 'spend_max' => 200]);
        $cafe = $this->place('Cafe', 'Café', 3, ['spend_min' => 50, 'spend_max' => 50]);

        $plan = app(TripPlanner::class)->plan($this->trip([
            'placeIds' => [$grill->id, $cafe->id], 'keepOrder' => true, 'people' => 5, 'transport' => 'tricycle', 'budget' => 1000,
        ]));

        // A regular ride is ₱15 a person, however far: 5 x 15
        $this->assertSame(75, $plan['stops'][1]['leg']['fare']);
        // (150 + 50) x 5 + 75
        $this->assertSame(1075, $plan['cost_typical']);
        $this->assertSame(75, $plan['over_budget']);
        $this->assertSame(1, $plan['problems']);
    }

    public function test_a_special_ride_is_paid_per_tricycle(): void
    {
        $grill = $this->place('Grill', 'Restaurant', 0, ['spend_min' => 100, 'spend_max' => 100]);
        $cafe = $this->place('Cafe', 'Café', 3, ['spend_min' => 50, 'spend_max' => 50]);
        $trip = ['placeIds' => [$grill->id, $cafe->id], 'keepOrder' => true, 'transport' => 'special', 'budget' => 5000];

        // ₱60 a tricycle: 4 people fit in one, 5 need two
        $four = app(TripPlanner::class)->plan($this->trip($trip + ['people' => 4]));
        $five = app(TripPlanner::class)->plan($this->trip($trip + ['people' => 5]));
        $this->assertSame(60, $four['stops'][1]['leg']['fare']);
        $this->assertSame(120, $five['stops'][1]['leg']['fare']);
    }

    public function test_over_budget_suggests_a_cheaper_swap_and_a_stop_to_skip(): void
    {
        $fancy = $this->place('Fancy Grill', 'Restaurant', 0, ['spend_min' => 800, 'spend_max' => 800]);
        $this->place('Cheap Grill', 'Restaurant', 0.5, ['spend_min' => 150, 'spend_max' => 150]);
        $church = $this->place('Church', 'Religious', 1);

        $plan = app(TripPlanner::class)->plan($this->trip(['placeIds' => [$fancy->id, $church->id], 'keepOrder' => true, 'budget' => 500]));

        $swap = $plan['stops'][0]['swaps'][0];
        $this->assertSame('Cheap Grill', $swap['place']->name);
        $this->assertContains('₱650 less', $swap['why']);
        $this->assertSame('Fancy Grill', $plan['skips'][0]['place']->name);
    }

    // ---- Build it for me ----

    public function test_it_builds_a_plan_from_kinds_of_stops_choosing_open_places(): void
    {
        $this->place('Closed Grill', 'Restaurant', 0.1, [], ['18:00', '22:00']);
        $this->place('Open Grill', 'Restaurant', 2, [], ['09:00', '21:00']);
        $this->place('Corner Cafe', 'Café', 1);
        $this->place('Inn', 'Accommodation', 0);

        $plan = app(TripPlanner::class)->plan($this->trip(['mode' => 'build', 'kinds' => ['meal', 'cafe', 'outdoors']]));

        $this->assertSame(['Open Grill', 'Corner Cafe'], $this->names($plan));
        $this->assertSame(['meal', 'cafe'], $plan['kinds']);
        $this->assertSame(['Swim or play'], $plan['missing']);
    }

    public function test_building_prefers_what_the_visitor_likes(): void
    {
        $user = User::factory()->create();
        $user->preference()->create([]);
        $sights = Category::firstOrCreate(['name' => 'Landmark']);
        $this->place('Plain Church', 'Religious', 0.1);
        $this->place('Old Landmark', 'Landmark', 1);
        $user->preferredCategories()->attach($sights);

        $plan = app(TripPlanner::class)->plan($this->trip(['mode' => 'build', 'kinds' => ['sights']]), $user->fresh());

        $this->assertSame(['Old Landmark'], $this->names($plan));
        $this->assertTrue($plan['stops'][0]['liked']);
    }

    // ---- Real roads (TomTom) ----

    private function tomtomRoute(array $legs): array
    {
        return ['routes' => [[
            'summary' => ['lengthInMeters' => array_sum(array_column($legs, 0)), 'travelTimeInSeconds' => array_sum(array_column($legs, 1))],
            'legs' => array_map(fn ($leg) => [
                'summary' => ['lengthInMeters' => $leg[0], 'travelTimeInSeconds' => $leg[1], 'trafficDelayInSeconds' => $leg[2] ?? 0],
                'points' => [['latitude' => 14.15, 'longitude' => 121.30], ['latitude' => 14.16, 'longitude' => 121.31]],
            ], $legs),
        ]]];
    }

    public function test_rides_follow_the_real_roads_in_one_request(): void
    {
        config(['services.tomtom.key' => 'test-key']);
        Http::fake(['api.tomtom.com/*' => Http::response($this->tomtomRoute([[2500, 300], [6000, 900, 120]]))]);
        $grill = $this->place('Grill', 'Restaurant', 0);
        $cafe = $this->place('Cafe', 'Café', 1);

        $plan = app(TripPlanner::class)->plan($this->trip([
            'placeIds' => [$grill->id, $cafe->id], 'keepOrder' => true, 'lat' => 14.14, 'lng' => 121.30,
        ]));

        // From where they are to the grill, then on to the café: TomTom's distances and times
        $this->assertSame([2.5, 5], [$plan['stops'][0]['leg']['km'], $plan['stops'][0]['leg']['minutes']]);
        $this->assertSame([6.0, 15], [$plan['stops'][1]['leg']['km'], $plan['stops'][1]['leg']['minutes']]);
        $this->assertSame(2, $plan['road']['traffic_delay_minutes']);
        $this->assertCount(4, $plan['road']['points']);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '14.14,121.3:14.15,121.3:14.159,121.3')
            && $request['travelMode'] === 'car'
            && str_starts_with($request['departAt'], '2026-12-12T10:00'));
    }

    public function test_a_tricycle_is_never_faster_than_its_usual_pace(): void
    {
        config(['services.tomtom.key' => 'test-key']);
        // 6 km in 6 minutes by car; a tricycle at 20 km/h takes 18, plus 5 to find one
        Http::fake(['api.tomtom.com/*' => Http::response($this->tomtomRoute([[6000, 360]]))]);
        $grill = $this->place('Grill', 'Restaurant', 0);
        $cafe = $this->place('Cafe', 'Café', 1);

        $plan = app(TripPlanner::class)->plan($this->trip(['placeIds' => [$grill->id, $cafe->id], 'keepOrder' => true, 'transport' => 'tricycle']));

        $this->assertSame(23, $plan['stops'][1]['leg']['minutes']);
        // The fare doesn't grow with the distance
        $this->assertSame(TripPlanner::FARE_REGULAR, $plan['stops'][1]['leg']['fare']);
    }

    public function test_without_tomtom_the_rides_are_estimated(): void
    {
        config(['services.tomtom.key' => 'test-key']);
        Http::fake(['api.tomtom.com/*' => Http::response([], 500)]);
        $grill = $this->place('Grill', 'Restaurant', 0);
        $cafe = $this->place('Cafe', 'Café', 3);

        $plan = app(TripPlanner::class)->plan($this->trip(['placeIds' => [$grill->id, $cafe->id], 'keepOrder' => true]));

        $this->assertNull($plan['road']);
        $this->assertSame(8, $plan['stops'][1]['leg']['minutes']);
    }

    // ---- The page ----

    public function test_visitors_open_the_planner_and_guests_log_in_first(): void
    {
        $this->get(route('planner'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())
            ->get(route('planner'))
            ->assertOk()
            ->assertSee('Plan your outing')
            ->assertSee('Your plan shows up here');
    }

    public function test_the_page_shows_the_plan_with_times_and_costs(): void
    {
        $this->actingAs(User::factory()->create());
        $grill = $this->place('Lakeside Grill', 'Restaurant', 0, ['spend_min' => 150, 'spend_max' => 300, 'visit_minutes' => 60], ['09:00', '21:00']);

        $this->get(route('planner', [
            'mode' => 'pick', 'date' => self::SATURDAY, 'time' => '12:00', 'length' => 120,
            'budget' => '₱1,000', 'people' => 2, 'transport' => 'walk', 'places' => [$grill->id],
        ]))
            ->assertOk()
            ->assertSee('Lakeside Grill')
            ->assertSee('Fits your time and budget')
            ->assertSee('₱300–600 for 2')
            ->assertSee('Open until 9:00 PM')
            ->assertSee('Done, with 1 hr to spare');
    }

    public function test_mistakes_show_on_the_page_without_a_redirect(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('planner', ['mode' => 'build', 'date' => '2020-01-01', 'time' => '10:00', 'length' => 120, 'people' => 0, 'transport' => 'tricycle']))
            ->assertOk()
            ->assertSee('Pick today or a later day.')
            ->assertSee('Enter how many are going, from 1 to 30.')
            ->assertSee('Add at least one stop.');
    }

    public function test_places_waiting_for_approval_cant_be_planned(): void
    {
        $this->actingAs(User::factory()->create());
        $pending = $this->place('Secret Spot', 'Tourist Spot', 0, ['status' => Destination::STATUS_PENDING]);

        $this->get(route('planner', ['mode' => 'pick', 'date' => self::SATURDAY, 'time' => '10:00', 'length' => 120, 'people' => 1, 'transport' => 'car', 'places' => [$pending->id]]))
            ->assertOk()
            ->assertSee('isn&#039;t available', false)
            ->assertDontSee('Secret Spot');
    }

    public function test_a_place_page_links_to_the_planner_with_that_place_chosen(): void
    {
        $grill = $this->place('Lakeside Grill', 'Restaurant', 0);
        $this->actingAs(User::factory()->create());

        $this->get(route('destinations.show', $grill))
            ->assertSee(route('planner', ['places' => [$grill->id]]), false);

        $this->get(route('planner', ['places' => [$grill->id]]))
            ->assertSee('value="pick" class="sr-only" checked', false)
            ->assertSee('<option value="' . $grill->id . '" selected>', false);
    }
}
