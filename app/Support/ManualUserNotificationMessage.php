<?php

namespace App\Support;

/**
 * Normalizes a District Admin message so emitted links use https.
 */
class ManualUserNotificationMessage
{
    public static function normalize(string $message): string
    {
        $trimmed = trim($message);

        return preg_replace('/http:\/\//i', 'https://', $trimmed) ?? $trimmed;
    }

    /**
     * Escape the message, turn https URLs into links, and keep line breaks.
     */
    public static function toHtml(string $message): string
    {
        $escaped = e(self::normalize($message));
        $linked = preg_replace_callback(
            '/https:\/\/[^\s<]+/i',
            function (array $matches): string {
                $url = rtrim($matches[0], '.,);');
                $trailing = substr($matches[0], strlen($url));

                return '<a href="'.$url.'" target="_blank" rel="noopener">'.$url.'</a>'.$trailing;
            },
            $escaped,
        );

        return nl2br($linked ?? $escaped, false);
    }
}
