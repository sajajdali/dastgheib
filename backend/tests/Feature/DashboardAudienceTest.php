<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\DashboardAudienceController;
use App\Models\Appointment;
use App\Models\Campaign;
use App\Models\CampaignLead;
use App\Models\User;
use App\Services\ClinicReportService;
use App\Services\DashboardExcelExport;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** فهرست مشتریان هر بخش نمودار با عدد همان بخش یکی است و خروجی اکسل مجوز و پوشش شماره دارد. */
class DashboardAudienceTest extends TestCase
{
    private array $range = ['from' => '1404-08-01', 'to' => '1404-08-30'];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['0001_01_01_000000_create_users_table.php', '2026_06_29_094648_create_permission_tables.php', '2026_06_07_075551_create_app_settings_table.php'] as $file) {
            (require database_path('migrations/tenant/'.$file))->up();
        }
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            foreach (['month', 'lastname', 'phone', 'file_number', 'time', 'description', 'status', 'done', 'amount', 'wallet_applied', 'debt', 'discount', 'source', 'doctor', 'consultant', 'gender'] as $column) $table->string($column)->nullable();
            $table->integer('day_num')->nullable();
            $table->json('services')->nullable();
            $table->json('payment_details')->nullable();
            $table->unsignedBigInteger('campaign_id')->nullable();
            $table->boolean('new_customer')->default(false);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('appointment_financial_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('appointment_id')->nullable();
            $table->unsignedBigInteger('patient_id')->nullable();
            $table->string('type', 30);
            $table->decimal('amount', 15, 2)->default(0);
            $table->timestamp('occurred_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->timestamps();
        });
        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            foreach (['file_number', 'first_name', 'last_name', 'phone', 'gender', 'birth_date', 'customer_level'] as $column) $table->string($column)->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('note')->nullable();
            $table->json('ui_payload')->nullable();
            $table->timestamps();
        });
        Schema::create('campaign_leads', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('campaign_id');
            foreach (['full_name', 'phone', 'consultant', 'reason', 'contact_date', 'center_type', 'local_id'] as $column) $table->string($column)->nullable();
            $table->timestamps();
        });
        \DB::table('patients')->insert(['file_number' => '10', 'first_name' => 'سارا', 'last_name' => 'کریمی', 'phone' => '09120000010']);
        $this->visit('کریمی', null, '10', 'آمد', 'انجام شد', 5);
        $this->visit('کریمی', '09120000010', null, 'آمد', 'انجام شد', 7);
        $this->visit('احمدی', '09120000011', null, 'کنسل شد', null, 8);
        $this->visit('نادری', '09120000012', null, 'پاسخ نداد', null, 9);
        $this->visit('خارج از بازه', '09120000013', null, 'کنسل شد', null, 9, '1404-07');
    }

    private function visit(string $name, ?string $phone, ?string $file, string $status, ?string $done, int $day, string $month = '1404-08'): void
    {
        Appointment::query()->create(['month' => $month, 'day_num' => $day, 'lastname' => $name, 'phone' => $phone, 'file_number' => $file, 'status' => $status, 'done' => $done, 'amount' => 1000]);
    }

    private function reports(): ClinicReportService
    {
        return app(ClinicReportService::class);
    }

    private function audienceGroups(string $dashboard): array
    {
        return collect($this->reports()->audience($dashboard, $this->reports()->normalizeFilters($this->range)))->keyBy('key')->all();
    }

    private function request(array $permissions, array $query = []): Request
    {
        $user = User::query()->forceCreate(['name' => 'کاربر', 'email' => uniqid().'@test.local', 'password' => 'x']);
        foreach ($permissions as $permission) $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        $request = Request::create('/', 'GET', [...$this->range, ...$query]);
        $request->setUserResolver(fn () => $user);

        return $request;
    }

    private function book(callable $response): \PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'xls');
        ob_start();
        $response()->sendContent();
        file_put_contents($path, ob_get_clean());
        $book = IOFactory::load($path);
        unlink($path);

        return $book;
    }

    public function test_cancellation_groups_match_the_report_and_merge_one_customer(): void
    {
        $report = $this->reports()->cancellationRateReport($this->reports()->normalizeFilters($this->range));
        $groups = $this->audienceGroups('cancel');

        $this->assertSame($report['attended'], $groups['attended']['visits']);
        $this->assertSame($report['cancelled'], $groups['cancelled']['visits']);
        // دو نوبت کریمی (یکی با پرونده، یکی با تلفن) یک مشتری‌اند.
        $this->assertSame(1, $groups['attended']['customers']);
        $this->assertSame(2, $groups['cancelled']['customers']);
        $this->assertEqualsCanonicalizing(['احمدی', 'نادری'], array_column($groups['cancelled']['rows'], 'name'));
    }

    public function test_visitor_card_new_old_and_age_groups_count_the_same_people(): void
    {
        foreach ([['501', '09120000501', '1390-01-01'], ['502', '09120000502', '1360-01-01'], ['503', '09120000503', null]] as [$file, $phone, $birth]) {
            \Illuminate\Support\Facades\DB::table('patients')->insert(['file_number' => $file, 'phone' => $phone, 'birth_date' => $birth]);
        }
        $visit = fn (array $data) => Appointment::query()->create(['month' => '1404-09', 'day_num' => 3, 'lastname' => 'مراجع', 'status' => 'آمد', ...$data]);
        $visit(['file_number' => '501', 'done' => 'انجام شد']);
        $visit(['file_number' => '501', 'done' => 'انجام شد']); // نوبت دوم همان نفر
        $visit(['phone' => '09120000501', 'done' => 'انجام شد']); // همان نفر، بدون شمارهٔ پرونده
        $visit(['file_number' => '502', 'done' => 'مشاوره']);
        $visit(['file_number' => '503', 'done' => 'انجام شد']);
        $visit(['done' => 'انجام شد']); // نه پرونده، نه تلفن
        $visit(['file_number' => '504', 'status' => 'کنسل شد']);

        $reports = app(ClinicReportService::class);
        $filters = $reports->normalizeFilters(['from' => '1404-09-01', 'to' => '1404-09-30']);
        $age = $reports->ageStatisticsReport($filters);

        $this->assertSame(4, $age['total']);
        $this->assertSame(['زیر ۳۰' => 1, '۳۰ تا ۴۰' => 0, '۴۰ تا ۵۰' => 1, 'بالای ۵۰' => 0, 'سن نامشخص' => 2], array_column($age['rows'], 'count', 'range'));
        $this->assertSame(4, $reports->customerOverviewPartReport($filters, 'newold')['customers']['total']);
        $this->assertSame(4, array_sum(array_column($reports->audience('age', $filters), 'customers')));
    }

    public function test_missing_phone_is_filled_from_patient_file_and_status_lists_match(): void
    {
        Appointment::query()->where('phone', '09120000010')->delete();
        $groups = $this->audienceGroups('status');

        $this->assertSame('09120000010', $groups['آمد']['rows'][0]['phone']);
        $this->assertSame(['احمدی'], array_column($groups['کنسل شد']['rows'], 'name'));
    }

    public function test_lead_reasons_count_and_list_campaign_leads_only(): void
    {
        $campaign = Campaign::query()->forceCreate(['name' => 'کمپین پاییز']);
        $general = Campaign::query()->forceCreate(['name' => 'عمومی', 'note' => '__system_general_followups__']);
        foreach ([[$campaign, 'الف', '09121111111', 'هزینه', '1404/08/03'], [$campaign, 'ب', '09121111112', 'هزینه', '1404/08/04'], [$campaign, 'ب', '09121111112', 'هزینه', '1404/08/06'],
            [$campaign, 'ج', '09121111113', 'مسیر', '1404/08/05'], [$campaign, 'د', '09121111114', null, '1404/08/05'], [$campaign, 'ه', '09121111115', 'ترس', '1404/07/05'], [$general, 'و', '09121111116', 'ترس', '1404/08/05']] as [$c, $name, $phone, $reason, $date]) {
            \DB::table('campaign_leads')->insert(['campaign_id' => $c->id, 'full_name' => $name, 'phone' => $phone, 'reason' => $reason, 'contact_date' => $date]);
        }
        $report = $this->reports()->leadReasonsReport($this->reports()->normalizeFilters($this->range));
        $counts = array_column($report['rows'], 'count', 'reason');

        $this->assertSame(2, $counts['هزینه']);
        $this->assertSame(1, $counts['مسیر']);
        $this->assertSame(0, $counts['ترس']);
        $this->assertSame(1, $report['without_reason']);
        $this->assertSame(2, $this->audienceGroups('reasons')['هزینه']['customers']);
    }

    public function test_exports_hold_the_right_rows_and_mask_phones_without_permission(): void
    {
        $controller = app(DashboardAudienceController::class);
        $part = $this->book(fn () => $controller->exportGroup($this->request(['patients.view_phone'], ['group' => 'کنسل شد']), 'status'))->getActiveSheet()->toArray();
        $this->assertCount(2, $part);
        $this->assertSame(['کنسل شد', 'احمدی', '09120000011'], array_slice($part[1], 0, 3));

        $full = $this->book(fn () => $controller->export($this->request([]), 'status'));
        $this->assertSame(2, $full->getSheetCount());
        $phones = array_column(array_slice($full->getSheet(1)->toArray(), 1), 2);
        $this->assertCount(3, $phones);
        foreach ($phones as $phone) $this->assertStringContainsString('••••', $phone);
    }

    public function test_every_export_route_requires_the_export_permission(): void
    {
        $routes = collect(Route::getRoutes())->filter(fn ($route) => str_contains($route->uri(), 'reports/dashboards/') && str_ends_with($route->uri(), 'export'));
        $this->assertCount(2, $routes);
        foreach ($routes as $route) {
            $this->assertContains('permission:reports.dashboard.export', $route->gatherMiddleware());
            $this->assertContains('permission:reports.dashboard.view', $route->gatherMiddleware());
        }
        $this->assertStringContainsString('reports.dashboard.export', json_encode(config('roles'), JSON_UNESCAPED_SLASHES));
        foreach (ClinicReportService::AUDIENCE_DASHBOARDS as $dashboard) $this->assertArrayHasKey($dashboard, DashboardExcelExport::TITLES);
    }
}
