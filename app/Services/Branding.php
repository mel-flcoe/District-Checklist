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
        $path = $this->logoPath();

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

    public function organizationName(): string
    {
        return (string) config('branding.organization_name');
    }
}
