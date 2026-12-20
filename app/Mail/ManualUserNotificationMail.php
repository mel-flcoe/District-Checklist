<?php

namespace App\Mail;

use App\Models\User;
use App\Services\Branding;
use App\Support\ManualUserNotificationMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * One branded email from a District Admin to one user.
 */
class ManualUserNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $recipient,
        public string $subjectLine,
        public string $body,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->subjectLine,
        );
    }

    public function content(): Content
    {
        $branding = app(Branding::class);
        $display = trim((string) $this->recipient->display_name);
        $recipientName = $display !== ''
            ? $display
            : trim($this->recipient->first_name.' '.$this->recipient->last_name);

        return new Content(
            view: 'emails.manual-user-notification',
            with: [
                'branding' => $branding,
                'organizationName' => $branding->organizationName(),
                'recipientName' => $recipientName,
                'emailSubject' => $this->subjectLine,
                'messageHtml' => ManualUserNotificationMessage::toHtml($this->body),
            ],
        );
    }
}
