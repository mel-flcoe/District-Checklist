<?php

namespace App\Services\Notifications;

use App\Mail\ReminderDigestMail;
use App\Models\DigestSendLog;
use App\Models\EmailLog;
use App\Models\TaskInstance;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends at most one HTML digest email per active user per day.
 */
class ReminderDigestService
{
    public function __construct(
        private DigestAssembler $assembler,
    ) {}

    /**
     * @return array{emails: int, lines: int, skipped: int, failed: int}
     */
    public function sendDailyDigests(?CarbonInterface $today = null, bool $dryRun = false): array
    {
        if ($dryRun) {
            return $this->assembleDryRun($today);
        }

        $emails = 0;
        $lines = 0;
        $skipped = 0;
        $failed = 0;

        $users = User::query()->orderBy('id')->get();

        foreach ($users as $user) {
            $evaluation = $this->assembler->evaluateForUser($user, $today);

            if ($evaluation['digest'] === null) {
                $this->recordOutcome(
                    user: $user,
                    digestDate: $evaluation['digest_date'],
                    outcome: EmailLog::OUTCOME_SKIPPED,
                    reason: $evaluation['skip_reason'],
                );
                $skipped++;

                continue;
            }

            $digest = $evaluation['digest'];
            $lineCount = count($digest['own_tasks']) + count($digest['school_status_tasks']);

            try {
                $subject = $this->sendDigest($digest);
                $this->recordOutcome(
                    user: $user,
                    digestDate: $digest['digest_date'],
                    outcome: EmailLog::OUTCOME_SENT,
                    subject: $subject,
                    taskLineCount: $lineCount,
                );
                $emails++;
                $lines += $lineCount;
            } catch (Throwable $exception) {
                report($exception);
                $this->recordOutcome(
                    user: $user,
                    digestDate: $digest['digest_date'],
                    outcome: EmailLog::OUTCOME_FAILED,
                    reason: $exception->getMessage(),
                    taskLineCount: $lineCount,
                );
                $failed++;
            }
        }

        return [
            'emails' => $emails,
            'lines' => $lines,
            'skipped' => $skipped,
            'failed' => $failed,
        ];
    }

    /**
     * Send this user's daily digest without writing the once-per-day guard.
     *
     * @param  array{user: User, digest_date: string, own_tasks: list<TaskInstance>, school_status_tasks: list<TaskInstance>, has_past_due: bool}  $digest
     */
    public function sendManualDigest(array $digest): string
    {
        $user = $digest['user'];
        $lineCount = count($digest['own_tasks']) + count($digest['school_status_tasks']);

        try {
            $subject = $this->sendDigest($digest, recordOncePerDayGuard: false);
            $this->recordOutcome(
                user: $user,
                digestDate: $digest['digest_date'],
                outcome: EmailLog::OUTCOME_SENT,
                subject: $subject,
                taskLineCount: $lineCount,
            );

            return $subject;
        } catch (Throwable $exception) {
            $this->recordOutcome(
                user: $user,
                digestDate: $digest['digest_date'],
                outcome: EmailLog::OUTCOME_FAILED,
                reason: $exception->getMessage(),
                taskLineCount: $lineCount,
            );

            throw $exception;
        }
    }

    /**
     * @param  array{user: User, digest_date: string, own_tasks: list<TaskInstance>, school_status_tasks: list<TaskInstance>, has_past_due: bool}  $digest
     */
    public function sendDigest(array $digest, bool $recordOncePerDayGuard = true): string
    {
        $user = $digest['user'];
        $mail = new ReminderDigestMail(
            recipient: $user,
            ownTasks: $digest['own_tasks'],
            schoolStatusTasks: $digest['school_status_tasks'],
            digestDate: $digest['digest_date'],
            hasPastDue: $digest['has_past_due'],
        );

        Mail::to($user->email)->send($mail);

        if ($recordOncePerDayGuard) {
            $sentOn = now();

            DB::transaction(function () use ($user, $digest, $sentOn): void {
                DigestSendLog::query()->firstOrCreate(
                    [
                        'user_id' => $user->id,
                        'digest_date' => $digest['digest_date'],
                    ],
                    [
                        'sent_on' => $sentOn,
                    ],
                );
            });
        }

        return $mail->subjectLine();
    }

    /**
     * @return array{emails: int, lines: int, skipped: int, failed: int}
     */
    private function assembleDryRun(?CarbonInterface $today): array
    {
        $digests = $this->assembler->assembleAll($today);

        $emails = 0;
        $lines = 0;

        foreach ($digests as $digest) {
            $lines += count($digest['own_tasks']) + count($digest['school_status_tasks']);
            $emails++;
        }

        return [
            'emails' => $emails,
            'lines' => $lines,
            'skipped' => 0,
            'failed' => 0,
        ];
    }

    private function recordOutcome(
        User $user,
        string $digestDate,
        string $outcome,
        ?string $reason = null,
        ?string $subject = null,
        ?int $taskLineCount = null,
    ): void {
        EmailLog::query()->create([
            'user_id' => $user->id,
            'recipient_email' => $user->email,
            'digest_date' => $digestDate,
            'occurred_at' => now(),
            'outcome' => $outcome,
            'reason' => $reason,
            'subject' => $subject,
            'task_line_count' => $taskLineCount,
        ]);
    }
}
