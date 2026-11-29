<?php

namespace App\Http\Controllers\Api;

use App\Services\CustomerLevelService;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDynamicReportRequest;
use App\Jobs\GenerateDynamicReport;
use App\Models\DynamicReport;
use App\Models\Patient;
use App\Reporting\DynamicReports\DynamicReportFieldRegistry;
use App\Reporting\DynamicReports\AppointmentStatusRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Http\Controllers\HumanResourceController;
use App\Models\InventoryAddonDefinition;
use App\Models\Doctor;
use App\Models\Staff;
use App\Models\Appointment;
use App\Models\Channel;
use App\Reporting\DynamicReports\ReportServiceSections;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DynamicReportController extends Controller
{
    public function options(AppointmentStatusRegistry $statuses, HumanResourceController $humanResources, ReportServiceSections $sections): JsonResponse
    {
        return response()->json(['sources' => collect(config('dynamic_reports.sources', []))->map(fn ($source, $id) => ['id' => $id, 'label' => $source['label']])->values(), 'appointment_statuses' => $statuses->all(), 'areas' => collect($humanResources->serviceTags())->map(fn ($v) => trim((string) $v))->filter()->unique()->values(), 'extras' => InventoryAddonDefinition::query()->where('active', true)->orderBy('sort_order')->orderBy('name')->pluck('name')->values(), 'doctors' => Doctor::query()->orderBy('name')->get(['name','salary'])->map(fn($r)=>['label'=>$r->name,'meta'=>number_format((float)$r->salary,0,'.','٬')]), 'consultants' => Staff::query()->orderBy('name')->get(['name','salary'])->map(fn($r)=>['label'=>$r->name,'meta'=>number_format((float)$r->salary,0,'.','٬')]),
            // گزینه‌های واقعی همین کلینیک، نه فهرست نمونه.
            'source_options' => Channel::query()->orderBy('name')->pluck('name')
                ->merge(Appointment::query()->whereNotNull('source')->where('source', '<>', '')->distinct()->pluck('source'))
                ->map(fn ($v) => trim((string) $v))->filter()->unique()->values(),
            'sections' => $sections->rootNames(),
            'subsections' => $sections->childNames(),
            'work' => ['انجام شد', 'مشاوره', 'انجام نشد'],
            'customer_levels' => ['نقره‌ای', 'آبی', 'طلایی', 'دردسرساز'],
            'financial_statuses' => ['ضعیف', 'متوسط', 'خوب', 'عالی']]);
    }

    public function store(StoreDynamicReportRequest $request): JsonResponse
    {
        $data = $request->validated();
        $filters = $request->normalizedFilters();

        // بدون «ساخت گزارش جدید» فقط یک گزارش ذخیره‌شدهٔ مجاز اجرا می‌شود: ستون‌ها و منبع از همان قالب
        // می‌آیند و از فیلترها فقط بازهٔ تاریخ و ترتیب پذیرفته می‌شود.
        if (! $request->user()->can('reports.builder.create')) {
            $template = \App\Models\ReportBuilderTemplate::query()->find($request->input('template_id'));
            abort_unless($template && $template->visibleTo($request->user()), 403, 'فقط اجرای گزارش‌های ذخیره‌شدهٔ مجاز برای شما فعال است.');
            $data['columns'] = array_values($template->columns ?? []);
            $filters['values'] = array_map(fn ($value) => is_string($value) ? '' : null, $filters['values'] ?? []);
            $filters['multi'] = array_map(fn () => [], $filters['multi'] ?? []);
            $filters['range'] = ['amount' => ['from' => null, 'to' => null]];
            $filters['birthDate'] = ['from' => null, 'to' => null];
            $filters['scope'] = $template->source;
        }

        $report = DynamicReport::query()->create([
            'user_id' => $request->user()->id,
            'columns' => array_values($data['columns']),
            'filters' => $filters,
            'status' => 'queued',
            'stage' => 'در صف پردازش',
        ]);

        // Report generation must also work on installations where a dedicated
        // queue worker is not running (including the local clinic runtime).
        GenerateDynamicReport::dispatchSync($report->id);

        $report->refresh();

        return response()->json(['report' => $this->statusData($report)], 202);
    }

    public function show(Request $request, DynamicReport $dynamicReport): JsonResponse
    {
        $this->authorizeReport($request, $dynamicReport);
        return response()->json(['report' => $this->statusData($dynamicReport->refresh())]);
    }

    public function rows(Request $request, DynamicReport $dynamicReport, DynamicReportFieldRegistry $fields): JsonResponse
    {
        $this->authorizeReport($request, $dynamicReport);
        abort_unless($dynamicReport->status === 'completed', 409, 'گزارش هنوز آماده نشده است.');
        $perPage = min(100, max(10, (int) $request->integer('per_page', 25)));
        // «قدیمی‌ترین/جدیدترین اول» در گزارش نوبت‌ها یعنی تاریخ نوبت، نه id (id نوبت‌ها به ترتیب تاریخ نیست).
        $direction = data_get($dynamicReport->filters, 'sort') === 'desc' ? 'desc' : 'asc';
        $rowsQuery = $dynamicReport->rows()->select('dynamic_report_rows.*');
        if (data_get($dynamicReport->filters, 'scope', 'appointments') === 'appointments') {
            $rowsQuery->leftJoin('appointments', function ($join) {
                $join->on('appointments.id', '=', 'dynamic_report_rows.source_id')
                    ->where('dynamic_report_rows.source_type', '=', 'appointments');
            })
                ->orderBy('appointments.month', $direction)
                ->orderBy('appointments.day_num', $direction)
                ->orderBy('appointments.time', $direction);
        }
        $rows = $rowsQuery->orderBy('dynamic_report_rows.id', $direction)->paginate($perPage);
        $totals = $this->moneyTotals($dynamicReport);
        $patients = Patient::query()
            ->whereKey($rows->getCollection()->pluck('patient_id')->filter()->unique())
            ->get(['id', 'file_number', 'phone', 'first_name', 'last_name', 'customer_level', 'profile_photo_path', 'profile_thumbnail_path']);
        $patients = app(CustomerLevelService::class)->decorate($patients)->keyBy('id');

        return response()->json([
            'columns' => collect($dynamicReport->columns)->map(fn ($key) => ['key' => $key, 'label' => $fields->label($key)])->values(),
            'data' => $rows->getCollection()->map(function ($row) use ($patients) {
                $payload = $row->payload;
                $patient = $patients->get($row->patient_id);
                if ($patient) {
                    $payload['_patient'] = [
                        'id' => $patient->getKey(),
                        'file_number' => $patient->file_number,
                        'first_name' => $patient->first_name,
                        'last_name' => $patient->last_name,
                        'customer_level' => $patient->customer_level,
                        'profile_photo_url' => $patient->profile_photo_url,
                        'profile_thumbnail_url' => $patient->profile_thumbnail_url,
                        'avatar_url' => $patient->avatar_url,
                    ];
                }
                return $payload;
            })->values(),
            'meta' => [
                'current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(), 'total' => $rows->total(),
                'from' => $rows->firstItem(), 'to' => $rows->lastItem(),
            ],
            'summary' => ['amount_total' => (float) ($totals['amount'] ?? 0), 'totals' => $totals],
        ]);
    }

    public function export(Request $request, DynamicReport $dynamicReport, DynamicReportFieldRegistry $fields): StreamedResponse
    {
        $this->authorizeReport($request, $dynamicReport);
        abort_unless($dynamicReport->status === 'completed', 409, 'گزارش هنوز آماده نشده است.');

        $columns = collect($dynamicReport->columns ?? [])
            ->map(fn ($key) => ['key' => $key, 'label' => $fields->label($key)])
            ->all();

        return response()->streamDownload(function () use ($dynamicReport, $columns): void {
            echo "\xEF\xBB\xBF";
            echo '<html><head><meta charset="utf-8"></head><body><table border="1" dir="rtl"><thead><tr>';
            foreach ($columns as $column) {
                echo '<th>'.htmlspecialchars($column['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</th>';
            }
            echo '</tr></thead><tbody>';

            $dynamicReport->rows()->chunkById(500, function ($rows) use ($columns): void {
                foreach ($rows as $row) {
                    echo '<tr>';
                    foreach ($columns as $column) {
                        $value = data_get($row->payload, $column['key'], '—');
                        echo '<td>'.htmlspecialchars((string) ($value ?? '—'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</td>';
                    }
                    echo '</tr>';
                }
            }, 'id');

            echo '</tbody></table></body></html>';
        }, 'clinic-report.xls', [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** جمع ستون‌های مبلغی روی همهٔ ردیف‌های گزارش، نه فقط صفحهٔ فعلی. */
    private function moneyTotals(DynamicReport $report): array
    {
        $keys = array_values(array_intersect(config('dynamic_reports.money_fields', []), $report->columns ?? []));
        if ($keys === []) return [];

        $totals = array_fill_keys($keys, 0.0);

        foreach ($report->rows()->select(['id', 'payload'])->cursor() as $row) {
            foreach ($keys as $key) {
                $value = data_get($row->payload, $key);
                // قالب قدیمی «درآمد: X · هزینه: Y» اگر هنوز در ردیف ذخیره‌شده باشد، فقط بخش درآمد را جمع می‌زند.
                if ($key === 'income' && is_string($value) && str_contains($value, '·')) {
                    $parts = preg_split('/·/u', $value);
                    $totals['income'] += $this->moneyNumber($parts[0] ?? '');
                    continue;
                }
                $totals[$key] += $this->moneyNumber($value);
            }
        }

        return $totals;
    }

    private function moneyNumber(mixed $value): float
    {
        $text = strtr((string) $value, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']);
        $text = preg_replace('/[^0-9.\-]/', '', $text);

        return is_numeric($text) ? (float) $text : 0.0;
    }

    private function authorizeReport(Request $request, DynamicReport $report): void
    {
        abort_unless((int) $report->user_id === (int) $request->user()->id, 403);
    }

    private function statusData(DynamicReport $report): array
    {
        return $report->only(['id', 'status', 'progress', 'stage', 'total_rows', 'processed_rows', 'error', 'completed_at']);
    }

}
