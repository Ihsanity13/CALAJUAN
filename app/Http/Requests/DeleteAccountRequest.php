<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;

// DELETE MY ACCOUNT (visitors, website and app): typing the password confirms
// it's really them. Business owners and admins ask the Calajuan team instead,
// because their account is tied to places and approvals.
class DeleteAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->role === 'user';
    }

    public function rules(): array
    {
        return [
            'password' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail) {
                if (! Hash::check((string) $value, $this->user()->password)) {
                    $fail('That password isn\'t right.');
                }
            }],
        ];
    }

    // The website shows this form inside a section; this keeps its errors apart
    // from the other forms on the page
    protected $errorBag = 'deleteAccount';
}
