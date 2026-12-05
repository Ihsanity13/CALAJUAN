<?php

namespace App\Http\Resources;

use App\Models\DestinationHour;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// A CHANGE REQUEST: an owner's proposed new version of a live place.
// proposed = what the owner sent (fields, interest ids, hours).
// differences ("Phone: 0917... -> 0918...") only on the admin's review screen.
/** @mixin \App\Models\DestinationChange */
class ChangeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $payload = $this->payload ?? [];

        return [
            'id' => $this->id,
            'status' => $this->status,
            'rejection_reason' => $this->rejection_reason,
            'submitted_at' => $this->created_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'place' => $this->whenLoaded('destination', fn () => [
                'id' => $this->destination->id,
                'name' => $this->destination->name,
                'cover_image' => $this->destination->relationLoaded('primaryImage') ? $this->destination->primaryImage?->url : null,
            ]),
            'submitted_by' => $this->when(
                $request->user()?->isAdmin() && $this->relationLoaded('user'),
                fn () => ['id' => $this->user->id, 'name' => $this->user->name, 'email' => $this->user->email],
            ),
            'proposed' => [
                'fields' => $payload['fields'] ?? [],
                'interests' => $this->interestIds(),
                'hours' => collect($this->hours())->map(fn (array $times, int $day) => [
                    'day' => $day,
                    'day_name' => DestinationHour::DAYS[$day] ?? null,
                    'opens_at' => $times['opens_at'],
                    'closes_at' => $times['closes_at'],
                ])->values(),
            ],
            // New photos waiting with this change (they go live when it's approved)
            'images' => ImageResource::collection($this->whenLoaded('images')),
            // What it changes, in words. The approvals list sets changed_labels; the review screen asks for all of it.
            'changed' => $this->when(isset($this->changed_labels), fn () => $this->changed_labels),
            'differences' => $this->when(
                $request->routeIs('api.admin.approvals.changes.show'),
                fn () => $this->differences(),
            ),
        ];
    }
}
