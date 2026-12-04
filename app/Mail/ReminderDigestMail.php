<?php

namespace App\Mail;

use App\Models\User;
use App\Services\Branding;
use App\Services\Notifications\ReminderBucket;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * One daily digest email listing incomplete tasks by reminder bucket.
 * Logo comes from Branding / dc_setting.logo_path.
 */
class ReminderDigestMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  list<array{task: \App\Models\TaskInstance, bucket: string}>  $lines
     */
    public function __construct(
        public User $recipient,
        public array $lines,
        public string $digestDate,
    ) {}

    public function envelope(): Envelope
    {
        $org = app(Branding::class)->organizationName();
        $count = count($this->lines);

        return new Envelope(
            subject: "{$org} — {$count} task reminder".($count === 1 ? '' : 's')." ({$this->digestDate})",
        );
    }

    public function content(): Content
    {
        $grouped = [];
        foreach (ReminderBucket::ALL as $bucket) {
            $grouped[$bucket] = [];
        }

        foreach ($this->lines as $line) {
            $grouped[$line['bucket']][] = $line['task'];
        }

        $grouped = array_filter($grouped, fn (array $tasks) => $tasks !== []);

        return new Content(
            markdown: 'emails.reminder-digest',
            with: [
                'branding' => app(Branding::class),
                'recipientName' => $this->recipient->display_name ?: $this->recipient->first_name,
                'digestDate' => $this->digestDate,
                'grouped' => $grouped,
                'appUrl' => config('app.url'),
            ],
        );
    }
}
