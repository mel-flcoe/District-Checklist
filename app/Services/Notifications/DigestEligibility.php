<?php

namespace App\Services\Notifications;

use App\Services\DigestSettings;
use Carbon\CarbonInterface;

/**
 * Due-date window for daily HTML digests: past due through N days ahead (inclusive).
 */
class DigestEligibility
{
    public function __construct(
        private DigestSettings $settings,
    ) {}

    public function isEligible(CarbonInterface $dueDate, CarbonInterface $today): bool
    {
        $todayDate = \Carbon\Carbon::parse($today->toDateString(), 'UTC')->startOfDay();
        $due = \Carbon\Carbon::parse($dueDate->toDateString(), 'UTC')->startOfDay();
        $windowEnd = $todayDate->copy()->addDays($this->settings->upcomingWindowDays());

        if ($due->lt($todayDate)) {
            return true;
        }

        return $due->lte($windowEnd);
    }
}