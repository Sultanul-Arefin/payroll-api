<?php

namespace Modules\Asset\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAssetManager
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! in_array((int) $user->role_id, config('asset.manager_role_ids', []), true)) {
            return response()->json([
                'data' => null,
                'message' => 'You are not allowed to manage assets.',
                'status' => 'error',
            ], 403);
        }

        return $next($request);
    }
}
