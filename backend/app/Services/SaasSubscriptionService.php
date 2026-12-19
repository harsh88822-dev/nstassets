<?php

namespace App\Services;

use App\Models\Contract;
use App\Models\ProductType;
use App\Models\SaasSubscription;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class SaasSubscriptionService
{
    public function __construct(private readonly IdentifierService $identifiers) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): SaasSubscription
    {
        $this->assertInScope($actor, $data);
        $payload = $this->payload($data);
        $payload['subscription_id'] = $this->identifiers->nextSaasId();
        $payload['created_by'] = $actor->id;
        $payload['updated_by'] = $actor->id;

        return SaasSubscription::query()->create($payload);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(SaasSubscription $record, array $data, User $actor): SaasSubscription
    {
        $this->assertInScope($actor, $data);
        $payload = $this->payload($data, $record);
        $payload['updated_by'] = $actor->id;
        $record->fill($payload);
        $record->save();

        return $record;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function payload(array $data, ?SaasSubscription $existing = null): array
    {
        $product = ProductType::query()->find($data['product_type_id'] ?? null);
        $keepingCurrent = $existing && $product && (int) $existing->product_type_id === (int) $product->id;
        if (! $product || (! $keepingCurrent && $product->status !== 'active')) {
            throw ValidationException::withMessages([
                'product_type_id' => 'Select an active product.',
            ]);
        }

        if ((int) $product->category_id !== (int) $data['category_id']) {
            throw ValidationException::withMessages([
                'product_type_id' => 'Choose a product from the selected category.',
            ]);
        }

        $licenseStart = $this->nullableDate($data['license_start_date'] ?? null);
        $licenseEnd = $this->nullableDate($data['license_end_date'] ?? null);
        $purchaseDate = $this->nullableDate($data['purchase_date'] ?? null);
        $installationDate = $this->nullableDate($data['installation_date'] ?? null);

        if ($licenseStart && $licenseEnd && $licenseEnd < $licenseStart) {
            throw ValidationException::withMessages([
                'license_end_date' => 'License end cannot be before the license start.',
            ]);
        }

        if ($purchaseDate && $installationDate && $installationDate < $purchaseDate) {
            throw ValidationException::withMessages([
                'installation_date' => 'Installation cannot be before the purchase date.',
            ]);
        }

        $customerId = isset($data['customer_id']) && $data['customer_id'] !== null && $data['customer_id'] !== ''
            ? (int) $data['customer_id']
            : null;
        $contractNumber = trim((string) ($data['contract_number'] ?? ''));
        $contractId = null;

        if ($contractNumber !== '') {
            $contract = Contract::query()->where('contract_number', $contractNumber)->first();
            if ($contract) {
                if ($customerId && $contract->customer_id !== $customerId) {
                    throw ValidationException::withMessages([
                        'contract_number' => 'This contract number belongs to another customer.',
                    ]);
                }
                $customerId = $contract->customer_id;
                $contractId = $contract->id;
            } else {
                if (! $customerId) {
                    throw ValidationException::withMessages([
                        'customer_id' => 'Select an end customer to add this contract number.',
                    ]);
                }
                $contract = Contract::query()->create([
                    'contract_number' => $contractNumber,
                    'customer_id' => $customerId,
                    'project_id' => $data['project_id'] ?? null,
                    'status' => 'active',
                ]);
                $contractId = $contract->id;
            }
        }

        return [
            'product_type_id' => $product->id,
            'project_id' => (int) $data['project_id'],
            'category_id' => (int) $data['category_id'],
            'location_id' => (int) $data['location_id'],
            'customer_id' => $customerId,
            'contract_id' => $contractId,
            'contract_number' => $contractNumber !== '' ? $contractNumber : null,
            'license_start_date' => $licenseStart,
            'license_end_date' => $licenseEnd,
            'purchase_date' => $purchaseDate,
            'installation_date' => $installationDate,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertInScope(User $actor, array $data): void
    {
        if ($actor->isSuperAdmin() || $actor->access_scope === 'global') {
            return;
        }

        if (in_array($actor->access_scope, ['location', 'location_and_project'], true)) {
            $allowed = $actor->locations()->pluck('locations.id');
            if (! $allowed->contains((int) ($data['location_id'] ?? 0))) {
                throw ValidationException::withMessages([
                    'location_id' => 'Choose a location assigned to you.',
                ]);
            }
        }

        if (in_array($actor->access_scope, ['project', 'location_and_project'], true)) {
            $allowed = $actor->projects()->pluck('projects.id');
            if (! $allowed->contains((int) ($data['project_id'] ?? 0))) {
                throw ValidationException::withMessages([
                    'project_id' => 'Choose a project assigned to you.',
                ]);
            }
        }
    }

    private function nullableDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (string) $value;
    }
}
