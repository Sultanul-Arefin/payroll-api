<?php

namespace Modules\Notice\Console;

use Illuminate\Console\Command;
use Modules\Notice\Entities\Notice;
use Modules\Notice\Jobs\PublishNoticeJob;

class NotifyNoticeRecipients extends Command
{
    protected $signature = 'notice:notify {id : Id of a published notice}';

    protected $description = 'Send the bell notification of a published notice to recipients who have not received it yet';

    public function handle(): int
    {
        $notice = Notice::query()->find($this->argument('id'));

        if (! $notice) {
            $this->error('Notice not found.');

            return self::FAILURE;
        }

        if ($notice->status !== Notice::STATUS_PUBLISHED) {
            $this->error('Notice is not published.');

            return self::FAILURE;
        }

        // Runs immediately (no queue worker needed). Skips users who already have it.
        PublishNoticeJob::dispatchSync($notice->id);

        $this->info("Notifications sent for notice #{$notice->id}.");

        return self::SUCCESS;
    }
}
