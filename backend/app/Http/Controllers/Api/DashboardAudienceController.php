<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ClinicReportService;
use App\Services\DashboardExcelExport;
use App\Services\ModuleSubscriptionService;
use App\Support\FollowupLeadPhoneVisibility;
use App\Support\PatientPhoneVisibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** فهرست مشتریان هر بخش نمودار و خروجی اکسل داشبوردهای گزارش. */
class DashboardAudienceController extends Controller
{
    public function __construct(private readonly ClinicReportService $reports, private readonly DashboardExcelExport $excel) {}

    public function index(Request $request, string $dashboard): JsonResponse
    {
        $group = $this->group($request, $dashboard);

        return response()->json([
            ...$group,
            'phone_hidden' => ! PatientPhoneVisibility::canView($request),
        ]);
    }

    public function exportGroup(Request $request, string $dashboard): StreamedResponse
    {
        $group = $this->group($request, $dashboard);

        return $this->excel->download(
            [$this->excel->customersSheet($dashboard, [$group], $group['label'])],
            "dashboard-{$dashboard}-customers-".now('Asia/Tehran')->format('Ymd-His')
        );
    }

    public function export(Request $request, string $dashboard): StreamedResponse
    {
        abort_unless(isset(DashboardExcelExport::TITLES[$dashboard]), 404, 'این داشبورد تعریف نشده است.');
        $this->requireModule($dashboard);
        $filters = $this->filters($request);
        $sheets = $this->excel->summary($dashboard, $filters);
        if (! PatientPhoneVisibility::canView($request)) {
            $sheets = array_map(function (array $sheet): array {
                $column = array_search('شماره تماس', $sheet['headers'], true);
                if ($column !== false) {
                    $sheet['rows'] = array_map(fn (array $row) => array_replace($row, [$column => PatientPhoneVisibility::mask((string) $row[$column])]), $sheet['rows']);
                }

                return $sheet;
            }, $sheets);
        }
        if (in_array($dashboard, ClinicReportService::AUDIENCE_DASHBOARDS, true)) {
            $sheets[] = $this->excel->customersSheet($dashboard, $this->visible($request, $dashboard, $this->reports->audience($dashboard, $filters)));
        }

        return $this->excel->download($sheets, "dashboard-{$dashboard}-".now('Asia/Tehran')->format('Ymd-His'));
    }

    private function group(Request $request, string $dashboard): array
    {
        abort_unless(in_array($dashboard, ClinicReportService::AUDIENCE_DASHBOARDS, true), 404, 'این داشبورد فهرست مشتری ندارد.');
        $this->requireModule($dashboard);
        $key = trim((string) $request->validate(['group' => ['required', 'string', 'max:190']])['group']);
        $group = collect($this->reports->audience($dashboard, $this->filters($request)))->firstWhere('key', $key)
            ?? ['key' => $key, 'label' => $key, 'customers' => 0, 'visits' => 0, 'rows' => []];

        return $this->visible($request, $dashboard, [$group])[0];
    }

    private function requireModule(string $dashboard): void
    {
        $module = DashboardExcelExport::MODULES[$dashboard] ?? null;
        abort_if($module && tenant() && ! app(ModuleSubscriptionService::class)->tenantHasModule(tenant(), $module),
            403, 'این ماژول برای کلینیک شما فعال نیست.');
    }

    private function filters(Request $request): array
    {
        return $this->reports->normalizeFilters($request->only(['from', 'to']));
    }

    /** شماره‌ها با همان قواعد بقیهٔ نرم‌افزار: مجوز دیدن شماره، و محدودیت مشاور برای لیدها. */
    private function visible(Request $request, string $dashboard, array $groups): array
    {
        $consultants = $dashboard === 'reasons' ? FollowupLeadPhoneVisibility::visibleConsultants($request) : null;
        $canView = PatientPhoneVisibility::canView($request);

        return array_map(function (array $group) use ($consultants, $canView): array {
            $group['rows'] = $canView
                ? FollowupLeadPhoneVisibility::maskRows($group['rows'], $consultants)
                : array_map(fn (array $row) => [...$row, 'phone' => PatientPhoneVisibility::mask($row['phone'])], $group['rows']);

            return $group;
        }, $groups);
    }
}
