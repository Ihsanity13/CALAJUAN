<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// One photo. The url is built from the address the app is using (DestinationImage::url).
/** @mixin \App\Models\DestinationImage */
class ImageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'url' => $this->url,
            'is_primary' => $this->is_primary,
        ];
    }
}
