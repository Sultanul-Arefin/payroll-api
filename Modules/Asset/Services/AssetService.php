<?php

namespace Modules\Asset\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Asset\Entities\Asset;
use Modules\Asset\Entities\AssetAssignment;
use Modules\Asset\Notifications\AssetActivityNotification;

class AssetService
{
    /**
     * Give an available asset to an employee. Locks the asset row so two admins
     * can never assign the same asset at the same time.
     */
    public function assign(Asset $asset, int $employeeId, array $data, User $actor): AssetAssignment
    {
        $employee = User::query()
            ->where('company_id', $actor->company_id)
            ->where('status', '!=', User::USER_DISABLE)
            ->find($employeeId);

        if (! $employee) {
            throw ValidationException::withMessages(['user_id' => ['The selected employee is invalid.']]);
        }

        $assignment = DB::transaction(function () use ($asset, $employee, $data, $actor) {
            $locked = Asset::query()->whereKey($asset->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== Asset::STATUS_AVAILABLE) {
                throw ValidationException::withMessages([
                    'asset' => ["This asset is {$locked->status}, so it cannot be assigned."],
                ]);
            }

            $assignment = AssetAssignment::create([
                'company_id' => $locked->company_id,
                'asset_id' => $locked->id,
                'user_id' => $employee->id,
                'assigned_at' => $data['assigned_at'],
                'assigned_by' => $actor->id,
                'condition_on_assign' => $data['condition_on_assign'] ?? $locked->condition,
                'assign_note' => $data['assign_note'] ?? null,
            ]);

            $locked->update(['status' => Asset::STATUS_ASSIGNED]);

            return $assignment;
        });

        $this->notify(
            $employee, $actor, $asset, 'Asset assigned to you',
            "{$asset->name} ({$asset->asset_tag}) has been assigned to you."
        );

        return $assignment;
    }

    /**
     * Take an asset back from the employee holding it.
     * status_after decides what happens to it next (available, maintenance, retired, lost).
     */
    public function returnAsset(Asset $asset, array $data, User $actor): AssetAssignment
    {
        $assignment = DB::transaction(function () use ($asset, $data, $actor) {
            $locked = Asset::query()->whereKey($asset->id)->lockForUpdate()->firstOrFail();

            $open = AssetAssignment::query()
                ->where('asset_id', $locked->id)
                ->whereNull('returned_at')
                ->lockForUpdate()
                ->first();

            if (! $open) {
                throw ValidationException::withMessages(['asset' => ['This asset is not assigned to anyone.']]);
            }

            if (Carbon::parse($data['returned_at'])->lt($open->assigned_at)) {
                throw ValidationException::withMessages([
                    'returned_at' => ['The return date cannot be before the assignment date.'],
                ]);
            }

            $open->update([
                'returned_at' => $data['returned_at'],
                'received_by' => $actor->id,
                'condition_on_return' => $data['condition_on_return'],
                'return_note' => $data['return_note'] ?? null,
            ]);

            $locked->update([
                'status' => $data['status_after'],
                'condition' => $data['condition_on_return'],
            ]);

            return $open;
        });

        if ($assignment->user) {
            $this->notify(
                $assignment->user, $actor, $asset, 'Asset returned',
                "{$asset->name} ({$asset->asset_tag}) has been marked as returned."
            );
        }

        return $assignment;
    }

    /** An asset that is with someone must be returned first. */
    public function assertDeletable(Asset $asset): void
    {
        if ($asset->status === Asset::STATUS_ASSIGNED) {
            throw ValidationException::withMessages([
                'asset' => ['This asset is assigned to an employee. Return it before deleting.'],
            ]);
        }
    }

    private function notify(User $employee, User $actor, Asset $asset, string $title, string $description): void
    {
        try {
            $employee->notify(new AssetActivityNotification([
                'title' => $title,
                'description' => $description,
                'action' => ['name' => $actor->name, 'email' => $actor->email, 'phone' => $actor->phone],
                'action_at' => now()->format('Y-m-d H:i:s'),
                'color' => '',
                'asset_id' => $asset->id,
            ]));
        } catch (\Throwable $e) {
            report($e); // a failed bell notification must never undo the assignment
        }
    }
}
