<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Branding
{
    public function logoPath(): string
    {
        $default = (string) config('branding.logo_path');
        $raw = Setting::getValue('logo_path', $default) ?? $default;

        return $this->brandingPath('logo_path', (string) $raw);
    }

    public function logoUrl(): string
    {
        return $this->publicUrl($this->logoPath());
    }

    /**
     * Normalize a stored logo/favicon path so new saves do not retain http:// asset URLs.
     */
    public function normalizeStoredPath(string $path): string
    {
        $trimmed = trim($path);

        if ($trimmed === '') {
            return $trimmed;
        }

        if (Str::startsWith($trimmed, ['http://', 'https://', '//'])) {
            return $this->ensureHttps($trimmed);
        }

        return $trimmed;
    }

    private function publicUrl(string $path): string
    {
        if (Str::startsWith($path, ['http://', 'https://', '//'])) {
            return $this->ensureHttps($path);
        }

        $url = Str::startsWith($path, 'storage/')
            ? Storage::disk('public')->url(Str::after($path, 'storage/'))
            : asset($path);

        if (Str::startsWith($url, '/')) {
            $url = url($url);
        }

        return $this->ensureHttps($url);
    }

    private function ensureHttps(string $url): string
    {
        if (Str::startsWith($url, 'http://')) {
            return 'https://'.Str::after($url, 'http://');
        }

        if (Str::startsWith($url, '//')) {
            return 'https:'.$url;
        }

        return $url;
    }

    public function logoAlt(): string
    {
        return (string) config('branding.logo_alt');
    }

    public function faviconPath(): string
    {
        $default = (string) config('branding.favicon_path', config('branding.logo_path'));
        $raw = Setting::getValue('favicon_path', $default) ?? $default;

        if ($raw === '' || ($raw === $default && ! $this->hasSetting('favicon_path'))) {
            return $this->logoPath();
        }

        return $this->brandingPath('favicon_path', (string) $raw);
    }

    private function brandingPath(string $key, string $raw): string
    {
        $normalized = $this->normalizeStoredPath($raw);

        if ($normalized !== trim($raw) && $this->hasSetting($key)) {
            Setting::setValue($key, $normalized);
        }

        return $normalized;
    }

    private function hasSetting(string $key): bool
    {
        try {
            return Setting::query()->where('key', $key)->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    public function faviconUrl(): string
    {
        return $this->publicUrl($this->faviconPath());
    }

    public function organizationName(): string
    {
        return app(DigestSettings::class)->organizationName();
    }

    public function configOrganizationName(): string
    {
        return (string) config('branding.organization_name');
    }

    /**
     * Application name for &lt;title&gt; and the header beside the logo.
     */
    public function applicationName(): string
    {
        $stored = Setting::getValue('application_name');
        if ($stored !== null && trim($stored) !== '') {
            return trim($stored);
        }

        return (string) config('branding.application_name', config('branding.organization_name', 'District Checklist'));
    }

    public function persistApplicationName(string $name): void
    {
        Setting::setValue('application_name', trim($name));
    }

    /**
     * Display term that replaces the phrase “School district” in the UI.
     */
    public function schoolDistrictTerm(): string
    {
        $stored = Setting::getValue('school_district_term');
        if ($stored !== null && trim($stored) !== '') {
            return trim($stored);
        }

        return (string) config('branding.school_district_term', 'School district');
    }

    public function persistSchoolDistrictTerm(string $term): void
    {
        Setting::setValue('school_district_term', trim($term));
    }
}
