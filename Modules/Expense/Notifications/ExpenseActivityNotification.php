<?php

namespace Modules\Expense\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Bell notification (same payload shape as the other notifications, so the existing bell renders it).
 */
class ExpenseActivityNotification extends Notification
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
            'type' => 'Expense',
            'color' => $this->data['color'],
            'expense_id' => $this->data['expense_id'],
        ];
    }
}
