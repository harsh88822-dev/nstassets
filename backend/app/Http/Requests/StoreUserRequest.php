<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\ValidationCopy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', User::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'phone' => ['nullable', 'string', 'max:40'],
            'access_scope' => ['required', Rule::in(['global', 'location', 'project', 'location_and_project'])],
            'is_active' => ['sometimes', 'boolean'],
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => ['integer', 'exists:roles,id'],
            'location_ids' => ['array'],
            'location_ids.*' => ['integer', 'exists:locations,id'],
            'project_ids' => ['array'],
            'project_ids.*' => ['integer', 'exists:projects,id'],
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
