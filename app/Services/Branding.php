<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Branding
{
    public function logoPath(): string
    {
        return Setting::getValue('logo_path', config('branding.logo_path'))
            ?? config('branding.logo_path');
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
        return Setting::getValue('favicon_path', config('branding.favicon_path'))
            ?? (string) config('branding.favicon_path', $this->logoPath());
    }

    public function faviconUrl(): string
    {
        return $this->publicUrl($this->faviconPath());
    }

    public function organizationName(): string
    {
        return (string) config('branding.organization_name');
    }
}
