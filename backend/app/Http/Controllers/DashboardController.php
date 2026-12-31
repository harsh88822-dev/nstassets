<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\User;
use App\Services\GlobalSearchService;
use App\Services\PoReconciliationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __construct(
        private readonly GlobalSearchService $search,
        private readonly PoReconciliationService $reconciliation,
    ) {}

    public function index(Request $request): JsonResponse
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

        $expiredCount = (clone $withWarranty)->whereDate('warranty_end', '<', $today)->count();
        $expiringCount = (clone $withWarranty)->whereBetween('warranty_end', [$today, $expiringUntil])->count();

        $recent = (clone $assets)
            ->with(['productType:id,name', 'location:id,name', 'assetStatus:id,name'])
            ->latest('id')
            ->limit(8)
            ->get()
            ->map(fn (Asset $asset): array => $this->unitRow($asset))
            ->values();

        $expiryPreview = $this->expiryQuery($user, 'attention', 90)
            ->with(['productType:id,name', 'location:id,name', 'assetStatus:id,name', 'project:id,name'])
            ->orderBy('warranty_end')
            ->limit(8)
            ->get()
            ->map(fn (Asset $asset): array => $this->unitRow($asset, true))
            ->values();

        return response()->json([
            'total' => (clone $assets)->count(),
            'spare' => (clone $assets)->where('usage_status', 'spare')->count(),
            'statuses' => $statuses,
            'warranties' => [
                'expired' => $expiredCount,
                'expiring_90' => $expiringCount,
                'attention' => $expiredCount + $expiringCount,
            ],
            'expiry' => $expiryPreview,
            'recent' => $recent,
            'reconciliation' => $user->hasPermission('po-assets', 'view') || $user->hasPermission('customer-pos', 'view')
                ? $this->reconciliation->dashboard($user)
                : null,
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:255'],
        ]);

        return response()->json([
            'data' => $this->search->search($user, $validated['q']),
        ]);
    }

    public function expiry(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'focus' => ['nullable', 'in:attention,expired,expiring'],
            'days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'search' => ['nullable', 'string', 'max:255'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $focus = $validated['focus'] ?? 'attention';
        $days = (int) ($validated['days'] ?? 90);
        $perPage = min(100, max(1, (int) ($validated['per_page'] ?? 20)));

        $query = $this->expiryQuery($user, $focus, $days)
            ->with(['productType:id,name', 'location:id,name', 'assetStatus:id,name', 'project:id,name']);

        if (! empty($validated['search'])) {
            $term = '%'.$validated['search'].'%';
            $query->where(function ($inner) use ($term): void {
                $inner->where('asset_code', 'like', $term)
                    ->orWhere('serial_number', 'like', $term)
                    ->orWhereHas('productType', fn ($product) => $product->where('name', 'like', $term)->orWhere('product_number', 'like', $term))
                    ->orWhereHas('project', fn ($project) => $project->where('name', 'like', $term)->orWhere('code', 'like', $term))
                    ->orWhereHas('location', fn ($location) => $location->where('name', 'like', $term));
            });
        }

        $page = $query->orderBy('warranty_end')->orderBy('asset_code')->paginate($perPage);
        $today = now()->startOfDay();

        $rows = collect($page->items())->map(function (Asset $asset) use ($today, $days): array {
            $row = $this->unitRow($asset, true);
            $remaining = null;
            if ($asset->warranty_end) {
                $end = $asset->warranty_end->copy()->startOfDay();
                $remaining = (int) $today->diffInDays($end);
                if ($end->lt($today)) {
                    $remaining *= -1;
                }
            }
            $row['days_remaining'] = $remaining;
            $row['warranty_start'] = $asset->warranty_start?->toDateString();

            return $row;
        })->values();

        $base = Asset::query()->visibleTo($user)->whereNotNull('warranty_end');
        $until = $today->copy()->addDays($days)->toDateString();

        return response()->json([
            'data' => $rows,
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
                'per_page' => $page->perPage(),
            ],
            'summary' => [
                'expired' => (clone $base)->whereDate('warranty_end', '<', $today->toDateString())->count(),
                'expiring' => (clone $base)->whereBetween('warranty_end', [$today->toDateString(), $until])->count(),
                'days' => $days,
                'focus' => $focus,
            ],
        ]);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<Asset>
     */
    private function expiryQuery(User $user, string $focus, int $days)
    {
        $today = now()->startOfDay();
        $until = $today->copy()->addDays($days);
        $query = Asset::query()->visibleTo($user)->whereNotNull('warranty_end');

        if ($focus === 'expired') {
            $query->whereDate('warranty_end', '<', $today->toDateString());
        } elseif ($focus === 'expiring') {
            $query->whereBetween('warranty_end', [$today->toDateString(), $until->toDateString()]);
        } else {
            $query->whereDate('warranty_end', '<=', $until->toDateString());
        }

        return $query;
    }

    /**
     * @return array<string, mixed>
     */
    private function unitRow(Asset $asset, bool $withExtras = false): array
    {
        $row = [
            'id' => $asset->id,
            'asset_code' => $asset->asset_code,
            'product_name' => $asset->productType?->name,
            'location' => $asset->location?->name,
            'status' => $asset->assetStatus?->name,
            'warranty_status' => $this->warrantyStatus($asset->warranty_end),
            'warranty_end' => $asset->warranty_end?->toDateString(),
        ];

        if ($withExtras) {
            $row['serial_number'] = $asset->serial_number;
            $row['project'] = $asset->project?->name;
        }

        return $row;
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
