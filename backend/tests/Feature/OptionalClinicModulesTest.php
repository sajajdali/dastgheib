<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Services\ModuleSubscriptionService;
use App\Support\ModulePermissionGate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** فرم‌ساز، سرنخ‌ها و حقوق فقط با ماژول روشن؛ وقت‌دهی همیشه جزو پایه است. */
class OptionalClinicModulesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'tenant/0001_01_01_000000_create_users_table.php',
            'tenant/2026_06_29_094648_create_permission_tables.php',
            'tenant/2026_06_07_075551_create_app_settings_table.php',
            '2026_08_07_000002_create_central_module_subscriptions_table.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
    }

    protected function tearDown(): void
    {
        tenancy()->tenant = null;
        tenancy()->initialized = false;
        parent::tearDown();
    }

    private function actAsTenant(array $modules): Tenant
    {
        $tenant = (new Tenant)->forceFill(['id' => 'optional-mod-test', 'module_ids' => $modules]);
        tenancy()->tenant = $tenant;
        tenancy()->initialized = true;
        app()->forgetInstance(ModulePermissionGate::class);

        return $tenant;
    }

    private function manager(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::forceCreate(['name' => 'مدیر', 'email' => 'opt@test.local', 'password' => 'x']);
        foreach (['forms.view', 'leads.view', 'payroll.view', 'appointments.view', 'personal_report.view'] as $name) {
            $user->givePermissionTo(Permission::findOrCreate($name, 'web'));
        }

        return $user->fresh();
    }

    public function test_booking_is_base_and_payroll_is_optional(): void
    {
        $this->assertContains('booking', Tenant::withBaseModules([]));
        $this->assertNotContains('payroll', Tenant::BASE_MODULE_IDS);
        $this->assertNotContains('forms', Tenant::BASE_MODULE_IDS);
        $this->assertContains('booking', Tenant::withBaseModules([]));
    }

    public function test_optional_modules_stay_off_until_enabled(): void
    {
        $tenant = $this->actAsTenant([]);
        $user = $this->manager();
        $modules = app(ModuleSubscriptionService::class);

        $this->assertTrue($modules->tenantHasModule($tenant, 'booking'));
        $this->assertFalse($modules->tenantHasModule($tenant, 'forms'));
        $this->assertFalse($modules->tenantHasModule($tenant, 'leads'));
        $this->assertFalse($modules->tenantHasModule($tenant, 'payroll'));
        $this->assertTrue($user->can('appointments.view'));
        $this->assertFalse($user->can('forms.view'));
        $this->assertFalse($user->can('leads.view'));
        $this->assertFalse($user->can('payroll.view'));
        $this->assertFalse($user->can('personal_report.view'));
    }

    public function test_enabling_the_modules_restores_the_same_permissions(): void
    {
        $this->actAsTenant(['forms', 'leads', 'payroll']);
        $user = $this->manager();

        $this->assertTrue($user->can('forms.view'));
        $this->assertTrue($user->can('leads.view'));
        $this->assertTrue($user->can('payroll.view'));
        $this->assertTrue($user->can('personal_report.view'));
        $this->assertTrue($user->can('appointments.view'));
    }
}
