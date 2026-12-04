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
        $due = $instance->due_date->copy()->startOfDay();

        if ($due->lt($today)) {
            return self::PAST_DUE;
        }

        if ($due->lte($today->copy()->addDays(self::DUE_SOON_DAYS))) {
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
}
