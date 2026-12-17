<?php

namespace App\Services\Notifications;

use App\Mail\ReminderDigestMail;
use App\Models\DigestSendLog;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Sends at most one HTML digest email per active user per day.
 */
class ReminderDigestService
{
    public function __construct(
        private DigestAssembler $assembler,
    ) {}

    /**
     * @return array{emails: int, lines: int, skipped: int}
     */
    public function sendDailyDigests(?CarbonInterface $today = null, bool $dryRun = false): array
    {
        $digests = $this->assembler->assembleAll($today);

        $emails = 0;
        $lines = 0;

        foreach ($digests as $digest) {
            $lineCount = count($digest['own_tasks']) + count($digest['school_status_tasks']);
            $lines += $lineCount;

            if ($dryRun) {
                $emails++;

                continue;
            }

            $this->sendDigest($digest);
            $emails++;
        }

        return [
            'emails' => $emails,
            'lines' => $lines,
            'skipped' => 0,
        ];
    }

    /**
     * @param  array{user: User, digest_date: string, own_tasks: list<\App\Models\TaskInstance>, school_status_tasks: list<\App\Models\TaskInstance>, has_past_due: bool}  $digest
     */
    public function sendDigest(array $digest): void
    {
        $user = $digest['user'];

        Mail::to($user->email)->send(new ReminderDigestMail(
            recipient: $user,
            ownTasks: $digest['own_tasks'],
            schoolStatusTasks: $digest['school_status_tasks'],
            digestDate: $digest['digest_date'],
            hasPastDue: $digest['has_past_due'],
        ));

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
}