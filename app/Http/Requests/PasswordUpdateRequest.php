<?php

namespace App\Http\Requests;

use App\Support\FormRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;

// CHANGE PASSWORD (website and app): the current one first, so someone using
// an unlocked phone or computer can't take over the account.
class PasswordUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail) {
                if (! Hash::check((string) $value, $this->user()->password)) {
                    $fail('That isn\'t your current password.');
                }
            }],
            // Same as signing up: at least 8 characters, typed twice
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password', FormRules::newPassword()],
        ];
    }

    public function messages(): array
    {
        return ['password.different' => 'Choose a password different from the current one.'];
    }

    public function attributes(): array
    {
        return ['password' => 'new password'];
    }
}
