<?php

namespace App\Services;

use App\Models\Patient;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** خروجی اکسل داشبوردهای گزارش: جدول خود داشبورد و، اگر داشته باشد، فهرست مشتریان همهٔ گروه‌ها. */
class DashboardExcelExport
{
    public const TITLES = [
        'sales' => 'تایم‌لاین فروش', 'ctype' => 'دسته‌بندی مشتریان', 'loyal' => 'مشتریان وفادار', 'cancel' => 'نرخ کنسلی',
        'bills' => 'سایر هزینه‌ها', 'staffinc' => 'درآمد پرسنل', 'qc' => 'رضایت‌مندی', 'cac' => 'هزینه جذب مشتری',
        'adch' => 'کانال‌های تبلیغاتی', 'campperf' => 'بازدهی کمپین‌ها', 'reasons' => 'علت‌های لیدها', 'docs' => 'پزشکان',
        'photo' => 'آنالیز عکس‌ها', 'city' => 'آمار شهرها', 'age' => 'آمار سنی', 'topsvc' => 'خدمات', 'sect' => 'بخش‌ها',
        'staffapt' => 'وقت‌دهی پرسنل', 'cap' => 'گنجایش مجموعه', 'gender' => 'ترکیب جنسیتی', 'newold' => 'مشتریان جدید و قدیم',
        'status' => 'وضعیت مشتری‌ها', 'workdone' => 'وضعیت انجام کار', 'topcust' => 'برترین مشتریان',
    ];

    /** داشبوردی که بدون ماژول فعال کلینیک وجود ندارد؛ هماهنگ با MODULE_DASHBOARDS در NativeStaticReports.vue. */
    public const MODULES = [
        'ctype' => 'customer_segmentation', 'qc' => 'satisfaction', 'photo' => 'gallery',
        'campperf' => 'followups', 'cac' => 'followups', 'reasons' => 'followups',
    ];

    public function __construct(private readonly ClinicReportService $reports) {}

    /** @return list<array{title:string,headers:list<string>,rows:list<list<mixed>>}> */
    public function summary(string $dashboard, array $filters): array
    {
        $r = $this->reports;
        $table = fn (iterable $rows, array $columns, ?string $title = null) => [
            'title' => $title ?? self::TITLES[$dashboard],
            'headers' => array_values($columns),
            'rows' => collect($rows)->map(fn ($row) => array_map(fn ($key) => data_get($row, $key), array_keys($columns)))->values()->all(),
        ];
        $count = ['name' => 'گروه', 'count' => 'تعداد'];

        return match ($dashboard) {
            'sales' => [$table($r->dashboard($filters)['sales_timeline'], ['date' => 'تاریخ', 'revenue' => 'درآمد (تومان)', 'profit' => 'سود خالص (تومان)'])],
            'ctype' => [$table($r->customerSegmentsReport($filters), ['label' => 'دسته', 'count' => 'تعداد مشتری', 'revenue' => 'درآمد (تومان)'])],
            'loyal' => [$table($r->loyaltyReport($filters), ['months' => 'دوره (ماه)', 'from' => 'از', 'to' => 'تا', 'total' => 'کل مشتریان', 'returned' => 'برگشتند', 'churned' => 'ریزش', 'return_rate' => 'نرخ بازگشت ٪'])],
            'cancel' => [$table([$r->cancellationRateReport($filters)], ['attended' => 'آمدند', 'cancelled_only' => 'کنسل شد', 'no_answer' => 'پاسخ نداد', 'cancelled' => 'جمع کنسلی', 'eligible' => 'کل نوبت‌ها', 'rate' => 'نرخ کنسلی ٪'])],
            'bills' => [$table($r->expensesReport($filters)['items'], ['occurred_on' => 'تاریخ', 'title' => 'عنوان', 'category' => 'دسته‌بندی', 'amount' => 'مبلغ (تومان)', 'party' => 'طرف حساب', 'invoice_number' => 'شماره فاکتور', 'note' => 'توضیح'])],
            'staffinc' => [$table($r->staffIncomeReport($filters)['staff'], ['name' => 'پرسنل', 'sales' => 'فروش (تومان)', 'income' => 'پورسانت (تومان)', 'salary' => 'حقوق (تومان)', 'sales_bonus' => 'پاداش پله (تومان)', 'total_payable' => 'جمع پرداختی (تومان)'])],
            'qc' => [
                $table($r->satisfactionReport($filters)['questions'], ['question' => 'سؤال', 'total' => 'تعداد پاسخ', 'average' => 'میانگین از ۵', 'percentage' => 'درصد'], 'رضایت‌مندی'),
                $table($r->satisfactionParticipants($filters)['rows'], ['patient' => 'نام', 'phone' => 'شماره تماس', 'file_number' => 'شماره پرونده', 'answered_on' => 'تاریخ پاسخ', 'average_score' => 'میانگین', 'percentage' => 'درصد'], 'شرکت‌کننده‌ها'),
            ],
            'cac' => [$table($r->customerAcquisitionReport($filters)['campaigns'], ['name' => 'کمپین', 'advertising_cost' => 'هزینه (تومان)', 'leads' => 'لید', 'appointments' => 'وقت داده شد', 'acquisition_rate' => 'نرخ جذب ٪', 'cost_per_appointment' => 'هزینه هر مشتری (تومان)'])],
            'adch' => [$table($r->advertisingChannelsReport($filters)['channels'], ['name' => 'کانال', 'completed' => 'مراجعین', 'cost' => 'هزینه (تومان)', 'revenue' => 'درآمد (تومان)', 'ratio' => 'بازگشت (برابر)'])],
            'campperf' => [$table($r->campaignPerformanceReport($filters)['campaigns'], ['name' => 'کمپین', 'leads' => 'لید', 'appointments' => 'وقت داده شد', 'performance_rate' => 'بازدهی ٪'])],
            'reasons' => [$this->reasons($table, $r->leadReasonsReport($filters))],
            'docs' => [$table($r->doctorPerformanceReport($filters)['doctors'], ['name' => 'پزشک', 'revenue' => 'آورده (تومان)', 'commission' => 'پورسانت (تومان)', 'salary' => 'حقوق ثابت (تومان)', 'payment_total' => 'جمع پرداختی (تومان)', 'consultations' => 'مشاوره', 'converted' => 'انجام کار', 'conversion_rate' => 'نرخ تبدیل ٪'])],
            'photo' => [$table($r->photoQualityReport($filters)['photo_quality'], ['tag' => 'ناحیه', 'total' => 'کل عکس', 'qualified' => 'برترین', 'percent' => 'درصد'])],
            'city' => [$table($r->cityStatisticsReport($filters)['rows'], ['city' => 'شهر', 'count' => 'تعداد مراجعه', 'payment' => 'درآمد (تومان)'])],
            'age' => [$table($r->ageStatisticsReport($filters)['rows'], ['range' => 'بازه سنی', 'count' => 'تعداد مشتری', 'payment' => 'پرداختی (تومان)', 'top_service' => 'خدمت پرتکرار'])],
            'topsvc' => [$table($r->topServicesReport($filters)['rows'], ['name' => 'خدمت', 'count' => 'تعداد', 'revenue' => 'درآمد (تومان)', 'material_cost' => 'مواد (تومان)', 'commission' => 'پورسانت (تومان)', 'profit' => 'سود (تومان)', 'unpaid' => 'دریافت‌نشده (تومان)'])],
            'sect' => [$table($r->topServicesReport($filters)['sections'] ?? [], ['name' => 'بخش', 'revenue' => 'درآمد (تومان)', 'material_cost' => 'مواد (تومان)', 'commission' => 'پورسانت (تومان)', 'profit' => 'سود (تومان)', 'unpaid' => 'دریافت‌نشده (تومان)'])],
            'staffapt' => [$table($r->staffAppointmentReport($filters)['staff'], ['name' => 'پرسنل', 'appointments' => 'نوبت', 'completed' => 'انجام شد', 'conversion_rate' => 'نرخ تبدیل ٪', 'revenue' => 'درآمد (تومان)', 'commission' => 'پورسانت (تومان)', 'salary' => 'حقوق (تومان)', 'payment_total' => 'جمع پرداختی (تومان)'])],
            'cap' => [$table([$r->customerOverviewPartReport($filters, 'capacity')['capacity']], ['revenue' => 'درآمد بازه (تومان)', 'limit' => 'گنجایش ماهانه (تومان)', 'percent' => 'درصد تکمیل'])],
            'gender' => [$table($this->pairs($r->customerOverviewPartReport($filters, 'gender')['gender'], ['female' => 'خانم', 'male' => 'آقا', 'unknown' => 'ثبت‌نشده']), $count)],
            'newold' => [$table($this->pairs($r->customerOverviewPartReport($filters, 'newold')['customers'], ['new' => 'جدید', 'old' => 'قدیمی']), $count)],
            'status' => [$table($r->customerOverviewPartReport($filters, 'status')['statuses'], $count)],
            'workdone' => [$table($r->customerOverviewPartReport($filters, 'workdone')['work_statuses'], $count)],
            'topcust' => [$this->topCustomers($table, $r->customerOverviewPartReport($filters, 'topcust')['top_customers'])],
            default => abort(404, 'این داشبورد تعریف نشده است.'),
        };
    }

    /** @param  list<array>  $groups */
    public function customersSheet(string $dashboard, array $groups, string $title = 'فهرست مشتریان'): array
    {
        $isLead = $dashboard === 'reasons';
        $headers = $isLead
            ? ['گروه', 'نام', 'شماره تماس', 'کمپین', 'مشاور', 'تاریخ تماس']
            : ['گروه', 'نام', 'شماره تماس', 'شماره پرونده', 'تعداد نوبت', 'مبلغ پرداختی (تومان)', 'آخرین نوبت'];
        $rows = [];
        foreach ($groups as $group) {
            foreach ($group['rows'] as $row) {
                $rows[] = $isLead
                    ? [$group['label'], $row['name'], $row['phone'], $row['campaign'], $row['consultant'], $row['last_date']]
                    : [$group['label'], $row['name'], $row['phone'], $row['file_number'], $row['visits'], $row['paid'], $row['last_date']];
            }
        }

        return ['title' => $title, 'headers' => $headers, 'rows' => $rows];
    }

    public function download(array $sheets, string $name): StreamedResponse
    {
        $book = new Spreadsheet;
        $book->removeSheetByIndex(0);
        foreach ($sheets as $index => $data) {
            $sheet = $book->createSheet();
            $sheet->setTitle(mb_substr(preg_replace('/[\\\\\/?*:\[\]]+/u', ' ', $data['title']), 0, 28).($index ? ' '.($index + 1) : ''));
            $sheet->setRightToLeft(true);
            foreach ([$data['headers'], ...$data['rows']] as $r => $row) {
                foreach (array_values($row) as $c => $value) {
                    if ($value === null || $value === '') continue;
                    // متن همیشه صریح نوشته می‌شود تا صفر اول شماره بماند و هیچ نامی فرمول اجرا نکند.
                    $sheet->getCell([$c + 1, $r + 1])->setValueExplicit($value, is_int($value) || is_float($value) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
                }
            }
            foreach ($data['headers'] as $c => $header) {
                $longest = collect($data['rows'])->take(300)->max(fn ($row) => mb_strlen((string) (array_values($row)[$c] ?? ''))) ?? 0;
                $sheet->getColumnDimensionByColumn($c + 1)->setWidth(min(45, max(mb_strlen($header), $longest) + 4));
                if (str_contains($header, 'تومان')) {
                    $sheet->getStyle([$c + 1, 2, $c + 1, max(2, count($data['rows']) + 1)])->getNumberFormat()->setFormatCode('#,##0');
                }
            }
            $sheet->getStyle([1, 1, count($data['headers']), 1])->getFont()->setBold(true);
            $sheet->freezePane('A2');
        }
        $book->setActiveSheetIndex(0);

        return response()->streamDownload(function () use ($book): void {
            (new Xlsx($book))->save('php://output');
            $book->disconnectWorksheets();
        }, $name.'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store',
        ]);
    }

    private function pairs(array $counts, array $labels): array
    {
        return collect($labels)->map(fn (string $label, string $key) => ['name' => $label, 'count' => (int) ($counts[$key] ?? 0)])->values()->all();
    }

    private function reasons(callable $table, array $report): array
    {
        return $table([...$report['rows'], ['reason' => ClinicReportService::NO_REASON, 'count' => $report['without_reason'], 'percent' => null]],
            ['reason' => 'علت', 'count' => 'تعداد لید', 'percent' => 'درصد']);
    }

    private function topCustomers(callable $table, array $rows): array
    {
        $phones = collect($rows)->pluck('id')->filter()->chunk(1000)
            ->reduce(fn ($all, $ids) => $all->union(Patient::query()->whereIn('id', $ids->values())->pluck('phone', 'id')), collect());

        return $table(array_map(fn (array $row) => [...$row, 'phone' => (string) ($phones[$row['id']] ?? '')], $rows),
            ['rank' => 'رتبه', 'name' => 'نام', 'phone' => 'شماره تماس', 'paid' => 'پرداختی (تومان)']);
    }
}
