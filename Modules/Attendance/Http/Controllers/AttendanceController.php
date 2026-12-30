<?php

namespace Modules\Attendance\Http\Controllers;

use App\Models\Overtime;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Attendance\Entities\Attendance;
use Modules\Attendance\Entities\AttendanceDetail;
use Modules\Attendance\Http\Resources\AttendanceResourceForAdmin;
use Modules\Attendance\Http\Resources\AttendanceResourceForUser;
use Modules\Attendance\Http\Services\AttendanceService;
use Modules\Attendance\Notifications\AttendanceNotification;
use Modules\Attendance\Repositories\Interfaces\AttendanceRepositoryInterface;
use Modules\ProjectManagement\Http\Controllers\ProjectController;
use Modules\User\Entities\UserDetails;

class AttendanceController extends Controller
{
    public function __construct(private AttendanceRepositoryInterface $attendanceRepo, private AttendanceService $attendanceService)
    {
    }

    public function index()
    {
        $rows = 100;
        if (request()?->has('rows')) {
            $rows = (int) request('rows');
        }

        return AttendanceResourceForUser::collection(
            $this->attendanceRepo->allWithSearch(
                ['*'],
                [],
                $rows
            )
        )->additional([
            'meta' => [
                'attendance_type_key' => auth()->user()->user_details?->attendance_type,
                'attendance_type_value' => auth()->user()->user_details?->attendance_type == UserDetails::WEB_ATTENDANCE ? 'web' : 'machine',
                'total_office_hours' => auth()->user()->company?->working_hours_per_day + auth()->user()->company?->lunch_and_others_per_day,
                'employee_type' => $this->get_employee_type()
            ],
        ]);
    }

    public function get_employee_type()
    {
        $type = auth()->user()->employee_type;
        return match($type){
            User::EMPLOYEE_TYPE_FULL_TIME => "full_time",
            User::EMPLOYEE_TYPE_PART_TIME => "part_time",
            User::EMPLOYEE_TYPE_FLEXI_TIME => "flexi_time",
            User::EMPLOYEE_TYPE_CONTRACTUAL => "contractual"
        };
    }

    public function store(Request $request)
    {
        date_default_timezone_set('Asia/Dhaka');
        if (auth()->user()->user_details->attendance_type == UserDetails::MACHINE_ATTENDANCE) {
            return apiResponse(
                data: [
                    'message' => 'You\'re not allowed to give web attendance! Please Contact with HR or Admin for changing your attendance to web!',
                ],
                message: 'You\'re not allowed to give web attendance! Please Contact with HR or Admin for changing your attendance to web!',
                status: 'error',
                statusCode: 422
            );
        }
        /**
         * we have to check for the machine, & web attendance
         * for the machine attendance, in_time & out_time will not come together
         * we'll check for the web, & machine attendance
         * we'll insert, & show the value accordingly
         */
        $request->validate([
            'dates' => 'required',
            'in_time' => 'required',
            'out_time' => 'required',
            'office_type' => 'required'
        ]);

        /**
         * GET EMPLOYEE TYPE => FULL_TIME(1), PART_TIME(2), FLEXI_TIME(3), CONTRACTUAL(4)
         * IF EMPLOYEE TYPE IS FULL_TIME, THEN CAN'T GIVE ATTENDANCE TWICE IN A DAY
         */
        $employee_type = auth()->user()->employee_type;

        // CHECK IF ATTENDANCE EXIST FOR THAT DAY
        $attendance = $this->attendanceService->checkIfAttendanceExist($request->dates);

        // CHECK IF FULL TIME & HAS ALREADY ATTENDANCE, THEN GIVE WARNING
        $allowSplit = (bool) auth()->user()->company?->allow_split_attendance;
        // if($employee_type == User::EMPLOYEE_TYPE_FULL_TIME && $attendance){
        if($employee_type == User::EMPLOYEE_TYPE_FULL_TIME && $attendance && !$allowSplit){
            return apiResponse(
                data: [
                    'message' => 'You can\'t give attendance twice in a day since you\'re a full time employee',
                ],
                message: 'You can\'t give attendance twice in a day since you\'re a full time employee',
                status: 'error',
                statusCode: 422
            );
        }

        if ($attendance) {
            $checkIfSameTimeRangeAttendanceExist = $this->attendanceService->attendanceIsPossible($attendance, $request->in_time, $request->out_time);
            if ($checkIfSameTimeRangeAttendanceExist) {
                $attendance_details = AttendanceDetail::create([
                    'attendance_id' => $attendance->id,
                    'office_type' => $request->office_type,
                    'in_time' => $request->in_time,
                    'out_time' => $request->out_time,
                ]);

                // notun slot admin approve na kora porjonto pending
                if ($allowSplit) {
                    $attendance->update(['status' => Attendance::PENDING]);
                }

                // ATTENDANCE UPDATE NOTIFICATION
                $data = [
                    'title' => 'Existing Attendance Update',
                    'description' => "Attendance Given By: <b>" . auth()->user()->name . "</b>",
                    'action' => [
                        'name' => auth()->user()->name,
                        'email' => auth()->user()->email,
                        'phone' => auth()->user()->phone,
                    ],
                    'action_at' => date('Y-m-d H:i:s'),
                    'type' => 'Attendance Management',
                    'color' => '',
                ];
                $user = app(ProjectController::class)->getAdminUser();
                $user->notify(new AttendanceNotification($data));

                return apiResponse(
                    data: [],
                    message: 'This Slot Successfully Added',
                    status: 'success'
                );

            } else {
                return apiResponse(
                    data: [],
                    message: 'This Time Slot Is Already Booked!',
                    status: 'warning',
                    statusCode: 422
                );
            }
        }

        // CREATE A NEW ATTENDANCE
        $attendances = DB::transaction(function () use ($request) {
            $attendance = Attendance::create([
                'dates' => $request->dates,
                'user_id' => auth()->user()->id,
                'status' => Attendance::PENDING,
                'approved_by' => auth()->user()->id,
                // 'custom_given_time' => $this->randomGivenTimeForDate($request->dates),
                'custom_given_time' => $this->userGivenTime($request->dates),
            ]);
            $attendance_details = AttendanceDetail::create([
                'attendance_id' => $attendance->id,
                'office_type' => $request->office_type,
                'in_time' => $request->in_time,
                'out_time' => $request->out_time,
            ]);

            if(isset($request->is_overtime)){
                $overtime = Overtime::create([
                    'attendance_id' => $attendance->id,
                    'is_overtime' => $request->is_overtime,
                    'hour' => $request->hour,
                    'given_by' => auth()->user()->id
                ]);
            }

            // ATTENDANCE CREATION NOTIFICATION
            $data = [
                'title' => 'New Attendance Given',
                'description' => "Attendance Given By <b>" . auth()->user()->name . "</b>",
                'action' => [
                    'name' => auth()->user()->name,
                    'email' => auth()->user()->email,
                    'phone' => auth()->user()->phone,
                ],
                'action_at' => date('Y-m-d H:i:s'),
                'type' => 'Attendance Management',
                'color' => '',
            ];
            $user = app(ProjectController::class)->getAdminUser();
            $user->notify(new AttendanceNotification($data));

            return $attendance;
        });

        return apiResponse(
            data: $attendances,
            message: 'Attendance Successfully Added',
            status: 'success'
        );
    }

    public function update_attendance_details(AttendanceDetail $attendance_detail, Request $request)
    {
        $request->validate([
            'in_time' => 'required',
            'out_time' => 'required',
        ]);
        $attendance_detail->update([
            'in_time' => $request->in_time,
            'out_time' => $request->out_time,
        ]);
        if(isset($request->is_overtime)){
            if($attendance_detail?->attendance?->overtime){
                $attendance_detail?->attendance?->overtime?->update([
                    'attendance_id' => $attendance_detail?->attendance->id,
                    'is_overtime' => $request->is_overtime,
                    'hour' => $request->hour,
                    'given_by' => auth()->user()->id
                ]);
            } else{
                $overtime = Overtime::create([
                    'attendance_id' => $attendance_detail?->attendance->id,
                    'is_overtime' => $request->is_overtime,
                    'hour' => $request->hour,
                    'given_by' => auth()->user()->id
                ]);
            }
        } elseif(!isset($request->is_overtime) && $attendance_detail?->attendance?->overtime){
            $attendance_detail?->attendance?->overtime?->delete();
        }
        return apiResponse(
            data: $attendance_detail,
        );
    }

    public function manual_attendance_by_admin(Request $request): JsonResponse
    {
        /**
         * we have to check for the machine, & web attendance
         * for the machine attendance, in_time & out_time will not come together
         * we'll check for the web, & machine attendance
         * we'll insert, & show the value accordingly
         */
        $request->validate([
            'dates' => 'required',
            'in_time' => 'required',
            'out_time' => 'required',
            'office_type' => 'required',
            'user_id' => 'required|exists:users,id'
        ]);
        $target_user = User::where('id', $request->user_id)->first();
        if ($target_user->user_details->attendance_type == UserDetails::MACHINE_ATTENDANCE) {
            return apiResponse(
                data: [
                    'message' => 'This user\'s attendance type is machine. Please update to web attendance to give attendance from here',
                ],
                message: 'This user\'s attendance type is machine. Please update to web attendance to give attendance from here',
                status: 'error',
                statusCode: 422
            );
        }


        // CHECK IF ATTENDANCE EXIST FOR THAT DAY
        $attendance = $this->attendanceService->checkIfAttendanceExistByAdmin($request->dates, $request->user_id);

        if ($attendance) {
            $checkIfSameTimeRangeAttendanceExist = $this->attendanceService->attendanceIsPossible($attendance, $request->in_time, $request->out_time);
            if ($checkIfSameTimeRangeAttendanceExist) {
                $attendance_details = AttendanceDetail::create([
                    'attendance_id' => $attendance->id,
                    'office_type' => $request->office_type,
                    'in_time' => $request->in_time,
                    'out_time' => $request->out_time,
                ]);

                // ATTENDANCE UPDATE NOTIFICATION
                $data = [
                    'title' => 'Existing Attendance Update',
                    'description' => "Your Attendance of {$request->dates} Updated By <b>" . auth()->user()->name . "</b>",
                    'action' => [
                        'name' => auth()->user()->name,
                        'email' => auth()->user()->email,
                        'phone' => auth()->user()->phone,
                    ],
                    'action_at' => date('Y-m-d H:i:s'),
                    'type' => 'Attendance Management',
                    'color' => '',
                ];
                // $user = app(ProjectController::class)->getAdminUser();
                $target_user->notify(new AttendanceNotification($data));

                return apiResponse(
                    data: [],
                    message: 'This Slot Successfully Added',
                    status: 'success'
                );

            } else {
                return apiResponse(
                    data: [],
                    message: 'This Time Slot Is Already Booked!',
                    status: 'warning',
                    statusCode: 422
                );
            }
        }

        // CREATE A NEW ATTENDANCE
        $attendances = DB::transaction(function () use ($request, $target_user) {
            $attendance = Attendance::create([
                'dates' => $request->dates,
                'user_id' => $target_user->id,
                'status' => Attendance::PRESENT,
                'approved_by' => auth()->user()->id,
                'custom_given_time' => $this->randomGivenTimeForDate($request->dates),
            ]);
            $attendance_details = AttendanceDetail::create([
                'attendance_id' => $attendance->id,
                'office_type' => $request->office_type,
                'in_time' => $request->in_time,
                'out_time' => $request->out_time,
            ]);

            if(isset($request->is_overtime)){
                $overtime = Overtime::create([
                    'attendance_id' => $attendance->id,
                    'is_overtime' => $request->is_overtime,
                    'hour' => $request->hour,
                    'given_by' => auth()->user()->id
                ]);
            }

            // ATTENDANCE CREATION NOTIFICATION
            $data = [
                'title' => 'New Attendance Given',
                'description' => "Your Attendance of {$request->dates} Given By <b>" . auth()->user()->name . "</b>",
                'action' => [
                    'name' => auth()->user()->name,
                    'email' => auth()->user()->email,
                    'phone' => auth()->user()->phone,
                ],
                'action_at' => date('Y-m-d H:i:s'),
                'type' => 'Attendance Management',
                'color' => '',
            ];
            // $user = app(ProjectController::class)->getAdminUser();
            $target_user->notify(new AttendanceNotification($data));

            return $attendance;
        });

        return apiResponse(
            data: $attendances,
            message: 'Attendance Successfully Added',
            status: 'success'
        );
    }

    public function get_user_data_for_manual_attendance(Request $request)
    {
        $request->validate([
            "user_id" => "required"
        ]);
        $user = User::where('id', $request->user_id)->first();
        return apiResponse(
            data: [
                'attendance_type_key' => $user->user_details?->attendance_type,
                'attendance_type_value' => $user->user_details?->attendance_type == UserDetails::WEB_ATTENDANCE ? 'web' : 'machine',
                'total_office_hours' => $user->company?->working_hours_per_day + $user->company?->lunch_and_others_per_day,
                'employee_type' => $this->get_employee_type_for_manual_attendance($user)
            ]
        );
    }

    public function get_employee_type_for_manual_attendance($user)
    {
        $type = $user->employee_type;
        return match($type){
            User::EMPLOYEE_TYPE_FULL_TIME => "full_time",
            User::EMPLOYEE_TYPE_PART_TIME => "part_time",
            User::EMPLOYEE_TYPE_FLEXI_TIME => "flexi_time",
            User::EMPLOYEE_TYPE_CONTRACTUAL => "contractual"
        };
    }

    public function requested_attendance()
    {
        $current_date = Carbon::now();
        $current_month = $current_date->month;
        $current_year = $current_date->year;
        $requested_attendance = Attendance::query()
                        // ->whereYear('dates', $current_year)
                        // ->whereMonth('dates', $current_month)
                        ->whereHas(
                            'user', function(Builder $builder){
                                $builder->where('company_id', auth()->user()->company_id);
                            }
                        )
                        ->where('status', Attendance::PENDING)
                        ->groupBy('dates')
                        ->orderBy('dates')
                        ->get();

        return AttendanceResourceForAdmin::collection($requested_attendance);
    }

    public function approve_all_attendance_by_date(Request $request)
    {
        $request->validate([
            'date' => 'required',
        ]);
        Attendance::query()
                ->whereHas(
                    'user', function(Builder $builder){
                        $builder->where('company_id', auth()->user()->company_id);
                    }
                )
                ->where('dates', $request->date)->update([
                    'status' => Attendance::PRESENT,
                    'approved_by' => auth()->user()->id
                ]);

        return apiResponse(
            data: null,
            message: 'Attendance Successfully Approved',
            status: 'success'
        );
    }

    public function approve_individual_attendance(Attendance $attendance)
    {
        $attendance->update([
            'status' => Attendance::PRESENT,
            'approved_by' => auth()->user()->id
        ]);

        return apiResponse(
            data: null,
            message: 'Attendance Successfully Approved',
            status: 'success'
        );
    }

    public function destroy(Attendance $attendance, Request $request)
    {
        $request->validate([
            '_method' => 'required'
        ]);
        $attendance->delete();
        return apiResponse(
            data: null,
            message: 'Attendance Successfully Deleted',
            status: 'success'
        );
    }

    private function randomGivenTimeForDate(string $date): Carbon
    {
        // oi date er 08:45:00 theke 09:30:00 (2700 second)
        return Carbon::parse($date, 'Asia/Dhaka')
            ->setTime(8, 45, 0)
            ->addSeconds(random_int(0, 2700));
    }

    private function userGivenTime(string $date): Carbon
    {
        $now = Carbon::now('Asia/Dhaka');

        // sudhu aajker date e current time check hobe
        if ($now->isSameDay(Carbon::parse($date, 'Asia/Dhaka'))) {
            $start = $now->copy()->setTime(8, 45, 0);
            $end   = $now->copy()->setTime(9, 30, 0);

            // 08:45 theke 09:30 er moddhe dile current time-i
            if ($now->between($start, $end)) {
                return $now;
            }
        }

        // baki shob khetre 08:45 theke 09:30 er moddhe random
        return $this->randomGivenTimeForDate($date);
    }
}
