<?php

namespace App\Http\Controllers;

use App\Models\Destination;
use App\Services\RouteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

// DIRECTIONS on the place page: a route from where the visitor is to the place,
// by car (with live traffic) or on foot. The page's script (public/js/directions.js)
// calls this with the browser's location and gets back:
//   html   = the summary and the written steps, ready to put on the page
//   points = the route line for the map ([[lat, lng], ...]; empty when there's no route)
// Live voice turn-by-turn stays in Google Maps (the button next to it).
class RouteController extends Controller
{
    public function show(Request $request, Destination $destination, RouteService $routes): JsonResponse
    {
        // Same rule as the place page: unapproved places only exist for their owner and admins
        abort_unless(Gate::allows('view', $destination), 404);

        $input = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'mode' => ['required', Rule::in(array_keys(RouteService::MODES))],
        ]);

        $route = $routes->route(
            (float) $input['lat'], (float) $input['lng'],
            (float) $destination->latitude, (float) $destination->longitude,
            $input['mode'],
        );

        return response()->json([
            'ok' => $route['ok'],
            'html' => view('destinations._route', [
                'route' => $route,
                'mode' => $input['mode'],
                'destination' => $destination,
            ])->render(),
            'points' => $route['points'] ?? [],
        ], $route['ok'] || $route['reason'] === 'no_route' ? 200 : 503);
    }
}
