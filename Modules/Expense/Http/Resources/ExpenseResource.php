<?php

namespace Modules\Expense\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;
use Modules\Expense\Services\ExpensePermissions;
use Modules\Expense\Services\ExpenseRules;

class ExpenseResource extends JsonResource
{
    private const LABELS = [
        'submitted' => 'Submitted',
        'resubmitted' => 'Resubmitted',
        'edited' => 'Edited',
        'cancelled' => 'Cancelled',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'reimbursed' => 'Paid',
    ];

    public function toArray($request)
    {
        $disk = Storage::disk(config('expense.receipts.disk'));
        $resubmission = $this->relationLoaded('resubmission') ? $this->resubmission : null;
        $pending = $this->status === 'pending';

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'expense_date' => $this->expense_date?->format('Y-m-d'),
            'amount' => $this->amount,
            'approved_amount' => $this->approved_amount,
            // what the company will pay / paid: the approved amount once there is one
            'payable_amount' => $this->approved_amount ?? $this->amount,
            'status' => $this->status,
            'category_id' => $this->category_id,
            'category' => $this->whenLoaded('category', fn () => $this->category
                ? ['id' => $this->category->id, 'name' => $this->category->name]
                : null),
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user?->id,
                'name' => $this->user?->name,
                'email' => $this->user?->email,
            ]),
            'receipts' => collect($this->receipts ?? [])->map(fn ($r) => [
                'name' => $r['name'],
                'path' => $r['path'],
                'size' => $r['size'],
                'mime' => $r['mime'],
                'url' => $disk->url($r['path']),
            ])->values(),
            'review' => [
                'by' => $this->whenLoaded('reviewer', fn () => $this->reviewer?->name),
                'at' => $this->reviewed_at?->format('Y-m-d H:i:s'),
                'note' => $this->review_note,
            ],
            'reimbursement' => [
                'by' => $this->whenLoaded('reimburser', fn () => $this->reimburser?->name),
                'at' => $this->reimbursed_at?->format('Y-m-d'),
                'method' => $this->payment_method,
                'reference' => $this->payment_reference,
            ],

            // What the employee may still do. Edit and cancel stop for good once a claim is reviewed or paid.
            'can_edit' => $pending,
            'can_cancel' => $pending,
            'can_resubmit' => $this->status === 'rejected' && $this->relationLoaded('resubmission') && ! $resubmission,
            'resubmitted_from_id' => $this->resubmitted_from_id,
            'resubmitted_as_id' => $resubmission?->id,

            'history' => $this->whenLoaded('auditLogs', fn () => $this->historyRows()),
            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
        ];
    }

    /** The claim's history, oldest first. People who can view every claim also see the raw changes and the IP. */
    private function historyRows(): array
    {
        $detailed = ExpensePermissions::allows(auth()->user(), 'view');

        return $this->auditLogs->map(function ($log) use ($detailed) {
            $row = [
                'id' => $log->id,
                'action' => $log->action,
                'label' => self::LABELS[$log->action] ?? ucfirst($log->action),
                'by' => $log->relationLoaded('actor') ? $log->actor?->name : null,
                'at' => $log->created_at?->format('Y-m-d H:i:s'),
                'from_status' => $log->from_status,
                'to_status' => $log->to_status,
                'summary' => ExpenseRules::historySummary($log->action, $log->changes ?? []),
                'note' => $log->note,
            ];

            if ($detailed) {
                $row['changes'] = $log->changes;
                $row['ip_address'] = $log->ip_address;
            }

            return $row;
        })->values()->all();
    }
}
