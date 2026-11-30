<?php

namespace Modules\Notice\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Department\Entities\Department;
use Modules\Designation\Entities\Designation;
use Modules\Notice\Entities\Notice;
use Modules\Notice\Jobs\PublishNoticeJob;

class NoticeService
{
    /**
     * Active users of the notice's company who match its targets.
     * A notice with no usable target matches nobody (never "everyone" by accident).
     */
    public function recipientsQuery(Notice $notice): Builder
    {
        $query = User::query()
            ->where('users.company_id', $notice->company_id)
            ->where('users.status', '!=', User::USER_DISABLE);

        $targets = $notice->targets;

        if ($targets->contains('target_type', Notice::TARGET_ALL)) {
            return $query;
        }

        $departments = $targets->where('target_type', Notice::TARGET_DEPARTMENT)->pluck('target_id')->all();
        $designations = $targets->where('target_type', Notice::TARGET_DESIGNATION)->pluck('target_id')->all();
        $users = $targets->where('target_type', Notice::TARGET_USER)->pluck('target_id')->all();

        if (! $departments && ! $designations && ! $users) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $w) use ($departments, $designations, $users) {
            if ($departments) {
                $w->orWhereIn('users.department_id', $departments);
            }
            if ($designations) {
                $w->orWhereIn('users.designation_id', $designations);
            }
            if ($users) {
                $w->orWhereIn('users.id', $users);
            }
        });
    }

    /**
     * Replace the notice's targets. Every target id must belong to the notice's company.
     *
     * @param  array<int, array{type: string, id: int|string|null}>  $targets
     */
    public function syncTargets(Notice $notice, array $targets): void
    {
        $rows = collect($targets)
            ->map(fn ($t) => [
                'type' => $t['type'],
                'id' => $t['type'] === Notice::TARGET_ALL ? null : (int) $t['id'],
            ])
            ->unique(fn ($t) => $t['type'].':'.$t['id'])
            ->values();

        if ($rows->contains('type', Notice::TARGET_ALL)) {
            $rows = collect([['type' => Notice::TARGET_ALL, 'id' => null]]);
        }

        $this->assertTargetsBelongToCompany($rows, $notice->company_id);

        $notice->targets()->delete();
        $notice->targets()->createMany(
            $rows->map(fn ($r) => ['target_type' => $r['type'], 'target_id' => $r['id']])->all()
        );
    }

    private function assertTargetsBelongToCompany($rows, int $companyId): void
    {
        $checks = [
            Notice::TARGET_DEPARTMENT => Department::query()->where('company_id', $companyId),
            Notice::TARGET_DESIGNATION => Designation::query()->where('company_id', $companyId),
            Notice::TARGET_USER => User::query()->where('company_id', $companyId),
        ];

        foreach ($checks as $type => $query) {
            $ids = $rows->where('type', $type)->pluck('id')->unique()->values();
            if ($ids->isEmpty()) {
                continue;
            }
            if ((clone $query)->whereIn('id', $ids)->count() !== $ids->count()) {
                throw ValidationException::withMessages([
                    'targets' => ["One or more selected {$type} targets are invalid."],
                ]);
            }
        }
    }

    /**
     * Flip draft/scheduled -> published exactly once, then fan out notifications in a queued job.
     * Returns false if the notice was already published (or the status changed meanwhile).
     */
    public function publish(Notice $notice, bool $sync = false): bool
    {
        $affected = Notice::query()
            ->whereKey($notice->id)
            ->whereIn('status', [Notice::STATUS_DRAFT, Notice::STATUS_SCHEDULED])
            ->update([
                'status' => Notice::STATUS_PUBLISHED,
                'published_at' => now(),
            ]);

        if (! $affected) {
            return false;
        }

        if ($sync) {
            PublishNoticeJob::dispatchSync($notice->id);
        } elseif (config('notice.notify_mode') === 'queue') {
            PublishNoticeJob::dispatch($notice->id);
        } else {
            // Runs right after the response is sent: works without a queue worker.
            PublishNoticeJob::dispatchAfterResponse($notice->id);
        }

        return true;
    }

    public function cleanBody(string $body): string
    {
        return config('notice.allow_html') ? $body : trim(strip_tags($body));
    }

    /**
     * @param  array<int, UploadedFile>  $files
     * @return array<int, array{name: string, path: string, size: int, mime: string}>
     */
    public function storeAttachments(array $files): array
    {
        $cfg = config('notice.attachment');
        $stored = [];

        foreach ($files as $file) {
            $name = Str::uuid()->toString().'.'.$file->extension();
            $path = $file->storeAs($cfg['path'], $name, $cfg['disk']);

            $stored[] = [
                'name' => $file->getClientOriginalName(),
                'path' => $path,
                'size' => $file->getSize(),
                'mime' => $file->getMimeType(),
            ];
        }

        return $stored;
    }

    /**
     * Remove attachments (by stored path) from a notice's list. Only paths the notice owns are touched.
     */
    public function removeAttachments(array $current, array $paths): array
    {
        $disk = Storage::disk(config('notice.attachment.disk'));

        return collect($current)->reject(function ($att) use ($paths, $disk) {
            if (in_array($att['path'], $paths, true)) {
                $disk->delete($att['path']);

                return true;
            }

            return false;
        })->values()->all();
    }
}
