<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\FollowupBoardController;
use App\Http\Controllers\ServiceFollowupController;
use App\Models\Appointment;
use App\Models\Campaign;
use App\Models\CampaignLead;
use App\Models\LandingLead;
use App\Models\LandingPage;
use App\Models\LandingWheelSpin;
use App\Models\ServiceFollowup;
use App\Models\User;
use App\Services\CallRecordingService;
use App\Services\CampaignLeadSync;
use App\Support\FollowupCenters;
use App\Support\VoipIntegration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** جدول یکپارچهٔ «مراکز» و «عدم پیگیری»: منبع‌ها، شمارنده‌ها، برگشت تغییر به منبع و دسترسی هر بخش. */
class FollowupCentersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-19 10:00:00');
        foreach ([
            '0001_01_01_000000_create_users_table.php', '2026_06_29_094648_create_permission_tables.php',
            '2026_06_07_075551_create_app_settings_table.php', '2026_08_08_130000_create_activity_logs_table.php',
            '2026_12_07_120000_create_landing_pages_tables.php', '2026_12_16_100000_add_photo_paths_to_landing_leads.php',
            '2026_12_19_100000_add_expires_at_to_landing_wheel_spins.php',
        ] as $file) $this->migration($file)->up();
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->foreignId('channel_id')->nullable();
            $table->string('starts_on')->nullable(); $table->string('ends_on')->nullable();
            $table->decimal('budget', 15, 2)->default(0); $table->text('note')->nullable();
            $table->boolean('active')->default(true); $table->json('ui_payload')->nullable(); $table->timestamps();
        });
        Schema::create('appointments', function (Blueprint $table) {
            $table->id(); $table->unsignedInteger('lock_version')->default(1);
            foreach (['month', 'lastname', 'gender', 'phone', 'file_number', 'time', 'status', 'doctor', 'consultant', 'source', 'done', 'completed_at'] as $column) $table->string($column)->nullable();
            $table->unsignedInteger('day_num')->nullable(); $table->text('description')->nullable();
            $table->json('services')->nullable(); $table->timestamps();
        });
        Schema::create('patients', function (Blueprint $table) {
            $table->id(); foreach (['phone', 'gender', 'source', 'file_number', 'first_name', 'last_name'] as $column) $table->string($column)->nullable(); $table->timestamps(); $table->softDeletes();
        });
        Schema::create('inventories', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->unsignedBigInteger('section_id')->nullable(); $table->unsignedInteger('followup_days')->default(0); $table->timestamps();
        });
        Schema::create('staff', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->unsignedBigInteger('user_id')->nullable(); $table->timestamps();
        });
        $this->migration('2026_08_30_130100_create_service_followups_table.php')->up();
        $this->migration('2026_11_25_090000_create_campaign_leads_table.php')->up();
        foreach (['پذیرش' => ['followups.view'], 'لندینگ' => ['followups.view', 'landing.leads'], 'انبار' => ['inventory.view']] as $role => $permissions) {
            Role::findOrCreate($role, 'web')->givePermissionTo(array_map(fn ($name) => Permission::findOrCreate($name, 'web'), $permissions));
        }
        $this->migration('2026_12_21_100000_add_followup_centers.php')->up();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_migration_grants_the_new_sections_to_existing_roles(): void
    {
        $this->assertTrue(Role::findByName('پذیرش')->hasPermissionTo('followups.centers.booking'));
        $this->assertFalse(Role::findByName('پذیرش')->hasPermissionTo('followups.centers.landing'));
        $this->assertTrue(Role::findByName('لندینگ')->hasPermissionTo('followups.centers.landing'));
        $this->assertFalse(Role::findByName('انبار')->hasPermissionTo('followups.sections.centers'));
    }

    public function test_centers_collects_all_five_sources_today_first_and_overdue_goes_to_missed(): void
    {
        $this->seedSources();
        $centers = $this->index('centers');
        $this->assertSame(['landing', 'general', 'waiting', 'booking'], array_column($centers['data'], 'centerType'));
        $this->assertTrue($centers['data'][0]['centerDue']);
        $this->assertSame(['all' => 4, 'general' => 1, 'waiting' => 1, 'period' => 0, 'booking' => 1, 'landing' => 1], $centers['type_counts']);

        $missed = $this->index('missed');
        $this->assertEqualsCanonicalizing(['campaign', 'period'], array_column($missed['data'], 'centerType'));
        $this->assertSame(['campaigns' => 1, 'centers' => 2, 'missed' => 2], $missed['badges']);
        $campaignRow = collect($missed['data'])->firstWhere('centerType', 'campaign');
        $this->assertStringContainsString('~', $campaignRow['_localId']);
        $this->assertSame('کمپین پاییز', $campaignRow['campaignTitle']);

        // بازخوانی دوباره ردیف تکراری نمی‌سازد و پیگیری کلیِ ذخیره‌شده در کمپین آلوده نمی‌شود.
        $this->assertSame(4, $this->index('centers')['meta']['total']);
        $general = Campaign::query()->where('note', FollowupCenters::GENERAL_MARKER)->first();
        $this->assertSame(1, app(CampaignLeadSync::class)->statsForCampaign($general->id)['total']);

        // فیلتر نوع و «پیگیری امروز»
        $this->assertSame(['waiting'], array_column($this->index('centers', ['type' => 'waiting'])['data'], 'centerType'));
        $this->assertCount(2, $this->index('centers', ['due_today' => 1])['data']);
    }

    public function test_details_of_each_source_are_shown(): void
    {
        $this->seedSources();
        $rows = collect($this->index('centers')['data'])->merge($this->index('missed')['data'])->keyBy('centerType');
        $values = fn (string $type) => collect($rows[$type]['centerDetails'])->pluck('value', 'label')->all();
        $landing = $values('landing');
        $this->assertSame('لندینگ بوتاکس', $landing['لندینگ']);
        $this->assertSame('۲۰٪ تخفیف', $landing['جایزه']);
        $this->assertSame('ABC123', $landing['کد تخفیف']);
        $this->assertSame('برای پیشانی', $landing['توضیحات مشتری']);
        $this->assertCount(2, $rows['landing']['centerPhotos']);
        $this->assertSame('لیزر', $values('waiting')['خدمت درخواستی']);
        $this->assertSame('۱۴۰۵/۱۰/۰۵', $values('waiting')['تاریخ مورد نظر']);
        $this->assertSame('۱۰۰ روز', $values('period')['دوره پیگیری']);
        $this->assertSame('کنسل شد', $values('booking')['دلیل پیگیری']);
    }

    public function test_new_date_moves_row_back_and_updates_the_source(): void
    {
        $this->seedSources();
        $row = collect($this->index('missed')['data'])->firstWhere('centerType', 'period');
        $result = $this->sync('missed', [['followUpDate' => '2026-12-25'] + $row], [$row]);
        $this->assertSame(1, $result['badges']['missed']);
        $this->assertSame('2026-12-25', ServiceFollowup::query()->where('service_name', 'بوتاکس')->first()->due_date->toDateString());
        $this->assertContains('period', array_column($this->index('centers')['data'], 'centerType'));

        // تاریخ کاربر با بازخوانی منبع پاک نمی‌شود.
        $this->assertSame('2026-12-25', CampaignLead::withCenters()->where('center_type', 'period')->value('follow_up_date'));
    }

    public function test_campaign_row_edited_from_missed_returns_to_its_campaign(): void
    {
        $this->seedSources();
        $row = collect($this->index('missed')['data'])->firstWhere('centerType', 'campaign');
        $this->sync('missed', [['followUpDate' => '2026-12-19', 'status' => 'پیگیری'] + $row], [$row]);
        $lead = CampaignLead::query()->where('full_name', 'عقب‌افتاده')->firstOrFail();
        $this->assertSame('2026-12-19', $lead->follow_up_date);
        $this->assertStringNotContainsString('~', $lead->local_id);
        $this->assertArrayNotHasKey('centerType', $lead->payload);
        $this->assertSame(2, $this->counts()['campaigns']);
    }

    public function test_history_follows_the_patient_across_campaigns_and_centers(): void
    {
        $this->seedSources();
        $this->sync('centers', [
            ['_localId' => 'h-1', 'fullName' => 'سابقه‌دار', 'phone' => '09125550001', 'patient_id' => 77, 'followUpDate' => '2026-12-19'],
            ['_localId' => 'h-2', 'fullName' => 'سابقه‌دار', 'phone' => '09125550002', 'patient_id' => '77', 'followUpDate' => '2026-12-20'],
            ['_localId' => 'h-3', 'fullName' => 'سابقه‌دار', 'phone' => '09125550003', 'followUpDate' => '2026-12-20'],
        ]);
        $row = collect($this->index('centers')['data'])->firstWhere('_localId', 'h-1');
        $this->assertSame(2, $row['historyCount']);
        $rows = app(FollowupBoardController::class)->history($this->request(['row_id' => 'h-1']))->getData(true)['rows'];
        $this->assertEqualsCanonicalizing(['h-1', 'h-2'], array_column($rows, 'rowId'));
        $this->assertSame('h-1', collect($rows)->firstWhere('isCurrent', true)['rowId']);
    }

    public function test_manual_row_is_a_general_followup_and_linked_rows_are_only_hidden(): void
    {
        $this->seedSources();
        $this->index('centers');
        $result = $this->sync('centers', [['_localId' => 'new-1', 'fullName' => 'دستی', 'phone' => '09120000009', 'followUpDate' => '2026-12-19']]);
        $this->assertSame('general', $result['upserted'][0]['centerType']);
        $this->assertSame(3, $result['badges']['centers']);

        $waiting = CampaignLead::withCenters()->where('center_type', 'waiting')->first();
        $this->sync('centers', [], [], [$waiting->local_id]);
        $this->assertSame(0, $this->index('centers', ['type' => 'waiting'])['meta']['total']);
        $this->assertNotNull(Appointment::query()->where('status', 'در انتظار وقت')->first());
    }

    public function test_source_finished_elsewhere_leaves_the_table(): void
    {
        $this->seedSources();
        $this->index('centers');
        Appointment::query()->where('status', 'در انتظار وقت')->first()->update(['status' => 'وقت داده شد']);
        LandingLead::query()->update(['status' => 'not_interested']);
        $this->assertSame(['general', 'booking'], array_column($this->index('centers')['data'], 'centerType'));
    }

    public function test_booking_window_note_lands_in_description_of_one_row(): void
    {
        $appointment = Appointment::create(['lastname' => 'نرگس', 'phone' => '09121234567', 'month' => '1405-09', 'day_num' => 28,
            'time' => '11:00', 'status' => 'کنسل شد', 'services' => [['name' => 'لیزر'], ['name' => 'بوتاکس']]]);
        $send = fn (string $date, string $note) => app(ServiceFollowupController::class)->scheduleFromAppointment(
            $this->request(['due_date' => $date, 'reason' => 'کنسل شد', 'note' => $note], 'POST'), $appointment);
        $send('2026-12-19', 'سفر بود، دوباره تماس بگیریم');
        $rows = $this->index('centers')['data'];
        $this->assertCount(1, $rows);
        $this->assertSame('سفر بود، دوباره تماس بگیریم', $rows[0]['description']);
        $this->assertSame('مدیر', $rows[0]['notes'][0]['author']);

        $send('2026-12-22', 'گفت سه‌شنبه');
        $rows = $this->index('centers')['data'];
        $this->assertCount(1, $rows);
        $this->assertCount(2, $rows[0]['notes']);
        $this->assertSame('2026-12-22', $rows[0]['followUpDate']);
    }

    public function test_booking_an_appointment_resolves_the_row_everywhere(): void
    {
        $this->seedSources();
        $row = collect($this->index('missed')['data'])->firstWhere('centerType', 'period');
        app(FollowupBoardController::class)->booked($this->request(['row_id' => $row['_localId'], 'appointment_id' => 77, 'date' => '2026-12-28', 'time' => '12:00'], 'POST'));
        $this->assertSame(1, $this->counts()['missed']);
        $this->assertSame('booked', ServiceFollowup::query()->where('service_name', 'بوتاکس')->first()->status);
        $this->index('centers');
        $this->assertNull(CampaignLead::withCenters()->where('center_type', 'period')->first()->closed_at);
    }

    public function test_permissions_apply_to_rows_counts_export_and_saving(): void
    {
        $this->seedSources();
        $this->index('centers');
        $only = fn (string $name) => ! in_array($name, ['followups.centers.landing', 'followups.centers.period', 'followups.sections.campaigns'], true);
        $centers = $this->index('centers', [], $only);
        $this->assertArrayNotHasKey('landing', $centers['type_counts']);
        $this->assertNotContains('landing', array_column($centers['data'], 'centerType'));
        $this->assertSame(0, $this->index('missed', [], $only)['meta']['total']);
        $this->assertSame(['campaigns' => 0, 'centers' => 1, 'missed' => 0], $this->counts($only));
        $export = $this->index('centers', ['export' => 1, 'type' => 'landing'], $only);
        $this->assertSame([], $export['data']);

        $landing = CampaignLead::withCenters()->where('center_type', 'landing')->first();
        $this->sync('centers', [['_localId' => $landing->local_id, 'fullName' => 'دستکاری']], [], [$landing->local_id], $only);
        $this->assertSame('مشتری لندینگ', $landing->fresh()->full_name ?? CampaignLead::withCenters()->find($landing->id)->full_name);
        $this->assertNull(CampaignLead::withCenters()->find($landing->id)->closed_at);

        $this->expectException(HttpException::class);
        $this->index('centers', [], fn (string $name) => $name !== 'followups.sections.centers');
    }

    public function test_unassigned_rows_are_distributed_in_rotation(): void
    {
        DB::table('staff')->insert([['name' => 'الهام'], ['name' => 'زهره']]);
        DB::table('app_settings')->insert(['key' => 'followup_auto_assign', 'value' => json_encode(['enabled' => false, 'staff_ids' => [1, 2]])]);
        $this->seedSources();
        $this->index('centers');
        $result = app(FollowupBoardController::class)->distribute($this->request([], 'POST'), 'centers')->getData(true);
        $this->assertSame(4, $result['assigned']);
        $this->assertSame(['الهام' => 2, 'زهره' => 2], collect($this->index('centers')['data'])->countBy('consultant')->sortKeys()->all());
    }

    public function test_call_recordings_are_stored_from_events_and_streamed_only_from_the_configured_server(): void
    {
        $service = app(CallRecordingService::class);
        $event = fn (string $id, string $url) => ['event' => 'call.ended', 'callId' => $id, 'occurredAt' => '2026-12-18T10:00:00Z', 'data' => [
            'direction' => 'outbound', 'startedAt' => '2026-12-18T09:58:00Z', 'endedAt' => '2026-12-18T10:00:00Z',
            'operator' => ['name' => 'مریم', 'extension' => '101'], 'recordingUrl' => $url]];
        $service->recordFromEvent($event('c1', 'monitor/c1.wav'), '09121112233');
        $service->recordFromEvent($event('c2', 'http://169.254.169.254/x.wav'), '09121112233');
        $calls = $service->forPhone('9121112233');
        $this->assertCount(2, $calls);
        $this->assertSame(['outbound', 'مریم', '101', 120], [$calls[0]['direction'], $calls[0]['agent'], $calls[0]['extension'], $calls[0]['duration']]);

        VoipIntegration::setRecordingServer('https://pbx.example.test/rec', 'u', 'p');
        Http::fake(['pbx.example.test/*' => Http::response('RIFF', 200, ['Content-Type' => 'text/html'])]);
        $response = $service->stream(1, null);
        $this->assertSame('audio/wav', $response->headers->get('Content-Type'));
        Http::assertSent(fn ($request) => $request->url() === 'https://pbx.example.test/rec/monitor/c1.wav');
        $this->expectException(HttpException::class);
        $service->stream(2, null);
    }

    // ----------

    private function seedSources(): void
    {
        $sync = app(CampaignLeadSync::class);
        $campaign = Campaign::create(['name' => 'کمپین پاییز', 'active' => true, 'ui_payload' => ['title' => 'کمپین پاییز', 'campaignStatus' => 'active']]);
        $sync->replaceAll($campaign, [
            ['_localId' => 'a', 'fullName' => 'امروز', 'phone' => '09120000001', 'followUpDate' => '2026-12-19'],
            ['_localId' => 'b', 'fullName' => 'عقب‌افتاده', 'phone' => '09120000002', 'followUpDate' => '2026-12-15'],
        ]);
        $general = Campaign::create(['name' => 'پیگیری کلی', 'note' => FollowupCenters::GENERAL_MARKER, 'active' => true, 'ui_payload' => ['isGeneralFollowup' => true]]);
        $sync->replaceAll($general, [['_localId' => 'a', 'fullName' => 'کلی', 'phone' => '09120000003', 'followUpDate' => '2026-12-19']]);
        Appointment::create(['lastname' => 'منتظر', 'phone' => '09120000004', 'month' => '1405-10', 'day_num' => 5, 'time' => '16:00', 'status' => 'در انتظار وقت', 'services' => [['name' => 'لیزر']]]);
        $cancelled = Appointment::create(['lastname' => 'کنسلی', 'phone' => '09120000005', 'month' => '1405-09', 'day_num' => 20, 'time' => '10:00', 'status' => 'کنسل شد', 'services' => []]);
        $base = ['patient_phone' => '09120000005', 'patient_name' => 'کنسلی', 'completed_at' => '2026-09-06 10:00:00', 'status' => 'pending'];
        ServiceFollowup::create($base + ['appointment_id' => $cancelled->id, 'service_name' => 'پیگیری نوبت', 'due_date' => '2026-12-30', 'followup_days' => 0, 'action_note' => 'کنسل شد', 'source_key' => 'appointment-manual-followup|'.$cancelled->id.'|x']);
        ServiceFollowup::create(['patient_name' => 'دوره‌ای', 'patient_phone' => '09120000006'] + $base + ['service_name' => 'بوتاکس', 'due_date' => '2026-12-15', 'followup_days' => 100, 'source_key' => 'p1']);
        $page = LandingPage::create(['title' => 'لندینگ بوتاکس', 'slug' => 'btx', 'is_active' => true, 'content' => []]);
        LandingLead::create(['landing_page_id' => $page->id, 'source' => 'form', 'name' => 'مشتری لندینگ', 'phone' => '09120000007', 'status' => 'new', 'message' => 'برای پیشانی', 'photo_paths' => ['a.webp', 'b.webp']]);
        LandingWheelSpin::create(['landing_page_id' => $page->id, 'element_id' => 'w', 'name' => 'مشتری لندینگ', 'phone' => '09120000007', 'prize' => '۲۰٪ تخفیف', 'code' => 'ABC123']);
    }

    private function index(string $view, array $query = [], ?callable $can = null): array
    {
        return app()->make(FollowupBoardController::class)->index($this->request($query, 'GET', $can), $view)->getData(true);
    }

    private function sync(string $view, array $upserts, array $base = [], array $deletes = [], ?callable $can = null): array
    {
        return app()->make(FollowupBoardController::class)->sync($this->request(['upserts' => $upserts, 'base_rows' => $base, 'deletes' => $deletes], 'POST', $can), $view)->getData(true);
    }

    private function counts(?callable $can = null): array
    {
        return app()->make(FollowupBoardController::class)->counts($this->request([], 'GET', $can))->getData(true)['badges'];
    }

    private function request(array $data, string $method = 'GET', ?callable $can = null): Request
    {
        $user = new class extends User {
            public $check;
            public function can($abilities, $arguments = []) { return ($this->check)((string) $abilities); }
            public function hasAnyRole(...$roles): bool { return true; }
        };
        $user->check = $can ?? fn () => true;
        $user->forceFill(['id' => 1, 'name' => 'مدیر']);
        DB::table('users')->insertOrIgnore(['id' => 1, 'name' => 'مدیر', 'email' => 'm@example.test', 'password' => 'x']);
        $request = Request::create('/', $method, $data);
        app()->instance('request', $request);
        $request->setUserResolver(fn () => $user);

        return $request;
    }

    private function migration(string $file)
    {
        return require database_path('migrations/tenant/'.$file);
    }
}
