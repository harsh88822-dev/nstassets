<?php

namespace App\Catalog;

use App\Models\AssetStatus;
use App\Models\Category;
use App\Models\Contract;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\EndCustomer;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CatalogRegistry
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            'projects' => [
                'model' => Project::class,
                'permission' => 'projects',
                'search' => ['name', 'code'],
                'with' => [],
                'filters' => [],
                'references' => [
                    'contracts' => fn (Project $record) => ReferenceGuard::count('contracts', 'project_id', $record->id),
                    'assets' => fn (Project $record) => ReferenceGuard::count('assets', 'project_id', $record->id),
                    'SAAS subscriptions' => fn (Project $record) => ReferenceGuard::count('saas_subscriptions', 'project_id', $record->id),
                    'customer POs' => fn (Project $record) => ReferenceGuard::count('customer_pos', 'project_id', $record->id),
                    'user access' => fn (Project $record) => ReferenceGuard::count('user_projects', 'project_id', $record->id, false),
                ],
                'rules' => fn (Request $request, ?Model $record) => [
                    'name' => ['required', 'string', 'max:255'],
                    'code' => ['nullable', 'string', 'max:255', Rule::unique('projects', 'code')->whereNull('deleted_at')->ignore($record)],
                    'description' => ['nullable', 'string'],
                    'status' => ['required', Rule::in(['active', 'inactive'])],
                ],
                'prepare' => function (array $data, ?Model $record): array {
                    $code = trim((string) ($data['code'] ?? ''));
                    if ($code === '' && $record) {
                        $code = (string) $record->getAttribute('code');
                    }
                    if ($code === '') {
                        $next = 1;
                        do {
                            $code = 'PRJ-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
                            $next++;
                        } while (Project::query()->withoutGlobalScopes()->where('code', $code)->exists());
                    }
                    $data['code'] = $code;
                    $data['name'] = trim((string) $data['name']);

                    return $data;
                },
            ],
            'categories' => self::simple(Category::class, 'categories', ['name'], [
                'name' => ['required', 'string', 'max:255'],
                'description' => ['nullable', 'string'],
                'status' => ['required', Rule::in(['active', 'inactive'])],
            ], [
                'subcategories' => fn (Category $record) => ReferenceGuard::count('subcategories', 'category_id', $record->id),
                'products' => fn (Category $record) => ReferenceGuard::count('product_types', 'category_id', $record->id),
                'assets' => fn (Category $record) => ReferenceGuard::count('assets', 'category_id', $record->id),
                'SAAS subscriptions' => fn (Category $record) => ReferenceGuard::count('saas_subscriptions', 'category_id', $record->id),
                'customer PO lines' => fn (Category $record) => ReferenceGuard::countLiveCustomerPoLines('category_id', $record->id),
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
                    'customer PO lines' => fn (Subcategory $record) => ReferenceGuard::countLiveCustomerPoLines('subcategory_id', $record->id),
                ],
                'rules' => fn (Request $request, ?Model $record) => [
                    'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->whereNull('deleted_at')],
                    'name' => ['required', 'string', 'max:255', Rule::unique('subcategories', 'name')->where('category_id', $request->integer('category_id'))->whereNull('deleted_at')->ignore($record)],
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
                    'manufacturer_id' => ['required', 'integer', Rule::exists('manufacturers', 'id')->whereNull('deleted_at')],
                    'name' => ['required', 'string', 'max:255', Rule::unique('models', 'name')->where('manufacturer_id', $request->integer('manufacturer_id'))->whereNull('deleted_at')->ignore($record)],
                    'description' => ['nullable', 'string'],
                    'status' => ['required', Rule::in(['active', 'inactive'])],
                ],
            ],
            'locations' => [
                'model' => Location::class,
                'permission' => 'locations',
                'search' => ['name', 'state', 'city', 'address', 'code'],
                'with' => [],
                'filters' => ['state' => 'string', 'city' => 'string'],
                'references' => [
                    'child locations' => fn (Location $record) => ReferenceGuard::count('locations', 'parent_id', $record->id),
                    'assets' => fn (Location $record) => ReferenceGuard::count('assets', 'location_id', $record->id),
                    'spare bindings' => fn (Location $record) => ReferenceGuard::count('po_spare_bindings', 'origin_location_id', $record->id, false),
                    'SAAS subscriptions' => fn (Location $record) => ReferenceGuard::count('saas_subscriptions', 'location_id', $record->id),
                    'movements' => fn (Location $record) => ReferenceGuard::count('asset_movements', 'from_location_id', $record->id, false)
                        + ReferenceGuard::count('asset_movements', 'to_location_id', $record->id, false),
                    'user access' => fn (Location $record) => ReferenceGuard::count('user_locations', 'location_id', $record->id, false),
                ],
                'rules' => fn (Request $request, ?Model $record) => [
                    'name' => ['nullable', 'string', 'max:255'],
                    'state' => ['nullable', 'string', 'max:255'],
                    'city' => ['nullable', 'string', 'max:255'],
                    'address' => ['nullable', 'string'],
                    'status' => ['required', Rule::in(['active', 'inactive'])],
                ],
                'prepare' => function (array $data, ?Model $record): array {
                    $data['state'] = self::nullableTrim($data['state'] ?? null);
                    $data['city'] = self::nullableTrim($data['city'] ?? null);
                    $data['address'] = self::nullableTrim($data['address'] ?? null);
                    if ($data['state'] === null && $data['city'] === null && $data['address'] === null) {
                        throw ValidationException::withMessages([
                            'city' => 'Enter a state, city, or address.',
                        ]);
                    }
                    $existingName = trim((string) ($record?->getAttribute('name') ?? ''));
                    $existingFull = $record
                        ? Location::labelFromParts($record->getAttribute('address'), $record->getAttribute('city'), $record->getAttribute('state'))
                        : '';
                    if ($existingName !== '' && ($existingFull === '' || strcasecmp($existingName, $existingFull) !== 0)) {
                        $data['name'] = $existingName;
                    } else {
                        $data['name'] = Location::shortLabel($data['address'], $data['city'], $data['state']);
                    }
                    $data['type'] = $record?->type ?: 'site';
                    $data['parent_id'] = $record?->parent_id;

                    return $data;
                },
            ],
            'customers' => self::party(Customer::class, 'customers', 'customers', [
                'contracts' => fn (Customer $record) => ReferenceGuard::count('contracts', 'customer_id', $record->id),
                'customer POs' => fn (Customer $record) => ReferenceGuard::count('customer_pos', 'customer_id', $record->id),
            ]),
            'end-customers' => self::party(EndCustomer::class, 'end-customers', 'end_customers', [
                'assets' => fn (EndCustomer $record) => ReferenceGuard::count('assets', 'customer_id', $record->id),
                'SAAS subscriptions' => fn (EndCustomer $record) => ReferenceGuard::count('saas_subscriptions', 'customer_id', $record->id),
                'customer POs' => fn (EndCustomer $record) => ReferenceGuard::count('customer_pos', 'end_customer_id', $record->id),
            ]),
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
                    'SAAS subscriptions' => fn (Contract $record) => ReferenceGuard::count('saas_subscriptions', 'contract_id', $record->id),
                ],
                'rules' => fn (Request $request, ?Model $record) => [
                    'contract_number' => ['required', 'string', 'max:255', Rule::unique('contracts', 'contract_number')->whereNull('deleted_at')->ignore($record)],
                    'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->whereNull('deleted_at')],
                    'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->whereNull('deleted_at')],
                    'start_date' => ['nullable', 'date'],
                    'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
                    'description' => ['nullable', 'string'],
                    'status' => ['required', Rule::in(['active', 'inactive'])],
                ],
            ],
            'product-types' => [
                'model' => ProductType::class,
                'permission' => 'products',
                'search' => ['name', 'product_number', 'manufacturer.name', 'category.name', 'equipmentModel.name'],
                'with' => ['category', 'subcategory', 'manufacturer', 'equipmentModel'],
                'filters' => [
                    'category_id' => 'int',
                    'subcategory_id' => 'int',
                    'manufacturer_id' => 'int',
                    'model_id' => 'int',
                ],
                'references' => [
                    'assets' => fn (ProductType $record) => ReferenceGuard::count('assets', 'product_type_id', $record->id),
                    'SAAS subscriptions' => fn (ProductType $record) => ReferenceGuard::count('saas_subscriptions', 'product_type_id', $record->id),
                    'customer PO lines' => fn (ProductType $record) => ReferenceGuard::countLiveCustomerPoLines('product_type_id', $record->id),
                ],
                'rules' => fn (Request $request, ?Model $record) => [
                    'name' => [$record ? 'required' : 'nullable', 'string', 'max:255'],
                    'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->whereNull('deleted_at')],
                    'subcategory_id' => ['required', 'integer', Rule::exists('subcategories', 'id')->whereNull('deleted_at')],
                    'manufacturer_id' => ['required', 'integer', Rule::exists('manufacturers', 'id')->whereNull('deleted_at')],
                    'model' => ['required_without:model_id', 'nullable', 'string', 'max:255'],
                    'model_id' => ['required_without:model', 'nullable', 'integer', Rule::exists('models', 'id')->whereNull('deleted_at')],
                    'description' => ['nullable', 'string'],
                    'status' => ['required', Rule::in(['active', 'inactive'])],
                ],
                'prepare' => function (array $data, ?Model $record): array {
                    $subcategory = Subcategory::query()->find($data['subcategory_id']);

                    if (! $subcategory || $subcategory->category_id !== (int) $data['category_id']) {
                        throw ValidationException::withMessages([
                            'subcategory_id' => 'Choose a subcategory from the selected category.',
                        ]);
                    }

                    $model = self::resolveProductModel($data, $record instanceof ProductType ? $record : null);
                    $taken = ProductType::query()
                        ->where('manufacturer_id', $data['manufacturer_id'])
                        ->where('model_id', $model->id)
                        ->when($record, fn ($query) => $query->whereKeyNot($record->getKey()))
                        ->exists();
                    if ($taken) {
                        throw ValidationException::withMessages([
                            'model' => 'This brand and model already belong to another product.',
                        ]);
                    }

                    $data['model_id'] = $model->id;
                    unset($data['model']);

                    $name = trim((string) ($data['name'] ?? ''));
                    if ($name === '') {
                        $data['name'] = $record instanceof ProductType ? $record->name : $model->name;
                    } else {
                        $data['name'] = $name;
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

                    return $data;
                },
            ],
            'currencies' => [
                'model' => Currency::class,
                'permission' => 'settings',
                'search' => ['code', 'name', 'symbol'],
                'with' => [],
                'filters' => [],
                'defaultSort' => 'code',
                'references' => [],
                'rules' => fn (Request $request, ?Model $record) => [
                    'code' => ['required', 'string', 'max:8', Rule::unique('currencies', 'code')->whereNull('deleted_at')->ignore($record)],
                    'name' => ['required', 'string', 'max:255'],
                    'symbol' => ['required', 'string', 'max:8'],
                    'is_default' => ['required', 'boolean'],
                    'status' => ['required', Rule::in(['active', 'inactive'])],
                ],
                'prepare' => function (array $data, ?Model $record): array {
                    $data['code'] = strtoupper(trim((string) $data['code']));
                    $data['symbol'] = trim((string) $data['symbol']);

                    return self::prepareDefault($data, $record, Currency::class, 'currency');
                },
                'creating' => function (array $data): array {
                    self::claimDefault(Currency::class, (bool) $data['is_default']);
                    if ($data['is_default']) {
                        self::rememberCurrency($data['code']);
                    }

                    return $data;
                },
                'updating' => function (array $data, Model $record): array {
                    self::claimDefault(Currency::class, (bool) $data['is_default'], $record->getKey());
                    if ($data['is_default']) {
                        self::rememberCurrency($data['code']);
                    }

                    return $data;
                },
                'deleting' => function (Model $record): void {
                    self::guardDefaultDelete($record, 'currency');
                },
            ],
        ];
    }

    /**
     * @param  class-string<Model>  $model
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function prepareDefault(array $data, ?Model $record, string $model, string $label): array
    {
        $data['is_default'] = (bool) $data['is_default'];
        $hasDefault = $model::query()->where('is_default', true)->when($record, fn ($query) => $query->whereKeyNot($record->getKey()))->exists();

        if (! $hasDefault) {
            $data['is_default'] = true;
            $data['status'] = 'active';
        }

        if ($record?->is_default && (! $data['is_default'] || $data['status'] !== 'active')) {
            throw ValidationException::withMessages([
                'is_default' => 'Choose another '.$label.' as the default before changing this one.',
            ]);
        }

        if ($data['is_default'] && $data['status'] !== 'active') {
            throw ValidationException::withMessages([
                'status' => 'The default '.$label.' must stay active.',
            ]);
        }

        return $data;
    }

    /**
     * @param  class-string<Model>  $model
     */
    private static function claimDefault(string $model, bool $isDefault, mixed $ignoreId = null): void
    {
        if (! $isDefault) {
            return;
        }

        $model::query()->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))->update(['is_default' => false]);
    }

    private static function guardDefaultDelete(Model $record, string $label): void
    {
        if ($record->is_default) {
            throw ValidationException::withMessages([
                'record' => 'Choose another '.$label.' as the default before deleting this one.',
            ]);
        }
    }

    private static function rememberCurrency(string $code): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => 'currency'],
            ['value' => json_encode($code), 'updated_at' => now(), 'created_at' => now()],
        );
    }

    /**
     * @param  class-string<Model>  $model
     * @param  array<string, callable>  $references
     * @return array<string, mixed>
     */
    private static function party(string $model, string $permission, string $table, array $references): array
    {
        return [
            'model' => $model,
            'permission' => $permission,
            'search' => ['name', 'email', 'billing_address', 'billing_state', 'billing_city', 'shipping_address', 'shipping_state', 'shipping_city'],
            'with' => [],
            'filters' => [],
            'references' => $references,
            'rules' => function (Request $request, ?Model $record) use ($table) {
                return [
                    'name' => ['required', 'string', 'max:255'],
                    'code' => ['nullable', 'string', 'max:255', Rule::unique($table, 'code')->whereNull('deleted_at')->ignore($record)],
                    'contact_person' => ['nullable', 'string', 'max:255'],
                    'email' => ['nullable', 'email', 'max:255'],
                    'phone' => ['nullable', 'string', 'max:40'],
                    'billing_address' => ['nullable', 'string'],
                    'billing_state' => ['nullable', 'required_with:billing_city', 'string', 'max:255'],
                    'billing_city' => ['nullable', 'string', 'max:255'],
                    'shipping_address' => ['nullable', 'string'],
                    'shipping_state' => ['nullable', 'required_with:shipping_city', 'string', 'max:255'],
                    'shipping_city' => ['nullable', 'string', 'max:255'],
                    'status' => ['required', Rule::in(['active', 'inactive'])],
                ];
            },
            'prepare' => function (array $data, ?Model $record) use ($model): array {
                return self::prepareParty($data, $record, $model);
            },
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  class-string<Model>  $model
     * @return array<string, mixed>
     */
    private static function nullableTrim(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  class-string<Model>  $model
     * @return array<string, mixed>
     */
    private static function prepareParty(array $data, ?Model $record, string $model): array
    {
        $code = trim((string) ($data['code'] ?? ''));
        if ($code === '' && $record) {
            $code = (string) $record->getAttribute('code');
        }
        if ($code === '') {
            $prefix = $model === Customer::class ? 'CUS' : 'ECU';
            $next = 1;
            do {
                $code = $prefix.'-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
                $next++;
            } while ($model::query()->withoutGlobalScopes()->where('code', $code)->exists());
        }
        $data['code'] = $code;

        return $data;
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
                    $resolved[$field][] = Rule::unique($table, $field)->whereNull('deleted_at')->ignore($record);
                }

                return $resolved;
            },
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function resolveProductModel(array $data, ?ProductType $record): EquipmentModel
    {
        $manufacturerId = (int) $data['manufacturer_id'];
        $name = trim((string) ($data['model'] ?? ''));

        if ($name === '' && ! empty($data['model_id'])) {
            $model = EquipmentModel::query()->find($data['model_id']);
            if (! $model || (int) $model->manufacturer_id !== $manufacturerId) {
                throw ValidationException::withMessages([
                    'model_id' => 'Choose a model from the selected manufacturer.',
                ]);
            }

            return $model;
        }

        if ($name === '') {
            throw ValidationException::withMessages([
                'model' => 'Enter the model.',
            ]);
        }

        $model = self::findProductModel($manufacturerId, $name);

        if (! $model) {
            $model = self::findProductModel($manufacturerId, $name, true);
            $model?->restore();
        }

        if (! $model) {
            try {
                $model = EquipmentModel::query()->create([
                    'manufacturer_id' => $manufacturerId,
                    'name' => $name,
                    'status' => $data['status'] ?? 'active',
                ]);
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                $model = self::findProductModel($manufacturerId, $name, false, true);
                if ($model?->trashed()) {
                    $model->restore();
                }
                if (! $model) {
                    throw ValidationException::withMessages([
                        'model' => 'This brand and model already belong to another product.',
                    ]);
                }
            }
        } elseif (($data['status'] ?? 'active') === 'active' && $model->status !== 'active') {
            $model->status = 'active';
            $model->save();
        }

        if ($record && (int) $record->model_id !== (int) $model->id) {
            $previous = EquipmentModel::query()->find($record->model_id);
            $stillUsed = ProductType::query()
                ->where('model_id', $record->model_id)
                ->whereKeyNot($record->id)
                ->exists();
            if ($previous && ! $stillUsed && $previous->name !== $name) {
                $previous->status = 'inactive';
                $previous->save();
            }
        }

        return $model;
    }

    private static function findProductModel(int $manufacturerId, string $name, bool $trashedOnly = false, bool $withTrashed = false): ?EquipmentModel
    {
        $query = EquipmentModel::query()->where('manufacturer_id', $manufacturerId);
        if ($trashedOnly) {
            $query = EquipmentModel::onlyTrashed()->where('manufacturer_id', $manufacturerId);
        } elseif ($withTrashed) {
            $query = EquipmentModel::withTrashed()->where('manufacturer_id', $manufacturerId);
        }

        $exact = (clone $query)->where('name', $name)->first();
        if ($exact) {
            return $exact;
        }

        return $query->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();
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
