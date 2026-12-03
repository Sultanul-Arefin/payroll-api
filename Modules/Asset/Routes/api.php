<?php

use Illuminate\Support\Facades\Route;
use Modules\Asset\Http\Controllers\AssetCategoryController;
use Modules\Asset\Http\Controllers\AssetController;
use Modules\Asset\Http\Controllers\MyAssetController;
use Modules\Asset\Http\Middleware\EnsureAssetManager;

Route::middleware(['json.response'])->prefix('v1')->group(function () {
    Route::middleware(['auth:sanctum'])->group(function () {

        // Any logged-in user: assets currently assigned to me + my history
        Route::get('my-assets', [MyAssetController::class, 'index'])->name('assets.mine');

        // Admin side
        Route::middleware([EnsureAssetManager::class])->prefix('admin')->group(function () {
            Route::get('assets/summary', [AssetController::class, 'summary'])->name('assets.summary');
            Route::get('assets/employee/{userId}', [AssetController::class, 'employee'])->whereNumber('userId')->name('assets.employee');

            Route::get('assets', [AssetController::class, 'index'])->name('assets.index');
            Route::post('assets', [AssetController::class, 'store'])->name('assets.store');
            Route::get('assets/{id}', [AssetController::class, 'show'])->whereNumber('id')->name('assets.show');
            Route::put('assets/{id}', [AssetController::class, 'update'])->whereNumber('id')->name('assets.update');
            Route::delete('assets/{id}', [AssetController::class, 'destroy'])->whereNumber('id')->name('assets.destroy');
            Route::post('assets/{id}/assign', [AssetController::class, 'assign'])->whereNumber('id')->name('assets.assign');
            Route::post('assets/{id}/return', [AssetController::class, 'return'])->whereNumber('id')->name('assets.return');

            Route::get('asset-categories', [AssetCategoryController::class, 'index'])->name('asset_categories.index');
            Route::post('asset-categories', [AssetCategoryController::class, 'store'])->name('asset_categories.store');
            Route::put('asset-categories/{id}', [AssetCategoryController::class, 'update'])->whereNumber('id')->name('asset_categories.update');
            Route::delete('asset-categories/{id}', [AssetCategoryController::class, 'destroy'])->whereNumber('id')->name('asset_categories.destroy');
        });
    });
});
