<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionCatalog;
use Illuminate\Database\Seeder;

class RoleAndPermissionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (PermissionCatalog::MODULES as $module) {
            foreach (PermissionCatalog::ACTIONS as $action) {
                Permission::query()->updateOrCreate(
                    ['module' => $module, 'action' => $action],
                );
            }
        }

        $all = Permission::query()->pluck('id');

        $roles = [
            'super-admin' => ['Super Admin', 'Complete system access, including every location and project.', true],
            'admin' => ['Admin', 'Manages assets, master data, users, and reports.', true],
            'manager' => ['Manager', 'Reviews dashboards, assets, and reports.', true],
            'technician' => ['Technician', 'Registers and updates permitted assets.', true],
            'viewer' => ['Viewer', 'Read-only access to inventory information.', true],
        ];

        foreach ($roles as $slug => [$name, $description, $isSystem]) {
            Role::query()->updateOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'description' => $description, 'is_system' => $isSystem],
            );
        }

        Role::query()->where('slug', 'super-admin')->firstOrFail()->permissions()->sync($all);
        Role::query()->where('slug', 'admin')->firstOrFail()->permissions()->sync($all);
        $this->grant('manager', $this->managerGrants());
        $this->grant('technician', $this->technicianGrants());
        $this->grant('viewer', $this->viewerGrants());
    }

    /**
     * @param  list<array{0: string, 1: string}>  $grants
     */
    private function grant(string $slug, array $grants): void
    {
        $ids = collect($grants)->map(function (array $grant) {
            return Permission::query()
                ->where('module', $grant[0])
                ->where('action', $grant[1])
                ->value('id');
        })->filter()->values();

        Role::query()->where('slug', $slug)->firstOrFail()->permissions()->sync($ids);
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function managerGrants(): array
    {
        return [
            ['dashboard', 'view'],
            ['assets', 'view'],
            ['assets', 'export'],
            ['saas', 'view'],
            ['saas', 'export'],
            ['customer-pos', 'view'],
            ['customer-pos', 'export'],
            ['vendor-orders', 'view'],
            ['vendor-orders', 'export'],
            ['qr', 'view'],
            ['movements', 'view'],
            ['projects', 'view'],
            ['categories', 'view'],
            ['subcategories', 'view'],
            ['manufacturers', 'view'],
            ['models', 'view'],
            ['products', 'view'],
            ['locations', 'view'],
            ['customers', 'view'],
            ['end-customers', 'view'],
            ['end-customers', 'export'],
            ['distributors', 'view'],
            ['distributors', 'export'],
            ['contracts', 'view'],
            ['warranties', 'view'],
            ['maintenance', 'view'],
            ['reports', 'view'],
            ['reports', 'export'],
            ['rma', 'view'],
            ['rma', 'export'],
            ['activity', 'view'],
        ];
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function technicianGrants(): array
    {
        return [
            ['dashboard', 'view'],
            ['assets', 'view'],
            ['assets', 'create'],
            ['assets', 'edit'],
            ['saas', 'view'],
            ['saas', 'create'],
            ['saas', 'edit'],
            ['customer-pos', 'view'],
            ['customer-pos', 'create'],
            ['customer-pos', 'edit'],
            ['vendor-orders', 'view'],
            ['vendor-orders', 'create'],
            ['vendor-orders', 'edit'],
            ['qr', 'view'],
            ['movements', 'view'],
            ['movements', 'create'],
            ['projects', 'view'],
            ['categories', 'view'],
            ['subcategories', 'view'],
            ['manufacturers', 'view'],
            ['models', 'view'],
            ['products', 'view'],
            ['locations', 'view'],
            ['customers', 'view'],
            ['end-customers', 'view'],
            ['distributors', 'view'],
            ['contracts', 'view'],
            ['warranties', 'view'],
            ['maintenance', 'view'],
            ['maintenance', 'create'],
            ['maintenance', 'edit'],
            ['rma', 'view'],
            ['rma', 'create'],
        ];
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function viewerGrants(): array
    {
        return [
            ['dashboard', 'view'],
            ['assets', 'view'],
            ['saas', 'view'],
            ['customer-pos', 'view'],
            ['vendor-orders', 'view'],
            ['qr', 'view'],
            ['movements', 'view'],
            ['projects', 'view'],
            ['categories', 'view'],
            ['subcategories', 'view'],
            ['manufacturers', 'view'],
            ['models', 'view'],
            ['products', 'view'],
            ['locations', 'view'],
            ['customers', 'view'],
            ['end-customers', 'view'],
            ['distributors', 'view'],
            ['contracts', 'view'],
            ['warranties', 'view'],
            ['maintenance', 'view'],
            ['reports', 'view'],
            ['rma', 'view'],
            ['activity', 'view'],
        ];
    }
}
