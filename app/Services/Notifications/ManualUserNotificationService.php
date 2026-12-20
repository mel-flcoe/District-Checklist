<?php

namespace App\Services\Notifications;

use App\Mail\ManualUserNotificationMail;
use App\Models\EmailLog;
use App\Models\User;
use App\Support\ManualUserNotificationMessage;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/**
 * Sends one District Admin email to one active user. Does not send the daily digest.
 */
class ManualUserNotificationService
{
    public function send(User $recipient, string $subject, string $message): void
    {
        if ($recipient->is_disabled) {
            throw new RuntimeException('This user is disabled and cannot receive email.');
        }

        try {
            Mail::to($recipient->email)->send(new ManualUserNotificationMail(
                recipient: $recipient,
                subjectLine: $subject,
                body: ManualUserNotificationMessage::normalize($message),
            ));
        } catch (Throwable $exception) {
            $this->recordOutcome(
                recipient: $recipient,
                subject: $subject,
                outcome: EmailLog::OUTCOME_FAILED,
                reason: $exception->getMessage(),
            );

            throw $exception;
        }

        $this->recordOutcome(
            recipient: $recipient,
            subject: $subject,
            outcome: EmailLog::OUTCOME_SENT,
        );
    }

    private function recordOutcome(
        User $recipient,
        string $subject,
        string $outcome,
        ?string $reason = null,
    ): void {
        EmailLog::query()->create([
            'user_id' => $recipient->id,
            'recipient_email' => $recipient->email,
            'digest_date' => null,
            'occurred_at' => now(),
            'outcome' => $outcome,
            'reason' => $reason,
            'subject' => $subject,
            'task_line_count' => null,
        ]);
    }
}
