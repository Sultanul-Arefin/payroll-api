<?php

namespace Modules\Asset\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class AssetAssignmentResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'is_active' => $this->returned_at === null,
            'asset' => $this->whenLoaded('asset', fn () => [
                'id' => $this->asset->id,
                'asset_tag' => $this->asset->asset_tag,
                'name' => $this->asset->name,
                'serial_number' => $this->asset->serial_number,
                'category' => $this->asset->relationLoaded('category') ? $this->asset->category?->name : null,
            ]),
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user?->id,
                'name' => $this->user?->name,
                'email' => $this->user?->email,
            ]),
            'assigned_at' => $this->assigned_at?->format('Y-m-d'),
            'assigned_by' => $this->whenLoaded('assignedBy', fn () => $this->assignedBy?->name),
            'condition_on_assign' => $this->condition_on_assign,
            'assign_note' => $this->assign_note,
            'returned_at' => $this->returned_at?->format('Y-m-d'),
            'received_by' => $this->whenLoaded('receivedBy', fn () => $this->receivedBy?->name),
            'condition_on_return' => $this->condition_on_return,
            'return_note' => $this->return_note,
        ];
    }
}
