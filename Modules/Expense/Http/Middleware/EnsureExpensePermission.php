<?php

namespace Modules\Expense\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Expense\Services\ExpensePermissions;
use Symfony\Component\HttpFoundation\Response;

/** Used as EnsureExpensePermission::class.':approve' (view | approve | pay | manage | export). */
class EnsureExpensePermission
{
    public function handle(Request $request, Closure $next, string $permission = 'view'): Response
    {
        if (! ExpensePermissions::allows($request->user(), $permission)) {
            return response()->json([
                'data' => null,
                'message' => 'Your role is not allowed to do this ('.$permission.').',
                'status' => 'error',
            ], 403);
        }

        return $next($request);
    }
}
