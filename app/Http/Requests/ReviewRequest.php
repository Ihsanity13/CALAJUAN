<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Validation for writing or editing a review.
class ReviewRequest extends FormRequest
{
    // The 'role:user' middleware already lets only visitors in.
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // 1 to 5 stars (the database has the same CHECK rule)
            'rating' => ['required', 'integer', 'between:1,5'],
            // Optional words. Laravel turns an empty box into null.
            'comment' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'rating.required' => 'Pick a star rating from 1 to 5.',
            'rating.*' => 'Pick a star rating from 1 to 5.',
            'comment.max' => 'Keep your review under 1,000 characters.',
        ];
    }

    // After an error, go back to the form on the place page, not the top of the page
    protected function getRedirectUrl(): string
    {
        return route('destinations.show', $this->route('destination')) . '#write-review';
    }
}
