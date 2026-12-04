<?php

namespace App\Services\Notifications;

use Carbon\CarbonInterface;

/**
 * Digest reminder buckets for incomplete tasks.
 *
 * Locked rules: notify at exactly 7 / 3 / 1 day before due;
 * after due, daily overdue until complete. Due-day itself is not a bucket.
 */
final class ReminderBucket
{
    public const D7 = 'd7';

    public const D3 = 'd3';

    public const D1 = 'd1';

    public const OVERDUE = 'overdue';

    /** @var list<string> */
    public const ALL = [self::OVERDUE, self::D1, self::D3, self::D7];

    public static function forDueDate(CarbonInterface $dueDate, CarbonInterface $today): ?string
    {
        // Compare calendar dates only — avoid TZ skew between DATE columns and "now".
        $todayDate = \Carbon\Carbon::parse($today->toDateString(), 'UTC')->startOfDay();
        $due = \Carbon\Carbon::parse($dueDate->toDateString(), 'UTC')->startOfDay();

        if ($due->lt($todayDate)) {
            return self::OVERDUE;
        }

        $daysUntil = (int) round($todayDate->floatDiffInDays($due));

        return match ($daysUntil) {
            7 => self::D7,
            3 => self::D3,
            1 => self::D1,
            default => null,
        };
    }

    public static function label(string $bucket): string
    {
        return match ($bucket) {
            self::D7 => 'Due in 7 days',
            self::D3 => 'Due in 3 days',
            self::D1 => 'Due tomorrow',
            self::OVERDUE => 'Past due',
            default => $bucket,
        };
    }

    public static function sortKey(string $bucket): int
    {
        return match ($bucket) {
            self::OVERDUE => 0,
            self::D1 => 1,
            self::D3 => 2,
            self::D7 => 3,
            default => 99,
        };
    }
}
