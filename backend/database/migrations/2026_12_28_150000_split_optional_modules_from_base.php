<?php

use App\Services\CustomerLevelService;
use App\Support\FollowupCenters;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * «پیگیری» و «زیبایار» دیگر جزو نسخهٔ پایه نیستند و چند امکان دیگر هم قابل روشن/خاموش شدن می‌شوند.
 *
 * تا امروز این دو برای همه خودکار ثبت می‌شد و از روی module_ids معلوم نیست چه کسی واقعاً آن را دارد؛
 * پس فقط برای مرکزی می‌ماند که ماژول مرتبط را خریده یا خودش در آن چیزی ثبت کرده است.
 * هیچ داده‌ای پاک نمی‌شود و مدیر کل می‌تواند هر کدام را از پنل مرکزی روشن یا خاموش کند.
 */
return new class extends Migration
{
    private const NEW_MODULES = [
        'followups' => 'پیگیری و کمپین‌ها',
        'beauty' => 'زیبایار',
        'electronic_prescription' => 'نسخهٔ الکترونیک',
    ];

    /** تا امروز «به‌زودی» بودند ولی خود امکان در برنامه دیده می‌شد. */
    private const NOW_CONTROLLED = ['customer_segmentation', 'auto_sms', 'voip'];

    public function up(): void
    {
        $this->updateCatalog();

        foreach (DB::table('tenants')->orderBy('id')->get(['id', 'data']) as $row) {
            $data = json_decode((string) $row->data, true);
            $data = is_array($data) ? $data : [];
            $stored = is_array($data['module_ids'] ?? null) ? $data['module_ids'] : [];
            $used = $this->usedModules((string) $row->id);
            // اگر دیتابیس مرکز خوانده نشد، چیزی از آن گرفته نمی‌شود.
            if ($used === null) continue;

            $data['module_ids'] = array_values(array_unique([
                ...array_diff($stored, ['followups', 'beauty']),
                ...$used,
            ]));
            DB::table('tenants')->where('id', $row->id)->update([
                'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
        }
    }

    public function down(): void
    {
        // انتخاب ماژول‌ها از پنل مرکزی قابل تغییر است؛ برگشت خودکار لازم نیست.
    }

    private function updateCatalog(): void
    {
        // جدول خالی یعنی نصب تازه؛ فهرست کامل از config ساخته می‌شود.
        if (! Schema::hasTable('central_module_catalog') || ! DB::table('central_module_catalog')->exists()) return;

        // قیمت‌گذاری نشده‌اند؛ تا تصمیم مدیر کل در فروشگاه دیده و فروخته نمی‌شوند.
        DB::table('central_module_catalog')->whereIn('module_key', self::NOW_CONTROLLED)->where('enabled', false)
            ->update(['enabled' => true, 'store_visible' => false, 'updated_at' => now()]);

        $sort = (int) DB::table('central_module_catalog')->max('sort_order');
        foreach (self::NEW_MODULES as $key => $name) {
            if (DB::table('central_module_catalog')->where('module_key', $key)->exists()) continue;
            DB::table('central_module_catalog')->insert([
                'module_key' => $key,
                'name' => $name,
                'price' => 0,
                'periods' => json_encode([['key' => 'one_time', 'label' => 'یک‌باره', 'price' => 0]], JSON_UNESCAPED_UNICODE),
                'enabled' => true,
                'store_visible' => false,
                'sort_order' => ++$sort,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /** @return array<int, string>|null */
    private function usedModules(string $tenantId): ?array
    {
        $tenant = \App\Models\Tenant::query()->find($tenantId);
        if (! $tenant) return null;

        try {
            return $tenant->run(function () use ($tenantId): ?array {
                try {
                    $has = fn (string $table, ?callable $scope = null) => Schema::hasTable($table)
                        && DB::table($table)->when($scope, $scope)->exists();

                    return array_keys(array_filter([
                        // «پیگیری کلی» را خود سامانه می‌سازد؛ فقط کمپینی که کاربر ساخته نشانهٔ استفاده است.
                        'followups' => $has('campaigns', fn ($q) => $q->where(fn ($note) => $note
                            ->whereNull('note')->orWhere('note', '!=', FollowupCenters::GENERAL_MARKER))),
                        'beauty' => $has('beauty_annotations'),
                        'electronic_prescription' => $has('patient_prescriptions'),
                        'auto_sms' => $has('automatic_sms_scenarios'),
                        'voip' => $has('voip_call_events'),
                        // سقف مبلغ را خود فرم تنظیمات صفر ذخیره می‌کند؛ فقط تغییر معیارهای دیگر کار کاربر است.
                        'customer_segmentation' => collect(CustomerLevelService::settings())
                            ->reject(fn ($value, $key) => str_contains($key, '_max_') || (string) $value === (string) (CustomerLevelService::DEFAULTS[$key] ?? ''))
                            ->isNotEmpty(),
                    ]));
                } catch (\Throwable $error) {
                    Log::warning('module usage check failed', ['tenant' => $tenantId, 'error' => $error->getMessage()]);

                    return null;
                }
            });
        } catch (\Throwable $error) {
            if (tenancy()->initialized) tenancy()->end();
            Log::warning('module usage check failed', ['tenant' => $tenantId, 'error' => $error->getMessage()]);

            return null;
        }
    }
};
