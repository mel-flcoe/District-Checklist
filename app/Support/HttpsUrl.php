<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Syntactic https-only URL checks for task weblinks.
 * Does not fetch the URL (avoids SSRF). Does not auto-upgrade http to https.
 */
class HttpsUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $string = is_string($value) || $value === null ? $value : (string) $value;

        if (! self::isValid($string)) {
            $fail(self::validationMessage());
        }
    }

    public static function normalize(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }

        $trimmed = trim($url);

        return $trimmed === '' ? null : $trimmed;
    }

    public static function isValid(?string $url): bool
    {
        $normalized = self::normalize($url);
        if ($normalized === null) {
            return true;
        }

        if (! str_starts_with(strtolower($normalized), 'https://')) {
            return false;
        }

        $parts = parse_url($normalized);
        if ($parts === false) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme !== 'https') {
            return false;
        }

        $host = (string) ($parts['host'] ?? '');
        if ($host === '' || str_contains($host, ' ')) {
            return false;
        }

        // Reject credentials-in-URL (user:pass@host).
        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        return filter_var($normalized, FILTER_VALIDATE_URL) !== false;
    }

    public static function validationMessage(): string
    {
        return 'Weblink URL must be a valid https:// address (http:// and other schemes are not allowed).';
    }
}
