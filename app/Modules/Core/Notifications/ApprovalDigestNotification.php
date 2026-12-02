<?php

namespace App\Modules\Core\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The morning email: one list of everything still waiting for this person's
 * decision across every company, oldest first, overdue ones marked.
 */
class ApprovalDigestNotification extends Notification
{
    use Queueable;

    /**
     * @param  list<array{company: string, document: string, requester: ?string, amount: ?string, waiting: string, overdue: bool}>  $items
     */
    public function __construct(public array $items) {}

    public function via(object $notifiable): array
    {
        return filled($notifiable->email ?? null) ? ['mail'] : [];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $count = count($this->items);
        $overdue = count(array_filter($this->items, fn (array $item): bool => $item['overdue']));
        $mail = (new MailMessage)
            ->subject($count.' '.($count === 1 ? 'item' : 'items').' awaiting your approval'.($overdue ? " ({$overdue} overdue)" : ''))
            ->greeting('Good morning '.$notifiable->name.',')
            ->line($count === 1
                ? 'One item is waiting for your decision:'
                : "{$count} items are waiting for your decision, oldest first:");

        foreach ($this->items as $item) {
            $mail->line(($item['overdue'] ? 'OVERDUE · ' : '').$item['document']
                .' · '.$item['company']
                .($item['amount'] ? ' · '.$item['amount'] : '')
                .($item['requester'] ? ' · from '.$item['requester'] : '')
                .' · waiting '.$item['waiting']);
        }

        return $mail->action('Open the decision desk', route('erp.decisions.index'))
            ->salutation('Regards,'.PHP_EOL.config('app.name'));
    }
}
