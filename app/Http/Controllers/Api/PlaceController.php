<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlaceResource;
use App\Http\Resources\PlaceSummaryResource;
use App\Http\Resources\ReviewResource;
use App\Models\Destination;
use App\Services\RouteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

// PLACES for everyone: the directory, featured places, one place in full,
// its reviews, and directions to it. Same rules as the website:
// the lists are public; a place's full page needs a login.
class PlaceController extends Controller
{
    private const PER_PAGE = 12;

    // GET /places?q=lake&type=3&interests[]=1&interests[]=4&budget=2&sort=rating&page=2
    // The same filters as the website's /places page.
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'integer'],
            'interests' => ['nullable', 'array'],
            'interests.*' => ['integer'],
            'budget' => ['nullable', 'integer', Rule::in(array_keys(Destination::BUDGET_CHOICES))],
            'sort' => ['nullable', Rule::in(array_keys(Destination::SORTS))],
        ]);

        $places = $this->cards()
            ->search($filters['q'] ?? null)
            ->ofType(isset($filters['type']) ? (int) $filters['type'] : null)
            ->withAnyInterest(array_map('intval', $filters['interests'] ?? []))
            ->withinBudget(isset($filters['budget']) ? (int) $filters['budget'] : null)
            ->directorySort($filters['sort'] ?? 'name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return PlaceSummaryResource::collection($places);
    }

    // The places the Calajuan team picked for the home screen
    public function featured(): AnonymousResourceCollection
    {
        return PlaceSummaryResource::collection($this->cards()->featured()->orderBy('name')->limit(6)->get());
    }

    // One place in full. For visitors also: is it saved, their review, can they review.
    public function show(Request $request, Destination $destination): JsonResponse
    {
        // Pending or rejected places exist only for their owner and the admins
        abort_unless(Gate::forUser($request->user())->allows('view', $destination), 404);

        $destination->load(['category', 'interests', 'hours', 'images', 'primaryImage', 'owner:id,name,email'])
            ->loadAvg('reviews', 'rating')
            ->loadCount('reviews');

        $user = $request->user();
        $isVisitor = $user->role === 'user';
        $myReview = $isVisitor ? $destination->reviews()->where('user_id', $user->id)->with('user:id,name,avatar_path')->first() : null;

        return (new PlaceResource($destination))->additional(['meta' => [
            // Only visitors save and review (owners and admins have their own screens)
            'is_saved' => $isVisitor ? $user->favorites()->whereKey($destination->id)->exists() : null,
            'can_review' => $isVisitor && $destination->isApproved() && ! $myReview,
            'my_review' => $myReview ? new ReviewResource($myReview) : null,
            'directions_enabled' => app(RouteService::class)->isConfigured(),
        ]])->response();
    }

    // The place's reviews, newest first, 20 per page
    public function reviews(Request $request, Destination $destination): AnonymousResourceCollection
    {
        abort_unless(Gate::forUser($request->user())->allows('view', $destination), 404);

        return ReviewResource::collection(
            $destination->reviews()->with('user:id,name,avatar_path')->latest()->latest('id')->paginate(20)
        );
    }

    // DIRECTIONS: GET /places/{id}/route?lat=14.15&lng=121.31&mode=car (or walk)
    // The same route as the website's panel, as data the app draws itself:
    // points = the line, steps = the written directions (distance_m = to the next step).
    public function route(Request $request, Destination $destination, RouteService $routes): JsonResponse
    {
        abort_unless(Gate::forUser($request->user())->allows('view', $destination), 404);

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

        if (! $route['ok']) {
            // no_route: TomTom found no way there (200, it's an answer);
            // unavailable: no key or TomTom is down (503, try Google Maps)
            return response()->json([
                'message' => $route['reason'] === 'no_route'
                    ? 'We couldn\'t find a way there from where you are. Google Maps may know another route.'
                    : 'Directions aren\'t available right now. Google Maps still works.',
                'reason' => $route['reason'],
            ], $route['reason'] === 'no_route' ? 200 : 503);
        }

        unset($route['ok']);

        return response()->json(['data' => [
            'mode' => $input['mode'],
            'arrival' => now()->addSeconds($route['duration_s'])->toIso8601String(),
        ] + $route + ['credit' => 'Route © TomTom']]);
    }

    // The start of every list: approved places with what a card needs
    private function cards()
    {
        return Destination::with(['category', 'primaryImage', 'interests'])
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->approved();
    }
}
