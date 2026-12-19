<?php

namespace App\Support;

final class ValidationCopy
{
    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'product_type_id' => 'product type',
            'asset_status_id' => 'status',
            'location_id' => 'location',
            'project_id' => 'project',
            'customer_id' => 'end customer',
            'assigned_to' => 'assigned to',
            'serial_number' => 'serial number',
            'ip_address' => 'IP address',
            'mac_address' => 'MAC address',
            'hostname' => 'hostname',
            'warranty_start' => 'warranty start',
            'warranty_end' => 'warranty end',
            'purchase_date' => 'purchase date',
            'installation_date' => 'installation date',
            'asset_code' => 'asset ID',
            'category_id' => 'category',
            'subcategory_id' => 'subcategory',
            'manufacturer_id' => 'make',
            'model_id' => 'model',
            'parent_id' => 'parent location',
            'state' => 'state',
            'city' => 'city',
            'address' => 'full address',
            'contract_number' => 'contract number',
            'license_start_date' => 'license start date',
            'license_end_date' => 'license end date',
            'subscription_id' => 'subscription ID',
            'access_scope' => 'access',
            'role_ids' => 'role',
            'role_ids.*' => 'role',
            'location_ids' => 'locations',
            'location_ids.*' => 'location',
            'project_ids' => 'projects',
            'project_ids.*' => 'project',
            'is_active' => 'status',
            'current_password' => 'current password',
            'password_confirmation' => 'password confirmation',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'required' => 'Enter or select :attribute.',
            'required_if' => 'Enter or select :attribute.',
            'email' => 'Enter a valid email address.',
            'unique' => 'This :attribute is already in use.',
            'exists' => 'Select a valid :attribute.',
            'in' => 'Select a valid :attribute.',
            'confirmed' => 'The password confirmation does not match.',
            'current_password' => 'The current password is incorrect.',
            'ip' => 'Enter a valid IPv4 or IPv6 address.',
            'date' => 'Enter a valid date.',
            'numeric' => 'Enter a valid number.',
            'integer' => 'Enter a whole number.',
            'min.numeric' => ':attribute must be at least :min.',
            'min.string' => ':attribute must be at least :min characters.',
            'max.string' => ':attribute may not be longer than :max characters.',
            'after_or_equal' => ':attribute cannot be before :date.',
            'password.min' => 'Use at least :min characters for the password.',
            'role_ids.required' => 'Select a role.',
            'role_ids.min' => 'Select a role.',
            'serial_number.required' => 'Enter the serial number for this unit.',
            'ip_address.ip' => 'Enter a valid IPv4 or IPv6 address.',
            'mac_address.regex' => 'Enter a MAC address like AA:BB:CC:DD:EE:FF.',
            'hostname.regex' => 'Enter a valid hostname (letters, numbers, dots, and hyphens).',
            'warranty_end.after_or_equal' => 'Warranty end cannot be before the start date.',
            'installation_date.after_or_equal' => 'Installation cannot be before the purchase date.',
            'product_type_id.required' => 'Select a product type.',
            'project_id.required' => 'Select a project.',
            'location_id.required' => 'Select a location.',
            'asset_status_id.required' => 'Select a status.',
            'category_id.required' => 'Select a category.',
            'subcategory_id.required' => 'Select a subcategory.',
            'manufacturer_id.required' => 'Select a make.',
            'model_id.required' => 'Select a model.',
            'model.required_without' => 'Enter the model.',
            'model_id.required_without' => 'Enter the model.',
            'name.required' => 'Enter a name.',
            'state.required' => 'Select a state.',
            'city.required' => 'Select a city.',
            'address.required' => 'Enter the full address.',
            'email.required' => 'Enter an email address.',
            'email.unique' => 'Another account already uses this email.',
            'password.required' => 'Enter a password.',
            'password.confirmed' => 'The password confirmation does not match.',
            'access_scope.required' => 'Select an access scope.',
            'status.required' => 'Select Active or Inactive.',
            'contract_number.required' => 'Enter a contract number.',
            'contract_number.unique' => 'This contract number is already in use.',
            'code.unique' => 'This code is already in use.',
        ];
    }
}
