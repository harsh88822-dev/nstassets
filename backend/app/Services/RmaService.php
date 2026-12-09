<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetRma;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RmaService
{
    /**
     * @return array{data: list<array<string, mixed>>, meta: array{limit: int, returned: int, has_more: bool}}
     */
    public function availableSerials(User $actor, array $filters): array
    {
        $query = Asset::query()
            ->visibleTo($actor)
            ->with(['productType:id,name,product_number', 'equipmentModel:id,name', 'project:id,name,code', 'location:id,name'])
            ->whereNotNull('serial_number')
            ->where('serial_number', '!=', '');

        foreach (['project_id', 'category_id', 'subcategory_id', 'product_type_id', 'model_id'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, (int) $filters[$field]);
            }
        }

        if (! empty($filters['search'])) {
            $term = '%'.$filters['search'].'%';
            $query->where(function (Builder $inner) use ($term): void {
                $inner->where('serial_number', 'like', $term)
                    ->orWhere('asset_code', 'like', $term)
                    ->orWhereHas('productType', fn (Builder $product) => $product->where('name', 'like', $term)->orWhere('product_number', 'like', $term));
            });
        }

        $limit = min(50, max(1, (int) ($filters['limit'] ?? 40)));

        $rows = $query
            ->orderBy('serial_number')
            ->limit($limit)
            ->get()
            ->map(fn (Asset $asset): array => [
                'id' => $asset->id,
                'asset_code' => $asset->asset_code,
                'serial_number' => $asset->serial_number,
                'product_name' => $asset->productType?->name,
                'product_number' => $asset->productType?->product_number,
                'model_name' => $asset->equipmentModel?->name,
                'project_name' => $asset->project?->name,
                'location_name' => $asset->location?->name,
                'rma_replaced' => (bool) $asset->rma_replaced,
                'rma_date' => $asset->rma_date?->toDateString(),
            ])
            ->values()
            ->all();

        return [
            'data' => $rows,
            'meta' => [
                'limit' => $limit,
                'returned' => count($rows),
                'has_more' => count($rows) >= $limit,
            ],
        ];
    }

    public function replaceSerial(User $actor, int $assetId, string $newSerial, ?string $reason = null, ?string $rmaDate = null): AssetRma
    {
        $newSerial = trim($newSerial);
        $reason = $reason !== null ? trim($reason) : null;
        $resolvedDate = $rmaDate !== null && trim($rmaDate) !== ''
            ? trim($rmaDate)
            : now()->toDateString();

        if ($newSerial === '') {
            throw ValidationException::withMessages([
                'new_serial_number' => 'Enter the new serial number.',
            ]);
        }

        return DB::transaction(function () use ($actor, $assetId, $newSerial, $reason, $resolvedDate) {
            $asset = Asset::query()->visibleTo($actor)->lockForUpdate()->find($assetId);
            if (! $asset) {
                throw ValidationException::withMessages([
                    'asset_id' => 'Choose a unit from the list.',
                ]);
            }

            $oldSerial = trim((string) $asset->serial_number);
            if ($oldSerial === '') {
                throw ValidationException::withMessages([
                    'asset_id' => 'This unit has no serial number to replace.',
                ]);
            }

            if (strcasecmp($oldSerial, $newSerial) === 0) {
                throw ValidationException::withMessages([
                    'new_serial_number' => 'The new serial number must be different from the current one.',
                ]);
            }

            $taken = Asset::query()
                ->where('serial_unique_key', $newSerial)
                ->whereKeyNot($asset->id)
                ->exists();

            if ($taken) {
                throw ValidationException::withMessages([
                    'new_serial_number' => 'This serial number is already on another asset.',
                ]);
            }

            $rma = AssetRma::query()->create([
                'asset_id' => $asset->id,
                'project_id' => $asset->project_id,
                'old_serial_number' => $oldSerial,
                'new_serial_number' => $newSerial,
                'reason' => $reason !== '' ? $reason : null,
                'rma_date' => $resolvedDate,
                'performed_by' => $actor->id,
            ]);

            if ($asset->original_serial_number === null) {
                $asset->original_serial_number = $oldSerial;
            }
            $asset->serial_number = $newSerial;
            $asset->serial_unique_key = $newSerial;
            $asset->serial_duplicate_override = false;
            $asset->serial_override_reason = null;
            $asset->rma_replaced = true;
            $asset->rma_count = (int) $asset->rma_count + 1;
            $asset->rma_date = $resolvedDate;
            $asset->updated_by = $actor->id;
            $asset->save();

            return $rma->load(['asset.productType', 'project', 'performer']);
        });
    }

    public function history(User $actor, array $filters): LengthAwarePaginator
    {
        $query = AssetRma::query()
            ->with([
                'asset:id,asset_code,product_type_id,rma_replaced,rma_count,original_serial_number',
                'asset.productType:id,name,product_number',
                'project:id,name,code',
                'performer:id,name,email',
            ])
            ->whereHas('asset', fn (Builder $asset) => $asset->visibleTo($actor))
            ->latest('id');

        if (! empty($filters['project_id'])) {
            $query->where('project_id', (int) $filters['project_id']);
        }

        if (! empty($filters['search'])) {
            $term = '%'.$filters['search'].'%';
            $query->where(function (Builder $inner) use ($term): void {
                $inner->where('old_serial_number', 'like', $term)
                    ->orWhere('new_serial_number', 'like', $term)
                    ->orWhereHas('asset', fn (Builder $asset) => $asset->where('asset_code', 'like', $term));
            });
        }

        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 20)));

        return $query->paginate($perPage);
    }

    public function export(User $actor, array $filters = []): StreamedResponse
    {
        $rows = AssetRma::query()
            ->with([
                'asset:id,asset_code,product_type_id,original_serial_number,rma_count',
                'asset.productType:id,name,product_number',
                'project:id,name,code',
                'performer:id,name,email',
            ])
            ->whereHas('asset', fn (Builder $asset) => $asset->visibleTo($actor))
            ->when(! empty($filters['project_id']), fn (Builder $query) => $query->where('project_id', (int) $filters['project_id']))
            ->latest('id')
            ->limit(10000)
            ->get();

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'RMA date',
                'Recorded at',
                'Asset ID',
                'Project',
                'Product',
                'Product number',
                'Old serial',
                'New serial',
                'Reason',
                'Performed by',
                'RMA count',
            ]);

            foreach ($rows as $row) {
                fputcsv($handle, [
                    \App\Support\DateFormat::date($row->rma_date ?? $row->created_at),
                    \App\Support\DateFormat::dateTime($row->created_at),
                    $row->asset?->asset_code,
                    $row->project?->name,
                    $row->asset?->productType?->name,
                    $row->asset?->productType?->product_number,
                    $row->old_serial_number,
                    $row->new_serial_number,
                    $row->reason,
                    $row->performer?->name,
                    $row->asset?->rma_count,
                ]);
            }

            fclose($handle);
        }, 'nst-rma-history-'.now()->format('Ymd-His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
