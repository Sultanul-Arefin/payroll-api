<?php

namespace Modules\Notice\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Notice\Entities\Notice;
use Modules\Notice\Http\Requests\SaveNoticeRequest;
use Modules\Notice\Http\Resources\NoticeResource;
use Modules\Notice\Services\NoticeService;

/**
 * Admin side. Access is gated by EnsureNoticeManager; every query is company-scoped.
 */
class NoticeAdminController extends Controller
{
    public function __construct(private NoticeService $service)
    {
    }

    private function findOwn(int $id): Notice
    {
        return Notice::query()
            ->forCompany(auth()->user()->company_id)
            ->findOrFail($id);
    }

    public function index(Request $request)
    {
        $search = trim((string) $request->input('search', ''));

        $notices = Notice::query()
            ->forCompany(auth()->user()->company_id)
            ->with(['creator:id,name', 'targets'])
            ->withCount('reads')
            ->when($request->filled('status'), fn (Builder $q) => $q->where('notices.status', $request->input('status')))
            ->when($search !== '', fn (Builder $q) => $q->where('notices.title', 'like', "%{$search}%"))
            ->orderByDesc('notices.id')
            ->paginate(min(max((int) $request->input('rows', 15), 1), 100));

        return NoticeResource::collection($notices);
    }

    public function show(int $id)
    {
        $notice = Notice::query()
            ->forCompany(auth()->user()->company_id)
            ->with(['creator:id,name', 'targets'])
            ->withCount('reads')
            ->findOrFail($id);

        return apiResponse(data: [
            'notice' => new NoticeResource($notice),
            'recipients_count' => $notice->status === Notice::STATUS_PUBLISHED
                ? $this->service->recipientsQuery($notice)->count()
                : null,
        ]);
    }

    public function store(SaveNoticeRequest $request)
    {
        $user = auth()->user();
        $action = $request->input('action');

        $notice = DB::transaction(function () use ($request, $user, $action) {
            $notice = Notice::create([
                'company_id' => $user->company_id,
                'title' => $request->input('title'),
                'body' => $this->service->cleanBody($request->input('body')),
                'priority' => $request->input('priority'),
                'is_pinned' => $request->boolean('is_pinned'),
                'send_email' => $request->boolean('send_email'),
                'status' => $action === 'schedule' ? Notice::STATUS_SCHEDULED : Notice::STATUS_DRAFT,
                'publish_at' => $action === 'schedule' ? $request->input('publish_at') : null,
                'expires_at' => $request->input('expires_at'),
                'attachments' => $this->service->storeAttachments($request->file('attachments', [])),
                'created_by' => $user->id,
            ]);

            $this->service->syncTargets($notice, $request->input('targets'));

            return $notice;
        });

        if ($action === 'publish') {
            $this->service->publish($notice);
        }

        return apiResponse(
            data: new NoticeResource($notice->fresh(['targets', 'creator'])),
            message: match ($action) {
                'publish' => 'Notice published successfully',
                'schedule' => 'Notice scheduled successfully',
                default => 'Notice saved as draft',
            },
            statusCode: 201
        );
    }

    public function update(SaveNoticeRequest $request, int $id)
    {
        $notice = $this->findOwn($id);

        DB::transaction(function () use ($request, $notice) {
            $attachments = $this->service->removeAttachments(
                $notice->attachments ?? [],
                (array) $request->input('remove_attachments', [])
            );
            $attachments = array_merge(
                $attachments,
                $this->service->storeAttachments($request->file('attachments', []))
            );

            $notice->fill([
                'title' => $request->input('title'),
                'body' => $this->service->cleanBody($request->input('body')),
                'priority' => $request->input('priority'),
                'is_pinned' => $request->boolean('is_pinned', $notice->is_pinned),
                // Email goes out when the notice is published; changing this on a published notice has no effect.
                'send_email' => $request->boolean('send_email', $notice->send_email),
                'expires_at' => $request->input('expires_at'),
                'attachments' => $attachments,
            ]);

            // Re-scheduling is only possible while the notice has not gone out yet.
            if ($notice->status === Notice::STATUS_SCHEDULED && $request->filled('publish_at')) {
                $notice->publish_at = $request->input('publish_at');
            }

            $notice->save();
            $this->service->syncTargets($notice, $request->input('targets'));
        });

        return apiResponse(
            data: new NoticeResource($notice->fresh(['targets', 'creator'])),
            message: 'Notice updated successfully'
        );
    }

    public function publish(int $id)
    {
        $notice = $this->findOwn($id);

        if ($notice->expires_at && $notice->expires_at->isPast()) {
            return apiResponse(data: null, message: 'This notice has already expired.', status: 'error', statusCode: 422);
        }

        if (! $this->service->publish($notice)) {
            return apiResponse(data: null, message: 'This notice is already published.', status: 'error', statusCode: 422);
        }

        return apiResponse(data: ['id' => $notice->id, 'status' => Notice::STATUS_PUBLISHED], message: 'Notice published successfully');
    }

    /**
     * Who has read the notice and who hasn't (among the people it was aimed at).
     * ?status=read|unread  ?search=name/email  ?rows=
     */
    public function readers(Request $request, int $id)
    {
        $notice = $this->findOwn($id);
        $notice->load('targets');

        $base = $this->service->recipientsQuery($notice)
            ->leftJoin('notice_reads', function ($join) use ($notice) {
                $join->on('notice_reads.user_id', '=', 'users.id')
                    ->where('notice_reads.notice_id', '=', $notice->id);
            });

        $total = (clone $base)->count();
        $read = (clone $base)->whereNotNull('notice_reads.read_at')->count();

        $search = trim((string) $request->input('search', ''));

        $readers = $base
            ->select('users.id', 'users.name', 'users.email', 'users.department_id', 'notice_reads.read_at')
            ->with('department:id,department_name')
            ->when($request->input('status') === 'read', fn (Builder $q) => $q->whereNotNull('notice_reads.read_at'))
            ->when($request->input('status') === 'unread', fn (Builder $q) => $q->whereNull('notice_reads.read_at'))
            ->when($search !== '', fn (Builder $q) => $q->where(function (Builder $w) use ($search) {
                $w->where('users.name', 'like', "%{$search}%")->orWhere('users.email', 'like', "%{$search}%");
            }))
            ->orderBy('users.name')
            ->paginate(min(max((int) $request->input('rows', 25), 1), 100))
            ->through(fn ($u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'department' => $u->department?->department_name,
                'is_read' => $u->read_at !== null,
                'read_at' => $u->read_at,
            ]);

        return apiResponse(data: [
            'summary' => ['total' => $total, 'read' => $read, 'unread' => $total - $read],
            'readers' => $readers,
        ]);
    }

    public function destroy(int $id)
    {
        $this->findOwn($id)->delete();

        return apiResponse(data: null, message: 'Notice deleted successfully');
    }
}
