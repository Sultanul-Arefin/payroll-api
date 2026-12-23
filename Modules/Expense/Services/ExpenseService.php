<?php

namespace Modules\Expense\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Expense\Entities\ExpenseAuditLog;
use Modules\Expense\Entities\ExpenseCategory;
use Modules\Expense\Entities\ExpenseClaim;
use Modules\Expense\Entities\ExpenseReceiptHash;
use Modules\Expense\Notifications\ExpenseActivityNotification;

class ExpenseService
{
    /** A claim in one of these states "uses up" its receipts, its amount and its day. */
    private const ACTIVE = [ExpenseWorkflow::PENDING, ExpenseWorkflow::APPROVED, ExpenseWorkflow::REIMBURSED];

    // ---------------------------------------------------------------- employee

    /**
     * Submit a claim. With $data['resubmit_from_id'] it becomes a NEW claim made from one of the
     * employee's rejected claims (the rejected one is left untouched, and its receipts are copied).
     */
    public function submit(User $user, array $data, array $files): ExpenseClaim
    {
        $companyId = (int) $user->company_id;
        $category = $this->category($companyId, $data['category_id'] ?? null);
        $amount = (float) $data['amount'];

        $source = ! empty($data['resubmit_from_id'])
            ? $this->resubmitSource($user, (int) $data['resubmit_from_id'])
            : null;

        $this->assertWithinLimits($category, (int) $user->id, $companyId, $data['expense_date'], $amount, null);

        $incoming = $this->hashUploads($files);
        $carried = $source ? $this->carryable($source, (array) ($data['remove_receipts'] ?? [])) : [];

        $this->assertReceiptCount(count($incoming) + count($carried));
        $this->assertNoDuplicateReceipts(
            $companyId,
            array_merge(array_column($incoming, 'hash'), array_column($carried, 'hash')),
            null
        );
        $this->assertNoSimilarClaim($user, $companyId, $data, null);

        $stored = [];
        try {
            $claim = DB::transaction(function () use ($user, $data, $source, $incoming, $carried, &$stored) {
                $stored = array_merge($this->copyReceipts($carried), $this->storeUploads($incoming));

                $claim = ExpenseClaim::create([
                    'company_id' => $user->company_id,
                    'user_id' => $user->id,
                    'resubmitted_from_id' => $source?->id,
                    'category_id' => $data['category_id'] ?? null,
                    'title' => trim($data['title']),
                    'description' => $data['description'] ?? null,
                    'expense_date' => $data['expense_date'],
                    'amount' => $data['amount'],
                    'status' => ExpenseWorkflow::PENDING,
                    'receipts' => $stored,
                ]);

                $this->saveHashes($claim, $stored);
                $this->log(
                    $claim, $user, $source ? 'resubmitted' : 'submitted', null, ExpenseWorkflow::PENDING,
                    ['amount' => (float) $data['amount']],
                    $source ? "Resubmitted from claim #{$source->id}" : null
                );

                return $claim;
            });
        } catch (\Throwable $e) {
            $this->deleteFiles($stored); // do not leave orphan files behind
            throw $e;
        }

        $this->notifyApprovers($claim, $user);

        return $claim;
    }

    /** The employee can still change a claim that nobody has reviewed yet. */
    public function updatePending(ExpenseClaim $claim, User $user, array $data, array $files, array $removePaths): ExpenseClaim
    {
        $this->assertOpen($claim, 'edited');

        $companyId = (int) $claim->company_id;
        $category = $this->category($companyId, $data['category_id'] ?? null);
        $amount = (float) $data['amount'];

        $this->assertWithinLimits($category, (int) $claim->user_id, $companyId, $data['expense_date'], $amount, $claim->id);

        $all = $claim->receipts ?? [];
        $removed = array_values(array_filter($all, fn ($r) => in_array($r['path'], $removePaths, true)));
        $kept = array_values(array_filter($all, fn ($r) => ! in_array($r['path'], $removePaths, true)));
        $incoming = $this->hashUploads($files);

        $this->assertReceiptCount(count($kept) + count($incoming));
        $this->assertNoDuplicateReceipts(
            $companyId,
            array_merge(array_values(array_filter(array_column($kept, 'hash'))), array_column($incoming, 'hash')),
            $claim->id
        );
        $this->assertNoSimilarClaim($user, $companyId, $data, $claim->id);

        $before = $this->snapshot($claim);
        $stored = [];

        try {
            DB::transaction(function () use ($claim, $user, $data, $kept, $removed, $incoming, $before, &$stored) {
                $stored = $this->storeUploads($incoming);

                $claim->update([
                    'category_id' => $data['category_id'] ?? null,
                    'title' => trim($data['title']),
                    'description' => $data['description'] ?? null,
                    'expense_date' => $data['expense_date'],
                    'amount' => $data['amount'],
                    'receipts' => array_merge($kept, $stored),
                ]);

                // Keep the receipt fingerprints in step with the receipts.
                $hashes = array_values(array_filter(array_column($removed, 'hash')));
                if ($hashes) {
                    ExpenseReceiptHash::query()->where('expense_claim_id', $claim->id)->whereIn('hash', $hashes)->delete();
                }
                $this->saveHashes($claim, $stored);

                $changes = ExpenseRules::diff($before, $this->snapshot($claim->fresh()));
                if ($stored || $removed) {
                    $changes['receipts'] = ['added' => count($stored), 'removed' => count($removed)];
                }
                if ($changes) {
                    $this->log($claim, $user, 'edited', ExpenseWorkflow::PENDING, ExpenseWorkflow::PENDING, $changes);
                }
            });
        } catch (\Throwable $e) {
            $this->deleteFiles($stored);
            throw $e;
        }

        $this->deleteFiles($removed); // only after the change is safely saved

        return $claim;
    }

    public function cancel(ExpenseClaim $claim, User $user): ExpenseClaim
    {
        $this->assertOpen($claim, 'cancelled');

        $claim->update(['status' => ExpenseWorkflow::CANCELLED]);
        $this->log($claim, $user, 'cancelled', ExpenseWorkflow::PENDING, ExpenseWorkflow::CANCELLED);

        return $claim;
    }

    // ---------------------------------------------------------------- reviewer

    public function approve(ExpenseClaim $claim, User $admin, ?float $approvedAmount, ?string $note): ExpenseClaim
    {
        $claim = DB::transaction(function () use ($claim, $admin, $approvedAmount, $note) {
            $locked = $this->lock($claim);
            $this->assertNotOwn($locked, $admin);
            $this->assertCan($locked, ExpenseWorkflow::APPROVED, 'Only a pending claim can be approved.');

            try {
                $amount = ExpenseWorkflow::resolveApprovedAmount((float) $locked->amount, $approvedAmount);
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(['approved_amount' => [$e->getMessage()]]);
            }

            $locked->update([
                'status' => ExpenseWorkflow::APPROVED,
                'approved_amount' => $amount,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ]);

            $this->log($locked, $admin, 'approved', ExpenseWorkflow::PENDING, ExpenseWorkflow::APPROVED,
                ['claimed' => (float) $locked->amount, 'approved_amount' => $amount], $note);

            return $locked;
        });

        $this->notifyClaimant($claim, $admin, 'Expense claim approved',
            "Your claim \"{$claim->title}\" was approved for ".number_format((float) $claim->approved_amount, 2).'.', 'green');

        return $claim;
    }

    public function reject(ExpenseClaim $claim, User $admin, string $note): ExpenseClaim
    {
        $claim = DB::transaction(function () use ($claim, $admin, $note) {
            $locked = $this->lock($claim);
            $this->assertNotOwn($locked, $admin);
            $this->assertCan($locked, ExpenseWorkflow::REJECTED, 'Only a pending claim can be rejected.');

            $locked->update([
                'status' => ExpenseWorkflow::REJECTED,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ]);

            $this->log($locked, $admin, 'rejected', ExpenseWorkflow::PENDING, ExpenseWorkflow::REJECTED, [], $note);

            return $locked;
        });

        $this->notifyClaimant($claim, $admin, 'Expense claim rejected',
            "Your claim \"{$claim->title}\" was rejected: {$note}. You can edit it and send it again.", 'red');

        return $claim;
    }

    public function reimburse(ExpenseClaim $claim, User $admin, array $data): ExpenseClaim
    {
        $claim = DB::transaction(function () use ($claim, $admin, $data) {
            $locked = $this->lock($claim);
            $this->assertCan($locked, ExpenseWorkflow::REIMBURSED, 'Only an approved claim can be marked as reimbursed.');

            if ($data['reimbursed_at'] < $locked->expense_date->format('Y-m-d')) {
                throw ValidationException::withMessages([
                    'reimbursed_at' => ['The payment date cannot be before the expense date.'],
                ]);
            }

            $locked->update([
                'status' => ExpenseWorkflow::REIMBURSED,
                'reimbursed_by' => $admin->id,
                'reimbursed_at' => $data['reimbursed_at'],
                'payment_method' => $data['payment_method'],
                'payment_reference' => $data['payment_reference'] ?? null,
            ]);

            $this->log($locked, $admin, 'reimbursed', ExpenseWorkflow::APPROVED, ExpenseWorkflow::REIMBURSED, [
                'amount' => (float) ($locked->approved_amount ?? $locked->amount),
                'payment_method' => $data['payment_method'],
                'payment_reference' => $data['payment_reference'] ?? null,
                'reimbursed_at' => $data['reimbursed_at'],
            ]);

            return $locked;
        });

        $this->notifyClaimant($claim, $admin, 'Expense reimbursed',
            'Your claim "'.$claim->title.'" has been paid ('.number_format((float) $claim->approved_amount, 2).').', 'green');

        return $claim;
    }

    // ---------------------------------------------------------------- rules

    private function lock(ExpenseClaim $claim): ExpenseClaim
    {
        return ExpenseClaim::query()->whereKey($claim->id)->lockForUpdate()->firstOrFail();
    }

    private function assertCan(ExpenseClaim $claim, string $to, string $message): void
    {
        if (! ExpenseWorkflow::can($claim->status, $to)) {
            throw ValidationException::withMessages(['claim' => [$message]]);
        }
    }

    /** Edit / cancel are only for a claim nobody has reviewed. A paid claim is final. */
    private function assertOpen(ExpenseClaim $claim, string $verb): void
    {
        if ($claim->status === ExpenseWorkflow::PENDING) {
            return;
        }

        $message = match ($claim->status) {
            ExpenseWorkflow::REIMBURSED => "A paid claim can no longer be {$verb}.",
            ExpenseWorkflow::APPROVED => "An approved claim can no longer be {$verb}. Please contact an admin if something is wrong.",
            ExpenseWorkflow::REJECTED => "A rejected claim cannot be {$verb}. Use \"Edit & resubmit\" to send it again as a new claim.",
            default => "This claim can no longer be {$verb}.",
        };

        throw ValidationException::withMessages(['claim' => [$message]]);
    }

    /** Nobody signs off their own claim. */
    private function assertNotOwn(ExpenseClaim $claim, User $admin): void
    {
        if ((int) $claim->user_id === (int) $admin->id) {
            throw ValidationException::withMessages(['claim' => ['You cannot review your own claim. Ask another admin.']]);
        }
    }

    private function category(int $companyId, $categoryId): ?ExpenseCategory
    {
        if (! $categoryId) {
            return null;
        }

        $category = ExpenseCategory::query()->where('company_id', $companyId)->find($categoryId);

        if (! $category) {
            throw ValidationException::withMessages(['category_id' => ['The selected category is invalid.']]);
        }

        return $category;
    }

    /** The category's per-claim and per-month limits (what the employee has already claimed counts). */
    private function assertWithinLimits(?ExpenseCategory $category, int $userId, int $companyId, string $date, float $amount, ?int $exceptId): void
    {
        if (! $category || ($category->max_per_claim === null && $category->monthly_limit === null)) {
            return;
        }

        $used = 0.0;
        if ($category->monthly_limit !== null) {
            $day = new \DateTimeImmutable($date);
            $used = (float) ExpenseClaim::query()
                ->forCompany($companyId)
                ->where('expense_claims.user_id', $userId)
                ->where('expense_claims.category_id', $category->id)
                ->whereIn('expense_claims.status', self::ACTIVE)
                ->whereBetween('expense_claims.expense_date', [$day->format('Y-m-01'), $day->format('Y-m-t')])
                ->when($exceptId, fn ($q) => $q->where('expense_claims.id', '!=', $exceptId))
                ->sum(DB::raw('COALESCE(approved_amount, amount)'));
        }

        $message = ExpenseRules::limitError($category->max_per_claim, $category->monthly_limit, $amount, $used, $category->name);

        if ($message) {
            throw ValidationException::withMessages(['amount' => [$message]]);
        }
    }

    private function assertReceiptCount(int $count): void
    {
        $max = (int) config('expense.receipts.max_files');

        if ($count > $max) {
            throw ValidationException::withMessages(['receipts' => ["You can attach at most {$max} receipts."]]);
        }
    }

    /** The same receipt file must not be claimed twice (by anyone in the company). */
    private function assertNoDuplicateReceipts(int $companyId, array $hashes, ?int $exceptClaimId): void
    {
        $hashes = array_values(array_filter($hashes));

        if (count($hashes) !== count(array_unique($hashes))) {
            throw ValidationException::withMessages(['receipts' => ['The same receipt file is attached more than once.']]);
        }

        if (! $hashes) {
            return;
        }

        $hit = ExpenseReceiptHash::query()
            ->join('expense_claims as c', 'c.id', '=', 'expense_receipt_hashes.expense_claim_id')
            ->where('expense_receipt_hashes.company_id', $companyId)
            ->whereIn('expense_receipt_hashes.hash', $hashes)
            ->whereIn('c.status', self::ACTIVE)
            ->when($exceptClaimId, fn ($q) => $q->where('c.id', '!=', $exceptClaimId))
            ->select('c.id', 'c.title')
            ->first();

        if ($hit) {
            throw ValidationException::withMessages([
                'receipts' => ["This receipt was already submitted in claim #{$hit->id} (\"{$hit->title}\")."],
            ]);
        }
    }

    /**
     * Same employee, same day, same amount, same category: probably the same expense sent twice.
     * It can be confirmed (confirm_duplicate) because two identical lunches in one day do happen.
     */
    private function assertNoSimilarClaim(User $user, int $companyId, array $data, ?int $exceptId): void
    {
        if (! empty($data['confirm_duplicate'])) {
            return;
        }

        $similar = ExpenseClaim::query()
            ->forCompany($companyId)
            ->where('expense_claims.user_id', $user->id)
            ->whereDate('expense_claims.expense_date', $data['expense_date'])
            ->where('expense_claims.amount', $data['amount'])
            ->when(
                ! empty($data['category_id']),
                fn ($q) => $q->where('expense_claims.category_id', $data['category_id']),
                fn ($q) => $q->whereNull('expense_claims.category_id')
            )
            ->whereIn('expense_claims.status', self::ACTIVE)
            ->when($exceptId, fn ($q) => $q->where('expense_claims.id', '!=', $exceptId))
            ->first();

        if ($similar) {
            throw ValidationException::withMessages([
                'possible_duplicate' => [
                    "You already have a claim for the same amount on the same day (claim #{$similar->id}: \"{$similar->title}\", {$similar->status}). "
                    .'If this is a different expense, confirm to submit it anyway.',
                ],
            ]);
        }
    }

    /** A rejected claim of the employee that has not been resubmitted yet. */
    private function resubmitSource(User $user, int $id): ExpenseClaim
    {
        $source = ExpenseClaim::query()
            ->forCompany((int) $user->company_id)
            ->where('expense_claims.user_id', $user->id)
            ->find($id);

        if (! $source) {
            throw ValidationException::withMessages(['resubmit_from_id' => ['The claim to resubmit was not found.']]);
        }

        if ($source->status !== ExpenseWorkflow::REJECTED) {
            throw ValidationException::withMessages(['resubmit_from_id' => ['Only a rejected claim can be resubmitted.']]);
        }

        $already = ExpenseClaim::query()->where('resubmitted_from_id', $source->id)->first();
        if ($already) {
            throw ValidationException::withMessages([
                'resubmit_from_id' => ["This claim was already resubmitted as claim #{$already->id}."],
            ]);
        }

        return $source;
    }

    // ---------------------------------------------------------------- receipts

    /** @return array<int, array{file: UploadedFile, hash: string}> */
    private function hashUploads(array $files): array
    {
        return array_map(fn (UploadedFile $f) => [
            'file' => $f,
            'hash' => hash_file('sha256', $f->getRealPath()),
        ], array_values($files));
    }

    /** Receipts of a rejected claim that stay on the new claim (everything not removed). */
    private function carryable(ExpenseClaim $source, array $removePaths): array
    {
        $disk = Storage::disk(config('expense.receipts.disk'));
        $out = [];

        foreach ($source->receipts ?? [] as $receipt) {
            if (in_array($receipt['path'], $removePaths, true) || ! $disk->exists($receipt['path'])) {
                continue;
            }
            $receipt['hash'] ??= hash('sha256', $disk->get($receipt['path']));
            $out[] = $receipt;
        }

        return $out;
    }

    private function storeUploads(array $incoming): array
    {
        $cfg = config('expense.receipts');
        $stored = [];

        foreach ($incoming as $item) {
            /** @var UploadedFile $file */
            $file = $item['file'];
            $path = $file->storeAs($cfg['path'], Str::uuid()->toString().'.'.$file->extension(), $cfg['disk']);
            $stored[] = [
                'name' => $file->getClientOriginalName(),
                'path' => $path,
                'size' => $file->getSize(),
                'mime' => $file->getMimeType(),
                'hash' => $item['hash'],
            ];
        }

        return $stored;
    }

    /** Copy files so that deleting a receipt on one claim never breaks the other. */
    private function copyReceipts(array $receipts): array
    {
        $cfg = config('expense.receipts');
        $disk = Storage::disk($cfg['disk']);
        $out = [];

        foreach ($receipts as $receipt) {
            $new = $cfg['path'].'/'.Str::uuid()->toString().'.'.pathinfo($receipt['path'], PATHINFO_EXTENSION);
            $disk->copy($receipt['path'], $new);
            $receipt['path'] = $new;
            $out[] = $receipt;
        }

        return $out;
    }

    private function saveHashes(ExpenseClaim $claim, array $receipts): void
    {
        foreach ($receipts as $receipt) {
            if (! empty($receipt['hash'])) {
                ExpenseReceiptHash::create([
                    'company_id' => $claim->company_id,
                    'expense_claim_id' => $claim->id,
                    'hash' => $receipt['hash'],
                ]);
            }
        }
    }

    private function deleteFiles(array $receipts): void
    {
        $disk = Storage::disk(config('expense.receipts.disk'));

        foreach ($receipts as $receipt) {
            $disk->delete($receipt['path']);
        }
    }

    // ---------------------------------------------------------------- audit + notifications

    private function snapshot(ExpenseClaim $claim): array
    {
        return [
            'title' => $claim->title,
            'category_id' => $claim->category_id,
            'expense_date' => $claim->expense_date?->format('Y-m-d'),
            'amount' => (float) $claim->amount,
            'description' => $claim->description,
        ];
    }

    /** One line in the permanent record: who, what, when (the time is set by the database). */
    private function log(ExpenseClaim $claim, ?User $actor, string $action, ?string $from, ?string $to, array $changes = [], ?string $note = null): void
    {
        ExpenseAuditLog::create([
            'company_id' => $claim->company_id,
            'expense_claim_id' => $claim->id,
            'user_id' => $actor?->id,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'changes' => $changes ?: null,
            'note' => $note,
            'ip_address' => request()?->ip(),
        ]);
    }

    private function notifyApprovers(ExpenseClaim $claim, User $claimant): void
    {
        try {
            $approvers = User::query()
                ->where('company_id', $claim->company_id)
                ->whereIn('role_id', (array) config('expense.permissions.approve'))
                ->where('status', '!=', User::USER_DISABLE)
                ->where('id', '!=', $claimant->id)
                ->get();

            if ($approvers->isNotEmpty()) {
                Notification::send($approvers, new ExpenseActivityNotification($this->payload(
                    $claim, $claimant, 'New expense claim',
                    "{$claimant->name} submitted \"{$claim->title}\" for ".number_format((float) $claim->amount, 2).'.', 'orange'
                )));
            }
        } catch (\Throwable $e) {
            report($e); // a failed bell notification must never undo the claim
        }
    }

    private function notifyClaimant(ExpenseClaim $claim, User $actor, string $title, string $description, string $color): void
    {
        try {
            $claim->user?->notify(new ExpenseActivityNotification($this->payload($claim, $actor, $title, $description, $color)));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function payload(ExpenseClaim $claim, User $actor, string $title, string $description, string $color): array
    {
        return [
            'title' => $title,
            'description' => $description,
            'action' => ['name' => $actor->name, 'email' => $actor->email, 'phone' => $actor->phone],
            'action_at' => now()->format('Y-m-d H:i:s'),
            'color' => $color,
            'expense_id' => $claim->id,
        ];
    }
}
