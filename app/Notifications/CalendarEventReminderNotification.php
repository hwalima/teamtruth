<?php

namespace App\Notifications;

use App\Models\CalendarEvent;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Reminds the person who added a calendar event (or payment reminder) that it
 * is coming up: by email and in the app's notification bell. Sent straight
 * away (the server has no queue worker).
 */
class CalendarEventReminderNotification extends Notification
{
    use Queueable;

    public function __construct(public CalendarEvent $event) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $event = $this->event;
        $mail = (new MailMessage)
            ->subject(($event->isPayment() ? 'Payment reminder: ' : ($event->isIncome() ? 'Income expected: ' : 'Reminder: ')).$event->title)
            ->greeting('Hello '.($notifiable->name ?? '').',')
            ->line($this->summary());

        if (($event->isPayment() || $event->isIncome()) && $event->amount !== null) {
            $mail->line(($event->isIncome() ? 'Expected: ' : 'Amount: ').$this->amount());
        }
        if ($event->repeatLabel()) {
            $mail->line('Repeats: '.$event->repeatLabel().'.');
        }
        if ($event->description) {
            $mail->line(strip_tags($event->description));
        }

        return $mail->action('Open the calendar', route('task-calendar.index'))
            ->salutation('Regards,'.PHP_EOL.config('app.name'));
    }

    public function toArray(object $notifiable): array
    {
        $event = $this->event;

        return [
            'type' => $event->isPayment() ? 'calendar_payment_reminder' : ($event->isIncome() ? 'calendar_income_reminder' : 'calendar_event_reminder'),
            'title' => $event->isPayment() ? 'Payment reminder' : ($event->isIncome() ? 'Income expected' : 'Event reminder'),
            'content' => $this->summary().($event->isPayment() && $event->amount !== null ? ' Amount: '.$this->amount().'.' : ''),
            'calendar_event_id' => $event->id,
            'link' => '/task-calendar',
        ];
    }

    private function summary(): string
    {
        $event = $this->event;
        $when = $event->start_at->format('l j F Y, H:i');

        if ($event->isIncome()) {
            return "\"{$event->title}\" is expected on {$when}. Record the amount received on the calendar to see what to pay.";
        }

        return $event->isPayment()
            ? "\"{$event->title}\" is due on {$when}."
            : "\"{$event->title}\" starts on {$when}.";
    }

    private function amount(): string
    {
        return trim(($this->event->currency ?? '').' '.number_format((float) $this->event->amount, 2));
    }
}
