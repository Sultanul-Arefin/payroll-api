<?php

namespace Modules\Pension\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Pension\Services\PensionService;

/**
 * Employee side: the logged-in user's own pension (never anyone else's).
 */
class MyPensionController extends Controller
{
    public function __construct(private PensionService $service)
    {
    }

    /** ?year= */
    public function index(Request $request)
    {
        $user = auth()->user();
        $year = (int) $request->input('year');
        $year = $year >= 2000 && $year <= 2100 ? $year : null;

        $result = $this->service->groupMonths(
            $this->service->employeeLines((int) $user->company_id, $user->id, $year)
        );

        return apiResponse(data: [
            'years' => $this->service->years((int) $user->company_id, $user->id),
        ] + $result);
    }
}
