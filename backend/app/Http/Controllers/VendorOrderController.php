<?php

namespace App\Http\Controllers;

use App\Http\Resources\VendorOrderResource;
use App\Models\CustomerPo;
use App\Models\User;
use App\Models\VendorOrder;
use App\Services\ActivityLogger;
use App\Services\VendorOrderService;
use App\Support\ValidationCopy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class VendorOrderController extends Controller
{
    public function __construct(
        private readonly VendorOrderService $orders,
        private readonly ActivityLogger $activity,
    ) {}

    public function customerPos(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $query = CustomerPo::query()->visibleTo($user)->with('project');

        if ($request->filled('project_id')) {
            $query->where('project_id', $request->integer('project_id'));
        }

        $rows = $query->orderByDesc('id')->get()->map(fn (CustomerPo $po) => [
            'id' => $po->id,
            'name' => ($po->purchase_order_number ?: $po->po_number).($po->project ? ' · '.$po->project->name : ''),
            'project_id' => $po->project_id,
        ])->values();

        return response()->json(['data' => $rows]);
    }

    public function customerPo(Request $request, int $customerPo): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $po = CustomerPo::query()->visibleTo($user)->findOrFail($customerPo);
        $except = $request->integer('except_vendor_order_id') ?: null;

        return response()->json([
            'data' => $this->orders->customerPoLines($po, $except),
        ]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $query = $this->baseQuery()->visibleTo($user)->withCount('items');

        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->toString().'%';
            $query->where(function (Builder $inner) use ($term) {
                $inner->where('order_number', 'like', $term)
                    ->orWhere('vendor_name', 'like', $term)
                    ->orWhere('vendor_order_number', 'like', $term)
                    ->orWhereHas('customerPo', function (Builder $po) use ($term) {
                        $po->where('purchase_order_number', 'like', $term)
                            ->orWhere('po_number', 'like', $term)
                            ->orWhereHas('project', fn (Builder $project) => $project->where('name', 'like', $term));
                    });
            });
        }

        $perPage = min(100, max(1, $request->integer('per_page', 15)));

        return VendorOrderResource::collection(
            $query->orderByDesc('id')->paginate($perPage)
        );
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $record = $this->orders->create($this->validated($request), $user);
        $record->load($this->relations());
        $this->activity->log('created', 'vendor-orders', $record->id, null, [
            'order_number' => $record->order_number,
        ]);

        return (new VendorOrderResource($record))->response()->setStatusCode(201);
    }

    public function show(Request $request, int $vendorOrder): VendorOrderResource
    {
        return new VendorOrderResource($this->find($request, $vendorOrder));
    }

    public function update(Request $request, int $vendorOrder): VendorOrderResource
    {
        /** @var User $user */
        $user = $request->user();
        $record = $this->find($request, $vendorOrder);
        $before = $record->order_number;
        $record = $this->orders->update($record, $this->validated($request, false), $user);
        $record->load($this->relations());
        $this->activity->log('updated', 'vendor-orders', $record->id, ['order_number' => $before], [
            'order_number' => $record->order_number,
        ]);

        return new VendorOrderResource($record);
    }

    public function destroy(Request $request, int $vendorOrder): JsonResponse
    {
        $record = $this->find($request, $vendorOrder);
        $code = $record->order_number;
        $this->orders->delete($record);
        $this->activity->log('deleted', 'vendor-orders', $record->id, ['order_number' => $code], null);

        return response()->json(['message' => 'Vendor order removed. Its reference stays reserved.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $creating = true): array
    {
        $rules = [
            'vendor_name' => ['required', 'string', 'max:255'],
            'vendor_order_number' => ['nullable', 'string', 'max:100'],
            'order_date' => ['required', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.customer_po_item_id' => ['required', 'integer'],
            'items.*.ordered_qty' => ['nullable', 'numeric', 'min:0'],
            'items.*.received_qty' => ['nullable', 'numeric', 'min:0'],
        ];

        if ($creating) {
            $rules['customer_po_id'] = ['required', 'integer', 'exists:customer_pos,id'];
        }

        return $request->validate($rules, [
            ...ValidationCopy::messages(),
            'vendor_name.required' => 'Enter the vendor name.',
            'order_date.required' => 'Enter the vendor order date.',
            'customer_po_id.required' => 'Select a customer PO.',
        ], [
            ...ValidationCopy::attributes(),
            'vendor_name' => 'vendor name',
            'vendor_order_number' => 'vendor order number',
            'order_date' => 'vendor order date',
        ]);
    }

    private function find(Request $request, int $id): VendorOrder
    {
        /** @var User $user */
        $user = $request->user();

        return $this->baseQuery()->visibleTo($user)->findOrFail($id);
    }

    /**
     * @return Builder<VendorOrder>
     */
    private function baseQuery(): Builder
    {
        return VendorOrder::query()->with($this->relations());
    }

    /**
     * @return list<string>
     */
    private function relations(): array
    {
        return [
            'customerPo.project',
            'items.customerPoItem.category',
            'items.customerPoItem.subcategory',
            'items.customerPoItem.productType.manufacturer',
            'items.customerPoItem.productType.equipmentModel',
            'creator',
            'updater',
        ];
    }
}
