<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// A logged-in user, as the app sees them. The role decides which screens the app shows:
//   user  = visitor (browse, save, review, recommendations)
//   owner = business owner (verification, their places)
//   admin = the Calajuan team (approvals, managing everything)
/** @mixin \App\Models\User */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            // Profile photo (null = show the initials)
            'avatar_url' => $this->avatar_url,
            // false = they haven't opened the "confirm your email" link yet;
            // saving places and reviews answer 403 until they do
            'email_verified' => $this->hasVerifiedEmail(),
            // Visitors: has the preferences setup been done? (the app offers it after sign-up)
            'has_preferences' => $this->when($this->role === 'user', fn () => $this->hasPreferences()),
            // Owners: draft / pending / approved / rejected (null = nothing sent yet)
            'verification_status' => $this->when($this->isOwner(), fn () => $this->ownerVerification?->status),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
