<?php

use Illuminate\Support\Facades\Route;
use Modules\Pension\Http\Controllers\MyPensionController;
use Modules\Pension\Http\Controllers\PensionController;
use Modules\Pension\Http\Middleware\EnsurePensionManager;

Route::middleware(['json.response'])->prefix('v1')->group(function () {
    Route::middleware(['auth:sanctum'])->group(function () {

        // Any logged-in user: my own pension total + month-wise details
        Route::get('my-pension', [MyPensionController::class, 'index'])->name('pension.mine');

        // Admin: everyone's pension
        Route::middleware([EnsurePensionManager::class])->prefix('admin')->group(function () {
            Route::get('pension/summary', [PensionController::class, 'summary'])->name('pension.summary');
            Route::get('pension/employee/{userId}', [PensionController::class, 'employee'])->whereNumber('userId')->name('pension.employee');
        });
    });
});
