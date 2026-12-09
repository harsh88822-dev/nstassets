<?php

namespace App\Http\Requests;

use App\Support\ValidationCopy;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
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
