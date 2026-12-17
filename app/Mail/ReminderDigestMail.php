<?php

namespace App\Mail;

use App\Models\TaskInstance;
use App\Models\User;
use App\Services\Branding;
use App\Services\DigestSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * One daily HTML digest email for a single school (or organization bucket).
 */
class ReminderDigestMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  list<TaskInstance>  $tasks
     */
    public function __construct(
        public User $recipient,
        public string $schoolName,
        public array $tasks,
        public string $digestDate,
        public bool $hasPastDue,
    ) {}

    public function subjectLine(): string
    {
        $prefix = $this->hasPastDue ? 'PAST DUE - ' : '';

        return "{$prefix}Pending Tasks: {$this->schoolName}";
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->subjectLine(),
        );
    }

    /**
     * @param  list<TaskInstance>  $tasks
     */
    public static function tasksIncludePastDue(array $tasks, string $digestDate): bool
    {
        $today = \Carbon\Carbon::parse($digestDate)->startOfDay();

        return collect($tasks)->contains(
            fn (TaskInstance $task) => $task->due_date && $task->due_date->copy()->startOfDay()->lt($today),
        );
    }

    public function content(): Content
    {
        $settings = app(DigestSettings::class);

        $rows = collect($this->tasks)->map(function (TaskInstance $task) {
            return [
                'title' => $task->title_snapshot,
                'role' => $task->targetRole?->name ?? '—',
                'due_date' => optional($task->due_date)->toDateString(),
                'url' => $this->httpsUrl(route('school.tasks.show', $task, absolute: true)),
            ];
        })->all();

        return new Content(
            view: 'emails.daily-task-digest',
            with: [
                'branding' => app(Branding::class),
                'organizationName' => $settings->organizationName(),
                'introHtml' => $settings->introHtml(),
                'recipientName' => $this->recipient->display_name ?: $this->recipient->first_name,
                'schoolName' => $this->schoolName,
                'digestDate' => $this->digestDate,
                'emailSubject' => $this->subjectLine(),
                'rows' => $rows,
            ],
        );
    }

    private function httpsUrl(string $url): string
    {
        if (Str::startsWith($url, 'http://')) {
            return 'https://'.Str::after($url, 'http://');
        }

        return $url;
    }
}