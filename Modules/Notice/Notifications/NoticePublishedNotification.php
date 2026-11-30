<?php

namespace Modules\Notice\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Same payload shape as ProjectManagementNotification so the existing bell/notification UI renders it,
 * plus notice_id / priority for deep-linking.
 */
class NoticePublishedNotification extends Notification
{
    use Queueable;

    public function __construct(public array $data)
    {
    }

    public function via($notifiable)
    {
        return ['database'];
    }

    public function toArray($notifiable)
    {
        return [
            'title' => $this->data['title'],
            'description' => $this->data['description'],
            'action_by' => [
                'name' => $this->data['action']['name'],
                'email' => $this->data['action']['email'],
                'phone' => $this->data['action']['phone'],
            ],
            'action_at' => $this->data['action_at'],
            'type' => 'Notice Board',
            'color' => $this->data['color'],
            'notice_id' => $this->data['notice_id'],
            'priority' => $this->data['priority'],
        ];
    }
}
