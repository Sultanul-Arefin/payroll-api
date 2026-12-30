<?php

namespace Modules\Payslip\Http\Controllers;

use App\Models\OvertimeReview;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Payslip\Http\Services\AttendanceOvertimeService;

class OvertimeReviewController extends Controller
{
    private function adminOnly(): void
    {
        abort_unless(auth()->user()->role_id == User::ADMIN, 403, 'Admin only');
    }

    private function ownCompany(OvertimeReview $review): void
    {
        abort_unless($review->user?->company_id == auth()->user()->company_id, 404);
    }

    public function settings()
    {
        $this->adminOnly();

        return response()->json(['data' => auth()->user()->company
            ->only(['auto_overtime_enabled', 'allow_split_attendance'])]);
    }

    public function update_settings(Request $request)
    {
        $this->adminOnly();
        $data = $request->validate([
            'auto_overtime_enabled' => 'sometimes|boolean',
            'allow_split_attendance' => 'sometimes|boolean',
        ]);
        auth()->user()->company->forceFill($data)->save();

        return $this->settings();
    }

    public function index(Request $request, AttendanceOvertimeService $service)
    {
        $this->adminOnly();
        $request->validate([
            'from_date' => 'required|date_format:Y-m-d',
            'to_date' => 'required|date_format:Y-m-d|after_or_equal:from_date',
            'employee_id' => 'nullable|integer',
        ]);

        $ids = User::query()
            ->where('company_id', auth()->user()->company_id)
            ->when($request->employee_id, fn ($q, $id) => $q->where('id', $id))
            ->pluck('id');

        foreach ($ids as $id) {
            $service->sync($id, $request->from_date, $request->to_date);
        }

        return response()->json(['data' => OvertimeReview::query()
            ->with('user:id,name')
            ->whereIn('user_id', $ids)
            ->whereDate('date', '>=', $request->from_date)
            ->whereDate('date', '<=', $request->to_date)
            ->orderBy('date')
            ->get()]);
    }

    public function approve(Request $request, OvertimeReview $review)
    {
        $this->adminOnly();
        $this->ownCompany($review);
        $data = $request->validate([
            'hours' => 'nullable|numeric|min:0|max:24',
            'type' => 'nullable|in:0,1',
            'note' => 'nullable|string|max:255',
        ]);

        $review->update([
            'approved_hours' => $data['hours'] ?? $review->calculated_hours,
            'approved_type' => $data['type'] ?? $review->calculated_type,
            'note' => $data['note'] ?? null,
            'status' => OvertimeReview::APPROVED,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        return response()->json(['data' => $review]);
    }

    public function reject(Request $request, OvertimeReview $review)
    {
        $this->adminOnly();
        $this->ownCompany($review);
        $data = $request->validate(['note' => 'nullable|string|max:255']);

        $review->update([
            'approved_hours' => null,
            'approved_type' => null,
            'note' => $data['note'] ?? null,
            'status' => OvertimeReview::REJECTED,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        return response()->json(['data' => $review]);
    }
}
