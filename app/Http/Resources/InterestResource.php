<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// An interest / experience (Nature, Food...) with its pill color name
// (one of Interest::COLORS; the app maps the name to its own color).
/** @mixin \App\Models\Interest */
class InterestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'color' => $this->color,
            'places_count' => $this->whenCounted('destinations'),
        ];
    }
}
