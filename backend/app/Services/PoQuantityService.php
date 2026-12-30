<?php

namespace App\Services;

use App\Models\CustomerPo;
use App\Models\CustomerPoItem;
use App\Models\User;
use App\Models\VendorOrderItem;
use Illuminate\Http\Request;

class PoQuantityService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<array{key: string, label: string}>, rows: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    public function report(array $filters, Request $request, User $actor, bool $forExport): array
    {
        $rows = $this->rows($filters, $actor);
        $summary = [
            'customer_qty' => $this->sum($rows, 'customer_qty'),
            'vendor_qty' => $this->sum($rows, 'vendor_qty'),
            'received_qty' => $this->sum($rows, 'received_qty'),
            'shortfall' => $this->sum($rows, 'shortfall'),
            'extra' => $this->sum($rows, 'extra'),
            'not_ordered' => count(array_filter($rows, fn (array $row) => $row['status'] === 'Not ordered')),
            'total' => count($rows),
        ];

        $columns = [
            ['key' => 'purchase_order_number', 'label' => 'Customer PO'],
            ['key' => 'project', 'label' => 'Project'],
            ['key' => 'category', 'label' => 'Category'],
            ['key' => 'subcategory', 'label' => 'Sub category'],
            ['key' => 'product', 'label' => 'Product'],
            ['key' => 'customer_qty', 'label' => 'Customer qty'],
            ['key' => 'vendor_qty', 'label' => 'Vendor qty'],
            ['key' => 'received_qty', 'label' => 'Received qty'],
            ['key' => 'shortfall', 'label' => 'Shortfall'],
            ['key' => 'extra', 'label' => 'Extra'],
            ['key' => 'status', 'label' => 'Status'],
        ];

        if ($forExport) {
            return [
                'columns' => $columns,
                'rows' => $rows,
                'summary' => $summary,
            ];
        }

        $perPage = min(200, max(1, (int) $request->integer('per_page', 50)));
        $page = max(1, (int) $request->integer('page', 1));
        $lastPage = max(1, (int) ceil(count($rows) / $perPage));
        $page = min($page, $lastPage);

        return [
            'columns' => $columns,
            'rows' => array_values(array_slice($rows, ($page - 1) * $perPage, $perPage)),
            'summary' => $summary + [
                'page' => $page,
                'last_page' => $lastPage,
                'per_page' => $perPage,
            ],
        ];
    }

    /**
     * @return array<int, array{ordered_qty: float, received_qty: float}>
     */
    public function totalsByItem(?int $exceptVendorOrderId = null): array
    {
        $query = VendorOrderItem::query()
            ->selectRaw('customer_po_item_id, SUM(ordered_qty) as ordered_qty, SUM(received_qty) as received_qty')
            ->whereHas('vendorOrder')
            ->groupBy('customer_po_item_id');

        if ($exceptVendorOrderId) {
            $query->where('vendor_order_id', '!=', $exceptVendorOrderId);
        }

        $totals = [];
        foreach ($query->get() as $row) {
            $totals[(int) $row->customer_po_item_id] = [
                'ordered_qty' => $this->qty($row->ordered_qty),
                'received_qty' => $this->qty($row->received_qty),
            ];
        }

        return $totals;
    }

    public function productName(CustomerPoItem $item): string
    {
        $product = $item->productType;
        if (! $product) {
            return '—';
        }

        $parts = array_filter([
            $product->manufacturer?->name,
            $product->name,
            $product->equipmentModel?->name !== $product->name ? $product->equipmentModel?->name : null,
        ]);

        return $parts !== [] ? implode(' · ', $parts) : $product->name;
    }

    public function qty(mixed $value): float
    {
        return round((float) $value, 2);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function rows(array $filters, User $actor): array
    {
        $visiblePoIds = CustomerPo::query()->visibleTo($actor)->pluck('id');
        $query = CustomerPoItem::query()
            ->with(['customerPo.project', 'category', 'subcategory', 'productType.manufacturer', 'productType.equipmentModel'])
            ->whereIn('customer_po_id', $visiblePoIds)
            ->orderBy('customer_po_id')
            ->orderBy('sort_order')
            ->orderBy('id');

        if (! empty($filters['project_id'])) {
            $query->whereHas('customerPo', fn ($po) => $po->where('project_id', $filters['project_id']));
        }
        if (! empty($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }
        if (! empty($filters['subcategory_id'])) {
            $query->where('subcategory_id', $filters['subcategory_id']);
        }
        if (! empty($filters['product_type_id'])) {
            $query->where('product_type_id', $filters['product_type_id']);
        }

        $totals = $this->totalsByItem();
        $rows = [];

        foreach ($query->get() as $item) {
            $customerQty = $this->qty($item->qty);
            $vendorQty = $totals[$item->id]['ordered_qty'] ?? 0.0;
            $receivedQty = $totals[$item->id]['received_qty'] ?? 0.0;
            $shortfall = $this->qty(max($customerQty - $vendorQty, 0));
            $extra = $this->qty(max($receivedQty - $vendorQty, 0));

            $rows[] = [
                'purchase_order_number' => $item->customerPo?->purchase_order_number ?: $item->customerPo?->po_number,
                'project' => $item->customerPo?->project?->name,
                'category' => $item->category?->name,
                'subcategory' => $item->subcategory?->name,
                'product' => $this->productName($item),
                'customer_qty' => $customerQty,
                'vendor_qty' => $vendorQty,
                'received_qty' => $receivedQty,
                'shortfall' => $shortfall,
                'extra' => $extra,
                'status' => $this->status($vendorQty, $shortfall, $extra),
            ];
        }

        return $rows;
    }

    private function status(float $vendorQty, float $shortfall, float $extra): string
    {
        if ($vendorQty <= 0) {
            return 'Not ordered';
        }
        if ($shortfall > 0 && $extra > 0) {
            return 'Short and extra';
        }
        if ($shortfall > 0) {
            return 'Short';
        }
        if ($extra > 0) {
            return 'Extra';
        }

        return 'Matched';
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function sum(array $rows, string $key): float
    {
        return $this->qty(array_sum(array_map(fn (array $row) => (float) $row[$key], $rows)));
    }
}
