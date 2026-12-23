<?php

namespace Modules\Expense\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Expense\Entities\ExpenseAuditLog;
use Modules\Expense\Entities\ExpenseClaim;
use Modules\Expense\Http\Requests\ApproveExpenseRequest;
use Modules\Expense\Http\Requests\ReimburseExpenseRequest;
use Modules\Expense\Http\Requests\RejectExpenseRequest;
use Modules\Expense\Http\Resources\ExpenseResource;
use Modules\Expense\Services\ExpenseRules;
use Modules\Expense\Services\ExpenseService;
use Modules\Expense\Services\SimpleXlsx;

/**
 * Admin side. The route middleware decides which role may call what (config/expense.php);
 * every query here is company-scoped.
 */
class ExpenseController extends Controller
{
    public function __construct(private ExpenseService $service)
    {
    }

    private function companyId(): int
    {
        return (int) auth()->user()->company_id;
    }

    private function findOwn(int $id, array $with = []): ExpenseClaim
    {
        return ExpenseClaim::query()->forCompany($this->companyId())->with($with)->findOrFail($id);
    }

    private const FULL = [
        'user:id,name,email', 'category:id,name', 'reviewer:id,name', 'reimburser:id,name',
        'resubmission:id,resubmitted_from_id', 'auditLogs.actor:id,name',
    ];

    /** The filters shared by the list and the reports. */
    private function filtered(Request $request): Builder
    {
        $search = trim((string) $request->input('search', ''));

        return ExpenseClaim::query()
            ->forCompany($this->companyId())
            ->when($request->filled('status'), fn (Builder $q) => $q->where('expense_claims.status', $request->input('status')))
            ->when($request->filled('category_id'), fn (Builder $q) => $q->where('expense_claims.category_id', $request->input('category_id')))
            ->when($request->filled('user_id'), fn (Builder $q) => $q->where('expense_claims.user_id', $request->input('user_id')))
            ->when($request->filled('from'), fn (Builder $q) => $q->whereDate('expense_claims.expense_date', '>=', $request->input('from')))
            ->when($request->filled('to'), fn (Builder $q) => $q->whereDate('expense_claims.expense_date', '<=', $request->input('to')))
            ->when($search !== '', fn (Builder $q) => $q->where(function (Builder $w) use ($search) {
                $w->where('expense_claims.title', 'like', "%{$search}%")
                    ->orWhereHas('user', fn (Builder $u) => $u
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"));
            }));
    }

    /** ?status= &category_id= &user_id= &from= &to= (expense date) &search= (title / employee) &rows= &page= */
    public function index(Request $request)
    {
        $claims = $this->filtered($request)
            ->with(['user:id,name,email', 'category:id,name', 'reviewer:id,name'])
            ->orderByDesc('expense_claims.id')
            ->paginate(min(max((int) $request->input('rows', 15), 1), 100));

        return ExpenseResource::collection($claims);
    }

    /** Numbers for the cards at the top of the admin page. */
    public function summary()
    {
        $rows = ExpenseClaim::query()
            ->forCompany($this->companyId())
            ->selectRaw('status, COUNT(*) as total, COALESCE(SUM(COALESCE(approved_amount, amount)), 0) as money')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $pick = fn (string $s) => [
            'count' => (int) ($rows[$s]->total ?? 0),
            'amount' => round((float) ($rows[$s]->money ?? 0), 2),
        ];

        $paidThisMonth = ExpenseClaim::query()
            ->forCompany($this->companyId())
            ->where('status', 'reimbursed')
            ->whereBetween('reimbursed_at', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
            ->sum(DB::raw('COALESCE(approved_amount, amount)'));

        return apiResponse(data: [
            'pending' => $pick('pending'),
            'awaiting_payment' => $pick('approved'),
            'reimbursed' => $pick('reimbursed'),
            'rejected' => $pick('rejected'),
            'reimbursed_this_month' => round((float) $paidThisMonth, 2),
        ]);
    }

    public function show(int $id)
    {
        return apiResponse(data: new ExpenseResource($this->findOwn($id, self::FULL)));
    }

    public function approve(ApproveExpenseRequest $request, int $id)
    {
        $claim = $this->service->approve(
            $this->findOwn($id),
            auth()->user(),
            $request->filled('approved_amount') ? (float) $request->input('approved_amount') : null,
            $request->input('note')
        );

        return apiResponse(data: new ExpenseResource($claim->load(self::FULL)), message: 'Expense claim approved');
    }

    public function reject(RejectExpenseRequest $request, int $id)
    {
        $claim = $this->service->reject($this->findOwn($id), auth()->user(), trim($request->input('note')));

        return apiResponse(data: new ExpenseResource($claim->load(self::FULL)), message: 'Expense claim rejected');
    }

    public function reimburse(ReimburseExpenseRequest $request, int $id)
    {
        $claim = $this->service->reimburse($this->findOwn($id), auth()->user(), $request->validated());

        return apiResponse(data: new ExpenseResource($claim->load(self::FULL)), message: 'Expense marked as reimbursed');
    }

    /**
     * Company-wide record of who did what and when.
     * ?action= &actor_id= &claim_id= &from= &to= (dates of the action) &rows= &page=
     */
    public function auditLog(Request $request)
    {
        $logs = ExpenseAuditLog::query()
            ->where('expense_audit_logs.company_id', $this->companyId())
            ->with(['actor:id,name', 'claim:id,title,user_id,amount', 'claim.user:id,name'])
            ->when($request->filled('action'), fn (Builder $q) => $q->where('expense_audit_logs.action', $request->input('action')))
            ->when($request->filled('actor_id'), fn (Builder $q) => $q->where('expense_audit_logs.user_id', $request->input('actor_id')))
            ->when($request->filled('claim_id'), fn (Builder $q) => $q->where('expense_audit_logs.expense_claim_id', $request->input('claim_id')))
            ->when($request->filled('from'), fn (Builder $q) => $q->whereDate('expense_audit_logs.created_at', '>=', $request->input('from')))
            ->when($request->filled('to'), fn (Builder $q) => $q->whereDate('expense_audit_logs.created_at', '<=', $request->input('to')))
            ->orderByDesc('expense_audit_logs.id')
            ->paginate(min(max((int) $request->input('rows', 25), 1), 100));

        $logs->through(fn ($l) => [
            'id' => $l->id,
            'at' => $l->created_at?->format('Y-m-d H:i:s'),
            'action' => $l->action,
            'by' => $l->actor?->name,
            'claim_id' => $l->expense_claim_id,
            'claim_title' => $l->claim?->title,
            'employee' => $l->claim?->user?->name,
            'from_status' => $l->from_status,
            'to_status' => $l->to_status,
            'summary' => ExpenseRules::historySummary($l->action, $l->changes ?? []),
            'changes' => $l->changes,
            'note' => $l->note,
            'ip_address' => $l->ip_address,
        ]);

        return apiResponse(data: $logs);
    }

    /**
     * Excel or PDF report of the claims that match the same filters as the list.
     * ?format=xlsx|pdf plus status, category_id, user_id, from, to, search
     */
    public function export(Request $request)
    {
        $format = $request->input('format', 'xlsx');
        if (! in_array($format, ['xlsx', 'pdf'], true)) {
            throw ValidationException::withMessages(['format' => ['The format must be xlsx or pdf.']]);
        }

        $max = (int) config('expense.export_max_rows', 5000);

        $claims = $this->filtered($request)
            ->with(['user:id,name,email', 'category:id,name', 'reviewer:id,name'])
            ->orderBy('expense_claims.expense_date')
            ->orderBy('expense_claims.id')
            ->limit($max + 1)
            ->get();

        if ($claims->count() > $max) {
            throw ValidationException::withMessages([
                'format' => ["The report would have more than {$max} rows. Narrow it down with the filters."],
            ]);
        }

        $paid = fn ($c) => in_array($c->status, ['approved', 'reimbursed'], true) ? (float) ($c->approved_amount ?? $c->amount) : null;
        $name = 'expense-report-'.now()->format('Ymd-His');

        if ($format === 'xlsx') {
            $rows = $claims->map(fn ($c) => [
                $c->id, $c->user?->name, $c->user?->email, $c->category?->name, $c->title,
                $c->expense_date?->format('Y-m-d'), $c->created_at?->format('Y-m-d'), ucfirst($c->status),
                (float) $c->amount, $paid($c), $c->reviewer?->name, $c->reviewed_at?->format('Y-m-d'),
                $c->reimbursed_at?->format('Y-m-d'), $c->payment_method ? str_replace('_', ' ', $c->payment_method) : null,
                $c->payment_reference,
            ])->all();

            $totals = ['Total', '', '', '', '', '', '', '', round((float) $claims->sum('amount'), 2),
                round((float) $claims->sum(fn ($c) => $paid($c) ?? 0), 2), '', '', '', '', ''];

            $file = SimpleXlsx::build(
                'Expense report',
                ['Claim #', 'Employee', 'Email', 'Category', 'Title', 'Expense date', 'Submitted', 'Status', 'Claimed', 'Approved',
                    'Reviewed by', 'Reviewed on', 'Paid on', 'Payment method', 'Reference'],
                $rows, [8, 9], $totals,
                [9, 22, 28, 16, 30, 13, 12, 12, 13, 13, 18, 13, 13, 16, 20]
            );

            return response()->download($file, $name.'.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(true);
        }

        if (! class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            throw ValidationException::withMessages(['format' => ['PDF export is not available on this server (dompdf is missing).']]);
        }

        $filters = collect([
            'Status' => $request->input('status'),
            'From' => $request->input('from'),
            'To' => $request->input('to'),
            'Search' => $request->input('search'),
        ])->filter()->map(fn ($v, $k) => "{$k}: {$v}")->implode('   ');

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('expense::reports.claims', [
            'company' => auth()->user()->company?->company_name,
            'filters' => $filters,
            'generated' => now()->format('Y-m-d H:i'),
            'claims' => $claims->map(fn ($c) => [
                'id' => $c->id,
                'employee' => $c->user?->name,
                'category' => $c->category?->name,
                'title' => $c->title,
                'date' => $c->expense_date?->format('Y-m-d'),
                'status' => ucfirst($c->status),
                'claimed' => number_format((float) $c->amount, 2),
                'approved' => $paid($c) !== null ? number_format($paid($c), 2) : '-',
                'paid_on' => $c->reimbursed_at?->format('Y-m-d') ?: '-',
                'method' => $c->payment_method ? str_replace('_', ' ', $c->payment_method) : '-',
            ])->all(),
            'total_claimed' => number_format((float) $claims->sum('amount'), 2),
            'total_payable' => number_format((float) $claims->sum(fn ($c) => $paid($c) ?? 0), 2),
        ])->setPaper('a4', 'landscape')->download($name.'.pdf');
    }
}
