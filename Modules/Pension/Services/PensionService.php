<?php

namespace Modules\Pension\Services;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Reads pension figures from the payslips that already exist. Nothing is stored or changed here.
 *
 * Each payslip keeps its "social / other deduction" lines in payslip_details_for_deductions:
 *   employee_amount                 = what the employee paid
 *   government_or_company_amount    = what the company paid
 * A line is "pension" when its salary item name matches config('pension.name_keywords').
 */
class PensionService
{
    /** One row per pension line of this company's payslips (optionally for one year). */
    public function lines(int $companyId, ?int $year = null): Builder
    {
        $keywords = array_filter((array) config('pension.name_keywords', ['pension']));
        $itemIds = array_filter((array) config('pension.salary_item_ids', []));

        $query = DB::table('payslip_details_for_deductions as d')
            ->join('payslips as p', 'p.id', '=', 'd.payslip_id')
            ->join('salary_items_names as s', 's.id', '=', 'd.salary_item_id')
            ->where('p.company_id', $companyId)
            ->where(function (Builder $w) use ($keywords, $itemIds) {
                foreach ($keywords as $word) {
                    $w->orWhere('s.name', 'like', '%'.$word.'%');
                }
                if ($itemIds) {
                    $w->orWhereIn('s.id', $itemIds);
                }
                // No keyword and no id configured: match nothing rather than everything.
                if (! $keywords && ! $itemIds) {
                    $w->whereRaw('1 = 0');
                }
            });

        if ($year) {
            $query->whereYear('p.first_date', $year);
        }

        return $query;
    }

    /** Years that have pension data (for the year dropdown). */
    public function years(int $companyId, ?int $employeeId = null): array
    {
        return $this->lines($companyId)
            ->when($employeeId, fn (Builder $q) => $q->where('p.employee_id', $employeeId))
            ->selectRaw('DISTINCT YEAR(p.first_date) as y')
            ->orderByDesc('y')
            ->pluck('y')
            ->map(fn ($y) => (int) $y)
            ->all();
    }

    /** Grand totals for a (filtered) lines query. */
    public function totals(Builder $lines): array
    {
        $row = (clone $lines)
            ->selectRaw('COALESCE(SUM(d.employee_amount), 0) as employee_total')
            ->selectRaw('COALESCE(SUM(d.government_or_company_amount), 0) as company_total')
            ->selectRaw('COUNT(DISTINCT p.employee_id) as employees')
            ->selectRaw('COUNT(DISTINCT p.id) as payslips')
            ->first();

        return [
            'employee_total' => round((float) $row->employee_total, 2),
            'company_total' => round((float) $row->company_total, 2),
            'total' => round((float) $row->employee_total + (float) $row->company_total, 2),
            'employees' => (int) $row->employees,
            'payslips' => (int) $row->payslips,
        ];
    }

    /** All pension lines of one employee, newest first, ready for groupMonths(). */
    // public function employeeLines(int $companyId, int $employeeId, ?int $year = null): array
    // {
    //     return $this->lines($companyId, $year)
    //         ->where('p.employee_id', $employeeId)
    //         ->orderByDesc('p.first_date')
    //         ->orderBy('d.id')
    //         ->get([
    //             'd.payslip_id', 's.name as item_name',
    //             'd.employee_amount', 'd.government_or_company_amount',
    //             'd.employee_amount_rate', 'd.government_or_company_amount_rate',
    //             'p.first_date', 'p.last_date', 'p.wages as base_amount',
    //         ])
    //         ->map(fn ($r) => (array) $r)
    //         ->all();
    // }


/**
 * All pension lines of one employee, newest first.
 * Base wage is extracted from payslip_info.items_details
 * where pay_details = Wages.
 */
public function employeeLines(int $companyId, int $employeeId, ?int $year = null): array
{
    return $this->lines($companyId, $year)
        ->where('p.employee_id', $employeeId)
        ->orderByDesc('p.first_date')
        ->orderBy('d.id')
        ->get([
            'd.payslip_id',
            's.name as item_name',
            'd.employee_amount',
            'd.government_or_company_amount',
            'd.employee_amount_rate',
            'd.government_or_company_amount_rate',
            'p.first_date',
            'p.last_date',
            'p.payslip_info',
        ])
        ->map(function ($r) {
            $info = is_array($r->payslip_info)
                ? $r->payslip_info
                : json_decode($r->payslip_info ?? '{}', true);

            $items = $info['items_details'] ?? [];

            $wagesItem = collect($items)->first(function ($item) {
                return strtolower(trim($item['pay_details'] ?? '')) === 'wages';
            });

            $row = (array) $r;

            $row['base_amount'] = (float) ($wagesItem['amount'] ?? 0);

            unset($row['payslip_info']);

            return $row;
        })
        ->all();
}


    /**
     * Month-wise rows from pension lines (plain arrays, so it can be unit tested without Laravel).
     * Several payslips or several pension items in one month are added together; "base" counts
     * each payslip's gross pay only once.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return array{months: array<int, array<string, mixed>>, totals: array<string, float>}
     */
    public function groupMonths(array $lines): array
    {
        $months = [];

        foreach ($lines as $line) {
            $date = new DateTimeImmutable($line['first_date']);
            $key = $date->format('Y-m');

            $months[$key] ??= [
                'month' => $key,
                'label' => $date->format('F Y'),
                'base' => 0.0,
                'employee_amount' => 0.0,
                'company_amount' => 0.0,
                'payslips' => [],
                'items' => [],
            ];

            // if (! isset($months[$key]['payslips'][$line['payslip_id']])) {
            //     $months[$key]['payslips'][$line['payslip_id']] = true;
            //     $months[$key]['base'] += (float) $line['base_amount'];
            // }

            if (! isset($months[$key]['payslips'][$line['payslip_id']])) {
                $months[$key]['payslips'][$line['payslip_id']] = true;
                $months[$key]['base'] += (float) $line['base_amount'];
            }

            $months[$key]['employee_amount'] += (float) $line['employee_amount'];
            $months[$key]['company_amount'] += (float) $line['government_or_company_amount'];
            $months[$key]['items'][] = [
                'name' => $line['item_name'],
                'employee_rate' => $line['employee_amount_rate'],
                'employee_amount' => round((float) $line['employee_amount'], 2),
                'company_rate' => $line['government_or_company_amount_rate'],
                'company_amount' => round((float) $line['government_or_company_amount'], 2),
            ];
        }

        krsort($months); // newest month first

        $employeeTotal = 0.0;
        $companyTotal = 0.0;
        $rows = [];

        foreach ($months as $m) {
            $employeeTotal += $m['employee_amount'];
            $companyTotal += $m['company_amount'];
            $rows[] = [
                'month' => $m['month'],
                'label' => $m['label'],
                'base' => round($m['base'], 2),
                'employee_amount' => round($m['employee_amount'], 2),
                'company_amount' => round($m['company_amount'], 2),
                'total' => round($m['employee_amount'] + $m['company_amount'], 2),
                'payslips' => count($m['payslips']),
                'items' => $m['items'],
            ];
        }

        return [
            'months' => $rows,
            'totals' => [
                'employee_total' => round($employeeTotal, 2),
                'company_total' => round($companyTotal, 2),
                'total' => round($employeeTotal + $companyTotal, 2),
                'months' => count($rows),
            ],
        ];
    }
}
