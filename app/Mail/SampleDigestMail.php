<?php

namespace App\Mail;

use App\Services\Branding;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sample branded digest template — logo comes from Branding / dc_setting.
 */
class SampleDigestMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $recipientName = 'Colleague') {}

    public function envelope(): Envelope
    {
        $org = app(Branding::class)->organizationName();

        return new Envelope(
            subject: "{$org} — task reminder digest (sample)",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.digest-sample',
            with: [
                'branding' => app(Branding::class),
                'recipientName' => $this->recipientName,
            ],
        );
    }
}
