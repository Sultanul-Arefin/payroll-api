<?php

namespace Modules\Pension\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Pension\Services\PensionService;

/**
 * Admin side: everyone's pension. Access is gated by EnsurePensionManager; always company-scoped.
 */
class PensionController extends Controller
{
    public function __construct(private PensionService $service)
    {
    }

    private function year(Request $request): ?int
    {
        $year = (int) $request->input('year');

        return $year >= 2000 && $year <= 2100 ? $year : null;
    }

    /** ?year= &search= (name / email) &rows= &page= */
    public function summary(Request $request)
    {
        $companyId = (int) auth()->user()->company_id;
        $search = trim((string) $request->input('search', ''));

        $lines = $this->service->lines($companyId, $this->year($request))
            ->join('users as u', 'u.id', '=', 'p.employee_id')
            ->when($search !== '', fn ($q) => $q->where(function ($w) use ($search) {
                $w->where('u.name', 'like', "%{$search}%")->orWhere('u.email', 'like', "%{$search}%");
            }));

        $employees = (clone $lines)
            ->groupBy('p.employee_id', 'u.name', 'u.email', 'u.department_id')
            ->selectRaw('p.employee_id, u.name, u.email, u.department_id')
            ->selectRaw('SUM(d.employee_amount) as employee_total')
            ->selectRaw('SUM(d.government_or_company_amount) as company_total')
            ->selectRaw('COUNT(DISTINCT p.id) as payslips_count')
            ->selectRaw('MAX(p.first_date) as last_period')
            ->orderBy('u.name')
            ->paginate(min(max((int) $request->input('rows', 15), 1), 100));

        $departments = DB::table('departments')
            ->whereIn('id', $employees->pluck('department_id')->filter()->unique())
            ->pluck('department_name', 'id');

        $employees->through(fn ($e) => [
            'employee_id' => (int) $e->employee_id,
            'name' => $e->name,
            'email' => $e->email,
            'department' => $departments[$e->department_id] ?? null,
            'employee_total' => round((float) $e->employee_total, 2),
            'company_total' => round((float) $e->company_total, 2),
            'total' => round((float) $e->employee_total + (float) $e->company_total, 2),
            'payslips_count' => (int) $e->payslips_count,
            'last_period' => $e->last_period,
        ]);

        return apiResponse(data: [
            'totals' => $this->service->totals($lines),
            'years' => $this->service->years($companyId),
            'employees' => $employees,
        ]);
    }

    /** One employee: totals + month-wise contributions. ?year= */
    public function employee(Request $request, int $userId)
    {
        $companyId = (int) auth()->user()->company_id;

        // withTrashed: a terminated employee's pension history must stay visible.
        $employee = User::withTrashed()
            ->where('company_id', $companyId)
            ->with('department:id,department_name')
            ->findOrFail($userId);

        $result = $this->service->groupMonths(
            $this->service->employeeLines($companyId, $employee->id, $this->year($request))
        );

        return apiResponse(data: [
            'employee' => [
                'id' => $employee->id,
                'name' => $employee->name,
                'email' => $employee->email,
                'department' => $employee->department?->department_name,
            ],
            'years' => $this->service->years($companyId, $employee->id),
        ] + $result);
    }
}
