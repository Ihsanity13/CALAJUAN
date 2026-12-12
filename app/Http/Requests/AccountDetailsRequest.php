<?php

namespace App\Http\Requests;

use App\Support\FormRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// ACCOUNT SETTINGS: name and email (website and app). Same rules as signing up;
// the email must not belong to anyone else.
class AccountDetailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'max:100', FormRules::person()],
            'email' => ['bail', 'required', 'email', 'max:255', FormRules::email(), Rule::unique('users', 'email')->ignore($this->user()->id)],
        ];
    }

    public function messages(): array
    {
        return ['email.unique' => 'Another account already uses this email.'];
    }
}
