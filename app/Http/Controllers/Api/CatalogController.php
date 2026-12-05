<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\InterestResource;
use App\Models\Category;
use App\Models\Destination;
use App\Models\DestinationHour;
use App\Models\Interest;
use App\Models\OwnerVerification;
use App\Models\UserPreference;
use App\Services\RouteService;
use App\Services\WeatherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// THE LISTS THE APP'S FORMS AND FILTERS NEED: place types, interests, and the fixed
// choices (price levels, budgets, distances, days...). Public: no login needed.
// Keeping them here means the app never hard-codes a choice the server might change.
class CatalogController extends Controller
{
    public function categories(): AnonymousResourceCollection
    {
        return CategoryResource::collection(Category::orderBy('name')->get());
    }

    public function interests(): AnonymousResourceCollection
    {
        return InterestResource::collection(Interest::orderBy('name')->get());
    }

    public function options(): JsonResponse
    {
        $list = fn (array $choices, callable $map) => collect($choices)->map($map)->values();

        return response()->json(['data' => [
            'price_levels' => $list(Destination::PRICE_LEVELS, fn ($p, $level) => ['level' => $level] + $p),
            'budgets' => $list(Destination::BUDGET_CHOICES, fn ($b, $level) => ['level' => $level, 'label' => $b[0], 'hint' => $b[1]]),
            'distances' => $list(UserPreference::DISTANCES, fn ($d, $km) => ['km' => $km, 'label' => $d[0], 'hint' => $d[1]]),
            'sorts' => $list(Destination::SORTS, fn ($label, $value) => ['value' => $value, 'label' => $label]),
            'days' => collect(DestinationHour::WEEK_ORDER)->map(fn ($day) => ['day' => $day, 'name' => DestinationHour::DAYS[$day]]),
            'interest_colors' => $list(Interest::COLORS, fn ($label, $value) => ['value' => $value, 'label' => $label]),
            'registration_types' => $list(OwnerVerification::REGISTRATION_TYPES, fn ($label, $value) => ['value' => $value, 'label' => $label]),
            'applicant_roles' => $list(OwnerVerification::APPLICANT_ROLES, fn ($label, $value) => ['value' => $value, 'label' => $label]),
            'route_modes' => array_keys(RouteService::MODES),
            // false = no TomTom key on the server: hide in-app directions, keep "Navigate in Google Maps"
            'directions_enabled' => app(RouteService::class)->isConfigured(),
        ]]);
    }

    // Today's weather in Calauan and the next 5 days. data = null when the weather
    // service is down (the app hides its weather card, like the website).
    public function weather(WeatherService $weather): JsonResponse
    {
        return response()->json(['data' => $weather->current()]);
    }
}
