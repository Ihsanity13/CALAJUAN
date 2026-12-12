<?php

namespace App\Http\Controllers\Api;

use App\Support\FormRules;
use App\Support\Media;
use App\Http\Controllers\Controller;
use App\Http\Resources\ChangeResource;
use App\Http\Resources\OwnerVerificationResource;
use App\Http\Resources\PlaceResource;
use App\Models\Destination;
use App\Models\DestinationChange;
use App\Models\OwnerVerification;
use App\Services\DestinationModerationService;
use App\Services\OwnerVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

// ADMINS: THE APPROVAL QUEUE. Business owners to verify, new places, and changes
// to live places, oldest first. The decisions use the same services as the website.
// Approving or rejecting something that's no longer waiting answers 404.
class ApprovalController extends Controller
{
    public function __construct(
        private DestinationModerationService $moderation,
        private OwnerVerificationService $verifications,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $owners = OwnerVerification::where('status', OwnerVerification::STATUS_PENDING)
            ->with(['user:id,name,email', 'category'])
            ->orderBy('updated_at')
            ->get();

        $places = Destination::where('status', Destination::STATUS_PENDING)
            ->with(['category', 'owner:id,name,email', 'primaryImage'])
            ->orderBy('updated_at')
            ->get();

        $changes = DestinationChange::where('status', DestinationChange::STATUS_PENDING)
            ->with(['destination.primaryImage', 'user:id,name,email', 'images'])
            ->orderBy('created_at')
            ->get()
            ->each(fn (DestinationChange $change) => $change->changed_labels = array_column($change->differences(), 'label'));

        return response()->json(['data' => [
            'owners' => OwnerVerificationResource::collection($owners),
            'places' => PlaceResource::collection($places),
            'changes' => ChangeResource::collection($changes),
        ], 'meta' => [
            'total' => $owners->count() + $places->count() + $changes->count(),
        ]]);
    }

    // ---- NEW PLACES ----

    public function place(Destination $destination): PlaceResource
    {
        return new PlaceResource($destination->load(['category', 'owner:id,name,email', 'interests', 'hours', 'images', 'primaryImage']));
    }

    public function approvePlace(Request $request, Destination $destination): JsonResponse
    {
        abort_unless($destination->status === Destination::STATUS_PENDING, 409, 'This one was already decided. The Approvals page has the latest list.');
        $this->moderation->approvePlace($destination, $request->user());

        return response()->json(['message' => '"' . $destination->name . '" is approved and now visible to everyone.']);
    }

    public function rejectPlace(Request $request, Destination $destination): JsonResponse
    {
        abort_unless($destination->status === Destination::STATUS_PENDING, 409, 'This one was already decided. The Approvals page has the latest list.');
        $this->moderation->rejectPlace($destination, $request->user(), $this->reason($request));

        return response()->json(['message' => '"' . $destination->name . '" was rejected. The owner can see your reason.']);
    }

    // ---- CHANGES TO LIVE PLACES ----

    // With "differences": each changed thing, current vs proposed, in words
    public function change(DestinationChange $change): ChangeResource
    {
        return new ChangeResource($change->load(['destination.primaryImage', 'user:id,name,email', 'images']));
    }

    public function approveChange(Request $request, DestinationChange $change): JsonResponse
    {
        abort_unless($change->status === DestinationChange::STATUS_PENDING, 409, 'This one was already decided. The Approvals page has the latest list.');
        $this->moderation->approveChange($change, $request->user());

        return response()->json(['message' => 'The changes to "' . $change->destination->name . '" are approved and live.']);
    }

    public function rejectChange(Request $request, DestinationChange $change): JsonResponse
    {
        abort_unless($change->status === DestinationChange::STATUS_PENDING, 409, 'This one was already decided. The Approvals page has the latest list.');
        $this->moderation->rejectChange($change, $request->user(), $this->reason($request));

        return response()->json(['message' => 'The changes to "' . $change->destination->name . '" were rejected. The owner can see your reason.']);
    }

    // ---- BUSINESS OWNERS ----

    public function owner(OwnerVerification $verification): OwnerVerificationResource
    {
        return new OwnerVerificationResource($verification->load(['user', 'category']));
    }

    // The permit file. Private storage: this admin-only route is the only way to it.
    // The app downloads it with its token (Authorization header).
    public function document(OwnerVerification $verification): StreamedResponse
    {
        return Media::showDocument($verification->document_path);
    }

    public function approveOwner(Request $request, OwnerVerification $verification): JsonResponse
    {
        abort_unless($verification->status === OwnerVerification::STATUS_PENDING, 409, 'This one was already decided. The Approvals page has the latest list.');
        $this->verifications->approve($verification, $request->user());

        return response()->json(['message' => $verification->business_name . ' is verified. The owner can now add places.']);
    }

    public function rejectOwner(Request $request, OwnerVerification $verification): JsonResponse
    {
        abort_unless($verification->status === OwnerVerification::STATUS_PENDING, 409, 'This one was already decided. The Approvals page has the latest list.');
        $this->verifications->reject($verification, $request->user(), $this->reason($request));

        return response()->json(['message' => $verification->business_name . ' was not verified. The owner can see your reason.']);
    }

    // A rejection always needs a reason, so the owner knows what to fix
    private function reason(Request $request): string
    {
        return $request->validate(
            ['reason' => ['required', 'string', 'max:1000', FormRules::words()]],
            ['reason.required' => 'Tell the owner why, so they know what to fix.'],
        )['reason'];
    }
}
