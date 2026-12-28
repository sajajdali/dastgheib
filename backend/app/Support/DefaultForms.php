<?php

namespace App\Support;

use App\Models\AppSetting;
use App\Models\FormResponse;
use App\Models\LandingPage;
use Illuminate\Support\Facades\Schema;

/**
 * فرم‌های آمادهٔ فرم‌ساز که هر مرکز از ابتدا در فهرست فرم‌هایش دارد.
 * قالب از دو جا می‌آید: نسخه‌ای که با «php artisan forms:sync-templates» از مرکز دمو گرفته شده، وگرنه فایل همراه نرم‌افزار.
 */
class DefaultForms
{
    public const EMPLOYMENT = 'employment';
    public const CUSTOMER_ANALYSIS = 'customer_analysis';

    /** کلید قالب => بخشی از عنوان فرم در مرکز مبدأ. */
    public const TEMPLATES = [
        self::EMPLOYMENT => ['رزومه استخدام', 'استخدام و ارسال رزومه', 'رزومه'],
        self::CUSTOMER_ANALYSIS => ['آنالیز مشتری', 'آنالیز'],
    ];

    /** فرم را فقط وقتی می‌سازد که مرکز فرمی با همین عنوان نداشته باشد (مثل سایت دمو که مبدأ این فرم‌هاست). */
    public static function install(string $key = self::EMPLOYMENT): ?LandingPage
    {
        if (! FormPages::supported() || ! ($template = self::template($key))) {
            return null;
        }
        $exists = LandingPage::query()->where('kind', FormPages::KIND)->where('title', $template['title'])->exists();
        if ($exists || self::wasInstalled($key)) {
            return null;
        }
        $form = LandingPage::create([
            'title' => $template['title'],
            'slug' => LandingPage::generateSlug(),
            'kind' => FormPages::KIND,
            'content' => $template['content'],
            'settings' => $template['settings'],
            'is_active' => true,
            'sort_order' => (int) LandingPage::max('sort_order') + 1,
        ]);
        self::markInstalled($key);

        return $form;
    }

    /**
     * نسخهٔ تازهٔ قالب را روی فرم آمادهٔ همین مرکز می‌گذارد؛ فقط اگر مرکز به آن دست نزده و هنوز پاسخی نگرفته باشد.
     *
     * @param  array  $previous  قالب‌هایی که فرم دست‌نخورده باید با یکی از آن‌ها برابر باشد
     */
    public static function refresh(string $key, array $previous): bool
    {
        $template = self::template($key);
        if (! $template || ! FormPages::supported()) {
            return false;
        }
        foreach (array_filter($previous) as $old) {
            $form = LandingPage::query()->where('kind', FormPages::KIND)->where('title', $old['title'])->whereNull('created_by')->orderBy('id')->first();
            if (! $form || self::fingerprint($form->content, $form->settings) !== self::fingerprint($old['content'], $old['settings'])) {
                continue;
            }
            if (self::fingerprint($old['content'], $old['settings']) === self::fingerprint($template['content'], $template['settings'])
                || FormResponse::query()->where('landing_page_id', $form->id)->exists()) {
                return false;
            }
            $form->update(['title' => $template['title'], 'content' => $template['content'], 'settings' => $template['settings']]);

            return true;
        }

        return false;
    }

    public static function template(string $key): ?array
    {
        return self::read(self::syncedPath($key)) ?? self::bundled($key);
    }

    public static function bundled(string $key): ?array
    {
        return self::read(database_path("data/forms/{$key}.json"));
    }

    /** بیرون از پوشهٔ اختصاصی مراکز (storage_path در هر مرکز عوض می‌شود). */
    public static function syncedPath(string $key): string
    {
        return base_path("storage/app/form-templates/{$key}.json");
    }

    /** فرم یک مرکز را به قالب قابل‌استفاده برای همه تبدیل می‌کند: بدون عکس و صوتِ همان مرکز، پیشنهاد ارسال و رمز. */
    public static function fromForm(LandingPage $form): array
    {
        $settings = $form->settings ?: [];
        unset($settings['offer'], $settings['redirectUrl']);
        $settings['bgImage'] = null;
        $settings['afterSubmit'] = 'message';
        $content = FormPages::sanitizeContent($form->content ?: []);
        foreach ($content['pages'] as $i => $page) {
            $content['pages'][$i]['elements'] = array_values(array_filter($page['elements'], fn ($e) => ! in_array($e['type'], ['cover', 'image'], true)));
            foreach ($content['pages'][$i]['elements'] as $n => $element) {
                if (! empty($element['props']['guideUrl'])) {
                    $content['pages'][$i]['elements'][$n]['props']['guideUrl'] = '';
                }
            }
        }

        return ['title' => $form->title, 'content' => $content, 'settings' => $settings];
    }

    private static function read(string $path): ?array
    {
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($data) && isset($data['title'], $data['content'], $data['settings']) ? $data : null;
    }

    private static function fingerprint($content, $settings): string
    {
        $clean = function ($value) use (&$clean) {
            if (! is_array($value)) {
                return $value;
            }
            $value = array_filter(array_map($clean, $value), fn ($v) => $v !== null && $v !== '' && $v !== []);
            if (! array_is_list($value)) {
                ksort($value);
            }

            return $value;
        };
        $settings = (array) $settings;
        unset($settings['offer']);

        return md5(json_encode([$clean((array) $content), $clean($settings)]));
    }

    /** مرکزی که فرم آماده را پاک کرده، با اجرای دوبارهٔ دستور آن را پس نمی‌گیرد. */
    private static function wasInstalled(string $key): bool
    {
        return Schema::hasTable('app_settings') && AppSetting::query()->where('key', "default_form_{$key}")->exists();
    }

    private static function markInstalled(string $key): void
    {
        if (Schema::hasTable('app_settings')) {
            AppSetting::query()->updateOrCreate(['key' => "default_form_{$key}"], ['value' => '1']);
        }
    }
}
