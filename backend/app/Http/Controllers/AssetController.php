<?php

namespace App\Http\Controllers;

use App\Http\Resources\AssetResource;
use App\Models\Asset;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\AssetService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class AssetController extends Controller
{
    public function __construct(
        private readonly AssetService $assets,
        private readonly ActivityLogger $activity,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $query = $this->baseQuery()->visibleTo($user);

        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->toString().'%';
            $query->where(function (Builder $inner) use ($term) {
                $inner->where('asset_code', 'like', $term)
                    ->orWhere('serial_number', 'like', $term)
                    ->orWhere('hostname', 'like', $term)
                    ->orWhere('ip_address', 'like', $term)
                    ->orWhere('mac_address', 'like', $term)
                    ->orWhereHas('productType', function (Builder $product) use ($term) {
                        $product->where('name', 'like', $term)
                            ->orWhere('product_number', 'like', $term);
                    })
                    ->orWhereHas('location', fn (Builder $location) => $location->where('name', 'like', $term))
                    ->orWhereHas('project', fn (Builder $project) => $project->where('name', 'like', $term)->orWhere('code', 'like', $term))
                    ->orWhereHas('customerPo', function (Builder $po) use ($term) {
                        $po->where('purchase_order_number', 'like', $term)->orWhere('po_number', 'like', $term);
                    })
                    ->orWhereHas('spareBinding.customerPo', function (Builder $po) use ($term) {
                        $po->where('purchase_order_number', 'like', $term)->orWhere('po_number', 'like', $term);
                    });
            });
        }

        foreach (['location_id', 'project_id', 'product_type_id', 'asset_status_id', 'customer_id'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->integer($filter));
            }
        }

        if ($request->filled('ownership')) {
            $query->where('ownership', $request->string('ownership')->toString());
        }

        if ($request->filled('usage_status')) {
            $query->where('usage_status', $request->string('usage_status')->toString());
        }

        $perPage = min(100, max(1, $request->integer('per_page', 15)));

        return AssetResource::collection(
            $query->orderByDesc('id')->paginate($perPage)
        );
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $created = $this->assets->create($this->validated($request), $user);

        foreach ($created as $asset) {
            $asset->load($this->relations());
            $this->activity->log('created', 'assets', $asset->id, null, [
                'asset_code' => $asset->asset_code,
                'product_type_id' => $asset->product_type_id,
                'location_id' => $asset->location_id,
            ]);
        }

        return AssetResource::collection(collect($created)->each(fn (Asset $asset) => $asset->loadMissing($this->relations())))
            ->response()
            ->setStatusCode(201);
    }

    public function reserve(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => $this->assets->reserve($user)], 201);
    }

    public function showByCode(Request $request, string $code): AssetResource
    {
        /** @var User $user */
        $user = $request->user();
        $asset = $this->baseQuery()->visibleTo($user)->where('asset_code', $code)->firstOrFail();

        return new AssetResource($asset);
    }

    public function assignees(): JsonResponse
    {
        $users = User::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json(['data' => $users]);
    }

    public function show(Request $request, int $asset): AssetResource
    {
        return new AssetResource($this->find($request, $asset));
    }

    public function update(Request $request, int $asset): AssetResource
    {
        /** @var User $user */
        $user = $request->user();
        $record = $this->find($request, $asset);
        $before = $record->asset_code;
        $record = $this->assets->update($record, $this->validated($request), $user);
        $record->load($this->relations());
        $this->activity->log('updated', 'assets', $record->id, ['asset_code' => $before], [
            'asset_code' => $record->asset_code,
            'product_type_id' => $record->product_type_id,
            'project_id' => $record->project_id,
            'location_id' => $record->location_id,
            'assigned_to' => $record->assigned_to,
            'serial_number' => $record->serial_number,
            'asset_status_id' => $record->asset_status_id,
        ]);

        return new AssetResource($record);
    }

    public function destroy(Request $request, int $asset): JsonResponse
    {
        $record = $this->find($request, $asset);
        $code = $record->asset_code;
        $record->forceFill([
            'customer_po_id' => null,
            'customer_po_item_id' => null,
            'po_unit_index' => null,
        ])->save();
        $record->delete();
        $this->activity->log('deleted', 'assets', $record->id, ['asset_code' => $code], null);

        return response()->json(['message' => 'Asset removed. Its asset ID stays reserved.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $macRule = 'regex:/^([0-9A-Fa-f]{2}[:-]){5}[0-9A-Fa-f]{2}$|^([0-9A-Fa-f]{4}\.){2}[0-9A-Fa-f]{4}$|^[0-9A-Fa-f]{12}$/';
        $hostnameRule = 'regex:/^(?=.{1,253}$)(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)(?:\.(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?))*$/';
        $active = $request->input('active_passive') === 'active';
        $singleUnit = (int) $request->input('quantity', 1) <= 1;

        return $request->validate(
            [
                'product_type_id' => ['required', 'integer', 'exists:product_types,id'],
                'active_passive' => ['required', 'in:active,passive'],
                'asset_status_id' => ['required', 'integer', 'exists:asset_statuses,id'],
                'location_id' => ['required', 'integer', 'exists:locations,id'],
                'project_id' => ['required', 'integer', 'exists:projects,id'],
                'customer_id' => ['nullable', 'integer', 'exists:end_customers,id'],
                'contract_number' => ['nullable', 'string', 'max:255'],
                'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
                'quantity' => ['sometimes', 'integer', 'min:1', 'max:20'],
                'serial_number' => ['nullable', 'string', 'max:255', Rule::requiredIf($active && $singleUnit)],
                'serial_override_reason' => ['nullable', 'string', 'max:255'],
                'warranty_start' => ['nullable', 'date'],
                'warranty_end' => ['nullable', 'date', Rule::when($request->filled('warranty_start'), ['after_or_equal:warranty_start'])],
                'purchase_date' => ['nullable', 'date'],
                'installation_date' => ['nullable', 'date', Rule::when($request->filled('purchase_date'), ['after_or_equal:purchase_date'])],
                'description' => ['nullable', 'string'],
                'remarks' => ['nullable', 'string'],
                'asset_code' => ['nullable', 'string', 'max:40'],
                'ip_address' => ['nullable', 'ip'],
                'mac_address' => ['nullable', 'string', 'max:17', $macRule],
                'hostname' => ['nullable', 'string', 'max:253', $hostnameRule],
            ],
            \App\Support\ValidationCopy::messages(),
            \App\Support\ValidationCopy::attributes(),
        );
    }

    private function find(Request $request, int $id): Asset
    {
        /** @var User $user */
        $user = $request->user();

        return $this->baseQuery()->visibleTo($user)->findOrFail($id);
    }

    /**
     * @return Builder<Asset>
     */
    private function baseQuery(): Builder
    {
        return Asset::query()->with($this->relations());
    }

    /**
     * @return list<string>
     */
    private function relations(): array
    {
        return [
            'productType',
            'category',
            'subcategory',
            'manufacturer',
            'equipmentModel',
            'project',
            'location',
            'customer',
            'contract',
            'assetStatus',
            'assignedUser',
            'creator',
            'updater',
            'customerPo',
            'spareBinding.customerPo',
        ];
    }
}
