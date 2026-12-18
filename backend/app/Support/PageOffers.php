<?php

namespace App\Support;

use App\Models\LandingPage;
use Illuminate\Support\Facades\Schema;

/**
 * «محل ارسال» فرم/لندینگ: در کدام وضعیت یا «انجام کار» نوبت، یا در پیامک اتوماتیک پیگیری
 * پیشنهاد ارسال لینک آن صفحه به مراجعه‌کننده داده شود.
 */
final class PageOffers
{
    public const STATUSES = ['آمد', 'وقت داده شد', 'در انتظار وقت', 'کنسل شد', 'پاسخ نداد', 'پیگیری'];

    public const DONE = ['انجام شد', 'انجام نشد', 'ترمیم', 'انتقال', 'مشاوره'];

    public static function normalize(mixed $offer): array
    {
        $offer = is_array($offer) ? $offer : [];
        $pick = fn ($values, $allowed) => array_values(array_intersect($allowed, array_map('strval', is_array($values) ? $values : [])));

        return [
            'status' => $pick($offer['status'] ?? [], self::STATUSES),
            'done' => $pick($offer['done'] ?? [], self::DONE),
            'followup' => (bool) ($offer['followup'] ?? false),
        ];
    }

    public static function isOffered(array $offer): bool
    {
        return $offer['status'] || $offer['done'] || $offer['followup'];
    }

    /** صفحه‌های روشن (لندینگ و فرم عمومی) که محل ارسال دارند. */
    public static function active(): array
    {
        $hasKind = Schema::hasColumn('landing_pages', 'kind');

        return LandingPage::query()
            ->where('is_active', true)
            ->orderBy('sort_order')->orderByDesc('id')
            ->get(['id', 'title', 'slug', 'settings', ...($hasKind ? ['kind'] : [])])
            ->map(function (LandingPage $page) use ($hasKind) {
                $kind = $hasKind ? CarePages::kindOf($page->kind) : 'landing';
                $offer = self::normalize($page->settings['offer'] ?? null);
                if (! self::isOffered($offer) || $kind === CarePages::KIND) {
                    return null;
                }
                if ($kind === FormPages::KIND && FormPages::isInternal($page)) {
                    return null;
                }

                return [
                    'id' => $page->id,
                    'title' => $page->title,
                    'slug' => $page->slug,
                    'kind' => $kind,
                    'offer' => $offer,
                ];
            })
            ->filter()->values()->all();
    }
}
