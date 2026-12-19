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
            fn ($value) => self::isolateLink(self::sanitizeParam((string) ($value ?? ''))),
            $params
        );
    }

    /**
     * متن الگو در پنل SHSMS نوشته می‌شود؛ اگر حرف فارسی به پارامتر لینک چسبیده باشد، گوشی آن را جزو نشانی
     * می‌گیرد (صفحهٔ اشتباه) یا اصلاً لینک نمی‌سازد. فاصلهٔ دو طرف، لینک را همیشه جدا نگه می‌دارد.
     */
    public static function isolateLink(string $value): string
    {
        return preg_match('/^https?:\/\/\S+$/i', $value) === 1 ? ' '.$value.' ' : $value;
    }

    /** نشانی بدون http در بعضی گوشی‌ها لمسی نمی‌شود؛ مثل example.ir/x یا www.example.ir. */
    public static function httpsLink(string $link): string
    {
        $link = self::sanitizeParam($link);

        return preg_match('/^(?:[a-z0-9-]+\.)+[a-z]{2,}(?:[\/?#:]\S*)?$/i', $link) === 1 ? 'https://'.$link : $link;
    }

    /** مراکز معمولاً فقط آیدی اینستاگرام (@clinic) را ثبت کرده‌اند؛ در پیامک باید لینک کامل برود. */
    public static function instagramLink(string $value): string
    {
        $value = self::sanitizeParam($value);
        if (preg_match('/^(?:https?:\/\/|(?:www\.)?instagram\.com)/i', $value) === 1) {
            return self::httpsLink($value);
        }
        $handle = ltrim($value, '@');

        return preg_match('/^[A-Za-z0-9._]{1,30}$/', $handle) === 1 ? 'https://instagram.com/'.$handle : $value;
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
