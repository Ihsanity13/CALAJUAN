<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// A PLACE IN A LIST (directory, featured, saved, recommendations): what a card shows.
// The query should load category, primaryImage and interests, and
// withAvg('reviews', 'rating') + withCount('reviews') for the rating.
/** @mixin \App\Models\Destination */
class PlaceSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $price = $this->price();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'category' => $this->whenLoaded('category', fn () => new CategoryResource($this->category)),
            'address' => $this->address,
            'latitude' => (float) $this->latitude,
            'longitude' => (float) $this->longitude,
            'cover_image' => $this->whenLoaded('primaryImage', fn () => $this->primaryImage?->url),
            'interests' => InterestResource::collection($this->whenLoaded('interests')),
            // null when no price is listed. level: 0 Free, 1 ₱, 2 ₱₱, 3 ₱₱₱
            'price' => $price ? ['level' => $this->price_level] + $price : null,
            'rating' => [
                // null when nobody has reviewed it yet
                'average' => $this->reviews_avg_rating !== null ? round((float) $this->reviews_avg_rating, 1) : null,
                'count' => (int) ($this->reviews_count ?? 0),
            ],
            'labels' => [
                'featured' => (bool) $this->is_featured,
                'hot' => (bool) $this->is_hot,
                'new' => (bool) $this->is_new,
            ],
        ];
    }
}
