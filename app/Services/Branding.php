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

    private function publicUrl(string $path): string
    {
        if (Str::startsWith($path, ['http://', 'https://', '//'])) {
            return $path;
        }

        if (Str::startsWith($path, 'storage/')) {
            return Storage::disk('public')->url(Str::after($path, 'storage/'));
        }

        return asset($path);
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
