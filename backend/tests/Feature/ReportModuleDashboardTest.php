<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\LandingPageController;
use App\Http\Controllers\Api\ReportModuleDashboardController;
use App\Models\LandingEvent;
use App\Models\LandingLead;
use App\Models\LandingPage;
use App\Models\Staff;
use App\Models\StaffTask;
use App\Models\StaffTaskStatus;
use App\Models\Tenant;
use App\Models\User;
use App\Services\LandingStatsService;
use App\Services\StaffTaskService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class ReportModuleDashboardTest extends TestCase
{
    // دی ۱۴۰۵
    private const RANGE = ['from' => '1405/10/01', 'to' => '1405/10/30'];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (glob(database_path('migrations/tenant/*.php')) as $file) {
            if (preg_match('/(create_users_table|create_permission_tables|create_app_settings_table|create_staff_table|create_landing_pages_tables|create_staff_tasks_tables|add_care_pages_module|create_activity_logs_table)\.php$/', $file)) {
                (require $file)->up();
            }
        }
        Carbon::setTestNow(Carbon::parse('2026-12-28 12:00:00', 'Asia/Tehran'));
        Gate::before(fn () => true);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_routes_need_the_module_and_the_section_permission(): void
    {
        foreach (['tasks' => ['staff_tasks', 'staff_tasks.report'], 'landings' => ['service_landing', 'landing.report']] as $path => [$module, $permission]) {
            $route = Route::getRoutes()->match(Request::create("/api/reports/modules/{$path}"));
            $middleware = $route->gatherMiddleware();
            $this->assertContains("tenant.module:{$module}", $middleware);
            $this->assertContains("permission:{$permission}", $middleware);
            $this->assertContains('permission:reports.dashboard.view', $middleware);
        }
    }

    public function test_landings_are_compared_with_the_same_numbers_as_each_page_report(): void
    {
        $first = $this->page('الف');
        $second = $this->page('ب');
        $this->page('مراقبت', 'care');
        $this->events($first, ['view' => ['a', 'a', 'b'], 'call_click' => ['a']]);
        $this->events($second, ['view' => ['a']]);
        $this->events($first, ['view' => ['z']], '2026-11-01 10:00:00'); // بیرون از بازه
        foreach (['0912', '0912'] as $phone) {
            LandingLead::create(['landing_page_id' => $first->id, 'name' => 'س', 'phone' => $phone]);
        }

        $pages = collect($this->call_('landings')['pages'])->keyBy('title');

        $this->assertEqualsCanonicalizing(['الف', 'ب'], $pages->keys()->all());
        $metrics = $pages['الف']['metrics'];
        $this->assertSame([3, 2, 2, 1], [$metrics['views'], $metrics['visitors'], $metrics['leads'], $metrics['call_clicks']]);
        $this->assertEquals(50, $metrics['conversion']);
        $this->assertSame(1, $pages['ب']['metrics']['views']);

        $request = Request::create('/', 'GET', ['days' => 5]);
        $request->setUserResolver(fn () => $this->user());
        $this->assertEquals($metrics, app(LandingPageController::class)->stats($request, $first)->getData(true)['metrics']);
        $this->assertSame([], app(LandingStatsService::class)->metrics([], now()));
    }

    public function test_tasks_follow_the_report_range_and_match_the_task_module_report(): void
    {
        $staff = Staff::create(['name' => 'مریم']);
        $done = StaffTaskStatus::query()->where('effect', 'plus')->first()
            ?? StaffTaskStatus::create(['title' => 'انجام شد', 'color' => 0, 'effect' => 'plus']);
        foreach ([['2026-12-25', $done->id], ['2026-12-26', null], ['2026-10-01', $done->id]] as [$date, $status]) {
            $task = StaffTask::create(['title' => "وظیفه {$date}", 'task_date' => $date, 'status_id' => $status, 'priority' => 'normal']);
            $task->assignees()->sync([$staff->id]);
        }

        $report = $this->call_('tasks');

        $this->assertSame([2, 1], [$report['summary']['all'], $report['summary']['done']]);
        $this->assertCount(2, $report['tasks']);
        $this->assertSame('مریم', $report['best_performer']['staff']['name']);
        $module = json_decode(json_encode(app(StaffTaskService::class)->report('monthly', now(), $this->user())), true);
        foreach (['summary', 'status_chart', 'per_staff'] as $part) {
            $this->assertEquals($module[$part], $report[$part]);
        }
        $this->assertCount(1, app(StaffTaskService::class)->rangeReport(Carbon::parse('2026-12-22'), Carbon::parse('2027-01-20'), null, 1)['tasks']);
    }

    private function call_(string $action): array
    {
        $request = Request::create('/', 'GET', self::RANGE);
        $request->setUserResolver(fn () => $this->user());

        return app()->call([app(ReportModuleDashboardController::class), $action], ['request' => $request])->getData(true);
    }

    private function user(): User
    {
        return User::query()->first() ?? User::forceCreate(['name' => 'مدیر', 'email' => 'a@example.test', 'password' => 'x']);
    }

    private function page(string $title, string $kind = 'landing'): LandingPage
    {
        return LandingPage::create(['title' => $title, 'slug' => LandingPage::generateSlug(), 'kind' => $kind, 'content' => [], 'settings' => [], 'is_active' => true]);
    }

    /** @param array<string, array<int, string>> $events */
    private function events(LandingPage $page, array $events, string $at = '2026-12-27 10:00:00'): void
    {
        foreach ($events as $type => $visitors) {
            foreach ($visitors as $visitor) {
                LandingEvent::create(['landing_page_id' => $page->id, 'type' => $type, 'visitor' => $visitor, 'created_at' => $at]);
            }
        }
    }
}
