<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $assets = Asset::query()->visibleTo($user);

        $statuses = (clone $assets)
            ->join('asset_statuses', 'asset_statuses.id', '=', 'assets.asset_status_id')
            ->select('asset_statuses.name', DB::raw('count(*) as total'))
            ->groupBy('asset_statuses.id', 'asset_statuses.name')
            ->orderBy('asset_statuses.name')
            ->get()
            ->map(fn ($row): array => [
                'name' => $row->name,
                'total' => (int) $row->total,
            ])
            ->values();

        $today = Carbon::now()->toDateString();
        $expiringUntil = Carbon::now()->addDays(90)->toDateString();
        $withWarranty = (clone $assets)->whereNotNull('warranty_end');

        $recent = (clone $assets)
            ->with(['productType:id,name', 'location:id,name', 'assetStatus:id,name'])
            ->latest('id')
            ->limit(8)
            ->get()
            ->map(fn (Asset $asset): array => [
                'id' => $asset->id,
                'asset_code' => $asset->asset_code,
                'product_name' => $asset->productType?->name,
                'location' => $asset->location?->name,
                'status' => $asset->assetStatus?->name,
                'warranty_status' => $this->warrantyStatus($asset->warranty_end),
            ])
            ->values();

        return response()->json([
            'total' => (clone $assets)->count(),
            'statuses' => $statuses,
            'warranties' => [
                'expired' => (clone $withWarranty)->whereDate('warranty_end', '<', $today)->count(),
                'expiring_90' => (clone $withWarranty)->whereBetween('warranty_end', [$today, $expiringUntil])->count(),
            ],
            'recent' => $recent,
        ]);
    }

    private function warrantyStatus(mixed $end): string
    {
        if ($end === null) {
            return 'none';
        }

        $date = Carbon::parse($end)->startOfDay();
        $today = now()->startOfDay();

        if ($date->lt($today)) {
            return 'expired';
        }

        if ($date->lte($today->copy()->addDays(90))) {
            return 'expiring';
        }

        return 'active';
    }
}
