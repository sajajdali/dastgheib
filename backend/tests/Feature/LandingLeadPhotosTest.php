<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\LandingPageController;
use App\Http\Controllers\Api\PublicLandingController;
use App\Models\AppSetting;
use App\Models\LandingLead;
use App\Models\LandingPage;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LandingLeadPhotosTest extends TestCase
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
            'tenant/2026_12_16_100000_add_photo_paths_to_landing_leads.php',
            '2026_08_07_000002_create_central_module_subscriptions_table.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }

        Schema::create('central_tenant_storage', function (Blueprint $table) {
            $table->string('tenant_id')->primary();
            $table->unsignedBigInteger('base_quota_bytes')->default(2147483648);
            $table->unsignedBigInteger('used_bytes')->default(0);
            $table->json('breakdown')->nullable();
            $table->timestamp('scanned_at')->nullable();
            $table->timestamps();
        });
        Schema::create('central_storage_orders', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('status', 20)->default('pending');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Storage::fake('public');
        $this->actAsTenant('demo');
        AppSetting::create(['key' => 'landing_page_limit', 'value' => '20']);
        DB::table('central_tenant_storage')->insert([
            'tenant_id' => 'demo',
            'base_quota_bytes' => 10 * 1024 * 1024,
            'used_bytes' => 0,
            'scanned_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        tenancy()->tenant = null;
        tenancy()->initialized = false;
        parent::tearDown();
    }

    public function test_new_landing_page_starts_empty(): void
    {
        $user = $this->landingManager();
        $request = Request::create('/api/landing-pages', 'POST', [
            'title' => 'لیزر',
            'content' => ['containers' => [['id' => 'c1', 'columns' => [[]]]]],
        ]);
        $request->setUserResolver(fn () => $user);

        $payload = app(LandingPageController::class)->store($request)->getData(true);

        $this->assertSame([], $payload['page']['content']['containers']);
        $this->assertSame(['containers' => []], LandingPage::query()->first()->content);
    }

    public function test_lead_stores_compressed_photos_up_to_configured_count(): void
    {
        $page = $this->pageWithPhotoForm(2);

        $request = Request::create('/api/public/landing/'.$page->slug.'/lead', 'POST', [
            'name' => 'سارا',
            'phone' => '09121234567',
        ], [], [
            'photos' => [
                UploadedFile::fake()->image('one.jpg', 1800, 1200),
                UploadedFile::fake()->image('two.jpg', 900, 900),
            ],
        ]);

        $response = app(PublicLandingController::class)->lead($request, $page->slug);
        $this->assertSame(200, $response->getStatusCode());

        $lead = LandingLead::query()->first();
        $this->assertCount(2, $lead->storedPhotoPaths());
        foreach ($lead->storedPhotoPaths() as $path) {
            $this->assertTrue(Storage::disk('public')->exists($path));
            $this->assertStringEndsWith('.webp', $path);
        }
        $this->assertGreaterThan(0, (int) DB::table('central_tenant_storage')->where('tenant_id', 'demo')->value('used_bytes'));
    }

    public function test_lead_rejects_more_photos_than_configured(): void
    {
        $page = $this->pageWithPhotoForm(1);
        $request = Request::create('/api/public/landing/'.$page->slug.'/lead', 'POST', [
            'name' => 'سارا',
            'phone' => '09121234567',
        ], [], [
            'photos' => [
                UploadedFile::fake()->image('one.jpg', 200, 200),
                UploadedFile::fake()->image('two.jpg', 200, 200),
            ],
        ]);

        try {
            app(PublicLandingController::class)->lead($request, $page->slug);
            $this->fail('Expected photo count validation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('photos', $exception->errors());
        }
        $this->assertSame(0, LandingLead::query()->count());
    }

    public function test_lead_photos_are_blocked_when_tenant_storage_is_full(): void
    {
        DB::table('central_tenant_storage')->where('tenant_id', 'demo')->update([
            'base_quota_bytes' => 100,
            'used_bytes' => 100,
            'scanned_at' => now(),
        ]);
        $page = $this->pageWithPhotoForm(3);
        $request = Request::create('/api/public/landing/'.$page->slug.'/lead', 'POST', [
            'name' => 'سارا',
            'phone' => '09121234567',
        ], [], [
            'photos' => [UploadedFile::fake()->image('one.jpg', 400, 400)],
        ]);

        try {
            app(PublicLandingController::class)->lead($request, $page->slug);
            $this->fail('Expected storage quota rejection.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('photos', $exception->errors());
        }
        $this->assertSame(0, LandingLead::query()->count());
    }

    public function test_lead_without_photos_still_saves_when_storage_is_full(): void
    {
        DB::table('central_tenant_storage')->where('tenant_id', 'demo')->update([
            'base_quota_bytes' => 100,
            'used_bytes' => 100,
            'scanned_at' => now(),
        ]);
        $page = $this->pageWithPhotoForm(3);
        $request = Request::create('/api/public/landing/'.$page->slug.'/lead', 'POST', [
            'name' => 'سارا',
            'phone' => '09129876543',
        ]);

        $response = app(PublicLandingController::class)->lead($request, $page->slug);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(1, LandingLead::query()->count());
        $this->assertSame([], LandingLead::query()->first()->storedPhotoPaths());
    }

    public function test_landing_builder_upload_respects_tenant_quota(): void
    {
        DB::table('central_tenant_storage')->where('tenant_id', 'demo')->update([
            'base_quota_bytes' => 50,
            'used_bytes' => 50,
            'scanned_at' => now(),
        ]);
        $page = LandingPage::create([
            'title' => 'صفحه',
            'slug' => 'pg01',
            'content' => ['containers' => []],
            'settings' => [],
            'is_active' => true,
        ]);
        $request = Request::create('/api/landing-pages/'.$page->id.'/media', 'POST', ['kind' => 'image'], [], [
            'file' => UploadedFile::fake()->image('cover.jpg', 300, 300),
        ]);
        $manager = $this->landingManager();
        $request->setUserResolver(fn () => $manager);

        try {
            app(LandingPageController::class)->upload($request, $page);
            $this->fail('Expected landing media quota rejection.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('file', $exception->errors());
        }
    }

    private function pageWithPhotoForm(int $max): LandingPage
    {
        return LandingPage::create([
            'title' => 'فرم عکس',
            'slug' => 'form'.$max.substr(uniqid(), -3),
            'is_active' => true,
            'settings' => [],
            'content' => [
                'containers' => [[
                    'id' => 'c1',
                    'columns' => [[[
                        'id' => 'e1',
                        'type' => 'button',
                        'props' => ['action' => 'form', 'askPhoto' => true, 'photoMaxCount' => $max],
                    ]]],
                ]],
            ],
        ]);
    }

    /** کنترلر علاوه بر مسیر، دسترسی لندینگ را خودش هم چک می‌کند (مسیر کاربران «مراقبت‌ها» را هم راه می‌دهد). */
    private function landingManager(): User
    {
        $user = User::query()->firstOrCreate(['email' => 'admin@test.local'], ['name' => 'مدیر', 'password' => 'secret']);
        $user->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('landing.manage', 'web'));
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function actAsTenant(string $id): void
    {
        $tenant = new Tenant();
        $tenant->setAttribute('id', $id);
        $tenant->setAttribute('module_ids', ['service_landing']);
        tenancy()->tenant = $tenant;
        tenancy()->initialized = true;
    }
}
