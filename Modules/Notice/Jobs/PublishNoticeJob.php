<?php

namespace Modules\Notice\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Modules\Notice\Entities\Notice;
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

        $service->recipientsQuery($notice)
            ->when($notice->created_by, fn ($q) => $q->where('users.id', '!=', $notice->created_by))
            ->chunkById(200, function ($users) use ($data) {
                Notification::send($users, new NoticePublishedNotification($data));
            }, 'users.id', 'id');
    }
}
