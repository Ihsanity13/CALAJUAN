<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

// A SAVED PLACE: the usual card details, plus the visitor's own:
// when they saved it, whether they've been there, their note, and how far it is
// (when their location was sent). Comes from SavedPlaces::list().
/** @mixin \App\Models\Destination */
class SavedPlaceResource extends PlaceSummaryResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'saved' => [
                'saved_at' => $this->pivot?->created_at?->toIso8601String(),
                // null = on the "Want to go" list
                'visited_at' => $this->pivot?->visited_at?->toIso8601String(),
                'note' => $this->pivot?->note,
                'distance_km' => $this->distance_km ?? null,
                // false on a been-there place = the app can ask for a rating
                'reviewed' => (bool) $this->reviewed_by_me,
            ],
        ];
    }
}
