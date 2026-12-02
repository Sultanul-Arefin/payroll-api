<?php

namespace Modules\Asset\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class AssetResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'asset_tag' => $this->asset_tag,
            'name' => $this->name,
            'serial_number' => $this->serial_number,
            'brand' => $this->brand,
            'model' => $this->model,
            'purchase_date' => $this->purchase_date?->format('Y-m-d'),
            'purchase_cost' => $this->purchase_cost,
            'warranty_expires_at' => $this->warranty_expires_at?->format('Y-m-d'),
            'warranty_status' => $this->warrantyStatus(),
            'condition' => $this->condition,
            'status' => $this->status,
            'notes' => $this->notes,
            'category_id' => $this->category_id,
            'category' => $this->whenLoaded('category', fn () => $this->category
                ? ['id' => $this->category->id, 'name' => $this->category->name]
                : null),
            'current_assignment' => $this->whenLoaded('currentAssignment', fn () => $this->currentAssignment
                ? new AssetAssignmentResource($this->currentAssignment)
                : null),
            'history' => $this->whenLoaded('assignments', fn () => AssetAssignmentResource::collection($this->assignments)),
            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
        ];
    }

    /** expired | expiring (within the alert window) | ok | null (no warranty date) */
    private function warrantyStatus(): ?string
    {
        if (! $this->warranty_expires_at) {
            return null;
        }
        if ($this->warranty_expires_at->isBefore(today())) {
            return 'expired';
        }

        return $this->warranty_expires_at->lte(today()->addDays((int) config('asset.warranty_alert_days', 30)))
            ? 'expiring'
            : 'ok';
    }
}
