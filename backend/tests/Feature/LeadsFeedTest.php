<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\LeadsFeedController;
use App\Models\Appointment;
use App\Models\Campaign;
use App\Models\CampaignLead;
use App\Models\Patient;
use App\Models\SatisfactionResponse;
use App\Models\User;
use App\Services\CampaignLeadSync;
use App\Support\FollowupCenters;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** صفحهٔ «سرنخ‌ها»: سرنخ اشتباهی نیاید، نشانی باز شدن هر مورد کامل باشد و پاسخ رضایت‌مندی خبر داده شود. */
class LeadsFeedTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-19 10:00:00');
        foreach (['0001_01_01_000000_create_users_table.php', '2026_06_29_094648_create_permission_tables.php', '2026_06_07_075551_create_app_settings_table.php'] as $file) {
            (require database_path('migrations/tenant/'.$file))->up();
        }
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->foreignId('channel_id')->nullable();
            $table->string('starts_on')->nullable(); $table->string('ends_on')->nullable();
            $table->decimal('budget', 15, 2)->default(0); $table->text('note')->nullable();
            $table->boolean('active')->default(true); $table->json('ui_payload')->nullable(); $table->timestamps();
        });
        Schema::create('appointments', function (Blueprint $table) {
            $table->id(); foreach (['lastname', 'gender', 'phone', 'file_number', 'consultant'] as $column) $table->string($column)->nullable(); $table->timestamps();
        });
        Schema::create('patients', function (Blueprint $table) {
            $table->id(); foreach (['phone', 'gender', 'file_number', 'first_name', 'last_name'] as $column) $table->string($column)->nullable(); $table->timestamps(); $table->softDeletes();
        });
        Schema::create('staff', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->unsignedBigInteger('user_id')->nullable(); $table->timestamps();
        });
        Schema::create('tickets', function (Blueprint $table) {
            $table->id(); foreach (['subject', 'date', 'status', 'owner'] as $column) $table->string($column)->nullable(); $table->json('owners')->nullable(); $table->timestamps();
        });
        Schema::create('inventories', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->integer('stock')->default(0); $table->integer('min_stock')->default(0);
            $table->boolean('track_stock')->default(false); $table->boolean('active')->nullable(); $table->timestamps();
        });
        Schema::create('satisfaction_responses', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('patient_id')->nullable(); $table->unsignedBigInteger('appointment_id')->nullable(); $table->date('answered_on')->nullable(); $table->timestamps();
        });
        Schema::create('satisfaction_answers', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('satisfaction_response_id'); $table->unsignedTinyInteger('score')->nullable(); $table->timestamps();
        });
        Schema::create('patient_followups', function (Blueprint $table) { $table->id(); });
        foreach (['2026_08_30_130100_create_service_followups_table.php', '2026_08_08_130000_create_activity_logs_table.php',
            '2026_11_25_090000_create_campaign_leads_table.php', '2026_12_07_120000_create_landing_pages_tables.php', '2026_12_21_100000_add_followup_centers.php'] as $file) {
            (require database_path('migrations/tenant/'.$file))->up();
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_answered_or_closed_followups_are_not_leads_and_rows_can_be_opened(): void
    {
        $campaign = Campaign::query()->create(['name' => 'پاییز', 'active' => true]);
        $general = Campaign::query()->create(['name' => 'کلی', 'active' => true, 'note' => FollowupCenters::GENERAL_MARKER]);
        $this->lead($campaign, 'a', 'پاسخ نداد');
        $this->lead($campaign, 'b', 'پاسخ داد');
        $this->lead($campaign, 'c', 'اشتباه');
        $this->lead($campaign, 'd', null, now());
        $this->lead($general, 'e', null);

        $missed = collect($this->feed()['followups']['missed'])->keyBy('_localId');

        $this->assertEqualsCanonicalizing(['a', 'e'], $missed->keys()->all());
        $this->assertSame($campaign->id, $missed['a']['campaignId']);
        $this->assertFalse($missed['a']['general']);
        $this->assertTrue($missed['e']['general']);
    }

    public function test_satisfaction_answers_are_announced_with_name_title_and_file(): void
    {
        $patient = Patient::withoutEvents(fn () => Patient::query()->create(['first_name' => 'سارا', 'last_name' => 'نمونه', 'gender' => 'خانم', 'file_number' => '12', 'phone' => '09120000001']));
        $appointment = Appointment::query()->forceCreate(['lastname' => 'رضا نمونه', 'gender' => 'مرد', 'phone' => '09120000009', 'consultant' => 'دیگری']);
        $first = SatisfactionResponse::query()->create(['patient_id' => $patient->id, 'answered_on' => '2026-12-19']);
        DB::table('satisfaction_answers')->insert([['satisfaction_response_id' => $first->id, 'score' => 5], ['satisfaction_response_id' => $first->id, 'score' => 4]]);
        SatisfactionResponse::query()->create(['appointment_id' => $appointment->id, 'answered_on' => '2026-12-19']);
        SatisfactionResponse::query()->forceCreate(['patient_id' => $patient->id, 'answered_on' => '2026-11-01', 'created_at' => '2026-11-01 10:00:00']);

        $rows = $this->feed()['satisfaction'];

        $this->assertCount(2, $rows);
        $this->assertSame(['رضا نمونه', 'آقای', null], [$rows[0]['name'], $rows[0]['title'], $rows[0]['patient_id']]);
        $this->assertSame(['سارا نمونه', 'خانم', $patient->id, 4.5], [$rows[1]['name'], $rows[1]['title'], $rows[1]['patient_id'], $rows[1]['average']]);
        $this->assertArrayNotHasKey('phone', $rows[1]);

        // بدون مجوز (یا ماژول) رضایت‌مندی چیزی دیده نمی‌شود؛ دامنهٔ «فقط خودم» هم پاسخ مشاور دیگر را نمی‌بیند.
        $this->assertSame([], $this->feed(['leads.view', 'leads.view_all'])['satisfaction']);
        $this->assertSame([], $this->feed(['leads.view', 'patients.profile.satisfaction'])['satisfaction']);
    }

    public function test_only_tracked_stock_is_reported_and_open_buttons_follow_permissions(): void
    {
        DB::table('inventories')->insert([
            ['name' => 'تمام‌شده', 'stock' => 0, 'min_stock' => 2, 'track_stock' => true],
            ['name' => 'خدمت بدون انبار', 'stock' => 0, 'min_stock' => 0, 'track_stock' => false],
        ]);
        $feed = $this->feed(['leads.view', 'leads.view_all', 'inventory.view', 'inventory.stock.view']);

        $this->assertSame(['تمام‌شده'], array_column($feed['inventory'], 'name'));
        $this->assertTrue($feed['can_open']['inventory']);
        $this->assertFalse($feed['can_open']['ticket']);
    }

    private function lead(Campaign $campaign, string $localId, ?string $status, $closedAt = null): void
    {
        (new CampaignLead)->forceFill(['campaign_id' => $campaign->id, 'local_id' => $localId, 'full_name' => $localId, 'phone' => '09121111111',
            'follow_up_date' => '2026-12-10', 'status' => $status, 'closed_at' => $closedAt, 'appointment_registered' => false, 'meaningful' => true])->save();
    }

    private function feed(array $permissions = ['leads.view', 'leads.view_all', 'followups.view', 'patients.profile.satisfaction']): array
    {
        $user = User::factory()->create();
        $user->givePermissionTo(array_map(fn ($name) => Permission::findOrCreate($name, 'web'), $permissions));
        $request = Request::create('/api/leads/feed');
        $request->setUserResolver(fn () => $user);
        $this->actingAs($user);

        return json_decode(app(LeadsFeedController::class)($request, app(CampaignLeadSync::class))->getContent(), true);
    }
}
