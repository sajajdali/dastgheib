<?php

namespace App\Support;

/**
 * Keep HTTPS params linkifiable in Persian (UCS-2) SMS.
 *
 * Multipart UCS-2 segments are 67 chars; a trailing URL that straddles the
 * boundary often stays plain white in Google Messages / IR-MCI. Callers should
 * prefer URL-first SHSMS bodies; these helpers still sanitize link slots and
 * pad short RTL names for legacy URL-last patterns.
 */
final class SmsLinkSafety
{
    public static function stripFormatChars(string $value): string
    {
        return preg_replace('/[\x{200B}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{2066}-\x{206F}\x{FEFF}]/u', '', $value) ?? $value;
    }

    /** Sanitize one SHSMS param: strip bidi marks; bare http(s) values become a single clean URL token. */
    public static function sanitizeParam(string $value): string
    {
        $trimmed = trim(self::stripFormatChars($value));
        if ($trimmed === '') {
            return '';
        }

        // Full composed bodies (newlines) keep text; only rewrite bare URL slots.
        if (! str_contains($trimmed, "\n") && preg_match('/^https?:\/\/\S+/i', $trimmed, $match) === 1) {
            return $match[0];
        }

        return $trimmed;
    }

    /** @param  list<string|null>  $params */
    public static function sanitizeParams(array $params): array
    {
        return array_map(
            fn ($value) => self::sanitizeParam((string) ($value ?? '')),
            $params
        );
    }

    public static function httpsLink(string $link): string
    {
        return self::sanitizeParam($link);
    }

    /**
     * Pad empty/short Persian names so common URL-last SHSMS bodies place the
     * whole https link after the first UCS-2 multipart boundary (67 chars).
     */
    public static function rtlLinkSafeName(string $name): string
    {
        $name = trim(self::stripFormatChars($name));
        if (mb_strlen($name) >= 18) {
            return $name;
        }
        if ($name === '') {
            return 'مراجعه‌کننده گرامی';
        }

        $prefixed = 'مراجعه‌کننده '.$name;
        if (mb_strlen($prefixed) >= 18) {
            return $prefixed;
        }

        return trim($name.' مراجعه‌کننده گرامی');
    }
}
