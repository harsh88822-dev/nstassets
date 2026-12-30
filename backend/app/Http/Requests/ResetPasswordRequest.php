<?php

namespace App\Http\Requests;

use App\Support\ValidationCopy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ValidationCopy::attributes();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...ValidationCopy::messages(),
            'password.required' => 'Enter a new password.',
            'password.min' => 'Use at least 8 characters for the password.',
            'password.confirmed' => 'The password confirmation does not match.',
        ];
    }
}
