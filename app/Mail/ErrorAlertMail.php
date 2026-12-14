<?php

namespace App\Mail;

use App\Models\ErrorReport;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

/** A new error straight away, or the morning digest of the last day's errors. */
class ErrorAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    public const IMMEDIATE = 'immediate';

    public const DIGEST = 'digest';

    /** @param Collection<int, ErrorReport> $reports */
    public function __construct(public Collection $reports, public string $kind = self::IMMEDIATE) {}

    public function envelope(): Envelope
    {
        $app = config('app.name');
        $first = $this->reports->first();

        return new Envelope(subject: $this->kind === self::DIGEST
            ? "Errors in the last 24 hours: {$this->reports->count()} · {$app}"
            : ($first?->occurrences > 1 ? 'Error is back: ' : 'New error: ').$first?->shortClass().' · '.$app);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.error-alert', with: [
            'reports' => $this->reports,
            'digest' => $this->kind === self::DIGEST,
            'appName' => config('app.name'),
            'appUrl' => config('app.url'),
        ]);
    }
}
