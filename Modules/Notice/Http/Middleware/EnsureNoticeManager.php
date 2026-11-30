<?php

namespace Modules\Notice\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureNoticeManager
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! in_array((int) $user->role_id, config('notice.manager_role_ids', []), true)) {
            return response()->json([
                'data' => null,
                'message' => 'You are not allowed to manage notices.',
                'status' => 'error',
            ], 403);
        }

        return $next($request);
    }
}
