<?php

namespace Modules\Notice\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Notice\Entities\Notice;
use Modules\Notice\Notifications\NoticeEmailNotification;
use Modules\Notice\Notifications\NoticePublishedNotification;
use Modules\Notice\Services\NoticeService;

class PublishNoticeJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // Retrying would notify people twice.
    public int $tries = 1;

    public function __construct(public int $noticeId)
    {
    }

    public function handle(NoticeService $service): void
    {
        $notice = Notice::query()->with(['targets', 'creator'])->find($this->noticeId);

        if (! $notice || $notice->status !== Notice::STATUS_PUBLISHED) {
            return;
        }

        $creator = $notice->creator;

        $data = [
            'title' => $notice->title,
            'description' => Str::limit(strip_tags($notice->body), 120),
            'action' => [
                'name' => $creator?->name,
                'email' => $creator?->email,
                'phone' => $creator?->phone,
            ],
            'action_at' => now()->format('Y-m-d H:i:s'),
            'color' => match ($notice->priority) {
                'urgent' => 'red',
                'important' => 'orange',
                default => '',
            },
            'notice_id' => $notice->id,
            'priority' => $notice->priority,
        ];

        $emailData = null;
        if ($notice->send_email) {
            $disk = Storage::disk(config('notice.attachment.disk'));
            $emailData = [
                'notice_id' => $notice->id,
                'title' => $notice->title,
                'body' => Str::limit(strip_tags($notice->body), 3000),
                'priority' => $notice->priority,
                'from' => $creator?->name,
                'attachments' => collect($notice->attachments ?? [])->map(fn ($a) => [
                    'name' => $a['name'],
                    'url' => $disk->url($a['path']),
                ])->all(),
            ];
        }

        // Users who already got this notice's notification (makes re-running safe).
        $already = DB::table('notifications')
            ->where('data', 'like', '%"notice_id":'.$notice->id.',%')
            ->pluck('notifiable_id')
            ->flip();

        $service->recipientsQuery($notice)
            ->when($notice->created_by, fn ($q) => $q->where('users.id', '!=', $notice->created_by))
            ->chunkById(200, function ($users) use ($data, $emailData, $already) {
                $users = $users->reject(fn ($u) => $already->has($u->id));
                if ($users->isEmpty()) {
                    return;
                }

                // 1) Bell notification (fast, database)
                Notification::send($users, new NoticePublishedNotification($data));

                // 2) Email (queued per user; a bad address never stops the rest)
                if ($emailData) {
                    foreach ($users as $user) {
                        if (! filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
                            continue;
                        }
                        try {
                            $user->notify(new NoticeEmailNotification($emailData));
                        } catch (\Throwable $e) {
                            report($e);
                        }
                    }
                }
            }, 'users.id', 'id');
    }
}
