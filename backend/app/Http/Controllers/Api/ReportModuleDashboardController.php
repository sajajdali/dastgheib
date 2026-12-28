<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LandingPage;
use App\Reporting\DynamicReports\JalaliMonthWindow;
use App\Services\ClinicReportService;
use App\Services\LandingStatsService;
use App\Services\StaffTaskService;
use App\Support\CarePages;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** داشبوردهای صفحهٔ گزارشات که به ماژول خریداری‌شده وابسته‌اند؛ ماژول و مجوز در مسیرها بررسی می‌شود. */
class ReportModuleDashboardController extends Controller
{
    /** بیشترین تعداد وظیفه در هر فهرست داشبورد؛ شمارش‌ها همیشه از کل بازه است. */
    private const TASK_LIST_LIMIT = 100;

    public function __construct(private readonly ClinicReportService $reports) {}

    public function tasks(Request $request, StaffTaskService $tasks): JsonResponse
    {
        [$from, $to] = $this->range($request);
        $tasks->runExpiry();

        return response()->json($tasks->rangeReport($from, $to, $request->user(), self::TASK_LIST_LIMIT));
    }

    public function landings(Request $request, LandingStatsService $stats): JsonResponse
    {
        [$from, $to] = $this->range($request);
        // جدول landing_pages بین لندینگ‌ها، مراقبت‌ها و فرم‌ها مشترک است.
        $pages = LandingPage::query()
            ->when(CarePages::supported(), fn ($q) => $q->where('kind', LandingPage::KIND_LANDING))
            ->orderBy('sort_order')->orderByDesc('id')->get(['id', 'title', 'slug', 'is_active']);
        $metrics = $stats->metrics($pages->modelKeys(), $from, $to);

        return response()->json([
            'pages' => $pages->map(fn (LandingPage $page) => [
                'id' => $page->id,
                'title' => $page->title,
                'is_active' => $page->is_active,
                'metrics' => $metrics[$page->id],
            ])->values(),
        ]);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function range(Request $request): array
    {
        $filters = $this->reports->normalizeFilters($request->only(['from', 'to']));
        $jalali = new JalaliMonthWindow();

        return [
            Carbon::parse($jalali->toGregorian($filters['from']))->startOfDay(),
            Carbon::parse($jalali->toGregorian($filters['to']))->endOfDay(),
        ];
    }
}
