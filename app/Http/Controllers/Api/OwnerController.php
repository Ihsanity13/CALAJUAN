<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\DestinationRequest;
use App\Http\Requests\OwnerVerificationRequest;
use App\Http\Resources\ChangeResource;
use App\Http\Resources\OwnerVerificationResource;
use App\Http\Resources\PlaceResource;
use App\Models\Destination;
use App\Models\DestinationImage;
use App\Services\DestinationModerationService;
use App\Services\DestinationPhotoService;
use App\Services\OwnerVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

// BUSINESS OWNERS (role 'owner'): their verification and their own places.
// The same services as the website, so the approval rules are identical:
// new places and changes to live places wait for an admin.
class OwnerController extends Controller
{
    public function __construct(
        private DestinationModerationService $moderation,
        private DestinationPhotoService $photos,
        private OwnerVerificationService $verifications,
    ) {}

    // ---- VERIFICATION (open to every owner, verified or not) ----

    public function verification(Request $request): JsonResponse
    {
        $verification = $request->user()->ownerVerification?->load('category');

        return response()->json(['data' => $verification ? new OwnerVerificationResource($verification) : null]);
    }

    // Send (or re-send after a rejection) the business details and permit.
    // multipart/form-data, because of the permit_document file.
    public function submitVerification(OwnerVerificationRequest $request): JsonResponse
    {
        $current = $request->user()->ownerVerification;

        // While it's being checked or after approval, the details are locked
        if ($current && ! $current->canBeSent()) {
            return response()->json(['message' => $current->isApproved()
                ? 'Your business is already verified.'
                : 'Your details are being checked. You can change them if they\'re not approved.'], 409);
        }

        $verification = $this->verifications->submit($request->user(), $request->validated(), $request->file('permit_document'));

        return response()->json([
            'message' => 'Your business details were sent. We\'ll check them soon.',
            'data' => new OwnerVerificationResource($verification->load('category')),
        ]);
    }

    // ---- PLACES (verified owners only: the owner.verified middleware) ----

    // My places with their status, and any change waiting or turned down
    public function places(Request $request): JsonResponse
    {
        $places = $request->user()->ownedDestinations()
            ->with(['category', 'primaryImage', 'interests', 'pendingChange', 'latestChange'])
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $places->map(fn (Destination $place) => $this->placeWithChanges($place))]);
    }

    // One of my places: the live version, plus the change waiting for approval (if any).
    // The app's edit form should start from pending_change.proposed when there is one.
    public function place(Request $request, Destination $destination): JsonResponse
    {
        Gate::forUser($request->user())->authorize('manage', $destination);

        $destination->load(['category', 'interests', 'hours', 'images', 'primaryImage', 'pendingChange.images', 'latestChange'])
            ->loadAvg('reviews', 'rating')
            ->loadCount('reviews');

        return response()->json(['data' => $this->placeWithChanges($destination, full: true)]);
    }

    // A new place: saved as pending. multipart/form-data when sending photos.
    public function storePlace(DestinationRequest $request): JsonResponse
    {
        $place = $this->moderation->submitNew(
            $request->user(),
            $request->destinationData(),
            $request->interestIds(),
            $request->openingHours(),
            $request->file('photos', []),
        );

        return response()->json([
            'message' => 'Thanks! Your place was sent to the Calajuan team. It will appear once it\'s approved.',
            'data' => $this->placeWithChanges($place->fresh(), full: true),
        ], 201);
    }

    // Edit: a place that isn't live yet changes directly (and goes back for review);
    // a live place gets a change request and the public keeps seeing the current version.
    // With photos, send multipart/form-data as POST with _method=PUT.
    public function updatePlace(DestinationRequest $request, Destination $destination): JsonResponse
    {
        Gate::forUser($request->user())->authorize('manage', $destination);

        $result = $this->moderation->submitUpdate(
            $destination,
            $request->user(),
            $request->destinationData(),
            $request->interestIds(),
            $request->openingHours(),
            $request->file('photos', []),
        );

        return response()->json([
            'message' => $result === 'change'
                ? 'Your changes were sent for approval. Visitors keep seeing the current version until they\'re approved.'
                : 'Saved and sent for approval again.',
            'result' => $result,   // 'change' or 'resubmitted'
            'data' => $this->placeWithChanges($destination->fresh(), full: true),
        ]);
    }

    // Only places that aren't live yet (DestinationPolicy::delete)
    public function destroyPlace(Request $request, Destination $destination): JsonResponse
    {
        Gate::forUser($request->user())->authorize('delete', $destination);

        $destination->delete();

        return response()->json(['message' => 'Your submission was deleted.']);
    }

    // Take back the changes waiting for approval
    public function withdrawChange(Request $request, Destination $destination): JsonResponse
    {
        Gate::forUser($request->user())->authorize('manage', $destination);

        if ($change = $destination->pendingChange) {
            $this->moderation->withdrawChange($change);
        }

        return response()->json(['message' => 'Your pending changes were withdrawn.']);
    }

    // Live photos: choose the cover, or delete one (no approval needed, as on the website)
    public function makeCover(Request $request, Destination $destination, DestinationImage $image): JsonResponse
    {
        Gate::forUser($request->user())->authorize('manage', $destination);
        $this->photos->makePrimary($destination, $image);

        return response()->json(['message' => 'Cover photo changed.']);
    }

    public function destroyImage(Request $request, Destination $destination, DestinationImage $image): JsonResponse
    {
        Gate::forUser($request->user())->authorize('manage', $destination);
        $this->photos->delete($destination, $image);

        return response()->json(['message' => 'Photo deleted.']);
    }

    // The place (with its status), the change waiting, and the last change's outcome
    // (so the app can say "Changes not approved: <reason>")
    private function placeWithChanges(Destination $place, bool $full = false): array
    {
        if ($full) {
            $place->loadMissing(['category', 'interests', 'hours', 'images', 'primaryImage', 'pendingChange.images', 'latestChange']);
        }

        $latest = $place->latestChange;

        return [
            'place' => new PlaceResource($place),
            'pending_change' => $place->pendingChange ? new ChangeResource($place->pendingChange) : null,
            'latest_change' => $latest ? [
                'id' => $latest->id,
                'status' => $latest->status,
                'rejection_reason' => $latest->rejection_reason,
                'reviewed_at' => $latest->reviewed_at?->toIso8601String(),
            ] : null,
        ];
    }
}
