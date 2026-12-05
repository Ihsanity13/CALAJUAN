<?php

namespace App\Http\Requests;

use App\Models\Destination;
use App\Models\UserPreference;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Validation for a visitor's preferences form.
class PreferencesRequest extends FormRequest
{
    // The 'role:user' middleware already lets only visitors in.
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // At least one interest: it's what the recommendations match on most
            'interests' => ['required', 'array', 'min:1'],
            'interests.*' => ['integer', 'distinct', Rule::exists('interests', 'id')],

            // Place types are optional (none = no preference)
            'categories' => ['nullable', 'array'],
            'categories.*' => ['integer', 'distinct', Rule::exists('categories', 'id')],

            // "Any price" / "Any distance" send an empty value, which Laravel turns into null
            'budget' => ['nullable', 'integer', Rule::in(array_keys(Destination::BUDGET_CHOICES))],
            'distance' => ['nullable', 'integer', Rule::in(array_keys(UserPreference::DISTANCES))],
        ];
    }

    public function messages(): array
    {
        return [
            'interests.required' => 'Pick at least one thing you enjoy.',
            'interests.min' => 'Pick at least one thing you enjoy.',
            'interests.*' => 'One of the experiences you picked no longer exists. Please pick again.',
            'categories.*' => 'One of the place types you picked no longer exists. Please pick again.',
            'budget.in' => 'Choose one of the budget options.',
            'distance.in' => 'Choose one of the distance options.',
        ];
    }
}
