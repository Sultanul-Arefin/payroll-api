<?php

namespace Modules\Notice\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Notice\Entities\Notice;
use Modules\Notice\Http\Resources\NoticeResource;

/**
 * Employee side. Every query goes through visibleTo(), so a user can never
 * read a notice that isn't published, expired, or aimed at someone else.
 */
class NoticeController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();
        $search = trim((string) $request->input('search', ''));

        $notices = Notice::query()
            ->visibleTo($user)
            ->withExists(['reads as is_read' => fn (Builder $q) => $q->where('user_id', $user->id)])
            ->with('creator:id,name')
            ->when($search !== '', fn (Builder $q) => $q->where(function (Builder $w) use ($search) {
                $w->where('notices.title', 'like', "%{$search}%")
                    ->orWhere('notices.body', 'like', "%{$search}%");
            }))
            ->when($request->filled('priority'), fn (Builder $q) => $q->where('notices.priority', $request->input('priority')))
            ->when($request->boolean('unread'), fn (Builder $q) => $q->whereDoesntHave(
                'reads', fn (Builder $r) => $r->where('user_id', $user->id)
            ))
            ->orderByDesc('notices.is_pinned')
            ->orderByDesc('notices.published_at')
            ->paginate(min(max((int) $request->input('rows', 15), 1), 100));

        return NoticeResource::collection($notices);
    }

    public function unread_count()
    {
        $user = auth()->user();

        $count = Notice::query()
            ->visibleTo($user)
            ->whereDoesntHave('reads', fn (Builder $r) => $r->where('user_id', $user->id))
            ->count();

        return apiResponse(data: ['unread' => $count]);
    }

    public function show(int $id)
    {
        $user = auth()->user();

        $notice = Notice::query()
            ->visibleTo($user)
            ->withExists(['reads as is_read' => fn (Builder $q) => $q->where('user_id', $user->id)])
            ->with('creator:id,name')
            ->findOrFail($id);

        return apiResponse(data: new NoticeResource($notice));
    }

    public function read(int $id)
    {
        $user = auth()->user();

        $notice = Notice::query()->visibleTo($user)->findOrFail($id);

        // Composite primary key + insertOrIgnore = safe against double clicks / races.
        DB::table('notice_reads')->insertOrIgnore([
            'notice_id' => $notice->id,
            'user_id' => $user->id,
            'read_at' => now(),
        ]);

        // Also clear the matching bell notification, if any.
        try {
            $user->unreadNotifications()->where('data->notice_id', $notice->id)->update(['read_at' => now()]);
        } catch (\Throwable $e) {
            report($e);
        }

        return apiResponse(data: ['id' => $notice->id, 'is_read' => true], message: 'Notice marked as read');
    }
}
