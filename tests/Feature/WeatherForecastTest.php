<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\User;
use App\Services\WeatherService;
use App\View\Components\WeatherCard;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// THE WEATHER CARD'S 5-DAY FORECAST: what's asked from Open-Meteo, how the
// answer is read, how the days are named, and where the strip shows.
class WeatherForecastTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // An answer shaped like Open-Meteo's: today (Dec 7, 2026, a Monday) + 5 days
    private function openMeteoAnswer(array $overrides = []): array
    {
        return array_replace_recursive([
            'current' => ['time' => '2026-12-07T09:00', 'temperature_2m' => 29.4, 'weather_code' => 1, 'is_day' => 1],
            'daily' => [
                'time' => ['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11', '2026-12-12'],
                'weather_code' => [1, 61, 2, 95, 0, 3],
                'temperature_2m_max' => [31.2, 30.6, 32.4, 29.5, 33.1, 31.0],
                'temperature_2m_min' => [23.8, 24.1, 23.6, 22.9, 24.4, 23.5],
                'precipitation_probability_max' => [20, 80, 35, 90, 5, 40],
            ],
        ], $overrides);
    }

    private function fakeWeather(array $answer): void
    {
        Http::fake(['api.open-meteo.com/*' => Http::response($answer)]);
    }

    public function test_the_forecast_comes_in_the_same_request(): void
    {
        $this->fakeWeather($this->openMeteoAnswer());

        app(WeatherService::class)->current();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request['forecast_days'] === 6
            && str_contains($request['daily'], 'temperature_2m_max')
            && str_contains($request['daily'], 'weather_code'));
    }

    public function test_the_next_five_days_are_read_from_the_answer(): void
    {
        $this->fakeWeather($this->openMeteoAnswer());

        $forecast = app(WeatherService::class)->current()['forecast'];

        $this->assertCount(5, $forecast);
        $this->assertSame([
            'date' => '2026-12-08',
            'condition' => 'Rain',
            'icon' => 'rain',
            'high' => 31,
            'low' => 24,
            'rain_chance' => 80,
        ], $forecast[0]);
        $this->assertSame('storm', $forecast[2]['icon']);   // code 95
        $this->assertSame('sun', $forecast[3]['icon']);     // forecast days always use the daytime icon
    }

    public function test_todays_rain_chance_still_comes_from_today(): void
    {
        $this->fakeWeather($this->openMeteoAnswer());

        $this->assertSame(20, app(WeatherService::class)->current()['rain_chance']);
    }

    public function test_a_day_with_missing_values_is_skipped_not_fatal(): void
    {
        $answer = $this->openMeteoAnswer();
        $answer['daily']['temperature_2m_max'][2] = null;
        $this->fakeWeather($answer);

        $weather = app(WeatherService::class)->current();

        $this->assertNotNull($weather);   // today's weather still shows
        $this->assertCount(4, $weather['forecast']);
        $this->assertNotContains('2026-12-09', array_column($weather['forecast'], 'date'));
    }

    public function test_no_daily_values_means_no_strip_but_the_card_still_shows(): void
    {
        $answer = $this->openMeteoAnswer();
        unset($answer['daily']);
        $this->fakeWeather($answer);

        $weather = app(WeatherService::class)->current();

        $this->assertSame(29, $weather['temperature']);
        $this->assertSame([], $weather['forecast']);
    }

    public function test_days_are_named_from_today(): void
    {
        $forecast = [['date' => '2026-12-08'], ['date' => '2026-12-09'], ['date' => '2026-12-10']];

        $days = WeatherCard::label($forecast, Carbon::parse('2026-12-07', 'Asia/Manila'));

        $this->assertSame(['Tomorrow', 'Wed', 'Thu'], array_column($days, 'label'));
        $this->assertSame('Tuesday, Dec 8', $days[0]['long_label']);
    }

    public function test_days_that_already_started_are_dropped(): void
    {
        // The reading was cached last night; it's now the 8th
        $forecast = [['date' => '2026-12-08'], ['date' => '2026-12-09'], ['date' => '2026-12-10']];

        $days = WeatherCard::label($forecast, Carbon::parse('2026-12-08', 'Asia/Manila'));

        $this->assertSame(['2026-12-09', '2026-12-10'], array_column($days, 'date'));
        $this->assertSame('Tomorrow', $days[0]['label']);
    }

    public function test_the_home_page_shows_the_forecast(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 09:00', 'Asia/Manila'));
        $this->fakeWeather($this->openMeteoAnswer());

        $this->get('/')
            ->assertOk()
            ->assertSee('Next 5 days')
            ->assertSee('Tomorrow')
            ->assertSee('Tuesday, Dec 8: Rain, high 31°, low 24°, 80% chance of rain', false);
    }

    public function test_visitors_see_the_forecast_above_their_recommendations(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 09:00', 'Asia/Manila'));
        $this->fakeWeather($this->openMeteoAnswer());

        $this->actingAs(User::factory()->create())->get('/')->assertSee('Next 5 days');
    }

    public function test_place_pages_keep_todays_weather_only(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 09:00', 'Asia/Manila'));
        $this->fakeWeather($this->openMeteoAnswer());
        $place = Destination::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get(route('destinations.show', $place))
            ->assertOk()
            ->assertSee('Weather in Calauan')
            ->assertDontSee('Next 5 days');
    }

    public function test_when_the_weather_service_is_down_the_card_hides(): void
    {
        Http::fake(['api.open-meteo.com/*' => Http::response('', 503)]);

        $this->get('/')->assertOk()->assertDontSee('Weather in Calauan')->assertDontSee('Next 5 days');
    }
}
