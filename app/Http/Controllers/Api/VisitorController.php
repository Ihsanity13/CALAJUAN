<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PreferencesRequest;
use App\Http\Requests\ReviewRequest;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\InterestResource;
use App\Http\Resources\PlaceSummaryResource;
use App\Http\Resources\ReviewResource;
use App\Http\Resources\SavedPlaceResource;
use App\Http\Resources\UserResource;
use App\Models\Destination;
use App\Models\Review;
use App\Models\User;
use App\Services\Recommendation;
use App\Services\RecommendationService;
use App\Services\SavedPlaces;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// VISITORS ONLY (role 'user'): profile, saved places, preferences, recommendations and reviews.
// The rules match the website's (SavedPlaceController, PreferenceController,
// RecommendationController, ReviewController).
class VisitorController extends Controller
{
    // ---- SAVED PLACES ----
    // GET /saved: "Want to go" (list=want), "Been there" (list=visited) or both
    // (list=all, the default). Optional: q (search), category, sort
    // (recent | name | rating | distance) and lat/lng for distances.
    // Same rules as the website's Saved page (SavedPlaces). Places taken offline drop out.
    public function saved(Request $request, SavedPlaces $saved): JsonResponse
    {
        $filters = $request->validate([
            'list' => ['nullable', 'in:want,visited,all'],
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'integer'],
            'sort' => ['nullable', 'in:' . implode(',', array_keys(SavedPlaces::SORTS))],
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
        ]);
        $user = $request->user();

        return response()->json([
            'data' => SavedPlaceResource::collection($saved->list($user, $filters)),
            'meta' => [
                'counts' => $saved->counts($user),
                'categories' => CategoryResource::collection($saved->categories($user)),
            ],
        ]);
    }

    // PATCH /saved/{place}: { "visited": true|false } moves it between the lists,
    // { "note": "..." } sets the private note (empty or null removes it). Either or both.
    public function updateSaved(Request $request, Destination $destination, SavedPlaces $saved): JsonResponse
    {
        $data = $request->validate([
            'visited' => ['sometimes', 'boolean'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);
        $user = $request->user();
        abort_unless($saved->update($user, $destination, $data), 404, 'This place isn\'t in your saved places.');

        $place = $saved->list($user)->firstWhere('id', $destination->id);

        return response()->json([
            'message' => array_key_exists('visited', $data)
                ? ($data['visited'] ? 'Moved to Been there.' : 'Moved back to Want to go.')
                : 'Your note is saved.',
            'data' => $place ? new SavedPlaceResource($place) : null,
            'meta' => ['counts' => $saved->counts($user)],
        ]);
    }

    // ---- PROFILE ----
    // GET /profile: the numbers (want to go, been there, reviews) and every review
    // the visitor wrote, newest first, each with its place. place_is_live = false when
    // the place was taken offline (the review stays, the place can't be opened).
    public function profile(Request $request, SavedPlaces $saved): JsonResponse
    {
        $user = $request->user();
        $reviews = $user->reviews()
            ->with(['user:id,name,avatar_path', 'destination' => fn ($query) => $query
                ->with(['category', 'primaryImage', 'interests'])
                ->withAvg('reviews', 'rating')
                ->withCount('reviews')])
            ->latest()
            ->latest('id')
            ->get();

        return response()->json([
            'data' => [
                'user' => new UserResource($user),
                'counts' => $saved->counts($user) + ['reviews' => $reviews->count()],
                'reviews' => $reviews->map(fn (Review $review) => (new ReviewResource($review))->toArray($request) + [
                    'place' => new PlaceSummaryResource($review->destination),
                    'place_is_live' => $review->destination->isApproved(),
                ])->values(),
            ],
        ]);
    }

    // PUT = save (doing it twice is harmless), DELETE = un-save.
    // (The website's one button toggles; an app is safer with "set it to this".)
    public function save(Request $request, Destination $destination): JsonResponse
    {
        abort_unless($destination->isApproved(), 404);

        $request->user()->favorites()->syncWithoutDetaching([$destination->id]);

        return response()->json(['message' => 'Saved "' . $destination->name . '".', 'is_saved' => true]);
    }

    public function unsave(Request $request, Destination $destination): JsonResponse
    {
        $request->user()->favorites()->detach($destination->id);

        return response()->json(['message' => 'Removed "' . $destination->name . '" from your saved places.', 'is_saved' => false]);
    }

    // ---- PREFERENCES ----

    // What the visitor picked, plus every choice (for the form)
    public function preferences(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->preferenceData($request->user())]);
    }

    // Same rules as the website (PreferencesRequest): at least one interest
    public function updatePreferences(PreferencesRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        DB::transaction(function () use ($user, $data) {
            $user->preference()->updateOrCreate([], [
                'max_price_level' => $data['budget'] ?? null,
                'max_distance_km' => $data['distance'] ?? null,
            ]);
            $user->preferredInterests()->sync($data['interests']);
            $user->preferredCategories()->sync($data['categories'] ?? []);
        });

        return response()->json([
            'message' => 'Your preferences are saved.',
            'data' => $this->preferenceData($user->fresh()),
        ]);
    }

    private function preferenceData(User $user): array
    {
        $user->load(['preference', 'preferredInterests', 'preferredCategories']);

        return [
            // false = never set (the app can offer the setup, with "Skip for now")
            'is_set' => $user->preference !== null,
            'interests' => InterestResource::collection($user->preferredInterests),
            'categories' => CategoryResource::collection($user->preferredCategories),
            // null = any price / any distance
            'budget' => $user->preference?->max_price_level,
            'budget_label' => $user->preference?->budgetLabel() ?? 'Any price',
            'distance' => $user->preference?->max_distance_km,
            'distance_label' => $user->preference?->distanceLabel() ?? 'Any distance',
        ];
    }

    // ---- RECOMMENDATIONS ----

    // GET /recommendations (optionally ?lat=..&lng=.. for distances and the distance limit).
    // Each place comes with its reasons: matched interests, distance, type, price.
    public function recommendations(Request $request, RecommendationService $recommender): JsonResponse
    {
        $location = $request->validate([
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
        ]);

        $user = $request->user();
        $lat = isset($location['lat']) ? (float) $location['lat'] : null;
        $lng = isset($location['lng']) ? (float) $location['lng'] : null;

        $items = $recommender->for($user, $lat, $lng)->map(fn (Recommendation $rec) => [
            'place' => new PlaceSummaryResource($rec->destination),
            'reasons' => [
                'matched_interests' => InterestResource::collection($rec->matchedInterests),
                'distance_km' => $rec->distanceKm !== null ? round($rec->distanceKm, 1) : null,
                'matches_type' => $rec->matchesType,
                'price_unknown' => $rec->priceUnknown,
            ],
        ]);

        return response()->json([
            'data' => $items->values(),
            'meta' => [
                'has_preferences' => $user->hasPreferences(),
                'used_location' => $lat !== null,
                'distance_limit_km' => $user->preference?->max_distance_km,
            ],
        ]);
    }

    // ---- REVIEWS (one per visitor per place, found by the place) ----

    public function storeReview(ReviewRequest $request, Destination $destination): JsonResponse
    {
        abort_unless($destination->isApproved(), 404);

        if ($request->user()->reviews()->where('destination_id', $destination->id)->exists()) {
            return response()->json(['message' => 'You already reviewed this place. You can edit your review instead.'], 409);
        }

        $review = $request->user()->reviews()->create(['destination_id' => $destination->id, ...$request->validated()]);

        return response()->json([
            'message' => 'Thanks! Your review is posted.',
            'data' => new ReviewResource($review->load('user:id,name,avatar_path')),
        ], 201);
    }

    public function updateReview(ReviewRequest $request, Destination $destination): JsonResponse
    {
        $review = $this->ownReview($request, $destination);
        $review->update($request->validated());

        return response()->json([
            'message' => 'Your review is updated.',
            'data' => new ReviewResource($review->load('user:id,name,avatar_path')),
        ]);
    }

    public function destroyReview(Request $request, Destination $destination): JsonResponse
    {
        $this->ownReview($request, $destination)->delete();

        return response()->json(['message' => 'Your review is deleted.']);
    }

    private function ownReview(Request $request, Destination $destination): Review
    {
        return $request->user()->reviews()->where('destination_id', $destination->id)->firstOrFail();
    }
}
