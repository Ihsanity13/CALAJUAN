<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// A business owner's verification: the business details and where the check stands.
// The permit document is private: only admins get its link (and must send their token).
/** @mixin \App\Models\OwnerVerification */
class OwnerVerificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isAdmin = (bool) $request->user()?->isAdmin();

        return [
            'id' => $this->id,
            // draft = only the sign-up basics so far; pending = being checked;
            // approved = can manage places; rejected = see the reason, fix and send again
            'status' => $this->status,
            'rejection_reason' => $this->rejection_reason,
            'can_be_sent' => $this->canBeSent(),
            'business_name' => $this->business_name,
            'category' => $this->whenLoaded('category', fn () => $this->category ? new CategoryResource($this->category) : null),
            'category_id' => $this->category_id,
            'business_address' => $this->business_address,
            'business_phone' => $this->business_phone,
            'applicant_role' => $this->applicant_role,
            'applicant_role_label' => $this->applicant_role ? $this->applicantRoleLabel() : null,
            'registration_type' => $this->registration_type,
            'registration_type_label' => $this->registration_type ? $this->registrationTypeLabel() : null,
            'registration_number' => $this->registration_number,
            'has_document' => $this->document_path !== null,
            'document_is_pdf' => $this->documentIsPdf(),
            'document_url' => $this->when($isAdmin && $this->document_path, fn () => route('api.admin.approvals.owners.document', $this->resource)),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'user' => $this->when($isAdmin && $this->relationLoaded('user'), fn () => [
                'id' => $this->user->id, 'name' => $this->user->name, 'email' => $this->user->email,
            ]),
        ];
    }
}
