<?php

namespace App\Support;

use App\Reporting\DynamicReports\JalaliMonthWindow;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * سالگرد تولد بر اساس تقویم شمسی.
 * birth_date معمولاً میلادی ذخیره می‌شود، ولی بعضی دادهٔ قدیمی خودِ تاریخ شمسی (سال ۱۳xx) است؛
 * این دو نباید با هم مقایسه شوند (۰۷ اکتبر با ۷ دی یکی نیست).
 */
final class JalaliBirthday
{
    /** تاریخ تولد به شمسی «YYYY-MM-DD»؛ null اگر نامعتبر باشد. */
    public static function jalali(?string $birthDate): ?string
    {
        if (preg_match('/^(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})/', trim((string) $birthDate), $m) !== 1) return null;
        [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        if ($month < 1 || $month > 12 || $day < 1 || $day > 31) return null;
        if ($year < 1700) return sprintf('%04d-%02d-%02d', $year, $month, $day);
        if (! checkdate($month, $day, $year)) return null;

        return (new JalaliMonthWindow)->date(Carbon::create($year, $month, $day));
    }

    public static function fallsOn(?string $birthDate, CarbonInterface $date): bool
    {
        $birthday = self::jalali($birthDate);
        if ($birthday === null) return false;

        $window = new JalaliMonthWindow;
        $monthDay = substr($birthday, 5);
        $today = substr($window->date($date), 5);
        if ($monthDay === $today) return true;

        // متولد ۳۰ اسفند در سال غیرکبیسه، ۲۹ اسفند تبریک می‌گیرد.
        return $monthDay === '12-30' && $today === '12-29'
            && substr($window->date($date->copy()->addDay()), 5) === '01-01';
    }

    /**
     * ماه/روزهایی که birth_date ذخیره‌شده می‌تواند داشته باشد تا سالگردش در این روز باشد؛
     * فقط برای کوچک‌کردن کوئری است و نتیجه باید با fallsOn نهایی شود.
     *
     * @return list<array{int, int}>
     */
    public static function candidateMonthDays(CarbonInterface $date): array
    {
        $days = [];
        foreach (range(-2, 2) as $offset) $days[] = $date->copy()->addDays($offset)->format('m-d');
        if (in_array('02-28', $days, true)) $days[] = '02-29';
        $jalali = substr((new JalaliMonthWindow)->date($date), 5);
        $days[] = $jalali;
        if ($jalali === '12-29') $days[] = '12-30';

        return array_map(fn (string $md) => array_map('intval', explode('-', $md)), array_values(array_unique($days)));
    }
}
