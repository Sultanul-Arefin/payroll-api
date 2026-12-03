<?php

namespace Modules\Asset\Http\Controllers;

use Illuminate\Routing\Controller;
use Modules\Asset\Entities\AssetAssignment;
use Modules\Asset\Http\Resources\AssetAssignmentResource;

/**
 * Employee side: the assets assigned to the logged-in user (and what they handed back before).
 */
class MyAssetController extends Controller
{
    public function index()
    {
        $user = auth()->user();

        $rows = AssetAssignment::query()
            ->where('company_id', $user->company_id)
            ->where('user_id', $user->id)
            ->with(['asset.category:id,name', 'assignedBy:id,name', 'receivedBy:id,name'])
            ->latest('id')
            ->get();

        return apiResponse(data: [
            'current' => AssetAssignmentResource::collection($rows->whereNull('returned_at')->values()),
            'history' => AssetAssignmentResource::collection($rows->whereNotNull('returned_at')->values()),
        ]);
    }
}
