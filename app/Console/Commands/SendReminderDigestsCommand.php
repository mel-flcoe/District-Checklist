<?php

namespace App\Console\Commands;

use App\Services\DigestSettings;
use App\Services\Notifications\ReminderDigestService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Cron-friendly daily digest sender.
 *
 * Example (system cron / Task Scheduler):
 *   * * * * * php /path/to/artisan schedule:run
 * Or directly:
 *   0 7 * * * php /path/to/artisan dc:send-reminder-digests
 */
class SendReminderDigestsCommand extends Command
{
    protected $signature = 'dc:send-reminder-digests
                            {--date= : Digest calendar date (Y-m-d) in America/New_York; defaults to today}
                            {--dry-run : Assemble digests without sending mail or writing send or email logs}';

    protected $description = 'Send daily HTML task digests per user per school';

    public function handle(ReminderDigestService $digests, DigestSettings $settings): int
    {
        $timezone = $settings->timezone();
        $dateOption = $this->option('date');

        $today = $dateOption
            ? Carbon::parse((string) $dateOption, $timezone)->startOfDay()
            : now($timezone)->startOfDay();

        $dryRun = (bool) $this->option('dry-run');

        $result = $digests->sendDailyDigests($today, $dryRun);

        $verb = $dryRun ? 'Would send' : 'Sent';
        $this->info(sprintf(
            '%s %d digest email(s) covering %d task line(s) for %s (%d skipped, %d failed).',
            $verb,
            $result['emails'],
            $result['lines'],
            $today->toDateString(),
            $result['skipped'],
            $result['failed'],
        ));

        return self::SUCCESS;
    }
}
