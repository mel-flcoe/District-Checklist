<?php

namespace App\Services\Notifications;

/**
 * Human-readable digest skip reasons stored on dc_email_log.
 */
final class DigestSkipReason
{
    public const DISABLED = 'Disabled user';

    public const ALREADY_SENT = 'Already sent that day';

    public const NO_QUALIFYING_TASKS = 'No qualifying tasks';

    public const DUE_DATE_OUTSIDE_WINDOW = 'Due date outside the window';

    public const ROLE_OR_SCHOOL_MISMATCH = 'Role or school mismatch';
}
