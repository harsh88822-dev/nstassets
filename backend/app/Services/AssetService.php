<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetCodeReservation;
use App\Models\AssetStatus;
use App\Models\Contract;
use App\Models\ProductType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssetService
{
    public function __construct(private readonly IdentifierService $identifiers) {}

    /**
     * @param  array<string, mixed>  $data
     * @return list<Asset>
     */
    public function create(array $data, User $actor): array
    {
        $quantity = (int) ($data['quantity'] ?? 1);
        $reservedCode = isset($data['asset_code']) && $data['asset_code'] !== '' ? (string) $data['asset_code'] : null;
        $this->assertInScope($actor, $data);
        $attributes = $this->attributes($data, $actor, null);

        if ($quantity > 1 && $attributes['serial_number'] !== null) {
            throw ValidationException::withMessages([
                'serial_number' => 'Add a serial number on one unit at a time.',
            ]);
        }

        if ($reservedCode !== null && $quantity > 1) {
            throw ValidationException::withMessages([
                'quantity' => 'A reserved asset ID can only be saved as one unit.',
            ]);
        }

        return DB::transaction(function () use ($quantity, $attributes, $actor, $reservedCode) {
            $created = [];

            for ($index = 0; $index < $quantity; $index++) {
                $identity = $this->identityFor($actor, $reservedCode);
                $asset = new Asset;
                $asset->fill($attributes);
                $asset->asset_code = $identity['asset_code'];
                $asset->qr_reference = $identity['qr_reference'];
                $asset->created_by = $actor->id;
                $asset->updated_by = $actor->id;
                $asset->save();
                $created[] = $asset;
            }

            return $created;
        });
    }

    /**
     * @return array{asset_code: string, qr_reference: string}
     */
    public function reserve(User $actor): array
    {
        return DB::transaction(function () use ($actor) {
            $identity = $this->identifiers->nextAssetIdentity();
            AssetCodeReservation::query()->create([
                'asset_code' => $identity['asset_code'],
                'qr_reference' => $identity['qr_reference'],
                'user_id' => $actor->id,
            ]);

            return $identity;
        });
    }

    /**
     * @return array{asset_code: string, qr_reference: string}
     */
    private function identityFor(User $actor, ?string $reservedCode): array
    {
        if ($reservedCode === null) {
            return $this->identifiers->nextAssetIdentity();
        }

        $reservation = AssetCodeReservation::query()
            ->where('asset_code', $reservedCode)
            ->where('user_id', $actor->id)
            ->lockForUpdate()
            ->first();

        if (! $reservation) {
            throw ValidationException::withMessages([
                'asset_code' => 'This asset ID is no longer reserved. Open Add asset again.',
            ]);
        }

        $identity = [
            'asset_code' => $reservation->asset_code,
            'qr_reference' => $reservation->qr_reference,
        ];
        $reservation->delete();

        return $identity;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Asset $asset, array $data, User $actor): Asset
    {
        $this->assertInScope($actor, $data);
        $attributes = $this->attributes($data, $actor, $asset);
        $asset->fill($attributes);
        $asset->updated_by = $actor->id;
        $asset->save();

        return $asset;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, User $actor, ?Asset $existing): array
    {
        $product = ProductType::query()->find($data['product_type_id'] ?? null);
        if (! $product || ($existing === null && $product->status !== 'active')) {
            throw ValidationException::withMessages([
                'product_type_id' => 'Choose an active product type.',
            ]);
        }

        $status = AssetStatus::query()->find($data['asset_status_id'] ?? null);
        if (! $status || ! $status->is_active) {
            throw ValidationException::withMessages([
                'asset_status_id' => 'Choose an active asset status.',
            ]);
        }

        $customerId = $this->nullableInt($data['customer_id'] ?? null);
        $contractNumber = $this->nullableString($data['contract_number'] ?? null);
        $contractId = null;

        if ($contractNumber !== null) {
            $contract = Contract::query()
                ->where('contract_number', $contractNumber)
                ->first();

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
                    'project_id' => $this->nullableInt($data['project_id'] ?? null),
                    'status' => 'active',
                ]);
                $contractId = $contract->id;
            }
        }

        $serial = trim((string) ($data['serial_number'] ?? ''));
        $overrideReason = trim((string) ($data['serial_override_reason'] ?? ''));
        $override = $serial !== '' && $actor->isSuperAdmin() && $overrideReason !== '';

        if ($serial === '') {
            $serialNumber = null;
            $serialKey = null;
            $override = false;
            $overrideReason = '';
        } elseif ($override) {
            $serialNumber = $serial;
            $serialKey = null;
        } else {
            $taken = Asset::query()
                ->where('serial_unique_key', $serial)
                ->when($existing, fn ($query) => $query->whereKeyNot($existing->id))
                ->exists();
            if ($taken) {
                throw ValidationException::withMessages([
                    'serial_number' => 'This serial number is already on another asset.',
                ]);
            }
            $serialNumber = $serial;
            $serialKey = $serial;
            $overrideReason = '';
        }

        $projectId = $this->nullableInt($data['project_id'] ?? null);
        $locationId = $this->nullableInt($data['location_id'] ?? null);
        $ipAddress = $this->normalizeIp($this->nullableString($data['ip_address'] ?? null));

        if ($ipAddress !== null && $projectId !== null && $locationId !== null) {
            $ipTaken = Asset::query()
                ->where('ip_address', $ipAddress)
                ->where('project_id', $projectId)
                ->where('location_id', $locationId)
                ->where('product_type_id', $product->id)
                ->when($existing, fn ($query) => $query->whereKeyNot($existing->id))
                ->exists();

            if ($ipTaken) {
                throw ValidationException::withMessages([
                    'ip_address' => 'This IP is already used for the same project, device, and location.',
                ]);
            }
        }

        return [
            'product_type_id' => $product->id,
            'category_id' => $product->category_id,
            'subcategory_id' => $product->subcategory_id,
            'manufacturer_id' => $product->manufacturer_id,
            'model_id' => $product->model_id,
            'project_id' => $projectId,
            'location_id' => $locationId,
            'customer_id' => $customerId,
            'contract_id' => $contractId,
            'asset_status_id' => $status->id,
            'serial_number' => $serialNumber,
            'serial_duplicate_override' => $override,
            'serial_override_reason' => $overrideReason !== '' ? $overrideReason : null,
            'serial_unique_key' => $serialKey,
            'warranty_start' => ($data['warranty_start'] ?? null) ?: null,
            'warranty_end' => ($data['warranty_end'] ?? null) ?: null,
            'assigned_to' => $this->nullableInt($data['assigned_to'] ?? null),
            'purchase_date' => ($data['purchase_date'] ?? null) ?: null,
            'installation_date' => ($data['installation_date'] ?? null) ?: null,
            'purchase_cost' => array_key_exists('purchase_cost', $data) && $data['purchase_cost'] !== null && $data['purchase_cost'] !== ''
                ? $data['purchase_cost']
                : null,
            'description' => $this->nullableString($data['description'] ?? null),
            'remarks' => $this->nullableString($data['remarks'] ?? null),
            'ip_address' => $ipAddress,
            'mac_address' => $this->nullableString($data['mac_address'] ?? null),
            'hostname' => $this->nullableString($data['hostname'] ?? null),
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

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function normalizeIp(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $packed = @inet_pton($value);
        if ($packed === false) {
            return $value;
        }

        $normalized = @inet_ntop($packed);

        return $normalized === false ? $value : $normalized;
    }
}
