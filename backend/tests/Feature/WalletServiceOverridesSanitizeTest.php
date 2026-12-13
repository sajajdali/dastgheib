<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Inventory;
use App\Models\InventorySection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WalletServiceOverridesSanitizeTest extends TestCase
{
    use RefreshDatabase;

    public function test_stale_wallet_service_override_ids_are_dropped_when_saving_clinic_schedule(): void
    {
        $manager = $this->settingsManager();
        $section = InventorySection::create(['name' => 'خدمات', 'sort_order' => 1]);
        $live = Inventory::create([
            'section_id' => $section->id,
            'name' => 'خدمت زنده',
            'amount' => 100000,
            'active' => true,
        ]);

        AppSetting::updateOrCreate(['key' => 'referral_wallet_settings'], [
            'value' => json_encode([
                'enabled' => true,
                'default_type' => 'percent',
                'default_value' => 10,
                'expiry_days' => 30,
                'sms_enabled' => false,
                'sms_template_name' => '',
                'sms_template' => '',
                'service_overrides' => [
                    ['service_id' => 999999, 'service_name' => 'خدمت حذف‌شده', 'type' => 'fixed', 'value' => 50000],
                    ['service_id' => $live->id, 'service_name' => 'خدمت زنده', 'type' => 'percent', 'value' => 15],
                ],
            ], JSON_UNESCAPED_UNICODE),
        ]);

        $response = $this->actingAs($manager)->postJson('/api/settings/internal', [
            'clinic_schedule' => [
                'active_days' => ['saturday', 'monday'],
                'interval_minutes' => 15,
                'day_times' => [
                    'saturday' => ['start' => '09:00', 'end' => '17:00'],
                    'sunday' => ['start' => '09:00', 'end' => '17:00'],
                    'monday' => ['start' => '09:00', 'end' => '17:00'],
                    'tuesday' => ['start' => '09:00', 'end' => '17:00'],
                    'wednesday' => ['start' => '09:00', 'end' => '17:00'],
                    'thursday' => ['start' => '09:00', 'end' => '17:00'],
                    'friday' => ['start' => '09:00', 'end' => '17:00'],
                ],
            ],
            'wallet_settings' => [
                'enabled' => true,
                'default_type' => 'percent',
                'default_value' => 10,
                'expiry_days' => 30,
                'sms_enabled' => false,
                'sms_template_name' => '',
                'sms_template' => '',
                'service_overrides' => [
                    ['service_id' => 999999, 'service_name' => 'خدمت حذف‌شده', 'type' => 'fixed', 'value' => 50000],
                    ['service_id' => $live->id, 'service_name' => 'خدمت زنده', 'type' => 'percent', 'value' => 15],
                ],
            ],
        ]);

        $response->assertOk();
        $response->assertJsonMissing(['wallet_settings.service_overrides.0.service_id' => ['The selected wallet_settings.service_overrides.0.service_id is invalid.']]);

        $stored = json_decode((string) AppSetting::getByKey('referral_wallet_settings', '{}'), true);
        $this->assertIsArray($stored);
        $this->assertCount(1, $stored['service_overrides']);
        $this->assertSame((int) $live->id, (int) $stored['service_overrides'][0]['service_id']);
    }

    public function test_settings_index_prunes_stale_wallet_service_overrides(): void
    {
        $manager = $this->settingsManager();
        $section = InventorySection::create(['name' => 'خدمات', 'sort_order' => 1]);
        $live = Inventory::create([
            'section_id' => $section->id,
            'name' => 'خدمت موجود',
            'amount' => 200000,
            'active' => true,
        ]);

        AppSetting::updateOrCreate(['key' => 'referral_wallet_settings'], [
            'value' => json_encode([
                'enabled' => false,
                'default_type' => 'fixed',
                'default_value' => 100000,
                'expiry_days' => 45,
                'sms_enabled' => false,
                'sms_template_name' => '',
                'sms_template' => '',
                'service_overrides' => [
                    ['service_id' => 888888, 'service_name' => 'خدمت مرده', 'type' => 'fixed', 'value' => 1],
                    ['service_id' => $live->id, 'service_name' => 'خدمت موجود', 'type' => 'fixed', 'value' => 2],
                ],
            ], JSON_UNESCAPED_UNICODE),
        ]);

        $response = $this->actingAs($manager)->getJson('/api/settings');
        $response->assertOk();
        $overrides = $response->json('wallet_settings.service_overrides');
        $this->assertCount(1, $overrides);
        $this->assertSame((int) $live->id, (int) $overrides[0]['service_id']);

        $persisted = json_decode((string) AppSetting::getByKey('referral_wallet_settings', '{}'), true);
        $this->assertCount(1, $persisted['service_overrides']);
        $this->assertSame((int) $live->id, (int) $persisted['service_overrides'][0]['service_id']);
    }

    private function settingsManager(): User
    {
        $manager = User::factory()->create();
        $role = Role::firstOrCreate(['name' => 'مدیر سیستم', 'guard_name' => 'web']);
        $manager->assignRole($role);

        foreach ([
            'settings.internal.edit',
            'settings.internal.view',
            'settings.internal.schedule.edit',
            'settings.internal.wallet.edit',
            'settings.internal.company.edit',
            'settings.internal.profile.edit',
        ] as $permission) {
            $manager->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }

        return $manager;
    }
}
