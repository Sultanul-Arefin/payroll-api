<?php

namespace Modules\Notice\Console;

use Illuminate\Console\Command;
use Modules\Notice\Entities\Notice;
use Modules\Notice\Services\NoticeService;

class PublishScheduledNotices extends Command
{
    protected $signature = 'notice:publish-scheduled';

    protected $description = 'Publish scheduled notices whose publish time has arrived';

    public function handle(NoticeService $service): int
    {
        $count = 0;

        Notice::query()
            ->where('status', Notice::STATUS_SCHEDULED)
            ->where('publish_at', '<=', now())
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->orderBy('id')
            ->each(function (Notice $notice) use ($service, &$count) {
                if ($service->publish($notice, true)) {
                    $count++;
                }
            });

        $this->info("Published {$count} scheduled notice(s).");

        return self::SUCCESS;
    }
}
