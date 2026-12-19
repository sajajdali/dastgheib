<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\CampaignController;
use App\Models\Campaign;
use App\Models\CampaignLead;
use App\Models\User;
use App\Services\CampaignLeadSync;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** فهرست سبک کمپین + صفحه‌بندی سرنخ‌ها برای دادهٔ حجیم پیگیری. */
class CampaignLeadsPaginationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('channel_id')->nullable();
            $table->string('starts_on')->nullable();
            $table->string('ends_on')->nullable();
            $table->decimal('budget', 15, 2)->default(0);
            $table->text('note')->nullable();
            $table->boolean('active')->default(true);
            $table->json('ui_payload')->nullable();
            $table->timestamps();
        });
        Schema::create('campaign_leads', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('campaign_id');
            $table->string('local_id', 64);
            $table->string('center_type', 20)->nullable();
            $table->string('source_date', 16)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('closed_reason', 20)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('full_name')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('gender', 20)->nullable();
            $table->string('consultant')->nullable();
            $table->string('source')->nullable();
            $table->string('status', 40)->nullable();
            $table->string('interest', 20)->nullable();
            $table->string('reason')->nullable();
            $table->string('contact_date', 16)->nullable();
            $table->string('contact_time', 16)->nullable();
            $table->string('follow_up_date', 16)->nullable();
            $table->unsignedBigInteger('subsection_id')->nullable();
            $table->string('subsection_name')->nullable();
            $table->boolean('appointment_registered')->default(false);
            $table->boolean('appointment_done')->default(false);
            $table->boolean('meaningful')->default(false);
            $table->json('payload')->nullable();
            $table->timestamps();
            $table->unique(['campaign_id', 'local_id']);
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('campaign_leads');
        Schema::dropIfExists('campaigns');
        Schema::dropIfExists('app_settings');
        parent::tearDown();
    }

    private function request(array $query = [], string $method = 'GET'): Request
    {
        $user = new class extends User {
            public function can($abilities, $arguments = [])
            {
                return $abilities === 'patients.view_phone'
                    || str_starts_with((string) $abilities, 'followups.');
            }

            public function hasAnyRole(...$roles): bool
            {
                return true;
            }
        };
        $user->forceFill(['id' => 1, 'name' => 'مدیر']);
        $request = Request::create('/', $method, $query);
        $request->setUserResolver(fn () => $user);

        return $request;
    }

    private function seedHeavyCampaign(int $rows = 120): Campaign
    {
        $today = now()->toDateString();
        $payloadRows = [];
        for ($i = 1; $i <= $rows; $i++) {
            $payloadRows[] = [
                '_localId' => "row-{$i}",
                'fullName' => "مراجع {$i}",
                'phone' => sprintf('0912%07d', $i),
                'status' => $i % 5 === 0 ? 'پاسخ داد' : '',
                'interest' => $i % 7 === 0 ? 'ok' : '',
                'followUpDate' => $i <= 3 ? $today : ($i <= 6 ? '2020-01-01' : ''),
                'consultant' => 'سارا',
            ];
        }

        $campaign = Campaign::query()->create([
            'name' => 'کمپین سنگین',
            'active' => true,
            'ui_payload' => [
                'title' => 'کمپین سنگین',
                'campaignStatus' => 'active',
                'rows' => $payloadRows,
            ],
        ]);

        app(CampaignLeadSync::class)->replaceAll($campaign, $payloadRows);

        return $campaign;
    }

    public function test_index_omits_rows_and_exposes_lead_stats(): void
    {
        $this->seedHeavyCampaign(80);
        $list = app(CampaignController::class)->index($this->request());
        $campaign = $list->first();

        $this->assertTrue((bool) $campaign->rows_omitted);
        $this->assertArrayNotHasKey('rows', $campaign->ui_payload ?? []);
        $this->assertSame(80, $campaign->lead_stats['total']);
        $this->assertGreaterThan(0, $campaign->lead_stats['today']);
        $this->assertGreaterThan(0, $campaign->lead_stats['missed']);
    }

    public function test_leads_endpoint_paginates_and_filters(): void
    {
        $campaign = $this->seedHeavyCampaign(120);
        $page1 = app(CampaignController::class)
            ->leads($this->request(['page' => 1, 'per_page' => 50]), $campaign)
            ->getData(true);

        $this->assertCount(50, $page1['data']);
        $this->assertSame(120, $page1['meta']['total']);
        $this->assertTrue($page1['meta']['has_more']);
        $this->assertSame('row-1', $page1['data'][0]['_localId']);

        $page3 = app(CampaignController::class)
            ->leads($this->request(['page' => 3, 'per_page' => 50]), $campaign)
            ->getData(true);
        $this->assertCount(20, $page3['data']);
        $this->assertFalse($page3['meta']['has_more']);

        $filtered = app(CampaignController::class)
            ->leads($this->request(['page' => 1, 'per_page' => 50, 'q' => 'مراجع 12']), $campaign)
            ->getData(true);
        $this->assertNotEmpty($filtered['data']);
        $this->assertTrue(collect($filtered['data'])->every(
            fn ($row) => str_contains((string) $row['fullName'], '12') || str_contains((string) $row['phone'], '12')
        ));
    }

    public function test_sync_leads_updates_without_full_history_payload(): void
    {
        $campaign = $this->seedHeavyCampaign(30);
        $request = $this->request([
            'upserts' => [[
                '_localId' => 'row-1',
                'fullName' => 'مراجع ویرایش‌شده',
                'phone' => '09120000001',
                'status' => 'پاسخ داد',
                'consultant' => 'سارا',
            ]],
            'deletes' => ['row-2'],
        ], 'POST');

        $response = app(CampaignController::class)->syncLeads($request, $campaign)->getData(true);
        $this->assertSame(29, $response['lead_stats']['total']);
        $this->assertSame('مراجع ویرایش‌شده', CampaignLead::query()->where('local_id', 'row-1')->value('full_name'));
        $this->assertFalse(CampaignLead::query()->where('local_id', 'row-2')->exists());
    }

    public function test_alerts_endpoint_returns_lean_today_and_missed(): void
    {
        $this->seedHeavyCampaign(10);
        $alerts = app(CampaignController::class)->alerts($this->request())->getData(true);
        $this->assertNotEmpty($alerts['today']);
        $this->assertNotEmpty($alerts['missed']);
        $this->assertArrayHasKey('campaignId', $alerts['today'][0]);
        $this->assertArrayNotHasKey('notes', $alerts['today'][0]);
    }

    public function test_customers_endpoint_paginates_across_campaigns(): void
    {
        $this->seedHeavyCampaign(120);
        $page1 = app(CampaignController::class)
            ->customers($this->request(['page' => 1, 'per_page' => 40]))
            ->getData(true);

        $this->assertCount(40, $page1['data']);
        $this->assertSame(120, $page1['meta']['total']);
        $this->assertTrue($page1['meta']['has_more']);
        $this->assertNotEmpty($page1['data'][0]['campaignTitle'] ?? null);

        $filtered = app(CampaignController::class)
            ->customers($this->request(['page' => 1, 'per_page' => 50, 'q' => 'مراجع 12']))
            ->getData(true);
        $this->assertNotEmpty($filtered['data']);
        $this->assertTrue(collect($filtered['data'])->every(
            fn ($row) => str_contains((string) $row['fullName'], '12') || str_contains((string) $row['phone'], '12')
        ));
    }

    public function test_newly_synced_lead_appears_at_top_of_page_1_and_preserves_batch_order(): void
    {
        $campaign = $this->seedHeavyCampaign(120);

        $req1 = $this->request([
            'upserts' => [[
                '_localId' => 'new-1',
                'fullName' => 'مراجع جدید اول',
                'phone' => '09129990001',
                'consultant' => 'سارا',
            ]],
        ], 'POST');
        app(CampaignController::class)->syncLeads($req1, $campaign);

        $req2 = $this->request([
            'upserts' => [
                [
                    '_localId' => 'new-top',
                    'fullName' => 'مراجع بالاترین',
                    'phone' => '09129990003',
                    'consultant' => 'سارا',
                ],
                [
                    '_localId' => 'new-second',
                    'fullName' => 'مراجع دومی',
                    'phone' => '09129990002',
                    'consultant' => 'سارا',
                ],
            ],
        ], 'POST');
        app(CampaignController::class)->syncLeads($req2, $campaign);

        $page1 = app(CampaignController::class)
            ->leads($this->request(['page' => 1, 'per_page' => 50]), $campaign)
            ->getData(true);

        $this->assertSame('new-top', $page1['data'][0]['_localId']);
        $this->assertSame('new-second', $page1['data'][1]['_localId']);
        $this->assertSame('new-1', $page1['data'][2]['_localId']);
        $this->assertSame('row-1', $page1['data'][3]['_localId']);
    }

    public function test_existing_legacy_ascending_sort_orders_show_newest_first_on_page_1(): void
    {
        $campaign = Campaign::query()->create([
            'name' => 'پیگیری کلی',
            'active' => true,
            'ui_payload' => ['title' => 'پیگیری کلی', 'campaignStatus' => 'active', 'rows' => []],
        ]);

        // شبیه‌سازی دادهٔ موجود پایگاه‌داده (sort_order 0 = قدیمی‌ترین، sort_order 74 = جدیدترین)
        for ($i = 0; $i < 75; $i++) {
            CampaignLead::query()->create([
                'campaign_id' => $campaign->id,
                'local_id' => "legacy-{$i}",
                'sort_order' => $i,
                'full_name' => "مراجع قدیمی {$i}",
                'phone' => sprintf('0913%07d', $i),
                'meaningful' => true,
                'payload' => ['fullName' => "مراجع قدیمی {$i}", 'phone' => sprintf('0913%07d', $i)],
            ]);
        }

        $page1 = app(CampaignController::class)
            ->leads($this->request(['page' => 1, 'per_page' => 50]), $campaign)
            ->getData(true);

        $this->assertSame('legacy-74', $page1['data'][0]['_localId']);
        $this->assertSame('legacy-25', $page1['data'][49]['_localId']);
    }

    public function test_focus_local_id_jumps_to_exact_page_containing_lead(): void
    {
        $campaign = $this->seedHeavyCampaign(120);

        $response = app(CampaignController::class)
            ->leads($this->request(['page' => 1, 'per_page' => 50, 'focus_local_id' => 'row-115']), $campaign)
            ->getData(true);

        $this->assertSame(3, $response['meta']['current_page']);
        $this->assertSame('row-115', $response['meta']['focused_local_id']);
        $this->assertTrue($response['meta']['focused_found']);
        $this->assertTrue(collect($response['data'])->contains(fn ($row) => $row['_localId'] === 'row-115'));
    }

    public function test_sync_leads_three_way_merge_preserves_concurrent_tab_edits(): void
    {
        $campaign = $this->seedHeavyCampaign(5);
        $initialRow = [
            '_localId' => 'row-1',
            'fullName' => 'مراجع 1',
            'phone' => '09120000001',
            'status' => '',
            'interest' => '',
            'followUpDate' => now()->toDateString(),
            'consultant' => 'سارا',
        ];

        // تب الف وضعیت تماس را تغییر می‌دهد
        $tabA = $this->request([
            'upserts' => [array_merge($initialRow, ['status' => 'پاسخ داد'])],
            'base_rows' => [$initialRow],
        ], 'POST');
        app(CampaignController::class)->syncLeads($tabA, $campaign);

        // تب ب با پایهٔ قدیمی فقط مشاور را عوض می‌کند ⇐ تغییر تب الف نباید پاک شود
        $tabB = $this->request([
            'upserts' => [array_merge($initialRow, ['consultant' => 'مریم'])],
            'base_rows' => [$initialRow],
        ], 'POST');
        $mergedResponse = app(CampaignController::class)->syncLeads($tabB, $campaign)->getData(true);

        $this->assertEmpty($mergedResponse['conflicts']);
        $lead = CampaignLead::query()->where('campaign_id', $campaign->id)->where('local_id', 'row-1')->firstOrFail();
        $this->assertSame('پاسخ داد', $lead->status);
        $this->assertSame('مریم', $lead->consultant);

        // تداخل واقعی روی یک فیلد ⇐ گزارش conflicts و حفظ مقدار سرور
        $tabC = $this->request([
            'upserts' => [array_merge($initialRow, ['status' => 'پاسخ نداد'])],
            'base_rows' => [$initialRow],
        ], 'POST');
        $conflictResponse = app(CampaignController::class)->syncLeads($tabC, $campaign)->getData(true);

        $this->assertCount(1, $conflictResponse['conflicts']);
        $this->assertSame('row-1', $conflictResponse['conflicts'][0]['row_id']);
        $this->assertContains('status', $conflictResponse['conflicts'][0]['fields']);
        $this->assertSame('پاسخ داد', CampaignLead::query()->where('local_id', 'row-1')->value('status'));
    }

    /** تداخل کاذب notes وقتی فقط landingSms عوض شده (با یادداشت بدون author روی سرور). */
    public function test_sync_landing_sms_alone_does_not_false_conflict_on_notes(): void
    {
        $campaign = $this->seedHeavyCampaign(3);
        $baseRow = [
            '_localId' => 'row-1',
            'fullName' => 'خاطره یحیایی',
            'phone' => '09120000001',
            'status' => '',
            'interest' => '',
            'followUpDate' => now()->toDateString(),
            'consultant' => 'سارا',
            'description' => 'یادداشت قبلی',
            'notes' => [[
                'id' => 'note-legacy-1',
                'text' => 'یادداشت قبلی',
                'created_at' => '1970-01-01T00:00:00+00:00',
                'updated_at' => '1970-01-01T00:00:00+00:00',
                'author' => null,
            ]],
            'landingSms' => [],
            'landingSmsSent' => [],
        ];

        app(CampaignController::class)->syncLeads($this->request([
            'upserts' => [$baseRow],
            'base_rows' => [[
                '_localId' => 'row-1',
                'fullName' => 'مراجع 1',
                'phone' => '09120000001',
                'status' => '',
                'interest' => '',
                'followUpDate' => now()->toDateString(),
                'consultant' => 'سارا',
            ]],
        ], 'POST'), $campaign);

        // پایهٔ مخفی‌شده مثل hideRows (بدون notes) + upsert فقط با لندینگ
        $hiddenBase = [
            '_localId' => 'row-1',
            'fullName' => 'خاطره یحیایی',
            'phone' => '09120000001',
            'status' => '',
            'interest' => '',
            'followUpDate' => now()->toDateString(),
            'consultant' => 'سارا',
            'description' => '',
            'notes' => [],
            'landingSms' => [],
            'landingSmsSent' => [],
        ];
        $upsert = array_merge($hiddenBase, [
            'description' => 'یادداشت قبلی',
            'notes' => $baseRow['notes'],
            'landingSms' => ['bac4'],
            'landingSmsSent' => ['bac4' => '2026-04-21T12:00:00+00:00'],
        ]);

        $response = app(CampaignController::class)->syncLeads($this->request([
            'upserts' => [$upsert],
            'base_rows' => [$hiddenBase],
        ], 'POST'), $campaign)->getData(true);

        $this->assertSame([], $response['conflicts']);
        $lead = CampaignLead::query()->where('campaign_id', $campaign->id)->where('local_id', 'row-1')->firstOrFail();
        $payload = is_array($lead->payload) ? $lead->payload : [];
        $this->assertSame(['bac4'], $payload['landingSms'] ?? null);
        $this->assertSame('2026-04-21T12:00:00+00:00', $payload['landingSmsSent']['bac4'] ?? null);
    }

    public function test_sync_leads_refuses_blank_row_overwrite_and_skips_empty_placeholders(): void
    {
        $campaign = $this->seedHeavyCampaign(5);

        $request = $this->request([
            'upserts' => [
                [
                    '_localId' => 'row-1',
                    'fullName' => '',
                    'phone' => '',
                    'status' => '',
                    'interest' => '',
                    'followUpDate' => '',
                    'consultant' => '',
                    'description' => '',
                    'notes' => [],
                ],
                [
                    '_localId' => 'empty-placeholder-1',
                    'fullName' => '',
                    'phone' => '',
                    'status' => '',
                    'description' => '',
                ],
            ],
        ], 'POST');

        $response = app(CampaignController::class)->syncLeads($request, $campaign)->getData(true);

        $this->assertSame(5, $response['lead_stats']['total']);
        $this->assertSame('مراجع 1', CampaignLead::query()->where('local_id', 'row-1')->value('full_name'));
        $this->assertFalse(CampaignLead::query()->where('local_id', 'empty-placeholder-1')->exists());
        $this->assertTrue(collect($response['upserted'])->contains(
            fn ($row) => $row['_localId'] === 'row-1' && $row['fullName'] === 'مراجع 1'
        ));
    }

    public function test_lean_campaign_update_preserves_existing_banners_and_rows(): void
    {
        $campaign = $this->seedHeavyCampaign(3);
        $payload = $campaign->ui_payload;
        $payload['banners'] = [['id' => 'b-1', 'name' => 'banner.jpg', 'url' => '/tenant-files/campaign-banners/b.jpg']];
        $campaign->update(['ui_payload' => $payload]);

        $updateReq = $this->request([
            'name' => 'کمپین سنگین ویرایش‌شده',
            'active' => true,
            'ui_payload' => [
                'title' => 'کمپین سنگین ویرایش‌شده',
                'campaignStatus' => 'active',
                'pinned' => true,
            ],
        ], 'PUT');

        app(CampaignController::class)->update($updateReq, $campaign);
        $fresh = $campaign->fresh();

        $this->assertCount(3, $fresh->ui_payload['rows'] ?? []);
        $this->assertCount(1, $fresh->ui_payload['banners'] ?? []);
        $this->assertSame('b-1', $fresh->ui_payload['banners'][0]['id']);
    }

    public function test_four_page_today_alert_jumps_to_page_4_and_page_1_shows_newest_first(): void
    {
        $campaign = Campaign::query()->create([
            'name' => 'پیگیری کلی',
            'active' => true,
            'ui_payload' => [
                'title' => 'پیگیری کلی',
                'isGeneralFollowup' => true,
                'campaignStatus' => 'active',
                'rows' => [],
            ],
        ]);

        $today = now()->toDateString();
        $rows = [];
        for ($i = 0; $i < 180; $i++) {
            $isPage4Target = $i === 10;
            $rows[] = [
                'campaign_id' => $campaign->id,
                'local_id' => "lead-{$i}",
                'sort_order' => $i,
                'full_name' => $isPage4Target ? 'سرنخ صفحه چهار' : "سرنخ {$i}",
                'phone' => sprintf('0912%07d', 2000000 + $i),
                'status' => $isPage4Target ? 'پیگیری' : '',
                'follow_up_date' => $isPage4Target ? $today : null,
                'appointment_registered' => false,
                'meaningful' => true,
                'payload' => json_encode([
                    '_localId' => "lead-{$i}",
                    'fullName' => $isPage4Target ? 'سرنخ صفحه چهار' : "سرنخ {$i}",
                    'phone' => sprintf('0912%07d', 2000000 + $i),
                    'status' => $isPage4Target ? 'پیگیری' : '',
                    'followUpDate' => $isPage4Target ? $today : '',
                    'appointmentRegistered' => false,
                ], JSON_UNESCAPED_UNICODE),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        CampaignLead::query()->insert($rows);

        $controller = app(CampaignController::class);

        // صفحه ۱ باید جدیدترین‌ها (بزرگ‌ترین sort_order) را در صدر نشان دهد
        $page1 = $controller->leads($this->request(['page' => 1, 'per_page' => 50]), $campaign)->getData(true);
        $this->assertSame(1, $page1['meta']['current_page']);
        $this->assertSame(4, $page1['meta']['last_page']);
        $this->assertSame('lead-179', $page1['data'][0]['_localId']);
        $this->assertSame('lead-130', $page1['data'][49]['_localId']);

        // هشدار امروز باید سرنخ صفحه ۴ را برگرداند و focus_local_id دقیقاً روی صفحه ۴ بپرد
        $alerts = $controller->alerts($this->request())->getData(true);
        $alert = collect($alerts['today'])->firstWhere('_localId', 'lead-10');
        $this->assertNotNull($alert);
        $this->assertSame($campaign->id, $alert['campaignId']);

        $focused = $controller->leads(
            $this->request(['page' => 1, 'per_page' => 50, 'focus_local_id' => $alert['_localId']]),
            $campaign
        )->getData(true);

        $this->assertSame(4, $focused['meta']['current_page']);
        $this->assertSame(4, $focused['meta']['last_page']);
        $this->assertTrue($focused['meta']['focused_found']);
        $this->assertSame('lead-10', $focused['meta']['focused_local_id']);
        $this->assertTrue(collect($focused['data'])->contains(fn ($r) => $r['_localId'] === 'lead-10'));
    }
}
