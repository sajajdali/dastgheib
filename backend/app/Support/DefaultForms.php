<?php

namespace App\Support;

use App\Models\LandingPage;

/**
 * فرم‌های آمادهٔ فرم‌ساز (database/data/forms/*.json) که هر مرکز از ابتدا در فهرست فرم‌هایش دارد.
 * فقط ردیف تازه می‌سازد؛ هیچ فرم موجودی را تغییر نمی‌دهد یا حذف نمی‌کند.
 */
class DefaultForms
{
    public const EMPLOYMENT = 'employment';

    /** فرم را فقط وقتی می‌سازد که مرکز فرمی با همین عنوان نداشته باشد (مثل سایت دمو که مبدأ این فرم است). */
    public static function install(string $key = self::EMPLOYMENT): ?LandingPage
    {
        if (! FormPages::supported()) {
            return null;
        }
        $template = json_decode((string) file_get_contents(database_path("data/forms/{$key}.json")), true, 512, JSON_THROW_ON_ERROR);
        if (LandingPage::query()->where('kind', FormPages::KIND)->where('title', $template['title'])->exists()) {
            return null;
        }

        return LandingPage::create([
            'title' => $template['title'],
            'slug' => LandingPage::generateSlug(),
            'kind' => FormPages::KIND,
            'content' => $template['content'],
            'settings' => $template['settings'],
            'is_active' => true,
            'sort_order' => (int) LandingPage::max('sort_order') + 1,
        ]);
    }
}
