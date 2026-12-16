<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\CompletionSmsController;
use App\Http\Controllers\Api\LandingPageController;
use App\Models\AppSetting;
use App\Models\Appointment;
use App\Models\LandingPage;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ShsmsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Tests\TestCase;

/** ماژول «مراقبت‌ها» روی لندینگ‌ساز: صفحه‌های جدا، ابزار محدود، ماژول جدا و پیامک بعد از «انجام شد». */
class CarePagesModuleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'tenant/0001_01_01_000000_create_users_table.php',
            'tenant/2026_06_29_094648_create_permission_tables.php',
            'tenant/2026_06_07_075551_create_app_settings_table.php',
            'tenant/2026_08_08_130000_create_activity_logs_table.php',
            'tenant/2026_12_07_120000_create_landing_pages_tables.php',
            '2026_08_07_000002_create_central_module_subscriptions_table.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        Schema::create('domains', function (Blueprint $table) {
            $table->id();
            $table->string('domain');
            $table->string('tenant_id');
            $table->timestamps();
        });
        Schema::create('inventories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->string('month')->default('1405-09');
            $table->unsignedInteger('day_num')->default(1);
            $table->string('lastname')->nullable();
            $table->string('phone')->nullable();
            $table->json('services')->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();
        });
        (require database_path('migrations/tenant/2026_12_16_130000_add_care_pages_module.php'))->up();
    }

    protected function tearDown(): void
    {
        tenancy()->tenant = null;
        tenancy()->initialized = false;
        parent::tearDown();
    }

    public function test_care_pages_are_separate_from_landings_and_keep_only_allowed_tools(): void
    {
        $this->actAsTenant(['service_landing', 'care_sms']);
        $user = $this->userWith(['care.view', 'care.manage', 'landing.view', 'landing.manage']);
        LandingPage::create(['title' => 'لیزر', 'slug' => 'laser1', 'content' => ['containers' => []]]);

        $created = $this->callLanding('store', $user, ['kind' => 'care', 'title' => 'مراقبت بوتاکس'])->getData(true);
        $this->assertSame('care', $created['page']['kind']);
        $care = LandingPage::query()->findOrFail($created['page']['id']);

        $content = ['containers' => [['id' => 'c1', 'columns' => [[
            ['id' => 'e1', 'type' => 'text', 'props' => []],
            ['id' => 'e2', 'type' => 'wheel', 'props' => []],
            ['id' => 'e3', 'type' => 'video', 'props' => []],
            ['id' => 'e4', 'type' => 'booking', 'props' => []],
            ['id' => 'e5', 'type' => 'discount', 'props' => []],
        ]]]]];
        $this->callLanding('update', $user, ['content' => $content], $care);
        $types = collect($care->fresh()->content['containers'][0]['columns'][0])->pluck('type')->all();
        $this->assertSame(['text', 'video'], $types);

        $landingList = collect($this->callLanding('index', $user, [])->getData(true)['pages'])->pluck('title')->all();
        $careList = collect($this->callLanding('index', $user, ['kind' => 'care'])->getData(true)['pages'])->pluck('title')->all();
        $this->assertSame(['لیزر'], $landingList);
        $this->assertSame(['مراقبت بوتاکس'], $careList);
        $this->assertNull($this->callLanding('index', $user, ['kind' => 'care'])->getData(true)['quota']['limit']);
    }

    public function test_care_pages_need_the_module_and_their_own_permission(): void
    {
        $this->actAsTenant(['service_landing']);
        $landingOnly = $this->userWith(['landing.view', 'landing.manage', 'care.view']);
        $this->assertForbidden(fn () => $this->callLanding('index', $landingOnly, ['kind' => 'care']));

        $this->actAsTenant(['service_landing', 'care_sms']);
        $noCarePermission = $this->userWith(['landing.view'], 'other@test.local');
        $this->assertForbidden(fn () => $this->callLanding('index', $noCarePermission, ['kind' => 'care']));
    }

    public function test_done_sms_sends_the_care_page_chosen_for_the_service(): void
    {
        $this->actAsTenant(['care_sms']);
        AppSetting::create(['key' => 'sms_templates', 'value' => json_encode([
            ['id' => 'treatment-care', 'category' => 'treatment_care', 'content' => 'care_tpl', 'active' => true],
        ])]);
        $page = LandingPage::create(['title' => 'مراقبت بوتاکس', 'slug' => 'care01', 'kind' => 'care', 'content' => ['containers' => []]]);
        $botox = DB::table('inventories')->insertGetId(['name' => 'بوتاکس', 'care_page_id' => $page->id]);
        DB::table('inventories')->insert(['name' => 'فیلر']);
        $appointment = Appointment::create(['lastname' => 'سارا', 'phone' => '09123456789', 'services' => [
            ['name' => 'بوتاکس', 'inventory_id' => $botox], ['name' => 'فیلر'],
        ]]);

        $sms = new class extends ShsmsService
        {
            public array $sent = [];

            public function __construct() {}

            public function hasCredentials(): bool { return true; }

            public function sendTemplate(string $recipient, string $template, array $params = []): void
            {
                $this->sent[] = compact('recipient', 'template', 'params');
            }
        };
        $request = Request::create('http://demo.localhost:5175/api/sms/completion', 'POST', [
            'types' => ['treatment_care'], 'patient_phone' => '09123456789', 'patient_name' => 'سارا',
            'appointment_id' => $appointment->id, 'reference' => 'ref-1',
        ]);
        $result = (new CompletionSmsController($sms))->send($request)->getData(true)['results']['treatment_care'];

        $this->assertTrue($result['success'], $result['message'] ?? '');
        $this->assertCount(1, $sms->sent);
        $this->assertSame('care_tpl', $sms->sent[0]['template']);
        $this->assertStringEndsWith('/l/care01', $sms->sent[0]['params'][1]);

        // صفحهٔ خاموش پیامک نمی‌شود و پیام روشن برمی‌گردد.
        $page->update(['is_active' => false]);
        $failed = (new CompletionSmsController($sms))->send($request)->getData(true)['results']['treatment_care'];
        $this->assertFalse($failed['success']);
        $this->assertStringContainsString('صفحهٔ مراقبتی', $failed['message']);
    }

    private function callLanding(string $method, User $user, array $input, ?LandingPage $page = null)
    {
        $request = Request::create('/api/landing-pages', $method === 'index' ? 'GET' : 'POST', $input);
        $request->setUserResolver(fn () => $user);
        $controller = app(LandingPageController::class);

        return $page ? $controller->{$method}($request, $page) : $controller->{$method}($request);
    }

    private function assertForbidden(callable $fn): void
    {
        try {
            $fn();
            $this->fail('دسترسی باید رد می‌شد.');
        } catch (HttpResponseException $e) {
            $this->assertSame(403, $e->getResponse()->getStatusCode());
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    private function userWith(array $permissions, string $email = 'admin@test.local'): User
    {
        $user = User::query()->firstOrCreate(['email' => $email], ['name' => 'کاربر', 'password' => 'secret']);
        foreach ($permissions as $name) {
            $user->givePermissionTo(Permission::findOrCreate($name, 'web'));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function actAsTenant(array $modules): void
    {
        $tenant = new Tenant();
        $tenant->setAttribute('id', 'demo');
        $tenant->setAttribute('module_ids', $modules);
        tenancy()->tenant = $tenant;
        tenancy()->initialized = true;
    }
}
