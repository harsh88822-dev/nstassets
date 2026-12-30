<?php

use App\Catalog\CatalogRegistry;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AssetController;
use App\Http\Controllers\AssetImportController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CustomerPoController;
use App\Http\Controllers\PoAssetEntryController;
use App\Http\Controllers\VendorOrderController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LocationPlaceController;
use App\Http\Controllers\PreferenceController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RmaController;
use App\Http\Controllers\SaasSubscriptionController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:login');
    Route::post('auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:login');

    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::put('auth/profile', [AuthController::class, 'updateProfile']);
        Route::put('auth/password', [AuthController::class, 'updatePassword']);

        Route::get('dashboard', [DashboardController::class, 'index'])->middleware('permission:dashboard,view');
        Route::get('dashboard/search', [DashboardController::class, 'search'])->middleware('permission:dashboard,view');
        Route::get('dashboard/expiry', [DashboardController::class, 'expiry'])->middleware('permission:dashboard,view');

        Route::get('reports', [ReportController::class, 'index'])->middleware('permission:reports,view');
        Route::get('reports/{type}', [ReportController::class, 'show'])->middleware('permission:reports,view');
        Route::get('reports/{type}/export', [ReportController::class, 'export'])->middleware('permission:reports,export');

        Route::get('activity', [ActivityController::class, 'index'])->middleware('permission:activity,view');
        Route::get('preferences', [PreferenceController::class, 'show']);
        Route::get('currencies/{id}/history', [CatalogController::class, 'currencyHistory'])->whereNumber('id')->middleware('permission:settings,view');

        Route::get('rmas', [RmaController::class, 'index'])->middleware('permission:rma,view');
        Route::get('rmas/serials', [RmaController::class, 'serials'])->middleware('permission:rma,view');
        Route::get('rmas/export', [RmaController::class, 'export'])->middleware('permission:rma,export');
        Route::post('rmas', [RmaController::class, 'store'])->middleware('permission:rma,create');

        Route::get('roles', [RoleController::class, 'index'])->middleware('permission:users,view');

        Route::get('users', [UserController::class, 'index'])->middleware('permission:users,view');
        Route::post('users', [UserController::class, 'store'])->middleware('permission:users,create');
        Route::get('users/{user}', [UserController::class, 'show'])->middleware('permission:users,view');
        Route::put('users/{user}', [UserController::class, 'update'])->middleware('permission:users,edit');
        Route::delete('users/{user}', [UserController::class, 'destroy'])->middleware('permission:users,delete');

        Route::get('assets', [AssetController::class, 'index'])->middleware('permission:assets,view');
        Route::get('assets/assignees', [AssetController::class, 'assignees'])->middleware('permission:assets,view');
        Route::get('assets/import/template', [AssetImportController::class, 'template'])->middleware('permission:assets,create');
        Route::post('assets/import', [AssetImportController::class, 'store'])->middleware('permission:assets,create');
        Route::post('assets/reserve', [AssetController::class, 'reserve'])->middleware('permission:assets,create');
        Route::get('assets/by-code/{code}', [AssetController::class, 'showByCode'])->middleware('permission:assets,view');
        Route::post('assets', [AssetController::class, 'store'])->middleware('permission:assets,create');
        Route::get('assets/{asset}', [AssetController::class, 'show'])->whereNumber('asset')->middleware('permission:assets,view');
        Route::put('assets/{asset}', [AssetController::class, 'update'])->whereNumber('asset')->middleware('permission:assets,edit');
        Route::delete('assets/{asset}', [AssetController::class, 'destroy'])->whereNumber('asset')->middleware('permission:assets,delete');

        Route::get('saas', [SaasSubscriptionController::class, 'index'])->middleware('permission:saas,view');
        Route::post('saas', [SaasSubscriptionController::class, 'store'])->middleware('permission:saas,create');
        Route::get('saas/{subscription}', [SaasSubscriptionController::class, 'show'])->whereNumber('subscription')->middleware('permission:saas,view');
        Route::put('saas/{subscription}', [SaasSubscriptionController::class, 'update'])->whereNumber('subscription')->middleware('permission:saas,edit');
        Route::delete('saas/{subscription}', [SaasSubscriptionController::class, 'destroy'])->whereNumber('subscription')->middleware('permission:saas,delete');

        Route::get('po-assets', [PoAssetEntryController::class, 'orders'])->middleware('permission:assets,create');
        Route::get('po-assets/{customerPo}', [PoAssetEntryController::class, 'show'])->whereNumber('customerPo')->middleware('permission:assets,create');
        Route::get('po-assets/{customerPo}/excel', [PoAssetEntryController::class, 'excel'])->whereNumber('customerPo')->middleware('permission:assets,create');
        Route::post('po-assets/{customerPo}/excel', [PoAssetEntryController::class, 'upload'])->whereNumber('customerPo')->middleware('permission:assets,create');
        Route::put('po-assets/{customerPo}/draft', [PoAssetEntryController::class, 'draft'])->whereNumber('customerPo')->middleware('permission:assets,create');
        Route::post('po-assets/{customerPo}', [PoAssetEntryController::class, 'store'])->whereNumber('customerPo')->middleware('permission:assets,create');

        Route::get('customer-pos', [CustomerPoController::class, 'index'])->middleware('permission:customer-pos,view');
        Route::get('customer-pos/import/template', [CustomerPoController::class, 'template'])->middleware('permission:customer-pos,create');
        Route::post('customer-pos/import', [CustomerPoController::class, 'import'])->middleware('permission:customer-pos,create');
        Route::post('customer-pos', [CustomerPoController::class, 'store'])->middleware('permission:customer-pos,create');
        Route::get('customer-pos/{customerPo}', [CustomerPoController::class, 'show'])->whereNumber('customerPo')->middleware('permission:customer-pos,view');
        Route::put('customer-pos/{customerPo}', [CustomerPoController::class, 'update'])->whereNumber('customerPo')->middleware('permission:customer-pos,edit');
        Route::delete('customer-pos/{customerPo}', [CustomerPoController::class, 'destroy'])->whereNumber('customerPo')->middleware('permission:customer-pos,delete');

        Route::get('vendor-orders', [VendorOrderController::class, 'index'])->middleware('permission:vendor-orders,view');
        Route::get('vendor-orders/customer-pos', [VendorOrderController::class, 'customerPos'])->middleware('permission:vendor-orders,view');
        Route::get('vendor-orders/customer-pos/{customerPo}', [VendorOrderController::class, 'customerPo'])->whereNumber('customerPo')->middleware('permission:vendor-orders,view');
        Route::post('vendor-orders', [VendorOrderController::class, 'store'])->middleware('permission:vendor-orders,create');
        Route::get('vendor-orders/{vendorOrder}', [VendorOrderController::class, 'show'])->whereNumber('vendorOrder')->middleware('permission:vendor-orders,view');
        Route::put('vendor-orders/{vendorOrder}', [VendorOrderController::class, 'update'])->whereNumber('vendorOrder')->middleware('permission:vendor-orders,edit');
        Route::delete('vendor-orders/{vendorOrder}', [VendorOrderController::class, 'destroy'])->whereNumber('vendorOrder')->middleware('permission:vendor-orders,delete');

        Route::get('locations/places', [LocationPlaceController::class, 'index']);

        foreach (array_keys(CatalogRegistry::all()) as $catalog) {
            $permission = CatalogRegistry::get($catalog)['permission'];
            Route::get($catalog, [CatalogController::class, 'index'])->defaults('catalog', $catalog)->middleware("permission:{$permission},view");
            Route::post($catalog, [CatalogController::class, 'store'])->defaults('catalog', $catalog)->middleware("permission:{$permission},create");
            Route::get("{$catalog}/{id}", [CatalogController::class, 'show'])->defaults('catalog', $catalog)->whereNumber('id')->middleware("permission:{$permission},view");
            Route::put("{$catalog}/{id}", [CatalogController::class, 'update'])->defaults('catalog', $catalog)->whereNumber('id')->middleware("permission:{$permission},edit");
            Route::delete("{$catalog}/{id}", [CatalogController::class, 'destroy'])->defaults('catalog', $catalog)->whereNumber('id')->middleware("permission:{$permission},delete");
        }
    });
});
