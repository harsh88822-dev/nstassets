<?php

namespace App\Support;

class PermissionCatalog
{
    /** @var list<string> */
    public const ACTIONS = ['view', 'create', 'edit', 'delete', 'export', 'manage'];

    /** @var list<string> */
    public const MODULES = [
        'dashboard',
        'assets',
        'saas',
        'customer-pos',
        'vendor-orders',
        'qr',
        'movements',
        'projects',
        'categories',
        'subcategories',
        'manufacturers',
        'models',
        'products',
        'locations',
        'customers',
        'end-customers',
        'distributors',
        'contracts',
        'warranties',
        'maintenance',
        'imports',
        'rma',
        'reports',
        'users',
        'roles',
        'activity',
        'settings',
    ];
}
