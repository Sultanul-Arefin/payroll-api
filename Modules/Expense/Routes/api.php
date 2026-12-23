<?php

use Illuminate\Support\Facades\Route;
use Modules\Expense\Http\Controllers\ExpenseCategoryController;
use Modules\Expense\Http\Controllers\ExpenseController;
use Modules\Expense\Http\Controllers\MyExpenseController;
use Modules\Expense\Http\Middleware\EnsureExpensePermission as Can;

Route::middleware(['json.response'])->prefix('v1')->group(function () {
    Route::middleware(['auth:sanctum'])->group(function () {

        // Any logged-in user
        Route::get('expense-permissions', [ExpenseCategoryController::class, 'permissions'])->name('expenses.permissions');
        Route::get('expense-categories', [ExpenseCategoryController::class, 'index'])->name('expense_categories.index');

        Route::get('my-expenses/summary', [MyExpenseController::class, 'summary'])->name('expenses.mine.summary');
        Route::get('my-expenses', [MyExpenseController::class, 'index'])->name('expenses.mine.index');
        // Also used to re-send a rejected claim as a new one: add resubmit_from_id
        Route::post('my-expenses', [MyExpenseController::class, 'store'])->name('expenses.mine.store');
        Route::get('my-expenses/{id}', [MyExpenseController::class, 'show'])->whereNumber('id')->name('expenses.mine.show');
        // POST (not PUT) because the form carries receipt files
        Route::post('my-expenses/{id}', [MyExpenseController::class, 'update'])->whereNumber('id')->name('expenses.mine.update');
        Route::post('my-expenses/{id}/cancel', [MyExpenseController::class, 'cancel'])->whereNumber('id')->name('expenses.mine.cancel');

        // Admin side: every route needs "view", some also need a more specific permission
        Route::middleware([Can::class.':view'])->prefix('admin')->group(function () {
            Route::get('expenses/summary', [ExpenseController::class, 'summary'])->name('expenses.summary');
            Route::get('expenses/audit-log', [ExpenseController::class, 'auditLog'])->name('expenses.audit_log');
            Route::get('expenses/export', [ExpenseController::class, 'export'])->middleware(Can::class.':export')->name('expenses.export');
            Route::get('expenses', [ExpenseController::class, 'index'])->name('expenses.index');
            Route::get('expenses/{id}', [ExpenseController::class, 'show'])->whereNumber('id')->name('expenses.show');

            Route::post('expenses/{id}/approve', [ExpenseController::class, 'approve'])->whereNumber('id')->middleware(Can::class.':approve')->name('expenses.approve');
            Route::post('expenses/{id}/reject', [ExpenseController::class, 'reject'])->whereNumber('id')->middleware(Can::class.':approve')->name('expenses.reject');
            Route::post('expenses/{id}/reimburse', [ExpenseController::class, 'reimburse'])->whereNumber('id')->middleware(Can::class.':pay')->name('expenses.reimburse');

            Route::post('expense-categories', [ExpenseCategoryController::class, 'store'])->middleware(Can::class.':manage')->name('expense_categories.store');
            Route::put('expense-categories/{id}', [ExpenseCategoryController::class, 'update'])->whereNumber('id')->middleware(Can::class.':manage')->name('expense_categories.update');
            Route::delete('expense-categories/{id}', [ExpenseCategoryController::class, 'destroy'])->whereNumber('id')->middleware(Can::class.':manage')->name('expense_categories.destroy');
        });
    });
});
