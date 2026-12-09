<?php

namespace App\Catalog;

use App\Models\AssetStatus;
use App\Models\Category;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\EquipmentModel;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\ProductType;
use App\Models\Project;
use App\Models\Subcategory;
use App\Services\IdentifierService;
use App\Support\ReferenceGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CatalogRegistry
{
    /**
     * Parent location type required for each location type. Null means a root.
     *
     * @var array<string, string|null>
     */
    public const LOCATION_PARENTS = [
        'country' => null,
        'state' => 'country',
        'city' => 'state',
        'office' => 'city',
        'building' => 'office',
        'floor' => 'building',
        'room' => 'floor',
    ];

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            'projects' => self::simple(Project::class, 'projects', ['name', 'code'], [
                'name' => ['required', 'string', 'max:255'],
                'code' => ['required', 'string', 'max:255'],
                'description' => ['nullable', 'string'],
                'status' => ['required', Rule::in(['active', 'inactive'])],
            ], [
                'contracts' => fn (Project $record) => ReferenceGuard::count('contracts', 'project_id', $record->id),
                'assets' => fn (Project $record) => ReferenceGuard::count('assets', 'project_id', $record->id),
                'user access' => fn (Project $record) => ReferenceGuard::count('user_projects', 'project_id', $record->id, false),
            ], unique: ['code' => 'projects']),
            'categories' => self::simple(Category::class, 'categories', ['name'], [
                'name' => ['required', 'string', 'max:255'],
                'description' => ['nullable', 'string'],
                'status' => ['required', Rule::in(['active', 'inactive'])],
            ], [
                'subcategories' => fn (Category $record) => ReferenceGuard::count('subcategories', 'category_id', $record->id),
                'products' => fn (Category $record) => ReferenceGuard::count('product_types', 'category_id', $record->id),
                'assets' => fn (Category $record) => ReferenceGuard::count('assets', 'category_id', $record->id),
            ], unique: ['name' => 'categories']),
            'subcategories' => [
                'model' => Subcategory::class,
                'permission' => 'subcategories',
                'search' => ['name', 'category.name'],
                'with' => ['category'],
                'filters' => ['category_id' => 'int'],
                'references' => [
                    'products' => fn (Subcategory $record) => ReferenceGuard::count('product_types', 'subcategory_id', $record->id),
                    'assets' => fn (Subcategory $record) => ReferenceGuard::count('assets', 'subcategory_id', $record->id),
                ],
                'rules' => fn (Request $request, ?Model $record) => [
                    'category_id' => ['required', 'integer', 'exists:categories,id'],
                    'name' => ['required', 'string', 'max:255', Rule::unique('subcategories', 'name')->where('category_id', $request->integer('category_id'))->ignore($record)],
                    'description' => ['nullable', 'string'],
                    'status' => ['required', Rule::in(['active', 'inactive'])],
                ],
            ],
            'manufacturers' => self::simple(Manufacturer::class, 'manufacturers', ['name', 'website'], [
                'name' => ['required', 'string', 'max:255'],
                'description' => ['nullable', 'string'],
                'website' => ['nullable', 'string', 'max:255'],
                'status' => ['required', Rule::in(['active', 'inactive'])],
            ], [
                'models' => fn (Manufacturer $record) => ReferenceGuard::count('models', 'manufacturer_id', $record->id),
                'products' => fn (Manufacturer $record) => ReferenceGuard::count('product_types', 'manufacturer_id', $record->id),
                'assets' => fn (Manufacturer $record) => ReferenceGuard::count('assets', 'manufacturer_id', $record->id),
            ], unique: ['name' => 'manufacturers']),
            'models' => [
                'model' => EquipmentModel::class,
                'permission' => 'models',
                'search' => ['name', 'manufacturer.name'],
                'with' => ['manufacturer'],
                'filters' => ['manufacturer_id' => 'int'],
                'references' => [
                    'products' => fn (EquipmentModel $record) => ReferenceGuard::count('product_types', 'model_id', $record->id),
                    'assets' => fn (EquipmentModel $record) => ReferenceGuard::count('assets', 'model_id', $record->id),
                ],
                'rules' => fn (Request $request, ?Model $record) => [
                    'manufacturer_id' => ['required', 'integer', 'exists:manufacturers,id'],
                    'name' => ['required', 'string', 'max:255', Rule::unique('models', 'name')->where('manufacturer_id', $request->integer('manufacturer_id'))->ignore($record)],
                    'description' => ['nullable', 'string'],
                    'status' => ['required', Rule::in(['active', 'inactive'])],
                ],
            ],
            'locations' => [
                'model' => Location::class,
                'permission' => 'locations',
                'search' => ['name', 'code', 'parent.name'],
                'with' => ['parent'],
                'filters' => ['parent_id' => 'int', 'type' => 'string'],
                'references' => [
                    'child locations' => fn (Location $record) => ReferenceGuard::count('locations', 'parent_id', $record->id),
                    'assets' => fn (Location $record) => ReferenceGuard::count('assets', 'location_id', $record->id),
                    'movements' => fn (Location $record) => ReferenceGuard::count('asset_movements', 'from_location_id', $record->id, false)
                        + ReferenceGuard::count('asset_movements', 'to_location_id', $record->id, false),
                    'user access' => fn (Location $record) => ReferenceGuard::count('user_locations', 'location_id', $record->id, false),
                ],
                'rules' => fn (Request $request, ?Model $record) => [
                    'type' => ['required', Rule::in(array_keys(self::LOCATION_PARENTS))],
                    'parent_id' => ['nullable', 'integer', 'exists:locations,id'],
                    'name' => ['required', 'string', 'max:255'],
                    'code' => ['nullable', 'string', 'max:255'],
                    'address' => ['nullable', 'string'],
                    'status' => ['required', Rule::in(['active', 'inactive'])],
                ],
                'prepare' => function (array $data, ?Model $record): array {
                    $expected = self::LOCATION_PARENTS[$data['type']];
                    if ($expected === null) {
                        $data['parent_id'] = null;

                        return $data;
                    }

                    $parent = Location::query()->find($data['parent_id'] ?? null);
                    if (! $parent || $parent->type !== $expected) {
                        throw ValidationException::withMessages([
                            'parent_id' => 'Select a parent '.$expected.'.',
                        ]);
                    }

                    $cursor = $parent;
                    while ($cursor) {
                        if ($record && $cursor->id === $record->id) {
                            throw ValidationException::withMessages([
                                'parent_id' => 'A location cannot be placed inside itself.',
                            ]);
                        }
                        $cursor = $cursor->parent;
                    }

                    return $data;
                },
            ],
            'customers' => self::simple(Customer::class, 'customers', ['name', 'code', 'email'], [
                'name' => ['required', 'string', 'max:255'],
                'code' => ['required', 'string', 'max:255'],
                'contact_person' => ['nullable', 'string', 'max:255'],
                'email' => ['nullable', 'email', 'max:255'],
                'phone' => ['nullable', 'string', 'max:40'],
                'address' => ['nullable', 'string'],
                'city' => ['nullable', 'string', 'max:255'],
                'country' => ['nullable', 'string', 'max:255'],
                'status' => ['required', Rule::in(['active', 'inactive'])],
            ], [
                'contracts' => fn (Customer $record) => ReferenceGuard::count('contracts', 'customer_id', $record->id),
                'assets' => fn (Customer $record) => ReferenceGuard::count('assets', 'customer_id', $record->id),
            ], unique: ['code' => 'customers']),
            'contracts' => [
                'model' => Contract::class,
                'permission' => 'contracts',
                'search' => ['contract_number', 'customer.name', 'project.name'],
                'with' => ['customer', 'project'],
                'filters' => ['customer_id' => 'int', 'project_id' => 'int'],
                'sortable' => ['contract_number', 'start_date', 'end_date', 'created_at'],
                'defaultSort' => 'contract_number',
                'references' => [
                    'assets' => fn (Contract $record) => ReferenceGuard::count('assets', 'contract_id', $record->id),
                ],
                'rules' => fn (Request $request, ?Model $record) => [
                    'contract_number' => ['required', 'string', 'max:255', Rule::unique('contracts', 'contract_number')->ignore($record)],
                    'customer_id' => ['required', 'integer', 'exists:customers,id'],
                    'project_id' => ['nullable', 'integer', 'exists:projects,id'],
                    'start_date' => ['nullable', 'date'],
                    'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
                    'description' => ['nullable', 'string'],
                    'status' => ['required', Rule::in(['active', 'inactive'])],
                ],
            ],
            'product-types' => [
                'model' => ProductType::class,
                'permission' => 'products',
                'search' => ['name', 'product_number', 'manufacturer.name', 'category.name'],
                'with' => ['category', 'subcategory', 'manufacturer', 'equipmentModel'],
                'filters' => [
                    'category_id' => 'int',
                    'subcategory_id' => 'int',
                    'manufacturer_id' => 'int',
                    'model_id' => 'int',
                ],
                'references' => [
                    'assets' => fn (ProductType $record) => ReferenceGuard::count('assets', 'product_type_id', $record->id),
                ],
                'rules' => fn () => [
                    'name' => ['required', 'string', 'max:255'],
                    'category_id' => ['required', 'integer', 'exists:categories,id'],
                    'subcategory_id' => ['required', 'integer', 'exists:subcategories,id'],
                    'manufacturer_id' => ['required', 'integer', 'exists:manufacturers,id'],
                    'model_id' => ['required', 'integer', 'exists:models,id'],
                    'description' => ['nullable', 'string'],
                    'status' => ['required', Rule::in(['active', 'inactive'])],
                ],
                'prepare' => function (array $data): array {
                    $subcategory = Subcategory::query()->find($data['subcategory_id']);
                    $model = EquipmentModel::query()->find($data['model_id']);

                    if (! $subcategory || $subcategory->category_id !== (int) $data['category_id']) {
                        throw ValidationException::withMessages([
                            'subcategory_id' => 'Choose a subcategory from the selected category.',
                        ]);
                    }
                    if (! $model || $model->manufacturer_id !== (int) $data['manufacturer_id']) {
                        throw ValidationException::withMessages([
                            'model_id' => 'Choose a model from the selected manufacturer.',
                        ]);
                    }

                    return $data;
                },
                'creating' => function (array $data): array {
                    $data['product_number'] = app(IdentifierService::class)->nextProductNumber();

                    return $data;
                },
            ],
            'asset-statuses' => [
                'model' => AssetStatus::class,
                'permission' => 'assets',
                'search' => ['name', 'slug'],
                'with' => [],
                'filters' => [],
                'softDeletes' => false,
                'activeColumn' => 'is_active',
                'sortable' => ['sort_order', 'name', 'created_at'],
                'defaultSort' => 'sort_order',
                'references' => [
                    'assets' => fn (AssetStatus $record) => ReferenceGuard::count('assets', 'asset_status_id', $record->id),
                ],
                'rules' => fn () => [
                    'name' => ['required', 'string', 'max:255'],
                    'description' => ['nullable', 'string'],
                    'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
                    'is_active' => ['required', 'boolean'],
                ],
                'creating' => function (array $data): array {
                    $base = Str::slug($data['name']) ?: 'status';
                    $slug = $base;
                    $suffix = 2;
                    while (AssetStatus::query()->where('slug', $slug)->exists()) {
                        $slug = $base.'-'.$suffix;
                        $suffix++;
                    }
                    $data['slug'] = $slug;
                    $data['is_system'] = false;
                    $data['sort_order'] = $data['sort_order'] ?? 100;

                    return $data;
                },
                'updating' => function (array $data, Model $record): array {
                    unset($data['slug'], $data['is_system']);
                    if ($record->is_system && ! $data['is_active']) {
                        throw ValidationException::withMessages([
                            'is_active' => 'Built-in statuses stay active. Add a custom status if you need another value.',
                        ]);
                    }

                    return $data;
                },
                'deleting' => function (Model $record): void {
                    if ($record->is_system) {
                        throw ValidationException::withMessages([
                            'record' => 'Built-in statuses cannot be deleted.',
                        ]);
                    }
                },
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $rules
     * @param  array<string, callable>  $references
     * @param  array<string, string>  $unique
     * @return array<string, mixed>
     */
    private static function simple(string $model, string $permission, array $search, array $rules, array $references, array $unique = []): array
    {
        return [
            'model' => $model,
            'permission' => $permission,
            'search' => $search,
            'with' => [],
            'filters' => [],
            'references' => $references,
            'rules' => function (Request $request, ?Model $record) use ($rules, $unique) {
                $resolved = $rules;

                foreach ($unique as $field => $table) {
                    $resolved[$field][] = Rule::unique($table, $field)->ignore($record);
                }

                return $resolved;
            },
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function get(string $key): array
    {
        $definitions = self::all();

        if (! isset($definitions[$key])) {
            abort(404);
        }

        return $definitions[$key];
    }
}
