<?php

namespace App\Services\Tasks;

use App\Models\TaskInstance;
use Carbon\CarbonInterface;

/**
 * Derived UX status (not stored). Past due = red; due soon = ≤7 days inclusive.
 */
final class TaskDisplayStatus
{
    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    public const PAST_DUE = 'past_due';

    public const DUE_SOON = 'due_soon';

    public const PENDING = 'pending';

    public const DUE_SOON_DAYS = 7;

    public static function for(TaskInstance $instance, ?CarbonInterface $today = null): string
    {
        if ($instance->instance_status === 'completed') {
            return self::COMPLETED;
        }

        if ($instance->instance_status === 'cancelled') {
            return self::CANCELLED;
        }

        $today = ($today ?? now('America/New_York'))->copy()->startOfDay();

        if (self::dueDateIsPastDue($instance->due_date, $today)) {
            return self::PAST_DUE;
        }

        if (self::dueDateIsDueSoon($instance->due_date, $today)) {
            return self::DUE_SOON;
        }

        return self::PENDING;
    }

    public static function isPastDue(TaskInstance $instance, ?CarbonInterface $today = null): bool
    {
        return self::for($instance, $today) === self::PAST_DUE;
    }

    public static function isDueSoon(TaskInstance $instance, ?CarbonInterface $today = null): bool
    {
        return self::for($instance, $today) === self::DUE_SOON;
    }

    /**
     * Past due only when the due calendar day is earlier than today's calendar day.
     * Compare Y-m-d strings so a UTC date midnight is not treated as before New York midnight.
     */
    public static function dueDateIsPastDue(?CarbonInterface $dueDate, CarbonInterface $today): bool
    {
        if ($dueDate === null) {
            return false;
        }

        return $dueDate->toDateString() < $today->toDateString();
    }

    /**
     * Due today through the due-soon window, inclusive. Past-due dates are excluded.
     */
    public static function dueDateIsDueSoon(?CarbonInterface $dueDate, CarbonInterface $today): bool
    {
        if ($dueDate === null || self::dueDateIsPastDue($dueDate, $today)) {
            return false;
        }

        $dueSoonEnd = $today->copy()->startOfDay()->addDays(self::DUE_SOON_DAYS)->toDateString();

        return $dueDate->toDateString() <= $dueSoonEnd;
    }
}
