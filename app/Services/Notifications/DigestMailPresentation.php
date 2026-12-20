<?php

namespace App\Services\Notifications;

use App\Models\School;
use App\Models\TaskInstance;
use App\Models\User;
use App\Services\DigestSettings;
use App\Services\Tasks\TaskDisplayStatus;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Collection;

/**
 * Subject line, recipient label, and manager CC for daily digest mail.
 */
class DigestMailPresentation
{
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
    ) {}

    public function recipientDisplayName(): string
    {
        $display = trim((string) $this->recipient->display_name);
        if ($display !== '') {
            return $display;
        }

        return trim($this->recipient->first_name.' '.$this->recipient->last_name);
    }

    public function subjectLine(): string
    {
        $prefix = $this->hasPastDue ? 'PAST DUE - ' : '';
        $schools = $this->schoolLabelsForSubject();
        $name = $this->recipientDisplayName();

        return "{$prefix}Pending Tasks: {$schools} - {$name}";
    }

    /**
     * @return list<Address>
     */
    public function managerCcAddresses(): array
    {
        if (! $this->hasPastDue) {
            return [];
        }

        $today = Carbon::parse($this->digestDate)->startOfDay();
        $pastDueSchoolIds = $this->allTasks()
            ->filter(fn (TaskInstance $task) => $this->taskIsPastDue($task, $today) && $task->school_id !== null)
            ->pluck('school_id')
            ->unique()
            ->values();

        $addresses = [];

        foreach ($pastDueSchoolIds as $schoolId) {
            $school = School::query()->with('manager')->find($schoolId);
            $manager = $school?->manager;

            if (! $manager || $manager->is_disabled) {
                continue;
            }

            if ((int) $manager->id === (int) $this->recipient->id) {
                continue;
            }

            $addresses[$manager->email] = new Address(
                $manager->email,
                $this->recipientDisplayNameFor($manager),
            );
        }

        return array_values($addresses);
    }

    public function schoolLabelsForSubject(): string
    {
        return $this->allTasks()
            ->map(fn (TaskInstance $task) => $this->schoolLabel($task))
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->implode(', ');
    }

    private function schoolLabel(TaskInstance $task): ?string
    {
        if ($task->school_id === null) {
            return app(DigestSettings::class)->organizationName();
        }

        $school = $task->relationLoaded('school')
            ? $task->school
            : $task->school()->first();

        if (! $school) {
            return null;
        }

        $code = trim((string) ($school->code ?? ''));

        return $code !== '' ? $code : $school->name;
    }

    private function taskIsPastDue(TaskInstance $task, CarbonInterface $today): bool
    {
        return TaskDisplayStatus::dueDateIsPastDue($task->due_date, $today);
    }

    /**
     * @return Collection<int, TaskInstance>
     */
    private function allTasks()
    {
        return collect(array_merge($this->ownTasks, $this->schoolStatusTasks));
    }

    private function recipientDisplayNameFor(User $user): string
    {
        $display = trim((string) $user->display_name);

        return $display !== '' ? $display : trim($user->first_name.' '.$user->last_name);
    }
}
