<?php

namespace App\Http\Controllers;

use App\Catalog\CatalogRegistry;
use App\Models\ActivityLog;
use App\Models\Asset;
use App\Models\AssetRma;
use App\Models\CustomerPo;
use App\Models\SaasSubscription;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class NavCountController extends Controller
{
    /**
     * @var array<string, string>
     */
    private const CATALOG_PATHS = [
        '/categories' => 'categories',
        '/subcategories' => 'subcategories',
        '/manufacturers' => 'manufacturers',
        '/product-types' => 'product-types',
        '/projects' => 'projects',
        '/locations' => 'locations',
        '/customers' => 'customers',
        '/end-customers' => 'end-customers',
        '/contracts' => 'contracts',
        '/asset-statuses' => 'asset-statuses',
        '/currencies' => 'currencies',
    ];

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $counts = [];

        if ($user->hasPermission('dashboard', 'view')) {
            $until = Carbon::now()->addDays(90)->toDateString();
            $counts['/expiry'] = Asset::query()
                ->visibleTo($user)
                ->whereNotNull('warranty_end')
                ->whereDate('warranty_end', '<=', $until)
                ->count();
        }

        if ($user->hasPermission('assets', 'view')) {
            $counts['/assets'] = Asset::query()->visibleTo($user)->count();
        }

        if ($user->hasPermission('saas', 'view')) {
            $counts['/saas'] = SaasSubscription::query()->visibleTo($user)->count();
        }

        if ($user->hasPermission('customer-pos', 'view')) {
            $counts['/customer-pos'] = CustomerPo::query()->visibleTo($user)->count();
        }

        if ($user->hasPermission('assets', 'create')) {
            $counts['/incoming-assets'] = CustomerPo::query()->visibleTo($user)->count();
        }

        if ($user->hasPermission('rma', 'view')) {
            $counts['/rma'] = AssetRma::query()
                ->whereHas('asset', fn ($asset) => $asset->visibleTo($user))
                ->count();
        }

        foreach (self::CATALOG_PATHS as $path => $catalog) {
            $definition = CatalogRegistry::get($catalog);
            if ($user->hasPermission($definition['permission'], 'view')) {
                $counts[$path] = $definition['model']::query()->count();
            }
        }

        if ($user->hasPermission('activity', 'view')) {
            $counts['/activity'] = ActivityLog::query()->count();
        }

        if ($user->hasPermission('users', 'view')) {
            $counts['/users'] = User::query()->count();
        }

        $named = [];
        foreach ($counts as $path => $count) {
            $named[ltrim($path, '/')] = $count;
        }

        return response()->json(['data' => $named]);
    }
}
