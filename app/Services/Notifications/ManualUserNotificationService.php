<?php

namespace App\Services\Notifications;

use App\Mail\ManualUserNotificationMail;
use App\Models\User;
use App\Support\ManualUserNotificationMessage;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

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

        Mail::to($recipient->email)->send(new ManualUserNotificationMail(
            recipient: $recipient,
            subjectLine: $subject,
            body: ManualUserNotificationMessage::normalize($message),
        ));
    }
}
