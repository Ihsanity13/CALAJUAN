<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CategoryRequest;
use App\Http\Requests\DestinationRequest;
use App\Http\Requests\InterestRequest;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\InterestResource;
use App\Http\Resources\PlaceResource;
use App\Models\Category;
use App\Models\Destination;
use App\Models\DestinationImage;
use App\Models\Interest;
use App\Models\Review;
use App\Models\User;
use App\Services\DestinationPhotoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

// ADMINS (role 'admin'): the dashboard numbers, place types, interests, every place
// (admin changes go live right away), and removing reviews.
// The approval queue is in Api\ApprovalController.
class AdminController extends Controller
{
    public function __construct(private DestinationPhotoService $photos) {}

    public function dashboard(): JsonResponse
    {
        $counts = Destination::toBase()
            ->selectRaw("COUNT(*) FILTER (WHERE status = 'approved') AS live")
            ->selectRaw("COUNT(*) FILTER (WHERE status = 'pending') AS pending")
            ->selectRaw("COUNT(*) FILTER (WHERE is_featured AND status = 'approved') AS featured")
            ->selectRaw("COUNT(*) FILTER (WHERE is_hot AND status = 'approved') AS hot")
            ->selectRaw("COUNT(*) FILTER (WHERE is_new AND status = 'approved') AS new")
            ->first();

        return response()->json(['data' => [
            'places' => array_map('intval', (array) $counts),
            'categories' => Category::count(),
            'interests' => Interest::count(),
            'waiting_for_approval' => User::pendingApprovalCount(),
        ]]);
    }

    // ---- PLACE TYPES ----

    public function categories(): AnonymousResourceCollection
    {
        return CategoryResource::collection(Category::withCount('destinations')->orderBy('name')->get());
    }

    public function storeCategory(CategoryRequest $request): JsonResponse
    {
        $category = Category::create($request->validated());

        return response()->json(['message' => 'Category created.', 'data' => new CategoryResource($category)], 201);
    }

    public function updateCategory(CategoryRequest $request, Category $category): JsonResponse
    {
        $category->update($request->validated());

        return response()->json(['message' => 'Category updated.', 'data' => new CategoryResource($category)]);
    }

    public function destroyCategory(Category $category): JsonResponse
    {
        // The database won't delete a type that places still use
        if ($category->destinations()->exists()) {
            return response()->json(['message' => 'You cannot delete a category that still has destinations.'], 409);
        }

        $category->delete();

        return response()->json(['message' => 'Category deleted.']);
    }

    // ---- INTERESTS ----

    public function interests(): AnonymousResourceCollection
    {
        return InterestResource::collection(Interest::withCount('destinations')->orderBy('name')->get());
    }

    public function storeInterest(InterestRequest $request): JsonResponse
    {
        $interest = Interest::create($request->validated());

        return response()->json(['message' => 'Interest created.', 'data' => new InterestResource($interest)], 201);
    }

    public function updateInterest(InterestRequest $request, Interest $interest): JsonResponse
    {
        $interest->update($request->validated());

        return response()->json(['message' => 'Interest updated.', 'data' => new InterestResource($interest)]);
    }

    // Places using it simply lose it (as on the website)
    public function destroyInterest(Interest $interest): JsonResponse
    {
        $interest->delete();

        return response()->json(['message' => 'Interest deleted.']);
    }

    // ---- ALL PLACES ----

    // ?show=live|featured|hot|new|pending|rejected (as on the website's list)
    public function places(Request $request): JsonResponse
    {
        $filter = $request->validate(['show' => ['nullable', Rule::in(array_keys(Destination::LIST_FILTERS))]])['show'] ?? null;

        $places = Destination::with(['category', 'primaryImage', 'owner:id,name,email'])
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->withExists('pendingChange')
            ->listFilter($filter)
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $places->map(fn (Destination $place) => (new PlaceResource($place))->resolve($request) + [
            'has_pending_change' => (bool) $place->pending_change_exists,
        ])]);
    }

    public function place(Destination $destination): PlaceResource
    {
        return new PlaceResource($this->loadPlace($destination));
    }

    // An admin's new place is live right away. Photos: multipart/form-data.
    public function storePlace(DestinationRequest $request): JsonResponse
    {
        $place = DB::transaction(function () use ($request) {
            $place = Destination::create($request->destinationData());
            $place->interests()->sync($request->interestIds());
            $place->syncHours($request->openingHours());

            return $place;
        });
        $this->photos->store($place, $request->file('photos', []));

        return response()->json(['message' => 'Destination created.', 'data' => new PlaceResource($this->loadPlace($place->fresh()))], 201);
    }

    // With photos, send multipart/form-data as POST with _method=PUT
    public function updatePlace(DestinationRequest $request, Destination $destination): JsonResponse
    {
        DB::transaction(function () use ($request, $destination) {
            $destination->update($request->destinationData());
            $destination->interests()->sync($request->interestIds());
            $destination->syncHours($request->openingHours());
        });
        $this->photos->store($destination, $request->file('photos', []));

        return response()->json(['message' => 'Destination updated.', 'data' => new PlaceResource($this->loadPlace($destination->fresh()))]);
    }

    // Its photos, reviews, saves and change requests go with it
    public function destroyPlace(Destination $destination): JsonResponse
    {
        $destination->delete();

        return response()->json(['message' => 'Destination deleted.']);
    }

    public function makeCover(Destination $destination, DestinationImage $image): JsonResponse
    {
        $this->photos->makePrimary($destination, $image);

        return response()->json(['message' => 'Primary photo changed.']);
    }

    public function destroyImage(Destination $destination, DestinationImage $image): JsonResponse
    {
        $this->photos->delete($destination, $image);

        return response()->json(['message' => 'Photo deleted.']);
    }

    // ---- REVIEWS ----

    // Remove anyone's review (spam, insults)
    public function destroyReview(Review $review): JsonResponse
    {
        $review->delete();

        return response()->json(['message' => 'The review by ' . $review->user->name . ' was removed.']);
    }

    private function loadPlace(Destination $place): Destination
    {
        return $place->load(['category', 'interests', 'hours', 'images', 'primaryImage', 'owner:id,name,email'])
            ->loadAvg('reviews', 'rating')
            ->loadCount('reviews');
    }
}
