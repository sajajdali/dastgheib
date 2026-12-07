<?php

namespace Tests\Unit;

use App\Models\CentralModuleCatalog;
use App\Services\ModuleCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ModuleCatalogServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_and_store_list_uses_central_prices(): void
    {
        $service = new ModuleCatalogService();
        $central = $service->listForCentral();
        $this->assertNotEmpty($central);
        $this->assertDatabaseCount('central_module_catalog', count(config('store_modules.modules')));

        CentralModuleCatalog::query()->where('module_key', 'attendance')->update([
            'price' => 999000,
            'periods' => [['key' => 'one_time', 'label' => 'یک‌باره', 'price' => 999000]],
            'enabled' => true,
        ]);

        $store = collect($service->listForStore())->firstWhere('key', 'attendance');
        $this->assertSame(999000, $store['price']);
        $this->assertFalse($store['comingSoon']);
    }

    public function test_checkout_rejects_stale_client_price(): void
    {
        $service = new ModuleCatalogService();
        $service->ensureSeeded();
        CentralModuleCatalog::query()->where('module_key', 'attendance')->update([
            'price' => 111000,
            'periods' => [['key' => 'one_time', 'label' => 'یک‌باره', 'price' => 111000]],
            'enabled' => true,
        ]);

        $this->expectException(ValidationException::class);
        $service->validateCheckoutItems([
            ['key' => 'attendance', 'title' => 'حضور غیاب', 'price' => 2800000, 'billing_period' => 'one_time'],
        ]);
    }

    public function test_sync_replaces_catalog(): void
    {
        $service = new ModuleCatalogService();
        $service->ensureSeeded();

        $synced = $service->syncFromCentral([
            [
                'id' => 'custom_mod',
                'name' => 'ماژول تست',
                'price' => 5000,
                'enabled' => true,
                'periods' => [['key' => 'one_time', 'label' => 'یک‌باره', 'price' => 5000]],
            ],
        ]);

        $this->assertCount(1, $synced);
        $this->assertSame('custom_mod', $synced[0]['id']);
        $this->assertDatabaseCount('central_module_catalog', 1);
    }

    public function test_ensure_seeded_reenables_untouched_shipped_modules_left_disabled(): void
    {
        $service = new ModuleCatalogService();
        $service->ensureSeeded();

        $landing = CentralModuleCatalog::query()->where('module_key', 'service_landing')->first();
        $this->assertNotNull($landing);
        // Simulate older seed that left a now-shipped module disabled without admin edit.
        \Illuminate\Support\Facades\DB::table('central_module_catalog')
            ->where('module_key', 'service_landing')
            ->update([
                'enabled' => false,
                'updated_at' => $landing->created_at,
            ]);

        $service->ensureSeeded();

        $landing->refresh();
        $this->assertTrue((bool) $landing->enabled);
    }

    public function test_ensure_seeded_respects_admin_disabled_shipped_module(): void
    {
        $service = new ModuleCatalogService();
        $service->ensureSeeded();

        $landing = CentralModuleCatalog::query()->where('module_key', 'service_landing')->first();
        \Illuminate\Support\Facades\DB::table('central_module_catalog')
            ->where('module_key', 'service_landing')
            ->update([
                'enabled' => false,
                // Admin edit bumps updated_at past created_at.
                'updated_at' => $landing->created_at->copy()->addMinute(),
            ]);

        $service->ensureSeeded();

        $landing->refresh();
        $this->assertFalse((bool) $landing->enabled);
    }
}
