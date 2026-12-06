<?php

namespace App\Http\Resources;

use App\Models\DestinationHour;
use App\Services\VisitEstimate;
use Illuminate\Http\Request;

// ONE PLACE IN FULL (the place screen, and the owner and admin screens):
// the card's fields plus the description, contact, opening hours and photos.
// The approval status is only included for the place's owner and for admins.
/** @mixin \App\Models\Destination */
class PlaceResource extends PlaceSummaryResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $canSeeStatus = $user && ($user->isAdmin() || $this->owner_id === $user->id);

        return parent::toArray($request) + [
            'description' => $this->description,
            'price_note' => $this->price_note,
            // For the trip planner: what the place entered (null = not set) and the
            // planner's figures, with any gaps guessed from the type and price level
            'spend_min' => $this->spend_min,
            'spend_max' => $this->spend_max,
            'visit_minutes' => $this->visit_minutes,
            'visit_estimate' => (function () {
                $estimate = VisitEstimate::for($this->resource);

                return [
                    'spend_min' => $estimate->spendMin,
                    'spend_max' => $estimate->spendMax,
                    'spend_guessed' => $estimate->spendGuessed,
                    'minutes' => $estimate->minutes,
                    'minutes_guessed' => $estimate->minutesGuessed,
                ];
            })(),
            'contact' => [
                'phone' => $this->phone,
                'email' => $this->email,
                'website' => $this->website,
                'facebook' => $this->facebook,
            ],
            // Monday first. Days missing from the list are closed; an empty list = hours not listed.
            'hours' => $this->whenLoaded('hours', fn () => self::hours($this->hours)),
            // true / false, or null when the hours aren't listed
            'open_now' => $this->whenLoaded('hours', fn () => $this->isOpenAt()),
            'images' => ImageResource::collection($this->whenLoaded('images')),
            // Live voice navigation is handed to Google Maps
            'google_maps_url' => 'https://www.google.com/maps/dir/?api=1&destination=' . $this->latitude . ',' . $this->longitude,

            'status' => $this->when($canSeeStatus, $this->status),
            'rejection_reason' => $this->when($canSeeStatus, $this->rejection_reason),
            'owner' => $this->when($user?->isAdmin() && $this->relationLoaded('owner'), fn () => $this->owner
                ? ['id' => $this->owner->id, 'name' => $this->owner->name, 'email' => $this->owner->email]
                : null),
        ];
    }

    // [{day: 1, day_name: "Monday", opens_at: "08:00", closes_at: "17:00", label: "8:00 AM – 5:00 PM"}, ...]
    public static function hours(iterable $hours): array
    {
        $byDay = collect($hours)->keyBy('day');
        $list = [];

        foreach (DestinationHour::WEEK_ORDER as $day) {
            if ($hour = $byDay->get($day)) {
                $list[] = [
                    'day' => $day,
                    'day_name' => DestinationHour::DAYS[$day],
                    'opens_at' => $hour->opensAt(),
                    'closes_at' => $hour->closesAt(),
                    'label' => $hour->label(),
                ];
            }
        }

        return $list;
    }
}
