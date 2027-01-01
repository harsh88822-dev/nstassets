<?php

namespace App\Http\Controllers;

use App\Models\CustomerPo;
use App\Models\PoReceiptEntry;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\PoReconciliationService;
use App\Services\PoSpareService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PoReconciliationController extends Controller
{
    public function __construct(
        private readonly PoReconciliationService $reconciliation,
        private readonly PoSpareService $spares,
        private readonly ActivityLogger $activity,
    ) {}

    public function show(Request $request, int $customerPo): JsonResponse
    {
        return response()->json([
            'data' => $this->reconciliation->summary($this->find($request, $customerPo)),
        ]);
    }

    public function store(Request $request, int $customerPo): JsonResponse
    {
        $validated = $request->validate([
            'customer_po_item_id' => ['nullable', 'integer'],
            'product_type_id' => ['nullable', 'integer', 'exists:product_types,id'],
            'received_qty' => ['required', 'numeric', 'gte:0'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ], [
            'received_qty.required' => 'Enter the received quantity.',
            'received_qty.gte' => 'Received quantity cannot be negative.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $po = $this->find($request, $customerPo);
        $existing = PoReceiptEntry::query()
            ->where('customer_po_id', $po->id)
            ->when(
                ! empty($validated['customer_po_item_id']),
                fn ($query) => $query->where('customer_po_item_id', $validated['customer_po_item_id']),
                fn ($query) => $query->whereNull('customer_po_item_id')->where('product_type_id', $validated['product_type_id'] ?? 0),
            )
            ->exists();
        $this->reconciliation->addReceipt($po, $validated, $user);
        $this->spares->releaseExcess($user, $po);
        $summary = $this->reconciliation->summary($po->fresh());
        $this->activity->log($existing ? 'updated' : 'created', 'po-assets', $po->id, null, [
            'received_qty' => $validated['received_qty'],
            'customer_po_item_id' => $validated['customer_po_item_id'] ?? null,
        ]);

        return response()->json(['data' => $summary], $existing ? 200 : 201);
    }

    public function update(Request $request, int $customerPo, int $receipt): JsonResponse
    {
        $validated = $request->validate([
            'received_qty' => ['required', 'numeric', 'gte:0'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ], [
            'received_qty.gte' => 'Received quantity cannot be negative.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $po = $this->find($request, $customerPo);
        $entry = PoReceiptEntry::query()->where('customer_po_id', $po->id)->findOrFail($receipt);
        $before = ['received_qty' => $entry->received_qty, 'remarks' => $entry->remarks];
        $this->reconciliation->updateReceipt($po, $entry, $validated, $user);
        $this->spares->releaseExcess($user, $po);
        $summary = $this->reconciliation->summary($po->fresh());
        $this->activity->log('updated', 'po-assets', $po->id, $before, $validated);

        return response()->json(['data' => $summary]);
    }

    public function destroy(Request $request, int $customerPo, int $receipt): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $po = $this->find($request, $customerPo);
        $entry = PoReceiptEntry::query()->where('customer_po_id', $po->id)->findOrFail($receipt);
        $this->reconciliation->deleteReceipt($po, $entry);
        $this->spares->releaseExcess($user, $po);
        $summary = $this->reconciliation->summary($po->fresh());
        $this->activity->log('deleted', 'po-assets', $po->id, [
            'received_qty' => $entry->received_qty,
        ], null);

        return response()->json(['data' => $summary]);
    }

    public function closeMissing(Request $request, int $customerPo): JsonResponse
    {
        $validated = $request->validate([
            'customer_po_item_id' => ['required', 'integer'],
            'closed_qty' => ['nullable', 'numeric', 'gt:0'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $po = $this->find($request, $customerPo);
        $summary = $this->reconciliation->closeMissing($po, $validated, $user);
        $this->activity->log('updated', 'po-assets', $po->id, null, [
            'closed_missing' => $validated['customer_po_item_id'],
        ]);

        return response()->json(['data' => $summary]);
    }

    public function confirm(Request $request, int $customerPo): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $po = $this->find($request, $customerPo);
        $summary = $this->reconciliation->confirm($po, $user);
        $this->activity->log('updated', 'po-assets', $po->id, null, ['status' => 'reconciled']);

        return response()->json(['data' => $summary]);
    }

    private function find(Request $request, int $id): CustomerPo
    {
        /** @var User $user */
        $user = $request->user();

        return CustomerPo::query()->visibleTo($user)->with('items')->findOrFail($id);
    }
}
