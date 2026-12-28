<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** تنظیمات «پادکست پزشکی» در دیتابیس مرکزی: چه مرکزی می‌بیند، چه مرکزی محتوا وارد می‌کند و صفحه‌های عمومی. */
final class PodcastSettings
{
    public const MODULE = 'medical_podcast';

    private const DEFAULTS = [
        // selected: فقط tenant_ids | all: همهٔ مراکز
        'audience' => 'selected',
        'tenant_ids' => [],
        'editor_tenant_ids' => [],
        'public_enabled' => false,
        // فقط مبدأ، مثل https://example.ir ؛ صفحه‌ها زیر /podcast همین دامنه‌اند.
        'public_origin' => '',
        'series_title' => 'پادکست پزشکی',
        'series_description' => 'گفت‌وگوها و مطالب پزشکی دربارهٔ پوست و زیبایی و تخصص‌های دیگر، برای پزشکان و مدیران مراکز درمانی.',
        'publisher_name' => '',
        'cta_title' => 'نرم‌افزار مدیریت کلینیک',
        'cta_text' => 'نوبت‌دهی، پرونده، پیگیری مراجعان و گزارش‌های کلینیک در یک نرم‌افزار.',
        'cta_label' => 'آشنایی با نرم‌افزار',
        'cta_url' => '',
    ];

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    public function all(): array
    {
        try {
            $stored = json_decode((string) $this->db()->table('central_podcast_settings')->orderBy('id')->value('data'), true);
        } catch (QueryException) {
            // این تنظیمات در پاسخ ورود همهٔ مراکز خوانده می‌شود؛ بین انتشار کد و اجرای مایگریشن نباید ورود را بشکند.
            $stored = null;
        }

        return [...self::DEFAULTS, ...array_intersect_key(is_array($stored) ? $stored : [], self::DEFAULTS)];
    }

    public function save(array $data): array
    {
        $next = [...$this->all(), ...array_intersect_key($data, self::DEFAULTS)];
        $json = json_encode($next, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $table = $this->db()->table('central_podcast_settings');
        $id = (clone $table)->orderBy('id')->value('id');
        $id
            ? $table->where('id', $id)->update(['data' => $json, 'updated_at' => now()])
            : $table->insert(['data' => $json, 'created_at' => now(), 'updated_at' => now()]);

        return $next;
    }

    public function enabledFor(?string $tenantId): bool
    {
        if (! $tenantId) {
            return false;
        }
        $settings = $this->all();

        return $settings['audience'] === 'all' || in_array($tenantId, $settings['tenant_ids'], true);
    }

    /** محتوا بین همهٔ مراکز مشترک است؛ پس فقط مرکزهای تعیین‌شده در پنل مرکزی می‌توانند تغییرش دهند. */
    public function canEdit(?string $tenantId): bool
    {
        return $tenantId && in_array($tenantId, $this->all()['editor_tenant_ids'], true) && $this->enabledFor($tenantId);
    }

    /** وضعیت این ماژول همیشه از تنظیمات پادکست می‌آید، نه از فهرست ذخیره‌شدهٔ مرکز. */
    public function applyToModuleIds(array $moduleIds, ?string $tenantId): array
    {
        $moduleIds = array_values(array_diff($moduleIds, [self::MODULE]));

        return $this->enabledFor($tenantId) ? [...$moduleIds, self::MODULE] : $moduleIds;
    }

    /** مبدأ صفحه‌های عمومی؛ null یعنی هنوز منتشر نشده است. */
    public function publicOrigin(): ?string
    {
        $settings = $this->all();

        return $settings['public_enabled'] && $settings['public_origin'] !== '' ? $settings['public_origin'] : null;
    }

    /** @return array<int, array{id: string, name: string}> */
    public function tenants(): array
    {
        return Tenant::query()->get()
            ->map(fn (Tenant $tenant) => ['id' => (string) $tenant->getTenantKey(), 'name' => $tenant->name ?: (string) $tenant->getTenantKey()])
            ->all();
    }
}
