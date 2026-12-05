<?php

namespace App\View\Components;

use App\Services\WeatherService;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\View\Component;
use Illuminate\View\View;

// <x-weather-card /> : a small "weather in Calauan right now" card.
// <x-weather-card :forecast="true" /> adds the next 5 days underneath (home page).
// A class-based component, so any page can drop it in without its
// controller having to fetch the weather first.
class WeatherCard extends Component
{
    public ?array $weather;

    // The forecast days to draw (empty when $forecast is off), each with its labels added:
    // 'label' => 'Tomorrow' / 'Wed', 'short_label' => 'Tue', 'long_label' => 'Wednesday, Dec 9'
    public array $days = [];

    // Laravel creates the WeatherService for us (dependency injection).
    // $forecast comes from the tag: <x-weather-card :forecast="true" />
    public function __construct(WeatherService $service, public bool $forecast = false)
    {
        $this->weather = $service->current();

        if ($forecast && $this->weather !== null) {
            $this->days = self::label($this->weather['forecast'] ?? []);
        }
    }

    // Names the days relative to TODAY in Calauan. A cached reading can be from
    // yesterday evening, so days that have already started are dropped.
    public static function label(array $forecast, ?Carbon $today = null): array
    {
        $today ??= Carbon::today('Asia/Manila');

        return collect($forecast)
            ->map(fn (array $day) => $day + ['carbon' => Carbon::parse($day['date'], 'Asia/Manila')])
            ->filter(fn (array $day) => $day['carbon']->gt($today))
            ->map(fn (array $day) => Arr::except($day, 'carbon') + [
                'label' => $day['carbon']->isSameDay($today->copy()->addDay()) ? 'Tomorrow' : $day['carbon']->format('D'),
                'short_label' => $day['carbon']->format('D'),   // narrow cards: "Sun" instead of "Tomorrow"
                'long_label' => $day['carbon']->format('l, M j'),
            ])
            ->values()
            ->all();
    }

    // No weather (API down, timeout...) = the card isn't drawn at all
    public function shouldRender(): bool
    {
        return $this->weather !== null;
    }

    public function render(): View
    {
        return view('components.weather-card');
    }
}
