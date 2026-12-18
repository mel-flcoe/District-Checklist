<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Default article thumbnail when an article has none of its own.
 */
class ArticleSettings
{
    public const DEFAULT_THUMBNAIL_KEY = 'article_default_thumbnail_path';

    public function defaultThumbnailPath(): ?string
    {
        $path = Setting::getValue(self::DEFAULT_THUMBNAIL_KEY);

        return filled($path) ? (string) $path : null;
    }

    public function defaultThumbnailUrl(): ?string
    {
        $path = $this->defaultThumbnailPath();
        if ($path === null) {
            return null;
        }

        return $this->publicUrl($path);
    }

    public function persistDefaultThumbnailPath(?string $path): void
    {
        Setting::setValue(self::DEFAULT_THUMBNAIL_KEY, $path);
    }

    public function resolveThumbnailUrl(?string $articleThumbnailPath): ?string
    {
        $path = filled($articleThumbnailPath) ? (string) $articleThumbnailPath : $this->defaultThumbnailPath();

        return $path !== null ? $this->publicUrl($path) : null;
    }

    private function publicUrl(string $path): string
    {
        if (Str::startsWith($path, ['http://', 'https://', '//'])) {
            if (Str::startsWith($path, 'http://')) {
                return 'https://'.Str::after($path, 'http://');
            }

            if (Str::startsWith($path, '//')) {
                return 'https:'.$path;
            }

            return $path;
        }

        $url = Str::startsWith($path, 'storage/')
            ? Storage::disk('public')->url(Str::after($path, 'storage/'))
            : asset($path);

        if (Str::startsWith($url, '/')) {
            $url = url($url);
        }

        if (Str::startsWith($url, 'http://')) {
            return 'https://'.Str::after($url, 'http://');
        }

        return $url;
    }
}
