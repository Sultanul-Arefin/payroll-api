<?php

namespace Modules\Pension\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePensionManager
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! in_array((int) $user->role_id, config('pension.manager_role_ids', []), true)) {
            return response()->json([
                'data' => null,
                'message' => 'You are not allowed to view pension details of all employees.',
                'status' => 'error',
            ], 403);
        }

        return $next($request);
    }
}
