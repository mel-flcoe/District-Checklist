<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Plain-text teaser for HTML bodies (articles, and same pattern as task digests).
 */
class HtmlWordTeaser
{
    public const WORD_LIMIT = 20;

    public static function fromHtml(?string $html, int $words = self::WORD_LIMIT): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $plain = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plain = preg_replace('/\s+/u', ' ', trim($plain)) ?? '';

        if ($plain === '') {
            return '';
        }

        return Str::words($plain, $words);
    }
}
