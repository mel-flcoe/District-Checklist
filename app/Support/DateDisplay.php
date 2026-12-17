<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Human-readable dates shown in the UI and emails (MMM DD, YYYY).
 */
final class DateDisplay
{
    public static function format(mixed $date): string
    {
        if ($date === null || $date === '') {
            return '—';
        }

        if ($date instanceof CarbonInterface) {
            return $date->format('M d, Y');
        }

        return \Carbon\Carbon::parse($date)->format('M d, Y');
    }
}