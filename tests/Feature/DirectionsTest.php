<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// DIRECTIONS on the place page: routes from TomTom (faked here), by car or on foot,
// with travel time, traffic, the written steps and the line for the map.
class DirectionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.tomtom.key' => 'test-key']);
        // the place page's weather card asks Open-Meteo; let it quietly fail
        Http::fake(['api.open-meteo.com/*' => Http::response('', 503)]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // An answer shaped like TomTom's Calculate Route
    private function tomTomAnswer(array $summary = []): array
    {
        return ['formatVersion' => '0.0.12', 'routes' => [[
            'summary' => array_merge([
                'lengthInMeters' => 6420,
                'travelTimeInSeconds' => 840,
                'trafficDelayInSeconds' => 240,
            ], $summary),
            'legs' => [['points' => [
                ['latitude' => 14.1501234, 'longitude' => 121.3101234],
                ['latitude' => 14.148, 'longitude' => 121.312],
                ['latitude' => 14.1467, 'longitude' => 121.3167],
            ]]],
            'guidance' => ['instructions' => [
                ['routeOffsetInMeters' => 0, 'maneuver' => 'DEPART', 'message' => 'Leave from Rizal Street'],
                ['routeOffsetInMeters' => 350, 'maneuver' => 'TURN_LEFT', 'message' => 'Turn left onto National Road'],
                ['routeOffsetInMeters' => 6420, 'maneuver' => 'ARRIVE', 'message' => 'You have arrived at your destination'],
            ]],
        ]]];
    }

    private function fakeTomTom(array|int $answer): void
    {
        Http::fake([
            'api.tomtom.com/*' => is_int($answer)
                ? Http::response(['detailedError' => ['code' => 'SERVICE_ERROR']], $answer)
                : Http::response($answer),
        ]);
    }

    private function routeUrl(Destination $place, array $query = []): string
    {
        return route('destinations.route', $place) . '?' . http_build_query($query + [
            'lat' => 14.15, 'lng' => 121.31, 'mode' => 'car',
        ]);
    }

    private function askRoute(Destination $place, array $query = [], ?User $user = null)
    {
        return $this->actingAs($user ?? User::factory()->create())->getJson($this->routeUrl($place, $query));
    }

    // ---- The request to TomTom ----

    public function test_a_car_route_asks_tomtom_with_traffic_and_written_steps(): void
    {
        $this->fakeTomTom($this->tomTomAnswer());
        $place = Destination::factory()->create(['latitude' => 14.1467, 'longitude' => 121.3167]);

        $this->askRoute($place)->assertOk();

        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'api.tomtom.com/routing/1/calculateRoute/14.15,121.31:14.1467,121.3167/json')
            && $request['key'] === 'test-key'
            && $request['travelMode'] === 'car'
            && $request['traffic'] === 'true'
            && $request['instructionsType'] === 'text');
    }

    public function test_walking_asks_for_a_pedestrian_route(): void
    {
        $this->fakeTomTom($this->tomTomAnswer());

        $this->askRoute(Destination::factory()->create(), ['mode' => 'walk'])->assertOk();

        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'api.tomtom.com')
            && $request['travelMode'] === 'pedestrian');
    }

    public function test_the_same_route_asked_twice_is_only_fetched_once(): void
    {
        $this->fakeTomTom($this->tomTomAnswer());
        $place = Destination::factory()->create();
        $visitor = User::factory()->create();

        $this->askRoute($place, [], $visitor);
        // a few meters away still counts as the same start
        $this->askRoute($place, ['lat' => 14.150001], $visitor);

        Http::assertSentCount(1);
    }

    // ---- What the visitor gets back ----

    public function test_the_answer_has_the_summary_steps_and_line(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 15:00', 'Asia/Manila'));
        $this->fakeTomTom($this->tomTomAnswer());

        $response = $this->askRoute(Destination::factory()->create())
            ->assertOk()
            ->assertJson(['ok' => true])
            ->assertJsonPath('points.0', [14.15012, 121.31012]);   // rounded to about 1 m

        $html = $response->json('html');
        $this->assertStringContainsString('14 min', $html);
        $this->assertStringContainsString('6.4 km by car', $html);
        $this->assertStringContainsString('Includes about 4 min of traffic delay', $html);
        $this->assertStringContainsString('arrive around 3:14 PM', $html);
        $this->assertStringContainsString('Step-by-step directions', $html);
        $this->assertStringContainsString('Turn left onto National Road', $html);
        $this->assertStringContainsString('350 m', $html);   // from the start to the left turn
        $this->assertStringContainsString('TomTom', $html);  // credit for the route data
    }

    public function test_light_traffic_says_so(): void
    {
        $this->fakeTomTom($this->tomTomAnswer(['trafficDelayInSeconds' => 20]));

        $this->assertStringContainsString(
            'No traffic delays right now',
            $this->askRoute(Destination::factory()->create())->json('html')
        );
    }

    public function test_walking_shows_no_traffic_but_warns_about_long_walks(): void
    {
        $this->fakeTomTom($this->tomTomAnswer(['travelTimeInSeconds' => 5400]));

        $html = $this->askRoute(Destination::factory()->create(), ['mode' => 'walk'])->json('html');

        $this->assertStringContainsString('1 hr 30 min', $html);
        $this->assertStringContainsString('on foot', $html);
        $this->assertStringNotContainsString('traffic', $html);
        $this->assertStringContainsString("That's a long walk", $html);
    }

    public function test_no_route_found_is_explained(): void
    {
        $this->fakeTomTom(['detailedError' => ['code' => 'NO_ROUTE_FOUND', 'message' => 'No route']]);

        $this->askRoute(Destination::factory()->create())
            ->assertOk()
            ->assertJson(['ok' => false, 'points' => []])
            ->assertJsonPath('html', fn ($html) => str_contains($html, "couldn't find a way to drive there"));
    }

    public function test_when_tomtom_is_down_the_visitor_is_pointed_to_google_maps(): void
    {
        $this->fakeTomTom(503);

        $this->askRoute(Destination::factory()->create())
            ->assertStatus(503)
            ->assertJson(['ok' => false])
            ->assertJsonPath('html', fn ($html) => str_contains($html, 'Google Maps still works'));
    }

    public function test_an_odd_answer_from_tomtom_isnt_fatal(): void
    {
        $this->fakeTomTom(['routes' => [['summary' => []]]]);

        $this->askRoute(Destination::factory()->create())->assertStatus(503)->assertJson(['ok' => false]);
    }

    // ---- Checks ----

    public function test_location_and_mode_are_checked(): void
    {
        $place = Destination::factory()->create();

        $this->askRoute($place, ['lat' => 91])->assertJsonValidationErrors('lat');
        $this->askRoute($place, ['lng' => 'here'])->assertJsonValidationErrors('lng');
        $this->askRoute($place, ['mode' => 'plane'])->assertJsonValidationErrors('mode');

        Http::assertNothingSent();
    }

    public function test_guests_and_places_that_arent_live_get_no_route(): void
    {
        $this->getJson($this->routeUrl(Destination::factory()->create()))->assertUnauthorized();
        $this->askRoute(Destination::factory()->pending()->create())->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_without_a_key_nothing_is_asked(): void
    {
        config(['services.tomtom.key' => null]);

        $this->askRoute(Destination::factory()->create())->assertStatus(503);

        Http::assertNothingSent();
    }

    // ---- The place page ----

    public function test_the_place_page_offers_directions_and_keeps_google_maps(): void
    {
        $place = Destination::factory()->create();

        $this->actingAs(User::factory()->create())->get(route('destinations.show', $place))
            ->assertOk()
            ->assertSee('Show route from my location')
            ->assertSee(route('destinations.route', $place))
            ->assertSee('js/directions.js')
            ->assertSee('Navigate in Google Maps');
    }

    public function test_without_a_key_the_place_page_only_has_google_maps(): void
    {
        config(['services.tomtom.key' => null]);

        $this->actingAs(User::factory()->create())->get(route('destinations.show', Destination::factory()->create()))
            ->assertOk()
            ->assertDontSee('Show route from my location')
            ->assertDontSee('js/directions.js')
            ->assertSee('Open in Google Maps');
    }
}
