<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportService
{
    public function __construct(private readonly PoReconciliationService $reconciliation) {}

    /**
     * @return list<array{key: string, title: string, description: string, kind: string}>
     */
    public function catalog(): array
    {
        return [
            [
                'key' => 'po-reconciliation',
                'title' => 'PO reconciliation',
                'description' => 'PO quantity against received, missing, and additional quantities, with customer and NST ownership.',
                'kind' => 'rows',
            ],
            [
                'key' => 'inventory',
                'title' => 'Overall inventory',
                'description' => 'Every unit with full stored details, plus status and warranty totals.',
                'kind' => 'rows',
            ],
            [
                'key' => 'by-project',
                'title' => 'Project-wise',
                'description' => 'Every unit with full details, ordered by project.',
                'kind' => 'rows',
            ],
            [
                'key' => 'product-stock',
                'title' => 'Product stock hierarchy',
                'description' => 'Category → brand → model → product, with every serial and full unit details.',
                'kind' => 'rows',
            ],
            [
                'key' => 'by-product',
                'title' => 'Product-wise',
                'description' => 'Counts or full serial list by product type.',
                'kind' => 'rows',
            ],
            [
                'key' => 'by-model',
                'title' => 'Model-wise',
                'description' => 'Counts or full serial list by model.',
                'kind' => 'rows',
            ],
            [
                'key' => 'by-brand',
                'title' => 'Brand-wise',
                'description' => 'Counts or full serial list by brand.',
                'kind' => 'rows',
            ],
            [
                'key' => 'by-category',
                'title' => 'Category-wise',
                'description' => 'Counts or full serial list by category.',
                'kind' => 'rows',
            ],
            [
                'key' => 'by-location',
                'title' => 'Location-wise',
                'description' => 'Every unit with full details, ordered by location.',
                'kind' => 'rows',
            ],
            [
                'key' => 'by-status',
                'title' => 'Status-wise',
                'description' => 'Every unit with full details, ordered by status.',
                'kind' => 'rows',
            ],
            [
                'key' => 'by-customer',
                'title' => 'End customer-wise',
                'description' => 'Every unit with full details, ordered by end customer.',
                'kind' => 'rows',
            ],
            [
                'key' => 'warranty',
                'title' => 'Warranty and expiry',
                'description' => 'Full unit records with warranty status and days remaining.',
                'kind' => 'rows',
            ],
            [
                'key' => 'assignments',
                'title' => 'Assignments',
                'description' => 'Every unit with full details, ordered by assignee.',
                'kind' => 'rows',
            ],
            [
                'key' => 'register',
                'title' => 'Asset register',
                'description' => 'Complete stored fields for every unit.',
                'kind' => 'rows',
            ],
            [
                'key' => 'exceptions',
                'title' => 'Data exceptions',
                'description' => 'Incomplete or overridden unit records with full details.',
                'kind' => 'rows',
            ],
        ];
    }

    /**
     * @return array{columns: list<array{key: string, label: string}>, rows: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    private function poReconciliation(Request $request, User $actor): array
    {
        $filters = $this->filters($request);
        $rows = $this->reconciliation->reportRows($actor, $filters);
        $summary = $this->reconciliation->dashboard($actor, $filters);

        return [
            'columns' => [
                ['key' => 'project', 'label' => 'Project'],
                ['key' => 'po_number', 'label' => 'PO number'],
                ['key' => 'customer', 'label' => 'Customer'],
                ['key' => 'item_name', 'label' => 'Item'],
                ['key' => 'category', 'label' => 'Category'],
                ['key' => 'subcategory', 'label' => 'Subcategory'],
                ['key' => 'make', 'label' => 'Make'],
                ['key' => 'model', 'label' => 'Model'],
                ['key' => 'po_qty', 'label' => 'PO quantity'],
                ['key' => 'received_qty', 'label' => 'Received'],
                ['key' => 'bound_spare_qty', 'label' => 'Spare used'],
                ['key' => 'missing_qty', 'label' => 'Missing'],
                ['key' => 'additional_qty', 'label' => 'Additional'],
                ['key' => 'ownership', 'label' => 'Ownership'],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'remarks', 'label' => 'Remarks'],
            ],
            'rows' => $rows,
            'summary' => [
                'po_qty' => $summary['po_qty'],
                'received_qty' => $summary['received_qty'],
                'bound_spare_qty' => $summary['bound_spare_qty'],
                'missing_qty' => $summary['missing_qty'],
                'additional_qty' => $summary['additional_qty'],
                'customer_owned' => $summary['customer_owned'],
                'nst_owned' => $summary['nst_owned'],
            ],
        ];
    }

    /**
     * @return array{meta: array<string, mixed>, columns: list<array{key: string, label: string}>, rows: list<array<string, mixed>>, summary?: array<string, mixed>}
     */
    public function run(string $type, Request $request, User $actor, bool $forExport = false): array
    {
        $definition = $this->definition($type);
        $filters = $this->filters($request);
        $base = $this->baseQuery($actor, $filters);

        $defaultView = $type === 'product-stock' ? 'units' : 'summary';
        $view = ($filters['view'] ?? $defaultView) === 'units' ? 'units' : 'summary';

        $result = match ($type) {
            'po-reconciliation' => $this->poReconciliation($request, $actor),
            'inventory' => $this->inventory($base, $request, $forExport),
            'product-stock' => $view === 'summary'
                ? $this->productStock($base)
                : $this->unitReport($base, $request, $forExport, [
                    'categories.name',
                    'subcategories.name',
                    'manufacturers.name',
                    'models.name',
                    'product_types.name',
                    'assets.serial_number',
                    'assets.asset_code',
                ], [
                    'categories' => ['categories.id', '=', 'assets.category_id'],
                    'subcategories' => ['subcategories.id', '=', 'assets.subcategory_id'],
                    'manufacturers' => ['manufacturers.id', '=', 'assets.manufacturer_id'],
                    'models' => ['models.id', '=', 'assets.model_id'],
                    'product_types' => ['product_types.id', '=', 'assets.product_type_id'],
                ]),
            'by-project' => $this->dimensionReport(
                $base,
                $request,
                $forExport,
                $view,
                'projects',
                'assets.project_id',
                'projects.name',
                'Project',
                'project_id',
                ['projects' => ['projects.id', '=', 'assets.project_id']],
                ['projects.name', 'assets.asset_code'],
            ),
            'by-product' => $this->dimensionReport(
                $base,
                $request,
                $forExport,
                $view,
                'product_types',
                'assets.product_type_id',
                'product_types.name',
                'Product type',
                'product_type_id',
                ['product_types' => ['product_types.id', '=', 'assets.product_type_id']],
                ['product_types.name', 'assets.asset_code'],
            ),
            'by-model' => $this->dimensionReport(
                $base,
                $request,
                $forExport,
                $view,
                'models',
                'assets.model_id',
                'models.name',
                'Model',
                'model_id',
                ['models' => ['models.id', '=', 'assets.model_id']],
                ['models.name', 'assets.asset_code'],
            ),
            'by-brand' => $this->dimensionReport(
                $base,
                $request,
                $forExport,
                $view,
                'manufacturers',
                'assets.manufacturer_id',
                'manufacturers.name',
                'Brand',
                'manufacturer_id',
                ['manufacturers' => ['manufacturers.id', '=', 'assets.manufacturer_id']],
                ['manufacturers.name', 'assets.asset_code'],
            ),
            'by-category' => $this->dimensionReport(
                $base,
                $request,
                $forExport,
                $view,
                'categories',
                'assets.category_id',
                'categories.name',
                'Category',
                'category_id',
                ['categories' => ['categories.id', '=', 'assets.category_id']],
                ['categories.name', 'assets.asset_code'],
            ),
            'by-location' => $this->dimensionReport(
                $base,
                $request,
                $forExport,
                $view,
                'locations',
                'assets.location_id',
                'locations.name',
                'Location',
                'location_id',
                ['locations' => ['locations.id', '=', 'assets.location_id']],
                ['locations.name', 'assets.asset_code'],
            ),
            'by-status' => $this->dimensionReport(
                $base,
                $request,
                $forExport,
                $view,
                'asset_statuses',
                'assets.asset_status_id',
                'asset_statuses.name',
                'Status',
                'asset_status_id',
                ['asset_statuses' => ['asset_statuses.id', '=', 'assets.asset_status_id']],
                ['asset_statuses.name', 'assets.asset_code'],
            ),
            'by-customer' => $this->dimensionReport(
                $base,
                $request,
                $forExport,
                $view,
                'end_customers',
                'assets.customer_id',
                'end_customers.name',
                'End customer',
                'customer_id',
                ['end_customers' => ['end_customers.id', '=', 'assets.customer_id']],
                ['end_customers.name', 'assets.asset_code'],
            ),
            'warranty' => $this->warranty($base, $filters, $request, $forExport),
            'assignments' => $this->dimensionReport(
                $base,
                $request,
                $forExport,
                $view,
                'users',
                'assets.assigned_to',
                'users.name',
                'Assigned to',
                'assigned_to',
                ['users' => ['users.id', '=', 'assets.assigned_to']],
                ['users.name', 'assets.asset_code'],
            ),
            'register' => $this->unitReport($base, $request, $forExport, ['assets.id']),
            'exceptions' => $this->exceptions($base, $filters, $request, $forExport),
            default => throw ValidationException::withMessages([
                'type' => 'Unknown report.',
            ]),
        };

        return $result + ['meta' => [
            'key' => $definition['key'],
            'title' => $definition['title'],
            'description' => $definition['description'],
            'kind' => $definition['kind'],
            'view' => in_array($type, ['po-reconciliation', 'inventory', 'register', 'warranty', 'exceptions'], true) ? null : $view,
            'filters' => $filters,
            'generated_at' => now()->toIso8601String(),
        ]];
    }

    public function export(string $type, Request $request, User $actor): StreamedResponse
    {
        $result = $this->run($type, $request, $actor, true);
        $filename = 'nst-'.$type.'-'.now()->format('Ymd-His').'.csv';
        $columns = $result['columns'];
        $rows = $result['rows'];

        return response()->streamDownload(function () use ($columns, $rows): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, array_map(fn (array $column): string => $column['label'], $columns));
            foreach ($rows as $row) {
                fputcsv($handle, array_map(
                    fn (array $column): string => $this->csvValue($row[$column['key']] ?? null),
                    $columns,
                ));
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array{key: string, title: string, description: string, kind: string}
     */
    private function definition(string $type): array
    {
        foreach ($this->catalog() as $item) {
            if ($item['key'] === $type) {
                return $item;
            }
        }

        throw ValidationException::withMessages([
            'type' => 'Unknown report.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'customer_id' => ['nullable', 'integer', 'exists:end_customers,id'],
            'manufacturer_id' => ['nullable', 'integer', 'exists:manufacturers,id'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'subcategory_id' => ['nullable', 'integer', 'exists:subcategories,id'],
            'model_id' => ['nullable', 'integer', 'exists:models,id'],
            'product_type_id' => ['nullable', 'integer', 'exists:product_types,id'],
            'asset_status_id' => ['nullable', 'integer', 'exists:asset_statuses,id'],
            'view' => ['nullable', 'in:summary,units'],
            'warranty' => ['nullable', 'in:attention,expired,expiring,active,none'],
            'days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'exception' => ['nullable', 'in:missing_warranty,missing_purchase,missing_customer,serial_override'],
            'customer_po_id' => ['nullable', 'integer', 'exists:customer_pos,id'],
            'party_id' => ['nullable', 'integer', 'exists:customers,id'],
            'ownership' => ['nullable', 'in:customer,nst,missing'],
            'reconciliation_status' => ['nullable', 'in:pending,partially_received,fully_received,over_received,reconciled'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        return array_filter($validated, fn ($value) => $value !== null && $value !== '');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Asset>
     */
    private function baseQuery(User $actor, array $filters): Builder
    {
        $query = Asset::query()->visibleTo($actor);

        foreach ([
            'project_id',
            'location_id',
            'customer_id',
            'manufacturer_id',
            'category_id',
            'subcategory_id',
            'model_id',
            'product_type_id',
            'asset_status_id',
        ] as $field) {
            if (isset($filters[$field])) {
                $query->where("assets.{$field}", (int) $filters[$field]);
            }
        }

        return $query;
    }

    /**
     * @return list<string>
     */
    private function assetRelations(): array
    {
        return [
            'productType:id,name,product_number',
            'manufacturer:id,name',
            'equipmentModel:id,name',
            'category:id,name',
            'subcategory:id,name',
            'project:id,name,code',
            'location:id,name',
            'customer:id,name',
            'contract:id,contract_number',
            'assetStatus:id,name',
            'assignedUser:id,name',
        ];
    }

    /**
     * @param  list<array{key: string, label: string}>  $extra
     * @return list<array{key: string, label: string}>
     */
    private function fullColumns(array $extra = []): array
    {
        return array_merge($extra, [
            ['key' => 'asset_code', 'label' => 'Asset ID'],
            ['key' => 'serial_number', 'label' => 'Serial number'],
            ['key' => 'original_serial_number', 'label' => 'Original serial'],
            ['key' => 'rma_date', 'label' => 'RMA date'],
            ['key' => 'product', 'label' => 'Product'],
            ['key' => 'category', 'label' => 'Category'],
            ['key' => 'subcategory', 'label' => 'Subcategory'],
            ['key' => 'brand', 'label' => 'Brand'],
            ['key' => 'model', 'label' => 'Model'],
            ['key' => 'project', 'label' => 'Project'],
            ['key' => 'location', 'label' => 'Location'],
            ['key' => 'customer', 'label' => 'End customer'],
            ['key' => 'contract', 'label' => 'Contract number'],
            ['key' => 'status', 'label' => 'Status'],
            ['key' => 'assignee', 'label' => 'Assigned to'],
            ['key' => 'warranty_start', 'label' => 'Warranty start'],
            ['key' => 'warranty_end', 'label' => 'Warranty end'],
            ['key' => 'warranty_status', 'label' => 'Warranty status'],
            ['key' => 'purchase_date', 'label' => 'Purchase date'],
            ['key' => 'installation_date', 'label' => 'Installation date'],
            ['key' => 'ip_address', 'label' => 'IP address'],
            ['key' => 'mac_address', 'label' => 'MAC address'],
            ['key' => 'hostname', 'label' => 'Hostname'],
            ['key' => 'description', 'label' => 'Description'],
            ['key' => 'remarks', 'label' => 'Remarks'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function fullRow(Asset $asset, array $extra = []): array
    {
        return array_merge($extra, [
            'asset_code' => $asset->asset_code,
            'qr_reference' => $asset->qr_reference,
            'serial_number' => $asset->serial_number,
            'original_serial_number' => $asset->original_serial_number,
            'rma_replaced' => $asset->rma_replaced ? 'yes' : 'no',
            'rma_count' => (int) $asset->rma_count,
            'rma_date' => \App\Support\DateFormat::date($asset->rma_date),
            'product' => $asset->productType?->name,
            'product_number' => $asset->productType?->product_number,
            'category' => $asset->category?->name,
            'subcategory' => $asset->subcategory?->name,
            'brand' => $asset->manufacturer?->name,
            'model' => $asset->equipmentModel?->name,
            'project' => $asset->project?->name,
            'project_code' => $asset->project?->code,
            'location' => $asset->location?->name,
            'customer' => $asset->customer?->name,
            'contract' => $asset->contract?->contract_number,
            'status' => $asset->assetStatus?->name,
            'assignee' => $asset->assignedUser?->name,
            'warranty_start' => \App\Support\DateFormat::date($asset->warranty_start),
            'warranty_end' => \App\Support\DateFormat::date($asset->warranty_end),
            'warranty_status' => $this->warrantyStatus($asset->warranty_end),
            'purchase_date' => \App\Support\DateFormat::date($asset->purchase_date),
            'purchase_cost' => $asset->purchase_cost,
            'installation_date' => \App\Support\DateFormat::date($asset->installation_date),
            'last_maintenance_date' => \App\Support\DateFormat::date($asset->last_maintenance_date),
            'ip_address' => $asset->ip_address,
            'mac_address' => $asset->mac_address,
            'hostname' => $asset->hostname,
            'network_type' => $asset->network_type,
            'rack_number' => $asset->rack_number,
            'cabinet_number' => $asset->cabinet_number,
            'port_number' => $asset->port_number,
            'device_configuration' => $asset->device_configuration,
            'description' => $asset->description,
            'remarks' => $asset->remarks,
            'serial_duplicate_override' => $asset->serial_duplicate_override ? 'yes' : 'no',
            'serial_override_reason' => $asset->serial_override_reason,
            'created_at' => \App\Support\DateFormat::dateTime($asset->created_at),
            'updated_at' => \App\Support\DateFormat::dateTime($asset->updated_at),
        ]);
    }

    /**
     * @param  Builder<Asset>  $base
     * @return array{columns: list<array{key: string, label: string}>, rows: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    private function inventory(Builder $base, Request $request, bool $forExport): array
    {
        $today = Carbon::now()->toDateString();
        $expiringUntil = Carbon::now()->addDays(90)->toDateString();
        $withWarranty = (clone $base)->whereNotNull('warranty_end');

        $result = $this->unitReport($base, $request, $forExport, ['assets.id']);
        $result['summary'] = array_merge($result['summary'], [
            'expired_warranty' => (clone $withWarranty)->whereDate('warranty_end', '<', $today)->count(),
            'expiring_90' => (clone $withWarranty)->whereBetween('warranty_end', [$today, $expiringUntil])->count(),
            'no_warranty' => (clone $base)->whereNull('warranty_end')->count(),
            'unassigned' => (clone $base)->whereNull('assigned_to')->count(),
            'no_customer' => (clone $base)->whereNull('customer_id')->count(),
        ]);

        return $result;
    }

    /**
     * @param  Builder<Asset>  $base
     * @return array{columns: list<array{key: string, label: string}>, rows: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    private function productStock(Builder $base): array
    {
        $rows = (clone $base)
            ->leftJoin('categories', 'categories.id', '=', 'assets.category_id')
            ->leftJoin('subcategories', 'subcategories.id', '=', 'assets.subcategory_id')
            ->leftJoin('manufacturers', 'manufacturers.id', '=', 'assets.manufacturer_id')
            ->leftJoin('models', 'models.id', '=', 'assets.model_id')
            ->leftJoin('product_types', 'product_types.id', '=', 'assets.product_type_id')
            ->select(
                'assets.category_id',
                DB::raw("coalesce(categories.name, 'Unassigned') as category"),
                'assets.subcategory_id',
                DB::raw("coalesce(subcategories.name, '—') as subcategory"),
                'assets.manufacturer_id',
                DB::raw("coalesce(manufacturers.name, '—') as brand"),
                'assets.model_id',
                DB::raw("coalesce(models.name, '—') as model"),
                'assets.product_type_id',
                DB::raw("coalesce(product_types.name, 'Unassigned') as product"),
                DB::raw('count(*) as units'),
            )
            ->groupBy(
                'assets.category_id',
                'categories.name',
                'assets.subcategory_id',
                'subcategories.name',
                'assets.manufacturer_id',
                'manufacturers.name',
                'assets.model_id',
                'models.name',
                'assets.product_type_id',
                'product_types.name',
            )
            ->orderBy('category')
            ->orderBy('subcategory')
            ->orderBy('brand')
            ->orderBy('model')
            ->orderBy('product')
            ->get()
            ->map(fn ($row): array => [
                'category_id' => $row->category_id,
                'category' => $row->category,
                'subcategory_id' => $row->subcategory_id,
                'subcategory' => $row->subcategory,
                'manufacturer_id' => $row->manufacturer_id,
                'brand' => $row->brand,
                'model_id' => $row->model_id,
                'model' => $row->model,
                'product_type_id' => $row->product_type_id,
                'product' => $row->product,
                'units' => (int) $row->units,
            ])
            ->values()
            ->all();

        return [
            'columns' => [
                ['key' => 'category', 'label' => 'Category'],
                ['key' => 'subcategory', 'label' => 'Subcategory'],
                ['key' => 'brand', 'label' => 'Brand'],
                ['key' => 'model', 'label' => 'Model'],
                ['key' => 'product', 'label' => 'Product type'],
                ['key' => 'units', 'label' => 'Units (serials)'],
            ],
            'rows' => $rows,
            'summary' => [
                'total_units' => (clone $base)->count(),
                'product_lines' => count($rows),
            ],
        ];
    }

    /**
     * @param  Builder<Asset>  $base
     * @param  array<string, array{0: string, 1: string, 2: string}>  $joins
     * @param  list<string>  $orderBy
     * @param  list<string>  $extraSelect
     * @param  list<array{key: string, label: string}>  $extraColumns
     * @return array{columns: list<array{key: string, label: string}>, rows: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    private function dimensionReport(
        Builder $base,
        Request $request,
        bool $forExport,
        string $view,
        string $table,
        string $foreignKey,
        string $labelColumn,
        string $labelHeader,
        string $filterKey,
        array $joins,
        array $orderBy,
        array $extraSelect = [],
        array $extraColumns = [],
    ): array {
        if ($view === 'units') {
            return $this->unitReport($base, $request, $forExport, $orderBy, $joins);
        }

        $groupExtras = array_map(
            fn (string $expression): string => str_contains($expression, ' as ')
                ? trim(explode(' as ', $expression)[0])
                : $expression,
            $extraSelect,
        );

        $query = (clone $base);
        foreach ($joins as $joinTable => $parts) {
            $query->leftJoin($joinTable, $parts[0], $parts[1], $parts[2]);
        }

        $rows = $query
            ->select(array_merge([
                DB::raw("{$foreignKey} as filter_id"),
                DB::raw("{$labelColumn} as label"),
                DB::raw('count(*) as units'),
            ], $extraSelect))
            ->groupBy(array_merge([$foreignKey, $labelColumn], $groupExtras))
            ->orderByDesc('units')
            ->orderBy('label')
            ->get()
            ->map(function ($row) use ($filterKey, $extraColumns): array {
                $mapped = [
                    'filter_key' => $filterKey,
                    'filter_id' => $row->filter_id,
                    'label' => $row->label ?: 'Unassigned',
                    'units' => (int) $row->units,
                ];
                foreach ($extraColumns as $column) {
                    $mapped[$column['key']] = $row->{$column['key']} ?? null;
                }

                return $mapped;
            })
            ->values()
            ->all();

        return [
            'columns' => array_merge(
                [['key' => 'label', 'label' => $labelHeader]],
                $extraColumns,
                [['key' => 'units', 'label' => 'Units (serials)']],
            ),
            'rows' => $rows,
            'summary' => [
                'total_units' => (clone $base)->count(),
                'groups' => count($rows),
            ],
        ];
    }

    /**
     * @param  Builder<Asset>  $base
     * @param  list<string>  $orderBy
     * @param  array<string, array{0: string, 1: string, 2: string}>  $joins
     * @return array{columns: list<array{key: string, label: string}>, rows: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    private function unitReport(Builder $base, Request $request, bool $forExport, array $orderBy, array $joins = []): array
    {
        $query = (clone $base)->with($this->assetRelations());

        foreach ($joins as $table => $parts) {
            $query->leftJoin($table, $parts[0], $parts[1], $parts[2]);
        }

        if ($joins !== []) {
            $query->select('assets.*');
        }

        foreach ($orderBy as $column) {
            $direction = $column === 'assets.id' ? 'desc' : 'asc';
            $query->orderByRaw("{$column} is null")->orderBy($column, $direction);
        }

        return $this->paginateUnits($query, $request, $forExport);
    }

    /**
     * @param  Builder<Asset>  $base
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<array{key: string, label: string}>, rows: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    private function warranty(Builder $base, array $filters, Request $request, bool $forExport): array
    {
        $days = (int) ($filters['days'] ?? 90);
        $today = now()->startOfDay();
        $until = $today->copy()->addDays($days);
        $status = $filters['warranty'] ?? null;

        $query = (clone $base)->with($this->assetRelations());

        if ($status === 'none') {
            $query->whereNull('warranty_end');
        } elseif ($status === 'attention') {
            $query->whereNotNull('warranty_end')->whereDate('warranty_end', '<=', $until->toDateString());
        } elseif ($status === 'expired') {
            $query->whereNotNull('warranty_end')->whereDate('warranty_end', '<', $today->toDateString());
        } elseif ($status === 'expiring') {
            $query->whereNotNull('warranty_end')->whereBetween('warranty_end', [$today->toDateString(), $until->toDateString()]);
        } elseif ($status === 'active') {
            $query->whereNotNull('warranty_end')->whereDate('warranty_end', '>', $until->toDateString());
        }

        $query->orderByRaw('warranty_end is null')->orderBy('warranty_end')->orderBy('asset_code');

        $withWarranty = (clone $base)->whereNotNull('warranty_end');
        $result = $this->paginateUnits($query, $request, $forExport, [
            ['key' => 'days_remaining', 'label' => 'Days remaining'],
        ], function (Asset $asset) use ($today, $days): array {
            $remaining = null;
            if ($asset->warranty_end) {
                $end = $asset->warranty_end->copy()->startOfDay();
                $remaining = (int) $today->diffInDays($end);
                if ($end->lt($today)) {
                    $remaining *= -1;
                }
            }

            return [
                'days_remaining' => $remaining,
                'warranty_status' => $this->warrantyStatus($asset->warranty_end, $days),
            ];
        });

        $result['summary'] = array_merge($result['summary'], [
            'expired' => (clone $withWarranty)->whereDate('warranty_end', '<', $today->toDateString())->count(),
            'expiring' => (clone $withWarranty)->whereBetween('warranty_end', [$today->toDateString(), $until->toDateString()])->count(),
            'active' => (clone $withWarranty)->whereDate('warranty_end', '>', $until->toDateString())->count(),
            'none' => (clone $base)->whereNull('warranty_end')->count(),
        ]);

        return $result;
    }

    /**
     * @param  Builder<Asset>  $base
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<array{key: string, label: string}>, rows: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    private function exceptions(Builder $base, array $filters, Request $request, bool $forExport): array
    {
        $exception = $filters['exception'] ?? null;
        $query = (clone $base)->with($this->assetRelations());

        if ($exception === 'missing_warranty') {
            $query->whereNull('warranty_end');
        } elseif ($exception === 'missing_purchase') {
            $query->whereNull('purchase_date');
        } elseif ($exception === 'missing_customer') {
            $query->whereNull('customer_id');
        } elseif ($exception === 'serial_override') {
            $query->where('serial_duplicate_override', true);
        } else {
            $query->where(function (Builder $builder): void {
                $builder->whereNull('warranty_end')
                    ->orWhereNull('purchase_date')
                    ->orWhereNull('customer_id')
                    ->orWhere('serial_duplicate_override', true);
            });
        }

        $query->orderByDesc('id');

        $result = $this->paginateUnits($query, $request, $forExport, [
            ['key' => 'issues', 'label' => 'Issues'],
        ], function (Asset $asset): array {
            $issues = [];
            if ($asset->warranty_end === null) {
                $issues[] = 'Missing warranty end';
            }
            if ($asset->purchase_date === null) {
                $issues[] = 'Missing purchase date';
            }
            if ($asset->customer_id === null) {
                $issues[] = 'Missing end customer';
            }
            if ($asset->serial_duplicate_override) {
                $issues[] = 'Serial override'.($asset->serial_override_reason ? ': '.$asset->serial_override_reason : '');
            }

            return ['issues' => implode('; ', $issues)];
        });

        $result['summary'] = array_merge($result['summary'], [
            'missing_warranty' => (clone $base)->whereNull('warranty_end')->count(),
            'missing_purchase' => (clone $base)->whereNull('purchase_date')->count(),
            'missing_customer' => (clone $base)->whereNull('customer_id')->count(),
            'serial_override' => (clone $base)->where('serial_duplicate_override', true)->count(),
        ]);

        return $result;
    }

    /**
     * @param  Builder<Asset>  $query
     * @param  list<array{key: string, label: string}>  $extraColumns
     * @param  (callable(Asset): array<string, mixed>)|null  $extraRow
     * @return array{columns: list<array{key: string, label: string}>, rows: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    private function paginateUnits(Builder $query, Request $request, bool $forExport, array $extraColumns = [], ?callable $extraRow = null): array
    {
        $columns = $this->fullColumns($extraColumns);

        if ($forExport) {
            $assets = $query->limit(10000)->get();
            $rows = $assets->map(function (Asset $asset) use ($extraRow): array {
                $extra = $extraRow ? $extraRow($asset) : [];

                return $this->fullRow($asset, $extra);
            })->values()->all();

            return [
                'columns' => $columns,
                'rows' => $rows,
                'summary' => ['total' => count($rows)],
            ];
        }

        $perPage = min(200, max(1, (int) $request->integer('per_page', 50)));
        $page = max(1, (int) $request->integer('page', 1));
        $paginator = $query->paginate($perPage, ['assets.*'], 'page', $page);

        $rows = collect($paginator->items())->map(function (Asset $asset) use ($extraRow): array {
            $extra = $extraRow ? $extraRow($asset) : [];

            return $this->fullRow($asset, $extra);
        })->values()->all();

        return [
            'columns' => $columns,
            'rows' => $rows,
            'summary' => [
                'total' => $paginator->total(),
                'page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
            ],
        ];
    }

    private function warrantyStatus(mixed $end, int $days = 90): string
    {
        if ($end === null) {
            return 'none';
        }

        $date = Carbon::parse($end)->startOfDay();
        $today = now()->startOfDay();

        if ($date->lt($today)) {
            return 'expired';
        }

        if ($date->lte($today->copy()->addDays($days))) {
            return 'expiring';
        }

        return 'active';
    }

    private function csvValue(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'yes' : 'no';
        }

        return (string) $value;
    }
}
