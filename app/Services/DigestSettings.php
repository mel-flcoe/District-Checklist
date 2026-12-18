<?php

namespace App\Services;

use App\Models\Setting;
use Carbon\CarbonInterface;

/**
 * Stored digest + branding settings (dc_setting).
 */
class DigestSettings
{
    public function __construct(
        private SafeHtml $safeHtml,
        private Branding $branding,
    ) {}

    public function organizationName(): string
    {
        $stored = Setting::getValue('organization_name');
        if ($stored !== null && trim($stored) !== '') {
            return trim($stored);
        }

        return $this->branding->configOrganizationName();
    }

    public function introHtml(): string
    {
        $raw = Setting::getValue('digest_intro_html', (string) config('digest.intro_html'));

        return $this->safeHtml->sanitize($raw ?? '');
    }

    public function defaultIntroHtml(): string
    {
        return (string) config('digest.intro_html');
    }

    public function sendTime(): string
    {
        $stored = Setting::getValue('digest_send_time', (string) config('digest.send_time'));

        return $this->normalizeTime($stored ?? '07:00');
    }

    /**
     * Daily materialize job time (dc:materialize-tasks), in the Settings timezone.
     */
    public function materializeTime(): string
    {
        $stored = Setting::getValue('materialize_time', (string) config('digest.materialize_time'));

        return $this->normalizeTime($stored ?? '05:15');
    }

    public function timezone(): string
    {
        $stored = Setting::getValue('digest_timezone', (string) config('digest.timezone'));

        return filled($stored) ? (string) $stored : 'America/New_York';
    }

    public function upcomingWindowDays(): int
    {
        return (int) config('digest.upcoming_window_days', 7);
    }

    public function persistIntroHtml(string $html): void
    {
        Setting::setValue('digest_intro_html', $this->safeHtml->sanitize($html));
    }

    public function persistOrganizationName(string $name): void
    {
        Setting::setValue('organization_name', trim($name));
    }

    public function persistSchedule(string $time, string $timezone): void
    {
        Setting::setValue('digest_send_time', $this->normalizeTime($time));
        Setting::setValue('digest_timezone', trim($timezone));
    }

    public function persistMaterializeTime(string $time): void
    {
        Setting::setValue('materialize_time', $this->normalizeTime($time));
    }

    /**
     * Whether the digest command should run for the current clock minute.
     */
    public function shouldSendNow(?CarbonInterface $now = null): bool
    {
        return $this->matchesConfiguredTime($this->sendTime(), $now);
    }

    /**
     * Whether the materialize command should run for the current clock minute.
     */
    public function shouldMaterializeNow(?CarbonInterface $now = null): bool
    {
        return $this->matchesConfiguredTime($this->materializeTime(), $now);
    }

    private function matchesConfiguredTime(string $time, ?CarbonInterface $now = null): bool
    {
        $tz = $this->timezone();
        $now = ($now ?? now($tz))->copy()->timezone($tz);
        [$hour, $minute] = array_map('intval', explode(':', $time));

        return (int) $now->format('G') === $hour
            && (int) $now->format('i') === $minute;
    }

    private function normalizeTime(string $time): string
    {
        $parts = explode(':', trim($time));
        $hour = isset($parts[0]) ? max(0, min(23, (int) $parts[0])) : 7;
        $minute = isset($parts[1]) ? max(0, min(59, (int) $parts[1])) : 0;

        return sprintf('%02d:%02d', $hour, $minute);
    }
}
