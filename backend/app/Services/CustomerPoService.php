<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\Customer;
use App\Models\CustomerPo;
use App\Models\CustomerPoItem;
use App\Models\EndCustomer;
use App\Models\PoReceiptEntry;
use App\Models\ProductType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerPoService
{
    public function __construct(private readonly IdentifierService $identifiers) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): CustomerPo
    {
        $this->assertInScope($actor, $data);

        return DB::transaction(function () use ($data, $actor) {
            $payload = $this->header($data);
            $payload['po_number'] = $this->identifiers->nextCustomerPoNumber();
            $payload['created_by'] = $actor->id;
            $payload['updated_by'] = $actor->id;

            $record = CustomerPo::query()->create($payload);
            $this->syncItems($record, $data['items']);

            return $record->fresh(['items']) ?? $record;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CustomerPo $record, array $data, User $actor): CustomerPo
    {
        $this->assertInScope($actor, $data);

        return DB::transaction(function () use ($record, $data, $actor) {
            $payload = $this->header($data, $record);
            $payload['updated_by'] = $actor->id;
            $record->fill($payload);
            $record->save();
            $this->syncItems($record, $data['items'], true, $actor);

            return $record->fresh(['items']) ?? $record;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function header(array $data, ?CustomerPo $existing = null): array
    {
        $customer = Customer::query()->find($data['customer_id']);
        $endCustomer = EndCustomer::query()->find($data['end_customer_id']);
        $keepingCustomer = $existing && $customer && (int) $existing->customer_id === (int) $customer->id;
        $keepingEndCustomer = $existing && $endCustomer && (int) $existing->end_customer_id === (int) $endCustomer->id;

        if (! $customer || ($customer->status !== 'active' && ! $keepingCustomer)) {
            throw ValidationException::withMessages([
                'customer_id' => 'Choose an active customer.',
            ]);
        }

        if (! $endCustomer || ($endCustomer->status !== 'active' && ! $keepingEndCustomer)) {
            throw ValidationException::withMessages([
                'end_customer_id' => 'Choose an active end customer.',
            ]);
        }

        return [
            'purchase_order_number' => $this->text($data['purchase_order_number'] ?? null),
            'purchase_order_date' => $data['purchase_order_date'],
            'tender_no' => $this->text($data['tender_no'] ?? null),
            'tender_description' => $this->text($data['tender_description'] ?? null),
            'customer_id' => $customer->id,
            'customer_contact_person' => $this->text($data['customer_contact_person'] ?? null) ?? $customer->contact_person,
            'customer_email' => $this->text($data['customer_email'] ?? null) ?? $customer->email,
            'customer_phone' => $this->text($data['customer_phone'] ?? null) ?? $customer->phone,
            'end_customer_id' => $endCustomer->id,
            'end_customer_contact_person' => $this->text($data['end_customer_contact_person'] ?? null) ?? $endCustomer->contact_person,
            'end_customer_email' => $this->text($data['end_customer_email'] ?? null) ?? $endCustomer->email,
            'end_customer_phone' => $this->text($data['end_customer_phone'] ?? null) ?? $endCustomer->phone,
            'project_id' => (int) $data['project_id'],
            'total_price' => 0,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function syncItems(CustomerPo $record, array $items, bool $keepingExisting = false, ?User $actor = null): void
    {
        $existing = $keepingExisting ? $record->items()->get()->values() : collect();
        $existingProductIds = $existing->pluck('product_type_id')->map(fn ($id) => (int) $id)->all();
        $payloadHasIds = collect($items)->contains(fn ($item) => ! empty($item['id']));
        $keptIds = [];
        $total = 0.0;
        $qtyChanged = false;

        foreach (array_values($items) as $index => $item) {
            $product = ProductType::query()->find($item['product_type_id'] ?? null);
            $current = $this->existingItem($existing, $item, $index, $keepingExisting, $payloadHasIds);
            $keepingProduct = $product && in_array((int) $product->id, $existingProductIds, true);

            if (! $product || ($product->status !== 'active' && ! $keepingProduct)) {
                throw ValidationException::withMessages([
                    "items.$index.product_type_id" => 'Choose an active part code.',
                ]);
            }

            if (! $product->category_id || ! $product->subcategory_id) {
                throw ValidationException::withMessages([
                    "items.$index.product_type_id" => 'This part code is missing its category or subcategory.',
                ]);
            }

            if ($current && (int) $current->product_type_id !== (int) $product->id && $this->lineIsLinked($current)) {
                throw ValidationException::withMessages([
                    "items.$index.product_type_id" => 'This line already has saved assets, so the part code cannot be changed.',
                ]);
            }

            $qty = round((float) $item['qty'], 2);
            if ($current && round((float) $current->qty, 2) !== $qty) {
                $qtyChanged = true;
            }
            $unitPrice = round((float) $item['unit_price'], 2);
            $lineTotal = round($qty * $unitPrice, 2);
            $payload = [
                'category_id' => (int) $product->category_id,
                'subcategory_id' => (int) $product->subcategory_id,
                'product_type_id' => $product->id,
                'active_passive' => $item['active_passive'],
                'description' => array_key_exists('description', $item)
                    ? $this->text($item['description'] ?? null)
                    : $current?->description,
                'qty' => $qty,
                'unit_price' => $unitPrice,
                'total_price' => $lineTotal,
                'sort_order' => $index + 1,
            ];

            if ($current) {
                $current->fill($payload);
                $current->save();
                $keptIds[] = $current->id;
            } else {
                $created = $record->items()->create($payload);
                $keptIds[] = $created->id;
            }

            $total += $lineTotal;
        }

        foreach ($existing as $line) {
            if (in_array($line->id, $keptIds, true)) {
                continue;
            }
            if ($this->lineHasAssetActivity($line)) {
                throw ValidationException::withMessages([
                    'items' => 'A product line with saved assets or receipts cannot be removed.',
                ]);
            }
            $line->delete();
        }

        $record->forceFill([
            'total_price' => round($total, 2),
        ])->save();

        if ($qtyChanged) {
            app(PoReconciliationService::class)->afterQuantityChange($record);
            if ($actor) {
                app(PoSpareService::class)->releaseExcess($actor, $record);
            }
        }
    }

    /**
     * @param  \Illuminate\Support\Collection<int, CustomerPoItem>  $existing
     * @param  array<string, mixed>  $item
     */
    private function existingItem($existing, array $item, int $index, bool $keepingExisting, bool $payloadHasIds): ?CustomerPoItem
    {
        if (! $keepingExisting) {
            return null;
        }

        if (! empty($item['id'])) {
            $current = $existing->firstWhere('id', (int) $item['id']);
            if (! $current) {
                throw ValidationException::withMessages([
                    "items.$index.id" => 'This product line is not on the customer PO.',
                ]);
            }

            return $current;
        }

        if (! $payloadHasIds) {
            return $existing->get($index);
        }

        return null;
    }

    private function lineIsLinked(CustomerPoItem $item): bool
    {
        return Asset::query()->where('customer_po_item_id', $item->id)->exists();
    }

    private function lineHasAssetActivity(CustomerPoItem $item): bool
    {
        return $this->lineIsLinked($item)
            || PoReceiptEntry::query()->where('customer_po_item_id', $item->id)->exists();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertInScope(User $actor, array $data): void
    {
        if ($actor->isSuperAdmin() || $actor->access_scope === 'global') {
            return;
        }

        if (in_array($actor->access_scope, ['project', 'location_and_project'], true)) {
            $allowed = $actor->projects()->pluck('projects.id')->map(fn ($id) => (int) $id);
            if (! $allowed->contains((int) $data['project_id'])) {
                throw ValidationException::withMessages([
                    'project_id' => 'Choose a project you can access.',
                ]);
            }
        }
    }

    private function text(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : $text;
    }
}
