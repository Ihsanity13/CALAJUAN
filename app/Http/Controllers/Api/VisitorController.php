<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PreferencesRequest;
use App\Http\Requests\ReviewRequest;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\InterestResource;
use App\Http\Resources\PlaceSummaryResource;
use App\Http\Resources\ReviewResource;
use App\Models\Destination;
use App\Models\Review;
use App\Models\User;
use App\Services\Recommendation;
use App\Services\RecommendationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

// VISITORS ONLY (role 'user'): saved places, preferences, recommendations and reviews.
// The rules match the website's (SavedPlaceController, PreferenceController,
// RecommendationController, ReviewController).
class VisitorController extends Controller
{
    // ---- SAVED PLACES ----

    // Newest saved first. Places taken offline later simply drop out.
    public function saved(Request $request): AnonymousResourceCollection
    {
        return PlaceSummaryResource::collection(
            $request->user()->favorites()
                ->approved()
                ->with(['category', 'primaryImage', 'interests'])
                ->withAvg('reviews', 'rating')
                ->withCount('reviews')
                ->orderByPivot('created_at', 'desc')
                ->get()
        );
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
            'data' => new ReviewResource($review->load('user:id,name')),
        ], 201);
    }

    public function updateReview(ReviewRequest $request, Destination $destination): JsonResponse
    {
        $review = $this->ownReview($request, $destination);
        $review->update($request->validated());

        return response()->json([
            'message' => 'Your review is updated.',
            'data' => new ReviewResource($review->load('user:id,name')),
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
