<?php

namespace Modules\Expense\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Expense\Entities\ExpenseClaim;
use Modules\Expense\Http\Requests\SaveExpenseRequest;
use Modules\Expense\Http\Resources\ExpenseResource;
use Modules\Expense\Services\ExpenseService;

/**
 * Employee side: only the logged-in user's own claims.
 */
class MyExpenseController extends Controller
{
    public function __construct(private ExpenseService $service)
    {
    }

    private function mine(): Builder
    {
        $user = auth()->user();

        return ExpenseClaim::query()->forCompany((int) $user->company_id)->where('expense_claims.user_id', $user->id);
    }

    private function findMine(int $id): ExpenseClaim
    {
        return $this->mine()
            ->with([
                'category:id,name', 'reviewer:id,name', 'reimburser:id,name', 'resubmission:id,resubmitted_from_id',
                'auditLogs.actor:id,name',
            ])
            ->findOrFail($id);
    }

    /** ?status= &year= &rows= &page= */
    public function index(Request $request)
    {
        $claims = $this->mine()
            ->with(['category:id,name', 'reviewer:id,name', 'resubmission:id,resubmitted_from_id'])
            ->when($request->filled('status'), fn (Builder $q) => $q->where('expense_claims.status', $request->input('status')))
            ->when($request->filled('year'), fn (Builder $q) => $q->whereYear('expense_claims.expense_date', (int) $request->input('year')))
            ->orderByDesc('expense_claims.id')
            ->paginate(min(max((int) $request->input('rows', 15), 1), 100));

        return ExpenseResource::collection($claims);
    }

    /** Money still waiting, money agreed but not yet paid, and money already paid back. */
    public function summary()
    {
        $rows = $this->mine()
            ->selectRaw('status, COUNT(*) as total, COALESCE(SUM(COALESCE(approved_amount, amount)), 0) as money')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $pick = fn (string $s) => [
            'count' => (int) ($rows[$s]->total ?? 0),
            'amount' => round((float) ($rows[$s]->money ?? 0), 2),
        ];

        return apiResponse(data: [
            'pending' => $pick('pending'),
            'awaiting_payment' => $pick('approved'),
            'reimbursed' => $pick('reimbursed'),
            'rejected' => $pick('rejected'),
        ]);
    }

    /** New claim, or (with resubmit_from_id) a rejected claim edited and sent again as a new one. */
    public function store(SaveExpenseRequest $request)
    {
        $claim = $this->service->submit(auth()->user(), $request->validated(), $request->file('receipts', []));

        return apiResponse(
            data: new ExpenseResource($claim->load('category:id,name')),
            message: $claim->resubmitted_from_id ? 'Claim resubmitted successfully' : 'Expense claim submitted successfully',
            statusCode: 201
        );
    }

    public function show(int $id)
    {
        return apiResponse(data: new ExpenseResource($this->findMine($id)));
    }

    public function update(SaveExpenseRequest $request, int $id)
    {
        $claim = $this->service->updatePending(
            $this->findMine($id),
            auth()->user(),
            $request->validated(),
            $request->file('receipts', []),
            (array) $request->input('remove_receipts', [])
        );

        return apiResponse(
            data: new ExpenseResource($claim->load('category:id,name')),
            message: 'Expense claim updated successfully'
        );
    }

    public function cancel(int $id)
    {
        $claim = $this->service->cancel($this->findMine($id), auth()->user());

        return apiResponse(data: new ExpenseResource($claim), message: 'Expense claim cancelled');
    }
}
