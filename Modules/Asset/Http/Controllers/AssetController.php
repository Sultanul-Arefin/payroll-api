<?php

namespace Modules\Asset\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Asset\Entities\Asset;
use Modules\Asset\Entities\AssetAssignment;
use Modules\Asset\Http\Requests\AssignAssetRequest;
use Modules\Asset\Http\Requests\ReturnAssetRequest;
use Modules\Asset\Http\Requests\SaveAssetRequest;
use Modules\Asset\Http\Resources\AssetAssignmentResource;
use Modules\Asset\Http\Resources\AssetResource;
use Modules\Asset\Services\AssetService;

/**
 * Admin side. Access is gated by EnsureAssetManager; every query is company-scoped.
 */
class AssetController extends Controller
{
    public function __construct(private AssetService $service)
    {
    }

    private function companyId(): int
    {
        return (int) auth()->user()->company_id;
    }

    private function findOwn(int $id): Asset
    {
        return Asset::query()->forCompany($this->companyId())->findOrFail($id);
    }

    /** ?status= &category_id= &assigned_to= &warranty=expiring|expired &search= &rows= &page= */
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $days = (int) config('asset.warranty_alert_days', 30);

        $assets = Asset::query()
            ->forCompany($this->companyId())
            ->with(['category:id,name', 'currentAssignment.user:id,name,email'])
            ->when($request->filled('status'), fn (Builder $q) => $q->where('assets.status', $request->input('status')))
            ->when($request->filled('category_id'), fn (Builder $q) => $q->where('assets.category_id', $request->input('category_id')))
            ->when($request->filled('assigned_to'), fn (Builder $q) => $q->whereHas(
                'currentAssignment', fn (Builder $a) => $a->where('user_id', $request->input('assigned_to'))
            ))
            ->when($request->input('warranty') === 'expiring', fn (Builder $q) => $q
                ->whereBetween('assets.warranty_expires_at', [today(), today()->addDays($days)]))
            ->when($request->input('warranty') === 'expired', fn (Builder $q) => $q
                ->where('assets.warranty_expires_at', '<', today()))
            ->when($search !== '', fn (Builder $q) => $q->where(function (Builder $w) use ($search) {
                $w->where('assets.name', 'like', "%{$search}%")
                    ->orWhere('assets.asset_tag', 'like', "%{$search}%")
                    ->orWhere('assets.serial_number', 'like', "%{$search}%")
                    ->orWhere('assets.brand', 'like', "%{$search}%")
                    ->orWhere('assets.model', 'like', "%{$search}%");
            }))
            ->orderByDesc('assets.id')
            ->paginate(min(max((int) $request->input('rows', 15), 1), 100));

        return AssetResource::collection($assets);
    }

    public function summary()
    {
        $counts = Asset::query()
            ->forCompany($this->companyId())
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $byStatus = collect(Asset::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)]);

        $expiring = Asset::query()
            ->forCompany($this->companyId())
            ->whereBetween('assets.warranty_expires_at', [today(), today()->addDays((int) config('asset.warranty_alert_days', 30))])
            ->count();

        return apiResponse(data: [
            'total' => $byStatus->sum(),
            'by_status' => $byStatus,
            'warranty_expiring' => $expiring,
        ]);
    }

    public function show(int $id)
    {
        $asset = Asset::query()
            ->forCompany($this->companyId())
            ->with([
                'category:id,name',
                'currentAssignment.user:id,name,email',
                'assignments' => fn ($q) => $q->latest('id')->with(['user:id,name,email', 'assignedBy:id,name', 'receivedBy:id,name']),
            ])
            ->findOrFail($id);

        return apiResponse(data: new AssetResource($asset));
    }

    public function store(SaveAssetRequest $request)
    {
        $user = auth()->user();

        $asset = Asset::create([
            'company_id' => $user->company_id,
            'created_by' => $user->id,
            'status' => $request->input('status', Asset::STATUS_AVAILABLE),
        ] + $this->fields($request));

        return apiResponse(
            data: new AssetResource($asset->load('category:id,name')),
            message: 'Asset added successfully',
            statusCode: 201
        );
    }

    public function update(SaveAssetRequest $request, int $id)
    {
        $asset = $this->findOwn($id);

        $asset->fill($this->fields($request));

        // An asset that is with an employee keeps its "assigned" status until it is returned.
        if ($asset->status !== Asset::STATUS_ASSIGNED && $request->filled('status')) {
            $asset->status = $request->input('status');
        }

        $asset->save();

        return apiResponse(
            data: new AssetResource($asset->load('category:id,name', 'currentAssignment.user:id,name,email')),
            message: 'Asset updated successfully'
        );
    }

    public function destroy(int $id)
    {
        $asset = $this->findOwn($id);
        $this->service->assertDeletable($asset);
        $asset->delete();

        return apiResponse(data: null, message: 'Asset deleted successfully');
    }

    public function assign(AssignAssetRequest $request, int $id)
    {
        $asset = $this->findOwn($id);

        $this->service->assign($asset, (int) $request->input('user_id'), $request->validated(), auth()->user());

        return apiResponse(
            data: new AssetResource($asset->fresh(['category:id,name', 'currentAssignment.user:id,name,email'])),
            message: 'Asset assigned successfully'
        );
    }

    public function return(ReturnAssetRequest $request, int $id)
    {
        $asset = $this->findOwn($id);

        $this->service->returnAsset($asset, $request->validated(), auth()->user());

        return apiResponse(
            data: new AssetResource($asset->fresh(['category:id,name', 'currentAssignment.user:id,name,email'])),
            message: 'Asset returned successfully'
        );
    }

    /** Everything one employee holds now and has held before (handy for off-boarding / clearance). */
    public function employee(int $userId)
    {
        $employee = User::query()->where('company_id', $this->companyId())->findOrFail($userId);

        $rows = AssetAssignment::query()
            ->where('company_id', $this->companyId())
            ->where('user_id', $employee->id)
            ->with(['asset.category:id,name', 'assignedBy:id,name', 'receivedBy:id,name'])
            ->latest('id')
            ->get();

        return apiResponse(data: [
            'employee' => ['id' => $employee->id, 'name' => $employee->name, 'email' => $employee->email],
            'current' => AssetAssignmentResource::collection($rows->whereNull('returned_at')->values()),
            'history' => AssetAssignmentResource::collection($rows->whereNotNull('returned_at')->values()),
        ]);
    }

    private function fields(SaveAssetRequest $request): array
    {
        return $request->only([
            'category_id', 'asset_tag', 'name', 'serial_number', 'brand', 'model',
            'purchase_date', 'purchase_cost', 'warranty_expires_at', 'condition', 'notes',
        ]);
    }
}
