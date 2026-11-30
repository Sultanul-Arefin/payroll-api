<?php

namespace Modules\Notice\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class NoticeResource extends JsonResource
{
    public function toArray($request)
    {
        $disk = Storage::disk(config('notice.attachment.disk'));

        return [
            'id' => $this->id,
            'title' => $this->title,
            'body' => $this->body,
            'priority' => $this->priority,
            'is_pinned' => (bool) $this->is_pinned,
            'send_email' => (bool) $this->send_email,
            'status' => $this->status,
            'publish_at' => $this->publish_at?->format('Y-m-d H:i:s'),
            'published_at' => $this->published_at?->format('Y-m-d H:i:s'),
            'expires_at' => $this->expires_at?->format('Y-m-d H:i:s'),
            'attachments' => collect($this->attachments ?? [])->map(fn ($a) => [
                'name' => $a['name'],
                'path' => $a['path'],
                'size' => $a['size'],
                'mime' => $a['mime'],
                'url' => $disk->url($a['path']),
            ])->values(),
            // employee side (set via withExists)
            'is_read' => $this->whenHas('is_read', fn () => (bool) $this->is_read),
            // admin side
            'reads_count' => $this->whenHas('reads_count'),
            'targets' => $this->whenLoaded('targets', fn () => $this->targets->map(fn ($t) => [
                'type' => $t->target_type,
                'id' => $t->target_id,
            ])->values()),
            'created_by' => $this->whenLoaded('creator', fn () => [
                'id' => $this->creator?->id,
                'name' => $this->creator?->name,
            ]),
            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
        ];
    }
}
