<?php

use Illuminate\Support\Facades\Route;
use Modules\Notice\Http\Controllers\NoticeAdminController;
use Modules\Notice\Http\Controllers\NoticeController;
use Modules\Notice\Http\Middleware\EnsureNoticeManager;

Route::middleware(['json.response'])->prefix('v1')->group(function () {
    Route::middleware(['auth:sanctum'])->group(function () {

        // Employee side: notices visible to the logged-in user
        Route::get('notices', [NoticeController::class, 'index'])->name('notices.index');
        Route::get('notices/unread-count', [NoticeController::class, 'unread_count'])->name('notices.unread_count');
        Route::get('notices/{id}', [NoticeController::class, 'show'])->whereNumber('id')->name('notices.show');
        Route::post('notices/{id}/read', [NoticeController::class, 'read'])->whereNumber('id')->name('notices.read');

        // Admin side
        Route::middleware([EnsureNoticeManager::class])->prefix('admin')->group(function () {
            Route::get('notices', [NoticeAdminController::class, 'index'])->name('notices.admin.index');
            Route::post('notices', [NoticeAdminController::class, 'store'])->name('notices.admin.store');
            Route::get('notices/{id}', [NoticeAdminController::class, 'show'])->whereNumber('id')->name('notices.admin.show');
            // POST (not PATCH) because the form may carry file uploads
            Route::post('notices/{id}', [NoticeAdminController::class, 'update'])->whereNumber('id')->name('notices.admin.update');
            Route::post('notices/{id}/publish', [NoticeAdminController::class, 'publish'])->whereNumber('id')->name('notices.admin.publish');
            Route::get('notices/{id}/readers', [NoticeAdminController::class, 'readers'])->whereNumber('id')->name('notices.admin.readers');
            Route::delete('notices/{id}', [NoticeAdminController::class, 'destroy'])->whereNumber('id')->name('notices.admin.destroy');
        });
    });
});
