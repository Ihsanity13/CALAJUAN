{{-- WEATHER CARD (drawn by App\View\Components\WeatherCard).
     Only appears when the weather is available; otherwise nothing is shown.

     One component, two layouts (CSS container query, see .weather-card in app.css):
     - narrow (destination page sidebar, phones): icon + reading, tips underneath
     - wide (home page): icon | reading | tips in one row

     States: day/night icon, with or without tips, rain chance missing,
     and "severe" (thunderstorm) with an orange accent edge.
     :forecast="true" adds the next 5 days in a strip at the bottom. --}}
<section {{ $attributes->class([
            'card',
            'weather-card',
            'is-severe' => $weather['severe'],
         ]) }}
         aria-labelledby="weather-title">
  {{-- .weather-body holds the grid; the card around it is what the container query measures --}}
  <div class="weather-body">

    {{-- The icon is decoration (aria-hidden inside x-icon); the condition is written out in words --}}
    <span @class(['weather-icon', 'weather-icon-' . $weather['icon']])>
        <x-icon :name="$weather['icon']" size="40" />
    </span>

    <div class="weather-main">
        <h2 class="weather-label" id="weather-title">Weather in Calauan</h2>

        <p class="weather-reading">
            <span class="weather-temp">{{ $weather['temperature'] }}<span class="weather-unit">°C</span></span>
            <span class="weather-condition">{{ $weather['condition'] }}</span>
        </p>

        <p class="weather-meta">
            @if ($weather['rain_chance'] !== null)
                <span class="weather-meta-item">
                    <x-icon name="rain" size="16" />
                    {{ $weather['rain_chance'] }}% chance of rain today
                </span>
            @endif
            @if ($weather['updated'])
                <span class="weather-meta-item">
                    Updated <time datetime="{{ $weather['updated_iso'] }}">{{ $weather['updated'] }}</time>
                </span>
            @endif
        </p>
    </div>

    @if (! empty($weather['tips']))
        <ul class="weather-tips" role="list" aria-label="Tips for today">
            @foreach ($weather['tips'] as $tip)
                <li class="weather-tip">
                    <x-icon :name="$tip['icon']" size="16" />
                    {{ $tip['text'] }}
                </li>
            @endforeach
        </ul>
    @endif
  </div>

  {{-- THE NEXT DAYS (home page only: <x-weather-card :forecast="true" />).
       Each day is read out as one sentence ("Wednesday, Dec 9: Rain, high 31°, low 24°,
       60% chance of rain"); the short visible parts are hidden from screen readers. --}}
  @if ($days !== [])
    <div class="weather-forecast">
        <h3 class="weather-label" id="forecast-title">Next {{ count($days) }} days</h3>
        <ol class="forecast-list" role="list" aria-labelledby="forecast-title">
            @foreach ($days as $day)
                <li class="forecast-day">
                    <span class="sr-only">
                        {{ $day['long_label'] }}: {{ $day['condition'] }}, high {{ $day['high'] }}°, low {{ $day['low'] }}°@if ($day['rain_chance'] !== null), {{ $day['rain_chance'] }}% chance of rain @endif
                    </span>
                    {{-- the full name on wide cards, the 3-letter one on narrow cards (CSS picks) --}}
                    <span class="forecast-name" aria-hidden="true">
                        <span class="forecast-name-full">{{ $day['label'] }}</span>
                        <span class="forecast-name-short">{{ $day['short_label'] }}</span>
                    </span>
                    <span @class(['forecast-icon', 'weather-icon-' . $day['icon']]) title="{{ $day['condition'] }}">
                        <x-icon :name="$day['icon']" size="22" />
                    </span>
                    <span class="forecast-temps" aria-hidden="true">
                        <strong>{{ $day['high'] }}°</strong>
                        <span class="forecast-low">{{ $day['low'] }}°</span>
                    </span>
                    @if ($day['rain_chance'] !== null)
                        <span @class(['forecast-rain', 'is-likely' => $day['rain_chance'] >= 60]) aria-hidden="true">
                            <x-icon name="droplet" size="12" />{{ $day['rain_chance'] }}%
                        </span>
                    @endif
                </li>
            @endforeach
        </ol>
    </div>
  @endif
</section>
