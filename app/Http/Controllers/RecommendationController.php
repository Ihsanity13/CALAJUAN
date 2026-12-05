<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\RecommendationService;
use Illuminate\Http\Request;
use Illuminate\View\View;

// "RECOMMENDED FOR YOU" on the home page (visitors only).
// The home page first shows them without distance (the server can't know where the
// visitor is). Once the browser shares its location, the page's script asks this
// controller for the same section again with ?lat=...&lng=..., and swaps it in.
class RecommendationController extends Controller
{
    // GET /recommendations?lat=14.14&lng=121.31 : just the section's HTML
    public function index(Request $request, RecommendationService $recommender): View
    {
        $location = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        return view('partials.recommendations', self::viewData(
            $request->user(),
            $recommender,
            (float) $location['lat'],
            (float) $location['lng'],
        ));
    }

    // What the section needs. Shared with HomeController, which calls it without a location.
    public static function viewData(User $user, RecommendationService $recommender, ?float $lat = null, ?float $lng = null): array
    {
        return [
            'recommendations' => $recommender->for($user, $lat, $lng),
            'hasPreferences' => $user->hasPreferences(),
            'usedLocation' => $lat !== null && $lng !== null,
            'distanceLimit' => $user->preference?->max_distance_km,
        ];
    }
}
