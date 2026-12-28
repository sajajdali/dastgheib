<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Support\CarePages;
use App\Support\ModulePermissionGate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** نسخهٔ پایه: مجوز نقش بدون خرید ماژول اثری ندارد؛ نه در منو، نه در مسیرهای API. */
class BaseModuleGatingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'tenant/0001_01_01_000000_create_users_table.php',
            'tenant/2026_06_29_094648_create_permission_tables.php',
            'tenant/2026_06_07_075551_create_app_settings_table.php',
            '2026_08_07_000002_create_central_module_subscriptions_table.php',
            'tenant/2026_12_07_120000_create_landing_pages_tables.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        Schema::table('landing_pages', fn (Blueprint $table) => $table->string('kind')->default('landing'));
    }

    protected function tearDown(): void
    {
        tenancy()->tenant = null;
        tenancy()->initialized = false;
        parent::tearDown();
    }

    private function actAsTenant(array $modules): Tenant
    {
        $tenant = (new Tenant)->forceFill(['id' => 'base-gate-test', 'module_ids' => $modules]);
        tenancy()->tenant = $tenant;
        tenancy()->initialized = true;
        app()->forgetInstance(ModulePermissionGate::class);

        return $tenant;
    }

    private function manager(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::forceCreate(['name' => 'مدیر', 'email' => 'm@test.local', 'password' => 'x']);
        foreach (['patients.view', 'beauty.view', 'followups.view', 'photos.view', 'patients.wallet', 'inventory.create', 'inventory.delete'] as $name) {
            $user->givePermissionTo(Permission::findOrCreate($name, 'web'));
        }

        return $user->fresh();
    }

    public function test_optional_sections_are_closed_in_the_base_version(): void
    {
        $this->actAsTenant([]);
        $user = $this->manager();

        $this->assertTrue($user->can('patients.view'));
        foreach (['beauty.view', 'followups.view', 'photos.view', 'patients.wallet', 'inventory.create'] as $permission) {
            $this->assertFalse($user->can($permission), $permission);
        }
        $this->assertSame(['patients.view'], $user->getAllPermissions()->pluck('name')->all());
        $this->assertFalse(CarePages::enabled());
    }

    public function test_buying_a_module_restores_the_same_role_permission(): void
    {
        $this->actAsTenant([]);
        $user = $this->manager();
        $this->assertFalse($user->can('beauty.view'));

        $this->actAsTenant(['beauty', 'gallery', 'care_sms']);
        $this->assertTrue($user->can('beauty.view'));
        $this->assertTrue($user->can('photos.view'));
        $this->assertFalse($user->can('followups.view'));
        $this->assertTrue(CarePages::enabled());
    }

    public function test_sections_can_be_defined_during_first_setup_only(): void
    {
        AppSetting::create(['key' => 'clinic_setup_completed', 'value' => '0']);
        $this->actAsTenant([]);
        $user = $this->manager();
        $this->assertTrue($user->can('inventory.create'));
        $this->assertFalse($user->can('inventory.delete'));

        AppSetting::where('key', 'clinic_setup_completed')->update(['value' => '1']);
        $this->actAsTenant([]);
        $this->assertFalse($user->can('inventory.create'));
    }
}
