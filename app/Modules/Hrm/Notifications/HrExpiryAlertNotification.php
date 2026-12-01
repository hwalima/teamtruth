<?php

namespace App\Modules\Hrm\Notifications;

use App\Modules\Core\Models\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The daily HR summary: employee documents about to expire and contracts
 * about to end, one notice per person covering what their role handles.
 */
class HrExpiryAlertNotification extends Notification
{
    use Queueable;

    /**
     * @param  list<array{text: string, link: string}>  $documents
     * @param  list<array{text: string, link: string}>  $contracts
     */
    public function __construct(
        public Company $company,
        public array $documents,
        public array $contracts,
    ) {}

    public function via(object $notifiable): array
    {
        // Saved in the app first, so a mail server problem never loses the notice.
        return filled($notifiable->email ?? null) ? ['database', 'mail'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title().' · '.$this->company->name)
            ->greeting('Hello '.$notifiable->name.',')
            ->line($this->content());

        if ($this->documents !== []) {
            $mail->line('**Documents**');
            foreach ($this->documents as $line) {
                $mail->line('• '.$line['text']);
            }
        }
        if ($this->contracts !== []) {
            $mail->line('**Contracts**');
            foreach ($this->contracts as $line) {
                $mail->line('• '.$line['text']);
            }
        }

        return $mail->action($this->contracts !== [] && $this->documents === [] ? 'Open contracts' : 'Open employees', url($this->link()))
            ->line('You will not be reminded about these again unless their dates change.')
            ->salutation('Regards,'.PHP_EOL.config('app.name'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'hr_expiry_alert',
            'title' => $this->title(),
            'content' => $this->content(),
            'link' => $this->link(),
            'sender_name' => config('app.name'),
            'company_id' => $this->company->id,
            'documents' => $this->documents,
            'contracts' => $this->contracts,
        ];
    }

    private function title(): string
    {
        return 'HR alerts: documents and contracts to renew';
    }

    private function content(): string
    {
        $parts = array_filter([
            $this->count(count($this->documents), 'document', 'documents').($this->documents !== [] ? ' expiring' : ''),
            $this->count(count($this->contracts), 'contract', 'contracts').($this->contracts !== [] ? ' ending' : ''),
        ]);

        return 'In '.$this->company->name.': '.implode(' and ', $parts).' soon. Renew or update them before they lapse.';
    }

    private function count(int $count, string $one, string $many): ?string
    {
        return $count === 0 ? null : $count.' '.($count === 1 ? $one : $many);
    }

    private function link(): string
    {
        return $this->contracts !== [] && $this->documents === []
            ? route('erp.hrm.contracts.index', absolute: false)
            : route('erp.hrm.employees.index', absolute: false);
    }
}
