<?php

namespace App\Modules\Core\Notifications;

use App\Modules\Core\Models\ApprovalRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Tells approvers when a document reaches them, and the person who raised it
 * when it is approved, returned or rejected. Saved in the app and emailed.
 * "overdue" goes to approvers, and "escalated" to the company owner, once a
 * document has sat at one office longer than that office's target hours.
 */
class ApprovalNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param 'waiting'|'approved'|'returned'|'rejected'|'overdue'|'escalated' $event */
    public function __construct(
        public ApprovalRequest $approval,
        public string $event,
        public string $actorName,
        public ?string $comment = null,
        public ?string $waited = null,
    ) {}

    /** The in-app notice is saved at once; only the email waits for the queue. */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    public function via(object $notifiable): array
    {
        // Saved in the app first, so a mail server problem never loses the notice.
        return filled($notifiable->email ?? null) ? ['database', 'mail'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title().' · '.$this->reference().($this->amount() ? ' · '.$this->amount() : ''))
            ->greeting('Hello '.$notifiable->name.',')
            ->line($this->content());
        foreach (self::facts($this->approval) as $label => $value) {
            $mail->line($label.': '.$value);
        }
        if (filled($this->comment) && ! in_array($this->event, ['waiting', 'overdue', 'escalated'], true)) {
            $mail->line('Comment from '.$this->actorName.': '.$this->comment);
        }

        return $mail->action(in_array($this->event, ['waiting', 'overdue'], true) ? 'Open and decide' : 'Open the document', $this->link(absolute: true))
            ->salutation('Regards,'.PHP_EOL.config('app.name'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'approval_'.$this->event,
            'title' => $this->title(),
            'content' => $this->content(),
            'link' => $this->link(absolute: false),
            'sender_name' => $this->actorName,
            'approval_request_id' => $this->approval->id,
            'reference' => $this->reference(),
        ];
    }

    /**
     * The lines shown under the message: company, document, requester, amount
     * and purpose, as far as they are known.
     *
     * @return array<string, string>
     */
    public static function facts(ApprovalRequest $approval): array
    {
        $approval->loadMissing(['approvable', 'requester:id,name', 'company:id,name']);
        $document = $approval->approvable;
        $purpose = $document?->getAttribute('justification')
            ?? $document?->getAttribute('purpose')
            ?? $document?->getAttribute('description');

        return array_filter([
            'Company' => $approval->company?->name,
            'Document' => self::documentLabel($approval),
            'Requested by' => $approval->requester?->name,
            'Amount' => self::amountOf($approval),
            'Purpose' => filled($purpose) ? Str::limit(trim((string) $purpose), 200) : null,
        ], fn ($value) => filled($value));
    }

    public static function documentLabel(ApprovalRequest $approval): string
    {
        $document = $approval->approvable;
        $kind = $document && method_exists($document, 'typeLabel')
            ? $document->typeLabel()
            : Str::headline(class_basename($approval->approvable_type));

        return trim($kind.' '.self::referenceOf($approval));
    }

    public static function referenceOf(ApprovalRequest $approval): string
    {
        $document = $approval->approvable;

        return (string) ($document?->getAttribute('document_number')
            ?? $document?->getAttribute('number')
            ?? $document?->getAttribute('title')
            ?? $document?->getAttribute('name')
            ?? '#'.$approval->id);
    }

    public static function amountOf(ApprovalRequest $approval): ?string
    {
        if ($approval->amount === null || bccomp((string) $approval->amount, '0', 4) <= 0) {
            return null;
        }

        return trim(($approval->currency_code ?? '').' '.number_format((float) $approval->amount, 2));
    }

    private function title(): string
    {
        return match ($this->event) {
            'waiting' => 'Awaiting your approval',
            'overdue' => 'Overdue: awaiting your approval',
            'escalated' => 'Overdue approval',
            'approved' => 'Approved',
            'returned' => 'Returned to you',
            'rejected' => 'Rejected',
        };
    }

    private function content(): string
    {
        $what = self::documentLabel($this->approval);

        return match ($this->event) {
            'waiting' => "{$what} is waiting for your approval. It was raised by ".($this->approval->requester?->name ?? 'a colleague').'.',
            'approved' => "{$what} has been fully approved. The last approval was given by {$this->actorName}.",
            'returned' => "{$what} has been returned to you by {$this->actorName}. Make the changes asked for and submit it again.",
            'rejected' => "{$what} has been rejected by {$this->actorName}.",
            'overdue' => "{$what} has been waiting for your approval for {$this->waited}, longer than the target for this step. Please decide on it or delegate it.",
            'escalated' => "{$what} has been waiting at one approval step for {$this->waited}, longer than its target. Still waiting on: {$this->actorName}.",
        };
    }

    private function reference(): string
    {
        return self::referenceOf($this->approval);
    }

    private function amount(): ?string
    {
        return self::amountOf($this->approval);
    }

    private function link(bool $absolute): string
    {
        return route('erp.approvals.show', $this->approval, absolute: $absolute);
    }
}
