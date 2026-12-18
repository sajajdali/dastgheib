<?php

namespace App\Support;

use App\Models\LandingPage;
use App\Services\ModuleSubscriptionService;
use Illuminate\Support\Facades\Schema;

/**
 * ماژول «مراقبت‌ها» روی همان لندینگ‌ساز سوار است؛ فقط نوع صفحه (kind=care)، ابزارهای مجاز و
 * ماژول خریداری‌شده‌اش جداست تا در مدیریت دو بخش و دو ماژول مستقل دیده شوند.
 */
class CarePages
{
    public const MODULE = 'care_sms';
    public const KIND = 'care';

    /** ابزارهای مجاز صفحهٔ مراقبتی؛ قبل/بعد، آیکن و متن، شبکه‌ها، لوکیشن، تخفیف، گردونه و نوبت‌دهی حذف‌اند. */
    public const ELEMENTS = ['cover', 'image', 'video', 'audio', 'text', 'accordion', 'button'];

    public static function kindOf(mixed $value): string
    {
        if ($value === self::KIND) return self::KIND;
        if ($value === FormPages::KIND && FormPages::supported()) return FormPages::KIND;

        return LandingPage::KIND_LANDING;
    }

    /** بدون کش ایستا: دیتابیس هر تننت جداست و ممکن است هنوز migration را نگرفته باشد. */
    public static function supported(): bool
    {
        return Schema::hasColumn('landing_pages', 'kind');
    }

    public static function enabled(): bool
    {
        if (! self::supported()) return false;
        if (app()->environment('local')) return true;

        return app(ModuleSubscriptionService::class)->tenantHasModule(tenant(), self::MODULE);
    }

    /** @return array<int, array{id:int,title:string,slug:string}> */
    public static function options(): array
    {
        if (! self::enabled()) return [];

        return LandingPage::query()->where('kind', self::KIND)->where('is_active', true)
            ->orderBy('sort_order')->orderByDesc('id')
            ->get(['id', 'title', 'slug'])
            ->map(fn (LandingPage $page) => ['id' => $page->id, 'title' => $page->title, 'slug' => $page->slug])
            ->values()->all();
    }

    /** ابزارهای غیرمجاز از محتوای صفحهٔ مراقبتی حذف می‌شوند (حتی اگر از کلاینت قدیمی یا کپی لندینگ آمده باشند). */
    public static function filterContent(array $containers): array
    {
        return array_values(array_map(function (array $container) {
            $container['columns'] = array_map(
                fn ($column) => array_values(array_filter(is_array($column) ? $column : [],
                    fn ($element) => is_array($element) && in_array($element['type'] ?? '', self::ELEMENTS, true))),
                is_array($container['columns'] ?? null) ? $container['columns'] : []
            );

            return $container;
        }, $containers));
    }
}
