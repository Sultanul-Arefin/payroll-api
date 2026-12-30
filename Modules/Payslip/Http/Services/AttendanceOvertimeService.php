<?php

namespace Modules\Payslip\Http\Services;

use App\Models\Overtime;
use App\Models\OvertimeReview;
use App\Models\User;
use Carbon\Carbon;
use Modules\Attendance\Entities\Attendance;
use Modules\Company\Entities\AnnualHoliday;
use Modules\Company\Entities\WeeklyHoliday;
use Modules\EmployeeSalaryItems\Entities\EmployeeSalaryItem;

/**
 * Attendance theke overtime propose kore; payroll e shudhu admin approved hour jay.
 */
class AttendanceOvertimeService
{
    /** Payroll er jonno: approved hour er jogfol */
    public function hours($employee_id, $from_date, $to_date): array
    {
        $total = ['overtime' => 0.0, 'double_overtime' => 0.0];

        if (!$this->applies($employee_id)) {
            return $total;
        }

        $rows = OvertimeReview::query()
            ->where('user_id', $employee_id)
            ->where('status', OvertimeReview::APPROVED)
            ->whereDate('date', '>=', $from_date)
            ->whereDate('date', '<=', $to_date)
            ->whereHas('attendance', fn ($q) => $q->where('status', Attendance::PRESENT))
            ->get();

        foreach ($rows as $row) {
            $key = (int) $row->approved_type === Overtime::DOUBLE_OVERTIME ? 'double_overtime' : 'overtime';
            $total[$key] += (float) $row->approved_hours;
        }

        return array_map(fn ($v) => round($v, 2), $total);
    }

    /**
     * Attendance theke review table update kore.
     * Early departure er hishab mash bhittik, tai shob shomoy puro mash hisab hoy.
     */
    public function sync($employee_id, $from_date, $to_date): void
    {
        if (!$this->applies($employee_id)) {
            return;
        }

        $month = Carbon::parse($from_date)->startOfMonth();
        $last = Carbon::parse($to_date)->endOfMonth();

        while ($month->lte($last)) {
            $this->syncMonth($employee_id, $month->toDateString(), $month->copy()->endOfMonth()->toDateString());
            $month->addMonthNoOverflow();
        }
    }

    private function syncMonth($employee_id, string $from, string $to): void
    {
        $company = User::find($employee_id)->company;
        $required = (int) round((float) $company->working_hours_per_day * 60);
        $break = (int) round((float) $company->lunch_and_others_per_day * 60);

        $holidays = WeeklyHoliday::query()->where('company_id', $company->id)
            ->whereBetween('dates', [$from, $to])->pluck('dates')
            ->merge(AnnualHoliday::query()->where('company_id', $company->id)
                ->whereBetween('dates', [$from, $to])->pluck('dates'))
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->flip();

        $attendances = Attendance::query()
            ->with(['attendance_details', 'overtime'])
            ->where('user_id', $employee_id)
            ->where('status', Attendance::PRESENT)
            ->whereDate('dates', '>=', $from)
            ->whereDate('dates', '<=', $to)
            ->orderBy('dates')
            ->get();

        $debt = 0; // early departure er baki minute
        $keep = [];

        foreach ($attendances as $attendance) {
            $slots = [];
            foreach ($attendance->attendance_details as $detail) {
                $slots[] = [$detail->in_time, $detail->out_time];
            }

            $date = Carbon::parse($attendance->dates)->toDateString();
            $manual = $attendance->overtime;
            $day = self::day(
                $slots,
                $required,
                $break,
                $debt,
                $manual ? (int) $manual->is_overtime : null,
                $manual ? (int) round($manual->hour * 60) : 0,
                isset($holidays[$date])
            );
            $debt = $day['debt'];

            if (!$day['extra'] && !$day['short'] && !$day['offset']) {
                continue;
            }

            $keep[] = $attendance->id;
            $row = OvertimeReview::firstOrNew(['attendance_id' => $attendance->id]);
            $hours = round($day['extra'] / 60, 2);
            $type = $day['type'];

            // hisab bodle gele purono approval batil
            if ($row->exists && (round((float) $row->calculated_hours, 2) !== $hours || (int) $row->calculated_type !== $type)) {
                $row->fill([
                    'status' => OvertimeReview::PENDING,
                    'approved_hours' => null,
                    'approved_type' => null,
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                ]);
            }

            $row->fill([
                'user_id' => $employee_id,
                'date' => $date,
                'worked_hours' => round($day['worked'] / 60, 2),
                'shortfall_hours' => round($day['short'] / 60, 2),
                'offset_hours' => round($day['offset'] / 60, 2),
                'calculated_hours' => $hours,
                'calculated_type' => $type,
            ])->save();
        }

        OvertimeReview::query()
            ->where('user_id', $employee_id)
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to)
            ->whereNotIn('attendance_id', $keep)
            ->delete();
    }

    /**
     * Ek diner hisab (minute e). $debt = ager early departure er baki.
     */
    public static function day(array $slots, int $required, int $break, int $debt, ?int $mark = null, int $markMinutes = 0, bool $holiday = false): array
    {
        $ranges = [];
        foreach ($slots as [$in, $out]) {
            if (empty($in) || empty($out)) {
                continue;
            }
            $start = Carbon::parse($in)->getTimestamp();
            $end = Carbon::parse($out)->getTimestamp();
            if ($end < $start) {
                $end += 86400; // night shift
            }
            $ranges[] = [$start, $end];
        }
        sort($ranges);

        $seconds = 0;
        $gap = 0;
        $previousEnd = null;
        foreach ($ranges as [$start, $end]) {
            $seconds += $end - $start;
            if ($previousEnd !== null && $start > $previousEnd) {
                $gap += $start - $previousEnd;
            }
            $previousEnd = $end;
        }
        $worked = intdiv($seconds, 60);

        $result = ['worked' => $worked, 'short' => 0, 'offset' => 0, 'extra' => 0, 'debt' => $debt, 'type' => Overtime::OVERTIME];

        if ($required <= 0 || !$ranges) {
            return $result;
        }

        $extra = max(0, $worked - $required - max(0, $break - intdiv($gap, 60)));
        $short = $holiday ? 0 : max(0, $required - $worked);

        if ($mark === Overtime::OVERTIME || $mark === Overtime::DOUBLE_OVERTIME) {
            $extra = $markMinutes;
            $result['type'] = $mark;
        } elseif ($mark === Overtime::EARLY_DAY_DEPARTURE) {
            $short = max($short, $markMinutes);
            $extra = 0;
        } elseif ($mark === Overtime::RECUPERATED) {
            $result['offset'] = min($markMinutes, $debt);
            $debt -= $result['offset'];
            $extra = max(0, $extra - $markMinutes);
        }

        // work back: extra time age baki shodh kore
        $pay = min($extra, $debt);
        $result['offset'] += $pay;
        $result['extra'] = $extra - $pay;
        $result['short'] = $short;
        $result['debt'] = $debt - $pay + $short;

        return $result;
    }

    /** Company on korle, ar shudhu monthly employee */
    private function applies($employee_id): bool
    {
        if (!User::find($employee_id)?->company?->auto_overtime_enabled) {
            return false;
        }

        return EmployeeSalaryItem::query()
            ->where('employee_id', $employee_id)
            ->whereHas('salaryItemsName', function ($builder) {
                $builder->where('name', 'Wages')->where('salary_items_category_id', 1);
            })
            ->sum('amount') > 0;
    }
}
