<?php

namespace Modules\Notice\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email copy of a notice. Queued, one per recipient, so a slow or failing mailbox
 * never blocks publishing or the other recipients.
 */
class NoticeEmailNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    /**
     * @param  array{notice_id:int,title:string,body:string,priority:string,from:?string,attachments:array}  $data
     */
    public function __construct(public array $data)
    {
    }

    public function via($notifiable)
    {
        return ['mail'];
    }

    // public function toMail($notifiable)
    // {
    //     $prefix = match ($this->data['priority']) {
    //         'urgent' => '[Urgent] ',
    //         'important' => '[Important] ',
    //         default => '',
    //     };

    //     $mail = (new MailMessage)
    //         ->subject($prefix.$this->data['title'])
    //         ->greeting('Hello '.($notifiable->name ?: '').',')
    //         ->line($this->data['from']
    //             ? "A new notice has been published by {$this->data['from']}:"
    //             : 'A new notice has been published:')
    //         ->line('**'.$this->data['title'].'**');

    //     foreach (preg_split('/\R+/', $this->data['body']) as $paragraph) {
    //         if (trim($paragraph) !== '') {
    //             $mail->line($paragraph);
    //         }
    //     }

    //     foreach ($this->data['attachments'] as $file) {
    //         $mail->line("Attachment: [{$file['name']}]({$file['url']})");
    //     }

    //     return $mail->action(
    //         'View notice',
    //         rtrim(config('app.frontend_url'), '/').'/notice-board?notice='.$this->data['notice_id']
    //     );
    // }

    public function toMail($notifiable)
    {
        $prefix = match ($this->data['priority']) {
            'urgent' => '[Urgent] ',
            'important' => '[Important] ',
            default => '',
        };

        $company = $notifiable->company;
        $logo = $company?->changed_company_logo ?: config('notice.mail_logo_url');
        if ($logo && ! preg_match('#^https?://#i', $logo)) {
            $logo = rtrim(config('app.url'), '/').'/'.ltrim($logo, '/');
        }

        return (new MailMessage)
            ->subject($prefix.$this->data['title'])
            ->view('notice::mail.notice', [
                'company' => $company?->company_name ?: config('app.name'),
                'logo' => $company?->changed_company_logo ?: config('notice.mail_logo_url'),
                'name' => $notifiable->name ?: '',
                'from' => $this->data['from'],
                'title' => $this->data['title'],
                'body' => $this->data['body'],
                'priority' => $this->data['priority'],
                'attachments' => $this->data['attachments'],
                'url' => rtrim(config('app.frontend_url'), '/').'/notice-board?notice='.$this->data['notice_id'],
            ]);
    }
}
