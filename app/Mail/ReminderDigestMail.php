<?php

namespace App\Mail;

use App\Models\TaskInstance;
use App\Models\User;
use App\Services\Branding;
use App\Services\DigestSettings;
use App\Services\Notifications\DigestMailPresentation;
use App\Services\Tasks\TaskDisplayStatus;
use App\Support\DateDisplay;
use App\Support\TaskDescriptionTeaser;
use App\Support\TaskWeblinks;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * One daily HTML digest email per user (assigned tasks + optional school-status list).
 */
class ReminderDigestMail extends Mailable
{
    use Queueable, SerializesModels;

    private DigestMailPresentation $presentation;

    /**
     * @param  list<TaskInstance>  $ownTasks
     * @param  list<TaskInstance>  $schoolStatusTasks
     */
    public function __construct(
        public User $recipient,
        public array $ownTasks,
        public array $schoolStatusTasks,
        public string $digestDate,
        public bool $hasPastDue,
    ) {
        $this->presentation = new DigestMailPresentation(
            $recipient,
            $ownTasks,
            $schoolStatusTasks,
            $digestDate,
            $hasPastDue,
        );
    }

    public function subjectLine(): string
    {
        return $this->presentation->subjectLine();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->subjectLine(),
            cc: $this->presentation->managerCcAddresses(),
        );
    }

    /**
     * @param  list<TaskInstance>  $tasks
     */
    public static function tasksIncludePastDue(array $tasks, string $digestDate): bool
    {
        $today = Carbon::parse($digestDate)->startOfDay();

        return collect($tasks)->contains(
            fn (TaskInstance $task) => TaskDisplayStatus::dueDateIsPastDue($task->due_date, $today),
        );
    }

    public function content(): Content
    {
        $settings = app(DigestSettings::class);

        return new Content(
            view: 'emails.daily-task-digest',
            with: [
                'branding' => app(Branding::class),
                'organizationName' => $settings->organizationName(),
                'introHtml' => $settings->introHtml(),
                'recipientName' => $this->presentation->recipientDisplayName(),
                'digestDateDisplay' => DateDisplay::format($this->digestDate),
                'emailSubject' => $this->subjectLine(),
                'ownRows' => $this->mapRows($this->ownTasks),
                'schoolStatusRows' => $this->mapRows($this->schoolStatusTasks),
                'warningIconUrl' => $this->httpsUrl(asset('images/past-due-warning.png')),
            ],
        );
    }

    /**
     * @param  list<TaskInstance>  $tasks
     * @return list<array{title: string, role: string, due_date: string, due_date_is_past_due: bool, url: string, description_teaser: string, weblinks: list<array{name: string, url: string}>}>
     */
    private function mapRows(array $tasks): array
    {
        $today = Carbon::parse($this->digestDate)->startOfDay();

        return collect($tasks)->map(function (TaskInstance $task) use ($today) {
            $isPastDue = TaskDisplayStatus::dueDateIsPastDue($task->due_date, $today);
            $definition = $task->relationLoaded('definition')
                ? $task->definition
                : $task->definition()->first();

            return [
                'title' => $task->title_snapshot,
                'role' => $task->targetRole?->name ?? '—',
                'due_date' => DateDisplay::format($task->due_date),
                'due_date_is_past_due' => $isPastDue,
                'url' => $this->httpsUrl(route('school.tasks.show', $task, absolute: true)),
                'description_teaser' => TaskDescriptionTeaser::fromHtml($definition?->description),
                'weblinks' => TaskWeblinks::forDisplay($definition),
            ];
        })->all();
    }

    private function httpsUrl(string $url): string
    {
        if (Str::startsWith($url, 'http://')) {
            return 'https://'.Str::after($url, 'http://');
        }

        return $url;
    }
}
