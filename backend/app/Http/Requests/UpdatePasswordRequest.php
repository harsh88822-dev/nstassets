<?php

namespace App\Http\Requests;

use App\Support\ValidationCopy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class UpdatePasswordRequest extends FormRequest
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
            'current_password' => ['required', 'current_password'],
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
        return ValidationCopy::messages();
    }
}
