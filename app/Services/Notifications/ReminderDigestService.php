<?php

namespace App\Services\Notifications;

use App\Mail\ReminderDigestMail;
use App\Models\NotificationLog;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Sends at most one branded digest email per active user per day and
 * records each line in dc_notification_log for dedupe.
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
            $lineCount = count($digest['lines']);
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
     * @param  array{user: User, digest_date: string, lines: list<array{task: \App\Models\TaskInstance, bucket: string}>}  $digest
     */
    public function sendDigest(array $digest): void
    {
        $user = $digest['user'];
        $lines = $digest['lines'];
        $digestDate = $digest['digest_date'];

        Mail::to($user->email)->send(new ReminderDigestMail(
            recipient: $user,
            lines: $lines,
            digestDate: $digestDate,
        ));

        $sentOn = now();

        DB::transaction(function () use ($user, $lines, $digestDate, $sentOn): void {
            foreach ($lines as $line) {
                NotificationLog::query()->firstOrCreate(
                    [
                        'user_id' => $user->id,
                        'digest_date' => $digestDate,
                        'task_instance_id' => $line['task']->id,
                        'reminder_bucket' => $line['bucket'],
                    ],
                    [
                        'sent_on' => $sentOn,
                    ],
                );
            }
        });
    }
}
