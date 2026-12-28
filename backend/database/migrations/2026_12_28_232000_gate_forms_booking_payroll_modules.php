<?php

use App\Models\Tenant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * وقت‌دهی برای همه روشن می‌ماند. فرم‌ساز و حقوق از نسخهٔ پایه جدا می‌شوند:
 * مرکزهای فعلی فرم‌ساز را نگه می‌دارند مگر دکتر قنبرپور؛ حقوق فقط وقتی در فهرست ماژول باشد.
 * هیچ دادهٔ فرم یا حقوقی پاک نمی‌شود.
 */
return new class extends Migration
{
    private const NEW_SITE_IDS = ['tenant_drghanbarzade', 'drghanbarzadeh'];

    private const NEW_MODULES = [
        'forms' => 'فرم‌ساز',
        'payroll' => 'حقوق و تسویه',
    ];

    public function up(): void
    {
        $this->updateCatalog();

        foreach (DB::table('tenants')->orderBy('id')->get(['id', 'data']) as $row) {
            $data = json_decode((string) $row->data, true);
            $data = is_array($data) ? $data : [];
            $stored = is_array($data['module_ids'] ?? null) ? $data['module_ids'] : [];
            $isNewSite = in_array((string) $row->id, self::NEW_SITE_IDS, true);

            if ($isNewSite) {
                $stored = array_values(array_diff($stored, ['forms', 'payroll']));
            } else {
                $stored[] = 'forms';
                $stored[] = 'payroll';
            }

            $data['module_ids'] = Tenant::withBaseModules($stored);
            if ($isNewSite) {
                $data['module_ids'] = array_values(array_diff($data['module_ids'], ['forms', 'payroll']));
            }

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
        if (! Schema::hasTable('central_module_catalog') || ! DB::table('central_module_catalog')->exists()) {
            return;
        }

        $sort = (int) DB::table('central_module_catalog')->max('sort_order');
        foreach (self::NEW_MODULES as $key => $name) {
            if (DB::table('central_module_catalog')->where('module_key', $key)->exists()) {
                continue;
            }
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
};
