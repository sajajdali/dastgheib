<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\AppointmentFinancialTransaction;
use App\Models\Campaign;
use App\Support\CampaignFollowupNotes;
use App\Models\Channel;
use App\Models\Expense;
use App\Models\Inventory;
use App\Models\InventoryAddonDefinition;
use App\Models\InventorySection;
use App\Models\PatientMedia;
use App\Models\ResourceAdjustment;
use App\Models\ResourceEarningLine;
use App\Models\SatisfactionAnswer;
use App\Models\SatisfactionInvitation;
use App\Models\SatisfactionResponse;
use App\Models\Patient;
use App\Models\Doctor;
use App\Models\Staff;
use App\Models\AppSetting;
use App\Http\Controllers\Api\SatisfactionController;
use App\Reporting\DynamicReports\JalaliMonthWindow;
use App\Support\AppointmentStatuses;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ClinicReportService
{
    use Concerns\CollectsReportAudience;

    private const UNKNOWN_AGE = 'سن نامشخص';

    public function __construct(private readonly CustomerLevelService $customerLevels) {}

    public function dashboard(array $filters, ?callable $progress = null): array
    {
        // Read appointments in bounded batches. The lazy collection can be
        // iterated repeatedly, but never hydrates the whole report range.
        $appointments = $this->appointments($filters)->lazyById(500);
        if ($progress) $progress(5, 'خواندن نوبت‌های بازه انتخابی');
        $completed = $appointments->filter(fn ($row) => $this->isCompleted($row));
        // درآمد با «انجام شد» شناسایی می‌شود (بعد از تخفیف)؛ بدهی بیمار جدا گزارش می‌شود
        // و «دریافتی» فقط پولی است که واقعاً ثبت شده (نقد، کارت، چک، کیف پول).
        $paidCompleted = $completed->filter(fn ($row) => $this->isRevenueRecognized($row));
        $statuses = $this->statusCounts($appointments);
        $ledgerReceipts = $this->ledgerReceipts($paidCompleted->pluck('id'));
        foreach ($paidCompleted as $row) $this->receiptCache[$this->receiptKey($row->id)] = $ledgerReceipts->has($row->id) ? (float) $ledgerReceipts->get($row->id) : null;
        // درآمد فقط پولِ دریافت‌شده برای نوبت‌های «انجام شد» است؛ ماندهٔ پرداخت‌نشده در «بدهی بیماران» می‌آید.
        $revenue = $paidCompleted->sum(fn ($row) => $this->incomeValue($row));
        $cash = $paidCompleted->sum(fn ($row) => $this->receivedAmount($row, $ledgerReceipts));
        // بدهی ذخیره‌شده یا ماندهٔ محاسبه‌شده وقتی فیلد debt خالی مانده باشد.
        $receivables = $paidCompleted->sum(fn ($row) => $this->outstandingReceivable($row, $ledgerReceipts));
        $discountTotal = $paidCompleted->sum(fn ($row) => $this->number($row->discount));
        $materialPrices = $this->materialPrices();
        $materialsTotal = $paidCompleted->sum(fn ($row) => $this->appointmentMaterialCost($row, $materialPrices));
        if ($progress) $progress(22, 'محاسبه درآمد، تخفیف و مراجعین');
        // «سایر هزینه‌های کلینیک» فقط فاکتورهای ماژول هزینه‌هاست؛ تبلیغات/پزشک/پرسنل/مواد
        // شاخص مستقل دارند و اینجا جمع نمی‌شوند تا دوبار حساب نشوند.
        $otherExpenseQuery = $this->otherClinicExpensesQuery($filters);
        $expenseTotal = (float) (clone $otherExpenseQuery)->sum('amount');
        $advertisingCosts = $this->campaignAdvertisingCosts($filters);
        $advertisingTotal = (float) $advertisingCosts->sum('amount');
        // خرید مواد فقط برای شفافیت نگه داشته می‌شود؛ از سود جداگانه کم نمی‌شود (مواد مصرفی خدمات کم می‌شود).
        $materialPurchases = (float) Expense::query()
            ->where('type', 'expense')
            ->whereBetween('occurred_on', [$filters['from'], $filters['to']])
            ->where('category', 'like', '%مواد%')
            ->sum('amount');
        $expenseItems = (clone $otherExpenseQuery)
            ->selectRaw("COALESCE(NULLIF(category, ''), 'بدون دسته‌بندی') AS category, SUM(amount) AS amount")
            ->groupBy('category')
            ->get()
            ->map(fn ($row) => (object) ['category' => $row->category, 'amount' => (float) $row->amount])
            ->sortByDesc('amount')
            ->values();
        $campaignExpenses = $advertisingCosts;
        if ($progress) $progress(34, 'جمع‌بندی هزینه‌ها و تبلیغات');
        $resourceCosts = $this->resourceCosts($filters);
        if ($progress) $progress(46, 'محاسبه هزینه پزشکان و پرسنل');
        $forecast = $this->forecast($filters, $appointments);
        if ($progress) $progress(55, 'محاسبه تخمین درآمد آینده');

        $netProfitRaw = $revenue - $expenseTotal - $advertisingTotal - $resourceCosts['doctor_total'] - $resourceCosts['staff_total'] - $materialsTotal;
        $salesTimeline = $this->salesTimeline($filters, $appointments, $paidCompleted, $materialPrices, $resourceCosts['appointment_costs'], $otherExpenseQuery, $netProfitRaw);
        $campaigns = $this->campaigns($filters, $campaignExpenses);
        $channels = $this->channels($completed, $campaignExpenses);
        if ($progress) $progress(68, 'تحلیل فروش، کمپین‌ها و کانال‌ها');
        $advertisingRoi = $this->advertisingRoi($filters);
        $customerAcquisition = $this->customerAcquisition($filters);
        $loyalty = $this->loyalty($appointments);
        $customers = $this->customers($filters);
        $customerOverview = $this->customerOverview($filters);
        if ($progress) $progress(80, 'تحلیل تبلیغات و مشتریان');
        $satisfaction = $this->satisfaction($filters);
        $photoQuality = $this->photoQuality($filters);
        $services = $this->services($paidCompleted, $materialPrices);
        $birthdays = $this->birthdays($filters);
        $capacity = $this->capacity($revenue);
        $monthlyTrends = $this->latestFourMonthRevenue();
        if ($progress) $progress(95, 'نهایی‌سازی شاخص‌های گزارش');

        return [
            'schema_version' => 6,
            'filters' => $filters,
            'kpis' => [
                'recognized_revenue' => round($revenue),
                'cash_collected' => round($cash),
                'receivables' => round($receivables),
                'material_purchases' => round($materialPurchases),
                'expenses' => round($expenseTotal),
                'doctor_cost' => round($resourceCosts['doctor_total']),
                'staff_cost' => round($resourceCosts['staff_total']),
                'materials_cost' => round($materialsTotal),
                'discount_total' => round($discountTotal),
                // افراد یکتا، همان مبنای «مشتریان جدید و قدیم» و «آمار سنی»؛ نه تعداد نوبت.
                'visitors_count' => $customerOverview['customers']['total'],
                // تبلیغات از بودجهٔ کمپین، جدا از «سایر هزینه‌ها»؛ خرید مواد در expenseTotal نیست.
                'net_profit' => round($netProfitRaw),
                'forecast_revenue' => round($forecast['value']),
            ],
            'sales_timeline' => $salesTimeline,
            'cancellation' => $statuses,
            'forecast' => $forecast,
            'expenses' => ['total'=>round($expenseTotal),'advertising_total'=>round($advertisingTotal),'items'=>$expenseItems->map(fn($row)=>['category'=>$row->category,'amount'=>round($row->amount)])->values()],
            'resources' => $resourceCosts['resources'],
            'campaigns' => $campaigns,
            'channels' => $channels,
            'advertising_roi' => $advertisingRoi,
            'customer_acquisition' => $customerAcquisition,
            'loyalty' => $loyalty,
            'customers' => $customers,
            'customer_overview' => $customerOverview,
            'satisfaction' => $satisfaction,
            'photo_quality' => $photoQuality,
            'services' => $services,
            'birthdays' => $birthdays,
            'capacity' => $capacity,
            'monthly_trends' => $monthlyTrends,
        ];
    }

    public function photoQualityReport(array $filters): array
    {
        return ['photo_quality' => $this->photoQuality($filters)->values()];
    }

    /** سایر هزینه‌های کلینیک: فاکتورهای type=expense ماژول هزینه‌ها، بدون شاخص‌های مستقل. */
    public function expensesReport(array $filters): array
    {
        $rows = $this->otherClinicExpensesQuery($filters)
            ->orderByDesc('occurred_on')
            ->orderByDesc('id')
            ->get(['id', 'title', 'amount', 'invoice_number', 'occurred_on', 'party', 'category', 'payment_status', 'note']);

        $items = $rows->map(fn (Expense $row) => $this->expenseDetailRow($row))->values();

        return [
            'from' => $filters['from'],
            'to' => $filters['to'],
            'total' => round((float) $rows->sum('amount')),
            'items' => $items,
        ];
    }

    public function customerAcquisitionReport(array $filters): array
    {
        return $this->customerAcquisition($filters);
    }

    public function campaignPerformanceReport(array $filters): array
    {
        $acquisition = $this->customerAcquisition($filters);
        $campaigns = collect($acquisition['campaigns'] ?? [])->map(fn (array $row) => [
            'campaign_id' => $row['campaign_id'],
            'name' => $row['name'],
            'leads' => $row['leads'],
            'appointments' => $row['appointments'],
            'performance_rate' => $row['acquisition_rate'],
        ])->sortByDesc(fn (array $row) => $row['performance_rate'] ?? -1)->values();

        return [
            'leads' => $acquisition['leads'],
            'appointments' => $acquisition['appointments'],
            'performance_rate' => $acquisition['acquisition_rate'],
            'campaigns' => $campaigns->all(),
        ];
    }

    public function advertisingChannelsReport(array $filters): array
    {
        $rows = [];
        $this->primeReceiptsFor($this->appointments($filters)->where('done', 'انجام شد'));
        $this->appointments($filters)->lazyById(500)->each(function ($appointment) use (&$rows): void {
            if (! $this->isCompleted($appointment)) return;
            $name = trim((string) $appointment->source) ?: 'بدون کانال';
            $key = mb_strtolower($name);
            $rows[$key] ??= ['name'=>$name,'completed'=>0,'revenue'=>0.0,'cost'=>0.0];
            $rows[$key]['completed']++;
            $rows[$key]['revenue'] += $this->incomeValue($appointment);
            $this->audienceAdd($rows[$key]['name'], $appointment);
        });

        // هزینهٔ تبلیغات هر کمپین (موقع ساخت کمپین) به کانال همان کمپین می‌رسد.
        $campaignChannels = $this->campaignChannels();
        $this->campaignAdvertisingCosts($filters)->each(function ($expense) use (&$rows, $campaignChannels): void {
            $name = $campaignChannels->get((int) $expense->campaign_id) ?? self::UNASSIGNED_ADVERTISING;
            $key = mb_strtolower($name);
            $rows[$key] ??= ['name'=>$name,'completed'=>0,'revenue'=>0.0,'cost'=>0.0];
            $rows[$key]['cost'] += (float) $expense->amount;
        });

        $channelMeta = Channel::query()->get()->keyBy(fn (Channel $channel) => mb_strtolower(trim((string) $channel->name)));
        $channels = collect($rows)->map(function (array $row, string $key) use ($channelMeta): array {
            $cost = (float) $row['cost'];
            $revenue = (float) $row['revenue'];
            $channel = $channelMeta->get($key);
            return [
                'name' => $row['name'],
                'completed' => (int) $row['completed'],
                'cost' => round($cost),
                'revenue' => round($revenue),
                'ratio' => $cost > 0 ? round($revenue / $cost, 2) : null,
                'icon' => $channel?->icon,
                'icon_url' => $channel?->icon_image_url,
            ];
        })->sortByDesc('completed')->values();

        return ['channels' => $channels->all()];
    }

    public function doctorPerformanceReport(array $filters): array
    {
        $this->primeReceiptsFor($this->appointments($filters)->where('done', 'انجام شد'));
        $doctors = Doctor::query()->orderBy('name')->get();
        $doctorByName = $doctors->keyBy(fn (Doctor $doctor) => $this->reportNameKey($doctor->name));
        $stats = $doctors->mapWithKeys(fn (Doctor $doctor) => [(string) $doctor->id => [
            'doctor_id'=>$doctor->id, 'name'=>$doctor->name, 'avatar_url'=>$doctor->avatar_url,
            'revenue'=>0.0, 'consulted'=>[], 'converted'=>[], 'completed'=>0,
        ]])->all();
        $inventoryPrices = $this->materialPrices();

        foreach ($this->appointments($filters)->lazyById(500) as $appointment) {
            $patientKey = $this->reportPatientKey($appointment);
            $date = $this->dateOf($appointment);
            $assignedDoctors = $this->appointmentDoctorNames($appointment);

            if (trim((string) $appointment->done) === 'مشاوره' && $patientKey !== '') {
                foreach ($assignedDoctors as $doctorName) {
                    $doctor = $doctorByName->get($this->reportNameKey($doctorName));
                    if (! $doctor) continue;
                    $id = (string) $doctor->id;
                    $previous = $stats[$id]['consulted'][$patientKey] ?? null;
                    if ($previous === null || $date < $previous) $stats[$id]['consulted'][$patientKey] = $date;
                }
            }

            if ($this->isRevenueRecognized($appointment)) {
                $shares = $this->appointmentDoctorRevenueShares($appointment, $inventoryPrices, $this->incomeValue($appointment));
                foreach ($shares as $doctorName => $amount) {
                    $doctor = $doctorByName->get($this->reportNameKey($doctorName));
                    if ($doctor) $stats[(string) $doctor->id]['revenue'] += $amount;
                }
            }

            if ($this->isCompleted($appointment)) {
                foreach ($this->appointmentDoctorNames($appointment) as $doctorName) {
                    $doctor = $doctorByName->get($this->reportNameKey($doctorName));
                    if ($doctor) $stats[(string) $doctor->id]['completed']++;
                }
            }
        }

        $consultedDoctorIds = collect($stats)->filter(fn (array $row) => $row['consulted'] !== [])->keys();
        if ($consultedDoctorIds->isNotEmpty()) {
            foreach ($this->appointments([...$filters, 'from'=>$filters['from'], 'to'=>$filters['to']])->lazyById(500) as $appointment) {
                if (! $this->isCompleted($appointment)) continue;
                $patientKey = $this->reportPatientKey($appointment);
                if ($patientKey === '') continue;
                $date = $this->dateOf($appointment);
                foreach ($this->appointmentDoctorNames($appointment) as $doctorName) {
                    $doctor = $doctorByName->get($this->reportNameKey($doctorName));
                    if (! $doctor) continue;
                    $id = (string) $doctor->id;
                    $consultedAt = $stats[$id]['consulted'][$patientKey] ?? null;
                    if ($consultedAt !== null && $date >= $consultedAt) $stats[$id]['converted'][$patientKey] = true;
                }
            }
        }

        $payments = collect($this->resourceCosts($filters)['resources'])
            ->where('type', 'doctor')->keyBy(fn (array $row) => (string) $row['id']);

        return ['doctors' => collect($stats)->map(function (array $row, string $id) use ($payments): array {
            $payment = $payments->get($id, []);
            $consultations = count($row['consulted']);
            $converted_from_consultation = count($row['converted']);
            return [
                'doctor_id'=>(int) $row['doctor_id'], 'name'=>$row['name'], 'avatar_url'=>$row['avatar_url'],
                'revenue'=>round($row['revenue']),
                'commission'=>(int) ($payment['commission'] ?? 0),
                'salary'=>(int) ($payment['salary'] ?? 0),
                'attendance'=>(int) ($payment['attendance'] ?? 0),
                'adjustment'=>(int) ($payment['adjustment'] ?? 0),
                'payment_total'=>(int) ($payment['total'] ?? 0),
                'consultations'=>$consultations,
                'converted'=>(int) $row['completed'],
                'converted_from_consultation'=>$converted_from_consultation,
                'conversion_rate'=>$consultations > 0 ? round(($converted_from_consultation / $consultations) * 100, 1) : null,
            ];
        })->sortByDesc('conversion_rate')->values()->all()];
    }

    /** سن هر مراجعِ بازه، با همان تعریف کارت «تعداد مراجعین»؛ جمع گروه‌ها همیشه با آن کارت برابر است. */
    public function ageStatisticsReport(array $filters): array
    {
        $this->primeReceiptsFor($this->appointments($filters)->where('done', 'انجام شد'));
        $groups = array_fill_keys(['زیر ۳۰', '۳۰ تا ۴۰', '۴۰ تا ۵۰', 'بالای ۵۰', self::UNKNOWN_AGE], ['count' => 0, 'payment' => 0, 'services' => []]);
        $birthDates = [];
        foreach (Patient::query()->whereNotNull('birth_date')->get(['file_number', 'phone', 'birth_date']) as $patient) {
            $file = trim((string) $patient->file_number);
            $phone = $this->campaignPhone($patient->phone);
            if ($file !== '') $birthDates['file:'.$file] = $patient->birth_date;
            elseif ($phone !== '') $birthDates['phone:'.$phone] = $patient->birth_date;
        }

        $fileByPhone = $this->uniqueFileByPhone();
        $visitors = [];
        foreach ($this->appointments($filters)->lazyById(500) as $appointment) {
            if (! $this->isVisit($appointment)) continue;
            $key = $this->visitorKey($appointment, $fileByPhone);
            $this->audienceRemember($key, $appointment);
            $visitors[$key] ??= ['payment' => 0.0, 'services' => []];
            $visitors[$key]['payment'] += $this->incomeValue($appointment);
            if (! $this->isCompleted($appointment)) continue;
            foreach (collect($appointment->services ?: []) as $service) {
                $name = trim((string) ($service['name'] ?? $service['title'] ?? ''));
                if ($name !== '') $visitors[$key]['services'][] = $name;
            }
        }

        $ages = [];
        foreach ($visitors as $key => $visitor) {
            $age = $this->ageFromBirthDate($birthDates[$key] ?? null);
            if ($age !== null) $ages[] = $age;
            $range = match (true) {
                $age === null => self::UNKNOWN_AGE,
                $age < 30 => 'زیر ۳۰',
                $age < 40 => '۳۰ تا ۴۰',
                $age < 50 => '۴۰ تا ۵۰',
                default => 'بالای ۵۰',
            };
            $groups[$range]['count']++;
            $groups[$range]['payment'] += $visitor['payment'];
            foreach ($visitor['services'] as $name) $groups[$range]['services'][$name] = ($groups[$range]['services'][$name] ?? 0) + 1;
            $this->audienceAddKeys($range, [(string) $key]);
        }

        $rows = [];
        foreach ($groups as $range => $row) {
            arsort($row['services']);
            $rows[] = ['range' => $range, 'count' => $row['count'], 'payment' => round($row['payment']), 'top_service' => array_key_first($row['services']) ?: '—'];
        }

        return ['rows' => $rows, 'average_age' => $ages ? round(array_sum($ages) / count($ages), 1) : 0, 'total' => count($visitors)];
    }

    /** سن از تاریخ تولد شمسی یا میلادی؛ null یعنی ثبت نشده یا نامعتبر. */
    private function ageFromBirthDate(mixed $birth): ?int
    {
        $text = strtr(trim((string) $birth), ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','/'=>'-']);
        if (! preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})(?:\D|$)/', $text, $m)) return null;
        $today = (int) $m[1] > 1700 ? now()->format('Y-m-d') : strtr($this->gregorianToJalaliDate(now()), ['/' => '-']);
        [$year, $month, $day] = array_map('intval', explode('-', $today));
        $age = $year - (int) $m[1] - ([$month, $day] < [(int) $m[2], (int) $m[3]] ? 1 : 0);

        return $age >= 0 && $age <= 120 ? $age : null;
    }

    public function cityStatisticsReport(array $filters): array
    {
        $this->primeReceiptsFor($this->appointments($filters)->where('done', 'انجام شد'));
        $rows = [];
        $patients = Patient::query()->whereNotNull('city')->get(['file_number','phone','city']);
        $byFile = $patients->filter(fn($p)=>trim((string)$p->file_number)!=='')->keyBy(fn($p)=>trim((string)$p->file_number));
        $byPhone = $patients->filter(fn($p)=>trim((string)$p->phone)!=='')->keyBy(fn($p)=>trim((string)$p->phone));
        foreach ($this->appointments($filters)->lazyById(500) as $appointment) {
            if (!$this->isRevenueRecognized($appointment)) continue;
            $patient = $byFile->get(trim((string)$appointment->file_number)) ?: $byPhone->get(trim((string)$appointment->phone));
            $city = trim((string)($patient?->city ?? ''));
            if ($city === '') continue;
            $rows[$city] ??= ['city'=>$city,'count'=>0,'payment'=>0];
            $rows[$city]['count']++;
            $this->audienceAdd($city, $appointment);
            $rows[$city]['payment'] += $this->incomeValue($appointment);
        }
        $rows = collect($rows)->sortByDesc('count')->values();
        $max = max(1, (int)$rows->max('count'));
        return ['rows'=>$rows->map(fn($r)=>[...$r,'payment'=>round($r['payment']),'percent'=>round($r['count']/$max*100)])->all()];
    }

    private function reportNameKey(mixed $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $value)));
    }

    /** مراجعه = آمد، مشاوره یا انجام کار. مبنای مشترک «تعداد مراجعین»، جنسیت، جدید/قدیم و سن. */
    private function isVisit($appointment): bool
    {
        return $this->isCompleted($appointment)
            || trim((string) $appointment->done) === 'مشاوره'
            || trim((string) $appointment->status) === 'آمد';
    }

    /**
     * کلید یکتای هر مراجع تا یک نفر دو بار شمرده نشود: نوبت بدون شمارهٔ پرونده با پروندهٔ همان تلفن یکی است.
     * نوبتی که نه پرونده دارد و نه تلفن، یک نفر جدا حساب می‌شود.
     */
    private function visitorKey($appointment, array $fileByPhone): string
    {
        $key = $this->reportPatientKey($appointment);
        if ($key === '') return 'appointment:'.$appointment->id;

        return str_starts_with($key, 'phone:') ? ($fileByPhone[substr($key, 6)] ?? $key) : $key;
    }

    /** تلفن => کلید پرونده، فقط وقتی تلفن مال یک پرونده است (تلفن مشترک خانواده حدس زده نمی‌شود). */
    private function uniqueFileByPhone(): array
    {
        $files = [];
        foreach (Patient::query()->whereNotNull('phone')->toBase()->get(['file_number', 'phone']) as $patient) {
            $phone = $this->campaignPhone($patient->phone);
            $file = trim((string) $patient->file_number);
            if ($phone !== '' && $file !== '') $files[$phone]['file:'.$file] = true;
        }

        return array_map(fn (array $keys) => (string) array_key_first($keys), array_filter($files, fn (array $keys) => count($keys) === 1));
    }

    private function reportPatientKey($appointment): string
    {
        $file = trim((string) $appointment->file_number);
        if ($file !== '') return 'file:'.$file;
        $phone = $this->campaignPhone($appointment->phone);
        return $phone !== '' ? 'phone:'.$phone : '';
    }

    private function appointmentDoctorNames($appointment): array
    {
        $serviceDoctors = collect($appointment->services ?: [])->pluck('doctor')->map(fn ($name) => trim((string) $name))->filter();
        if ($serviceDoctors->isNotEmpty()) return $serviceDoctors->unique()->values()->all();
        return collect(preg_split('/[،,]+/u', (string) $appointment->doctor))->map(fn ($name) => trim($name))->filter()->unique()->values()->all();
    }

    private function appointmentConsultantNames($appointment): array
    {
        $serviceConsultants = collect($appointment->services ?: [])
            ->pluck('consultant')
            ->map(fn ($name) => trim((string) $name))
            ->filter();
        if ($serviceConsultants->isNotEmpty()) {
            return $serviceConsultants->unique()->values()->all();
        }

        return collect(preg_split('/[،,]+/u', (string) $appointment->consultant))
            ->map(fn ($name) => trim($name))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function isMeaningfulAppointment($appointment): bool
    {
        return trim((string) ($appointment->lastname ?? '')) !== ''
            || trim((string) ($appointment->phone ?? '')) !== ''
            || trim((string) ($appointment->file_number ?? '')) !== ''
            || trim((string) ($appointment->status ?? '')) !== ''
            || trim((string) ($appointment->done ?? '')) !== ''
            || $this->appointmentValue($appointment) > 0
            || collect($appointment->services ?: [])->contains(fn ($service) => is_array($service) && trim((string) ($service['name'] ?? '')) !== '');
    }

    private function appointmentDoctorRevenueShares($appointment, array $inventoryPrices, ?float $total = null): array
    {
        $fallbackDoctors = collect(preg_split('/[،,]+/u', (string) $appointment->doctor))->map(fn ($name) => trim($name))->filter()->unique()->values();
        $weights = [];
        foreach (collect($appointment->services ?: []) as $service) {
            $doctor = trim((string) data_get($service, 'doctor'));
            if ($doctor === '' && $fallbackDoctors->count() === 1) $doctor = (string) $fallbackDoctors->first();
            if ($doctor === '') continue;
            // سهم هر پزشک به نسبت مبلغ فروش خدماتش (بعد از تخفیف و با مازاد)، نه هزینهٔ مواد.
            $weight = collect([$service, ...collect(data_get($service, 'addons', []))->filter(fn ($addon) => is_array($addon))->all()])
                ->filter(fn ($line) => is_array($line))
                ->sum(fn (array $line) => $this->serviceNet($line, $inventoryPrices));
            $weights[$doctor] = ($weights[$doctor] ?? 0) + max(1, $weight);
        }
        if ($weights === [] && $fallbackDoctors->isNotEmpty()) {
            foreach ($fallbackDoctors as $doctor) $weights[$doctor] = 1;
        }
        $weightTotal = array_sum($weights);
        // مبلغی که بین پزشکان تقسیم می‌شود؛ گزارش‌ها درآمد دریافت‌شده را می‌دهند.
        $appointmentTotal = $total ?? $this->appointmentValue($appointment);
        if ($weightTotal <= 0 || $appointmentTotal <= 0) return array_fill_keys(array_keys($weights), 0.0);
        return collect($weights)->map(fn ($weight) => $appointmentTotal * $weight / $weightTotal)->all();
    }

    private function appointmentConsultantRevenueShares($appointment, array $inventoryPrices, ?float $total = null): array
    {
        $fallbackConsultants = collect(preg_split('/[،,]+/u', (string) $appointment->consultant))
            ->map(fn ($name) => trim($name))
            ->filter()
            ->unique()
            ->values();
        $weights = [];
        foreach (collect($appointment->services ?: []) as $service) {
            $consultant = trim((string) data_get($service, 'consultant'));
            if ($consultant === '' && $fallbackConsultants->count() === 1) {
                $consultant = (string) $fallbackConsultants->first();
            }
            if ($consultant === '') {
                continue;
            }
            $weight = collect([$service, ...collect(data_get($service, 'addons', []))->filter(fn ($addon) => is_array($addon))->all()])
                ->filter(fn ($line) => is_array($line))
                ->sum(fn (array $line) => $this->serviceNet($line, $inventoryPrices));
            $weights[$consultant] = ($weights[$consultant] ?? 0) + max(1, $weight);
        }
        if ($weights === [] && $fallbackConsultants->isNotEmpty()) {
            foreach ($fallbackConsultants as $consultant) {
                $weights[$consultant] = 1;
            }
        }
        $weightTotal = array_sum($weights);
        $appointmentTotal = $total ?? $this->appointmentValue($appointment);
        if ($weightTotal <= 0 || $appointmentTotal <= 0) {
            return array_fill_keys(array_keys($weights), 0.0);
        }

        return collect($weights)->map(fn ($weight) => $appointmentTotal * $weight / $weightTotal)->all();
    }

    private function latestFourMonthRevenue(): array
    {
        $today = (new JalaliMonthWindow)->endingToday(1)['to'];
        [$year, $month] = array_map('intval', explode('-', substr($today, 0, 7)));
        $months = [];
        for ($offset = 4; $offset >= 0; $offset--) {
            $index = $year * 12 + ($month - 1) - $offset;
            $months[] = sprintf('%04d-%02d', intdiv($index, 12), ($index % 12) + 1);
        }

        $revenues = array_fill_keys($months, 0.0);
        $this->primeReceiptsFor(Appointment::query()->whereIn('month', $months)->where('done', 'انجام شد'));
        Appointment::query()
            ->select(['id','month','done','amount','wallet_applied','debt','services','payment_details'])
            ->whereIn('month', $months)
            ->lazyById(500)
            ->each(function ($appointment) use (&$revenues): void {
                if (! $this->isRevenueRecognized($appointment)) return;
                $revenues[$appointment->month] += $this->incomeValue($appointment);
            });

        return collect(array_slice($months, 1))->map(function (string $reportMonth, int $index) use ($months, $revenues): array {
            $previous = (float) $revenues[$months[$index]];
            $current = (float) $revenues[$reportMonth];
            return [
                'month' => $reportMonth,
                'revenue' => round($current),
                'growth_percent' => $previous > 0 ? round((($current - $previous) / $previous) * 100, 1) : null,
            ];
        })->all();
    }

    public function normalizeFilters(array $input): array
    {
        $from = $this->normalizeDate($input['from'] ?? null) ?? '1400-01-01';
        $to = $this->normalizeDate($input['to'] ?? null) ?? '1499-12-29';
        abort_if($from > $to, 422, 'بازه گزارش معتبر نیست.');
        return ['from'=>$from,'to'=>$to,'doctor'=>$input['doctor'] ?? null,'consultant'=>$input['consultant'] ?? null,'campaign_id'=>filled($input['campaign_id'] ?? null) ? (int)$input['campaign_id'] : null,'status'=>array_filter((array)($input['status'] ?? [])),'done'=>array_filter((array)($input['done'] ?? []))];
    }

    public function customerSegmentsReport(array $filters, ?callable $progress = null): array
    {
        $query = $this->appointments($filters);
        $total = (clone $query)->count();
        if ($progress) $progress(2, $total ? "آماده‌سازی {$total} نوبت" : 'بازه انتخابی نوبتی ندارد');

        $this->primeReceiptsFor((clone $query)->where('done', 'انجام شد'));
        return $this->customerSegments($query->lazyById(500), $progress, $total)->all();
    }

    public function staffIncomeRoster(): array
    {
        return Staff::query()->orderBy('id')->get()->map(fn (Staff $staff) => [
            'id'=>$staff->id, 'name'=>$staff->name, 'avatar_url'=>$staff->avatar_url,
        ])->all();
    }

    public function staffIncomeReport(array $filters): array
    {
        $staffById = Staff::query()->orderBy('id')->get()->keyBy('id');
        $costById = $this->resourceCosts($filters)['resources']->where('type', 'staff')->keyBy('id');
        $months = $this->monthsBetween($filters['from'], $filters['to']);
        $appointments = app(\App\Http\Controllers\AppointmentController::class);

        // فروش هر ماه با همان قاعدهٔ حقوق/پرسنل (خدمات انجام‌شده بعد از تخفیف و کسر مواد).
        $salesByStaffId = [];
        $reachedByStaffId = [];
        $bonusByStaffId = [];
        foreach ($months as $month) {
            $monthSales = $appointments->monthlyTargetSales($month);
            foreach ($staffById as $staff) {
                $sales = (float) ($monthSales['staff-'.$staff->id] ?? 0);
                $salesByStaffId[$staff->id] = ($salesByStaffId[$staff->id] ?? 0) + $sales;
                if (! ($staff->sales_bonus_enabled ?? false)) {
                    continue;
                }
                $tier = $appointments->reachedSalesTier($staff, $sales);
                if (! $tier) {
                    continue;
                }
                $addition = (float) ($tier['salary_addition'] ?? 0);
                $bonusByStaffId[$staff->id] = ($bonusByStaffId[$staff->id] ?? 0) + $addition;
                $previous = $reachedByStaffId[$staff->id] ?? null;
                if (! $previous || (float) ($tier['sales_from'] ?? 0) >= (float) ($previous['sales_from'] ?? 0)) {
                    $reachedByStaffId[$staff->id] = $tier;
                }
            }
        }

        $rows = $staffById->map(function (Staff $staff) use ($costById, $salesByStaffId, $reachedByStaffId, $bonusByStaffId): array {
            $cost = $costById->get($staff->id, []);
            $income = (float) ($cost['commission'] ?? 0);
            $sales = (float) ($salesByStaffId[$staff->id] ?? 0);
            $enabled = (bool) ($staff->sales_bonus_enabled ?? false);
            $tiers = $enabled
                ? collect($staff->sales_bonus_tiers ?? [])
                    ->map(fn ($tier) => [
                        'sales_from' => max(0, (float) ($tier['sales_from'] ?? 0)),
                        'salary_addition' => max(0, (float) ($tier['salary_addition'] ?? 0)),
                    ])
                    ->filter(fn (array $tier) => $tier['sales_from'] > 0)
                    ->sortBy('sales_from')
                    ->values()
                    ->map(fn (array $tier, int $index) => [
                        'index' => $index + 1,
                        'title' => 'پله '.($index + 1),
                        'sales_from' => round($tier['sales_from']),
                        'salary_addition' => round($tier['salary_addition']),
                    ])
                    ->all()
                : [];
            $reachedTier = $reachedByStaffId[$staff->id] ?? null;
            $reachedPayload = $reachedTier ? [
                'sales_from' => round((float) ($reachedTier['sales_from'] ?? 0)),
                'salary_addition' => round((float) ($reachedTier['salary_addition'] ?? 0)),
            ] : null;

            return [
                'id' => $staff->id,
                'name' => $staff->name,
                'avatar_url' => $staff->avatar_url,
                'income' => round($income),
                'sales' => round($sales),
                'salary' => round((float) ($cost['salary'] ?? 0)),
                'total_payable' => round((float) ($cost['total'] ?? 0)),
                'sales_bonus_enabled' => $enabled,
                'sales_bonus_tiers' => $tiers,
                'reached_tier' => $reachedPayload,
                'sales_bonus' => round((float) ($bonusByStaffId[$staff->id] ?? 0)),
                'target_reached' => $reachedPayload !== null,
            ];
        })->values();

        return [
            'total_income' => round((float) $rows->sum('income')),
            'total_sales' => round((float) $rows->sum('sales')),
            'total_sales_bonus' => round((float) $rows->sum('sales_bonus')),
            'reached_count' => $rows->where('target_reached', true)->count(),
            'staff' => $rows->all(),
        ];
    }

    public function staffAppointmentReport(array $filters): array
    {
        $this->primeReceiptsFor($this->appointments($filters)->where('done', 'انجام شد'));
        // نسبت نوبت به مشاور/پرسنل روی خود نوبت (مثل گزارش پزشکان)، نه کاربر لاگ «ایجاد»
        // که معمولاً سازندهٔ ردیف خالی جدول است و آمار را اشتباه به مدیر نسبت می‌دهد.
        $staff = Staff::query()->orderBy('name')->get();
        $staffByName = $staff->keyBy(fn (Staff $item) => $this->reportNameKey($item->name));
        $rows = $staff->mapWithKeys(fn (Staff $item) => [(string) $item->id => [
            'staff_id' => $item->id,
            'name' => $item->name,
            'avatar_url' => $item->avatar_url,
            'appointments' => 0,
            'completed' => 0,
            'revenue' => 0.0,
        ]])->all();
        $inventoryPrices = $this->materialPrices();

        foreach ($this->appointments($filters)->lazyById(500) as $appointment) {
            if (! $this->isMeaningfulAppointment($appointment)) {
                continue;
            }

            $assigned = $this->appointmentConsultantNames($appointment);
            if ($assigned === []) {
                continue;
            }

            $seen = [];
            foreach ($assigned as $consultantName) {
                $member = $staffByName->get($this->reportNameKey($consultantName));
                if (! $member) {
                    continue;
                }
                $id = (string) $member->id;
                if (isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = true;
                $rows[$id]['appointments']++;
                if ($this->isCompleted($appointment)) {
                    $rows[$id]['completed']++;
                }
            }

            if (! $this->isRevenueRecognized($appointment)) {
                continue;
            }

            foreach ($this->appointmentConsultantRevenueShares($appointment, $inventoryPrices, $this->incomeValue($appointment)) as $consultantName => $amount) {
                $member = $staffByName->get($this->reportNameKey($consultantName));
                if (! $member) {
                    continue;
                }
                $rows[(string) $member->id]['revenue'] += $amount;
            }
        }

        $payments = collect($this->resourceCosts($filters)['resources'])
            ->where('type', 'staff')->keyBy(fn (array $row) => (string) $row['id']);

        return ['staff' => collect($rows)->map(function (array $row, string $id) use ($payments): array {
            $payment = $payments->get($id, []);
            return [
                ...$row,
                'row_id' => $id,
                'revenue' => round($row['revenue']),
                'commission' => round((float) ($payment['commission'] ?? 0)),
                'salary' => round((float) ($payment['salary'] ?? 0)),
                'payment_total' => round((float) ($payment['total'] ?? 0)),
                'conversion_rate' => $row['appointments'] > 0
                    ? round(($row['completed'] / $row['appointments']) * 100, 1)
                    : null,
            ];
        })->filter(fn (array $row) => $row['appointments'] > 0 || $row['payment_total'] > 0 || $row['commission'] > 0 || $row['salary'] > 0)
            ->sortByDesc(fn (array $row) => [$row['conversion_rate'] ?? -1, $row['appointments'], $row['revenue']])
            ->values()
            ->all()];
    }

    public function advertisingRoiReport(array $filters): array
    {
        return $this->advertisingRoi($filters);
    }

    public function cancellationRateReport(array $filters): array
    {
        $query = $this->appointments($filters);
        $attended = (clone $query)->where('status', 'آمد')->count();
        $cancelled = (clone $query)->where('status', 'کنسل شد')->count();
        $noAnswer = (clone $query)->where('status', 'پاسخ نداد')->count();
        $eligible = $attended + $cancelled + $noAnswer;

        return [
            'attended' => $attended,
            'cancelled' => $cancelled + $noAnswer,
            'cancelled_only' => $cancelled,
            'no_answer' => $noAnswer,
            'eligible' => $eligible,
            'rate' => $eligible ? round((($cancelled + $noAnswer) / $eligible) * 100, 1) : 0,
        ];
    }

    public function satisfactionReport(array $filters): array
    {
        $configured = collect(SatisfactionController::form()['questions'] ?? [])
            ->filter(fn ($question) => ($question['type'] ?? null) === 'rating')
            ->values();

        $answers = SatisfactionAnswer::query()
            ->with('response:id,created_at,answered_on')
            ->where('question_type', 'rating')
            ->whereNotNull('score')
            ->get()
            ->filter(function ($answer) use ($filters) {
                $date = $answer->response?->answered_on ?: $answer->response?->created_at;
                if (! $date) return false;
                $jalali = $this->gregorianToJalaliDate(Carbon::parse($date));
                return $jalali >= $filters['from'] && $jalali <= $filters['to'];
            });

        $answersByQuestion = $answers->groupBy('question_key');
        // درصد هر سؤال = میانگین امتیازهای معتبر همان سؤال ÷ ۵ × ۱۰۰ (فرمول اصلی رضایت‌مندی).
        $questions = $configured->map(function ($question) use ($answersByQuestion) {
            $key = (string) ($question['id'] ?? '');
            $rows = $answersByQuestion->get($key, collect());
            $average = $rows->isEmpty() ? 0 : round((float) $rows->avg('score'), 1);

            return [
                'key' => $key,
                'question' => $question['title'] ?? $rows->first()?->question_label ?? $key,
                'total' => $rows->count(),
                'average' => $average,
                'percentage' => $rows->isEmpty() ? 0 : round($average / 5 * 100, 1),
            ];
        })->values();

        $responseAverages = $answers->groupBy('satisfaction_response_id')
            ->map(fn ($rows) => (float) $rows->avg('score'));
        $average = $responseAverages->isEmpty() ? 0 : round((float) $responseAverages->avg(), 1);

        return [
            'questions'=>$questions,
            'answers_count'=>$answers->count(),
            'responses_count'=>$responseAverages->count(),
            'average'=>$average,
            'percentage'=>$responseAverages->isEmpty() ? 0 : round($average / 5 * 100, 1),
        ];
    }

    /** همان مجموعهٔ شرکت‌کننده‌های کارت رضایت‌مندی در بازهٔ انتخابی. */
    public function satisfactionParticipants(array $filters): array
    {
        $rows = $this->satisfactionResponsesInRange($filters)->map(function (SatisfactionResponse $response) {
            $scored = $response->answers->whereNotNull('score')->where('question_type', 'rating');
            $average = $scored->isEmpty() ? null : round((float) $scored->avg('score'), 1);
            $answeredAt = $response->answered_on ?: $response->created_at;
            $jalali = $answeredAt ? $this->gregorianToJalaliDate(Carbon::parse($answeredAt)) : null;

            return [
                'id' => $response->id,
                'patient_id' => $response->patient_id,
                'patient' => $this->satisfactionParticipantName($response),
                'phone' => $this->satisfactionParticipantPhone($response),
                'file_number' => $this->satisfactionParticipantFileNumber($response),
                'answered_on' => $jalali,
                'average_score' => $average,
                'percentage' => $average === null ? null : round($average / 5 * 100, 1),
            ];
        })->values();

        return [
            'rows' => $rows,
            'total' => $rows->count(),
        ];
    }

    public function satisfactionParticipantDetail(int $responseId, array $filters): ?array
    {
        $response = SatisfactionResponse::query()
            ->with([
                'answers:id,satisfaction_response_id,question_key,question_label,question_type,option_key,answer_value,score',
                'appointment:id,month,day_num,lastname,phone,file_number,doctor,completed_at',
                'patient:id,first_name,last_name,phone,file_number',
            ])
            ->find($responseId);

        if (! $response || ! $this->satisfactionResponseInRange($response, $filters)) {
            return null;
        }

        $invitation = $response->appointment_id
            ? SatisfactionInvitation::query()->where('appointment_id', $response->appointment_id)->first()
            : null;
        $snapshot = $invitation?->form_snapshot ?? [];
        $questions = collect($snapshot['questions'] ?? [])->keyBy('id');
        $defaultLabels = ['excellent' => 'عالی', 'good' => 'خوب', 'average' => 'متوسط', 'bad' => 'بد', 'weak' => 'ضعیف'];

        $answers = $response->answers->map(function ($answer) use ($questions, $defaultLabels) {
            $question = $questions->get($answer->question_key, []);
            $option = collect($question['options'] ?? [])->firstWhere('value', $answer->option_key);
            $display = $answer->question_type === 'rating'
                ? ($option['label'] ?? $answer->answer_value ?? $defaultLabels[$answer->option_key] ?? '—')
                : ($answer->answer_value ?: '—');

            return [
                'id' => $answer->id,
                'question_key' => $answer->question_key,
                'question' => $answer->question_label,
                'type' => $answer->question_type,
                'option_key' => $answer->option_key,
                'answer' => $display,
                'score' => $answer->score,
            ];
        })->values();

        $scored = $response->answers->whereNotNull('score')->where('question_type', 'rating');
        $average = $scored->isEmpty() ? null : round((float) $scored->avg('score'), 1);
        $answeredAt = $response->answered_on ?: $response->created_at;

        return [
            'id' => $response->id,
            'patient_id' => $response->patient_id,
            'patient' => $this->satisfactionParticipantName($response),
            'phone' => $this->satisfactionParticipantPhone($response),
            'file_number' => $this->satisfactionParticipantFileNumber($response),
            'answered_on' => $answeredAt ? $this->gregorianToJalaliDate(Carbon::parse($answeredAt)) : null,
            'submitted_at' => $invitation?->answered_at?->toIso8601String()
                ?? $response->created_at?->toIso8601String(),
            'form_number' => $invitation?->id ?? $response->id,
            'appointment_id' => $response->appointment_id,
            'appointment' => $response->appointment,
            'average_score' => $average,
            'percentage' => $average === null ? null : round($average / 5 * 100, 1),
            'answers' => $answers,
        ];
    }

    private function satisfactionResponsesInRange(array $filters): Collection
    {
        return SatisfactionResponse::query()
            ->with([
                'answers:id,satisfaction_response_id,question_key,question_label,question_type,option_key,answer_value,score',
                'appointment:id,month,day_num,lastname,phone,file_number,doctor,completed_at',
                'patient:id,first_name,last_name,phone,file_number',
            ])
            ->latest('id')
            ->get()
            ->filter(fn (SatisfactionResponse $response) => $this->satisfactionResponseInRange($response, $filters))
            ->filter(function (SatisfactionResponse $response) {
                return $response->answers
                    ->where('question_type', 'rating')
                    ->whereNotNull('score')
                    ->isNotEmpty();
            })
            ->values();
    }

    private function satisfactionResponseInRange(SatisfactionResponse $response, array $filters): bool
    {
        $date = $response->answered_on ?: $response->created_at;
        if (! $date) {
            return false;
        }
        $jalali = $this->gregorianToJalaliDate(Carbon::parse($date));

        return $jalali >= $filters['from'] && $jalali <= $filters['to'];
    }

    private function satisfactionParticipantName(SatisfactionResponse $response): string
    {
        $patient = $response->patient;
        if ($patient) {
            $name = trim(trim((string) ($patient->first_name ?? '')).' '.trim((string) ($patient->last_name ?? '')));
            if ($name !== '') {
                return $name;
            }
        }

        $appointmentName = trim((string) ($response->appointment?->lastname ?? ''));

        return $appointmentName !== '' ? $appointmentName : 'بدون نام';
    }

    private function satisfactionParticipantPhone(SatisfactionResponse $response): string
    {
        $phone = trim((string) ($response->patient?->phone ?? $response->appointment?->phone ?? ''));

        return $phone !== '' ? $phone : '—';
    }

    private function satisfactionParticipantFileNumber(SatisfactionResponse $response): string
    {
        $file = trim((string) ($response->patient?->file_number ?? $response->appointment?->file_number ?? ''));

        return $file !== '' ? $file : '—';
    }

    private function gregorianToJalaliDate($date): string
    {
        $year=(int)$date->format('Y'); $month=(int)$date->format('n'); $day=(int)$date->format('j');
        $offsets=[0,31,59,90,120,151,181,212,243,273,304,334];
        $leap=$month>2?$year+1:$year;
        $days=355666+365*$year+intdiv($leap+3,4)-intdiv($leap+99,100)+intdiv($leap+399,400)+$day+$offsets[$month-1];
        $jy=-1595+33*intdiv($days,12053); $days%=12053; $jy+=4*intdiv($days,1461); $days%=1461;
        if($days>365){$jy+=intdiv($days-1,365);$days=($days-1)%365;}
        $jm=$days<186?1+intdiv($days,31):7+intdiv($days-186,30);
        $jd=1+($days<186?$days%31:($days-186)%30);
        return sprintf('%04d-%02d-%02d',$jy,$jm,$jd);
    }

    public function loyaltyReport(array $filters, ?callable $progress = null): array
    {
        $result = [];
        foreach ([3, 6] as $index => $months) {
            $to = $filters['to'];
            [$year, $month] = array_map('intval', explode('-', substr($to, 0, 7)));
            $absolute = $year * 12 + ($month - 1) - ($months - 1);
            $from = sprintf('%04d-%02d-01', intdiv($absolute, 12), ($absolute % 12) + 1);
            $periodFilters = [...$filters, 'from'=>$from, 'to'=>$to];
            $visits = [];
            foreach ($this->appointments($periodFilters)->lazyById(500) as $appointment) {
                if (! $this->isRevenueRecognized($appointment)) continue;
                $key = $appointment->file_number ? 'f:'.$appointment->file_number : ($appointment->phone ? 'p:'.$appointment->phone : null);
                if ($key) $visits[$key] = ($visits[$key] ?? 0) + 1;
                if ($key) $this->audienceRemember($months.':'.$key, $appointment);
            }
            foreach ($this->audience === null ? [] : $visits as $key => $count) {
                $this->audienceAddKeys($months.':total', [$months.':'.$key]);
                $this->audienceAddKeys($months.($count >= 2 ? ':returned' : ':churned'), [$months.':'.$key]);
            }
            $total = count($visits);
            $returned = count(array_filter($visits, fn (int $count) => $count >= 2));
            $result[(string) $months] = [
                'months'=>$months,'from'=>$from,'to'=>$to,'total'=>$total,'returned'=>$returned,
                'churned'=>max(0,$total-$returned),'return_rate'=>$total ? round($returned/$total*100,1) : 0,
            ];
            if ($progress) $progress($index === 0 ? 55 : 95, $index === 0 ? 'محاسبه بازگشت شش‌ماهه' : 'نهایی‌سازی نرخ بازگشت و ریزش');
        }
        return $result;
    }

    public function drilldown(string $metric, array $filters): array
    {
        if (in_array($metric, ['recognized_revenue', 'cash_collected'], true)) {
            $rows = $this->appointments($filters)->get()->filter(fn ($row) => $this->isRevenueRecognized($row));
            $ledgerReceipts = $metric === 'cash_collected' ? $this->ledgerReceipts($rows->pluck('id')) : collect();
            if ($metric === 'recognized_revenue') {
                $this->primeReceipts($rows->pluck('id'));
                $rows = $rows->filter(fn ($row) => $this->incomeValue($row) > 0);
            }
            $amount = fn ($row) => $metric === 'cash_collected'
                ? $this->receivedAmount($row, $ledgerReceipts)
                : $this->incomeValue($row);
            return ['metric'=>$metric, 'rows'=>$rows->map(fn ($row) => ['id'=>$row->id,'date'=>$this->dateOf($row),'patient'=>$this->patientName($row),'status'=>$row->status,'done'=>$row->done,'amount'=>round($amount($row))])->values(), 'total'=>round($rows->sum($amount))];
        }
        if ($metric === 'receivables') {
            $rows = $this->appointments($filters)->get()->filter(fn ($row) => $this->isRevenueRecognized($row));
            $ledgerReceipts = $this->ledgerReceipts($rows->pluck('id'));
            $debtors = $rows->map(function ($row) use ($ledgerReceipts) {
                $amount = $this->outstandingReceivable($row, $ledgerReceipts);
                if ($amount <= 0) {
                    return null;
                }

                $service = $this->appointmentServiceNames($row);

                return [
                    'id' => $row->id,
                    'patient' => $this->patientName($row),
                    'phone' => $this->phoneLabel($row),
                    'debt_date' => $this->dateOf($row),
                    'amount' => round($amount),
                    'service' => $service,
                    'reason' => $service,
                ];
            })->filter()->values();

            return ['metric' => $metric, 'rows' => $debtors, 'total' => round((float) $debtors->sum('amount'))];
        }
        if ($metric === 'advertising') {
            $rows = $this->campaignAdvertisingCosts($filters)->map(fn ($row) => [
                'id' => (int) $row->campaign_id,
                'name' => trim((string) ($row->campaign->name ?? '')) ?: 'بدون نام',
                'amount' => round((float) $row->amount),
                'date' => (string) $row->occurred_on,
            ])->values();

            return ['metric' => $metric, 'rows' => $rows, 'total' => round((float) $rows->sum('amount'))];
        }
        if (in_array($metric, ['discount_total', 'discounts'], true)) {
            $rows = $this->appointments($filters)->get()
                ->filter(fn ($row) => $this->isRevenueRecognized($row) && $this->number($row->discount) > 0)
                ->map(fn ($row) => [
                    'id' => $row->id,
                    'date' => $this->dateOf($row),
                    'amount' => round($this->number($row->discount)),
                    'reason' => trim((string) ($row->description ?? '')) ?: 'تخفیف نوبت',
                    'service' => $this->appointmentServiceNames($row),
                    'patient' => $this->patientName($row),
                ])->values();

            return ['metric' => 'discount_total', 'rows' => $rows, 'total' => round((float) $rows->sum('amount'))];
        }
        if ($metric === 'forecast_revenue') {
            $today = (new JalaliMonthWindow)->endingToday(1)['to'];
            $month = substr($today, 0, 7);
            [$year, $m] = array_map('intval', explode('-', $month));
            $previous = sprintf('%04d-%02d', $m === 1 ? $year - 1 : $year, $m === 1 ? 12 : $m - 1);
            $prior = Appointment::query()->where('month', $previous)->select(['id', 'status', 'amount', 'services'])->lazyById(500);
            $rate = $this->statusCounts($prior)['rate'] / 100;
            $scheduled = $this->appointments($filters)->get()
                ->filter(fn ($row) => AppointmentStatuses::isScheduledForReports($row->status) && $this->dateOf($row) >= $today);
            $grossTotal = $scheduled->sum(fn ($row) => $this->appointmentValue($row));
            $rows = $scheduled->map(function ($row) use ($rate) {
                $gross = $this->appointmentValue($row);

                return [
                    'id' => $row->id,
                    'patient' => $this->patientName($row),
                    'phone' => $this->phoneLabel($row),
                    'date' => $this->dateOf($row),
                    'time' => trim((string) ($row->time ?? '')) ?: '—',
                    'service' => $this->appointmentServiceNames($row),
                    'amount' => round($gross * (1 - $rate)),
                    'gross_amount' => round($gross),
                ];
            })->values();

            return [
                'metric' => $metric,
                'rows' => $rows,
                'total' => round($grossTotal * (1 - $rate)),
                'cancellation_rate' => round($rate * 100, 1),
            ];
        }
        if ($metric === 'expenses') {
            $rows = $this->otherClinicExpensesQuery($filters)
                ->orderByDesc('occurred_on')
                ->orderByDesc('id')
                ->get(['id', 'title', 'amount', 'invoice_number', 'occurred_on', 'party', 'category', 'payment_status', 'note', 'campaign_id']);
            return [
                'metric' => $metric,
                'rows' => $rows->map(fn (Expense $row) => [
                    ...$this->expenseDetailRow($row),
                    'date' => (string) $row->occurred_on,
                    'campaign_id' => $row->campaign_id,
                ])->values(),
                'total' => round((float) $rows->sum('amount')),
            ];
        }
        if ($metric === 'cancellation') {
            $rows = $this->appointments($filters)->get()->filter(fn ($row) => in_array(trim((string) $row->status), ['آمد', 'کنسل شد', 'پاسخ نداد'], true));
            return ['metric'=>$metric,'rows'=>$rows->map(fn($row)=>['id'=>$row->id,'date'=>$this->dateOf($row),'patient'=>$this->patientName($row),'status'=>$row->status])->values(),'summary'=>$this->statusCounts($rows)];
        }
        abort(404, 'جزئیات این شاخص تعریف نشده است.');
    }

    public function topServicesReport(array $filters): array
    {
        $appointments = $this->appointments($filters)
            ->where('done', 'انجام شد')
            ->get()
            ->filter(fn ($appointment) => $this->isRevenueRecognized($appointment));

        if ($appointments->isEmpty()) {
            return ['rows' => [], 'totals' => ['revenue' => 0, 'material_cost' => 0, 'commission' => 0, 'profit' => 0]];
        }

        $appointmentIds = $appointments->pluck('id');
        $this->primeReceipts($appointmentIds);
        $earningLines = ResourceEarningLine::query()
            ->whereIn('appointment_id', $appointmentIds)
            ->where('status', 'active')
            ->whereIn('resource_type', ['doctor', 'staff'])
            ->whereIn('earning_type', ResourceEarningLine::COMMISSION_TYPES)
            ->get()
            ->groupBy('appointment_id');

        $serviceNames = $appointments->flatMap(function (Appointment $appointment) {
            return collect($appointment->services ?: [])->flatMap(function ($service) {
                $service = is_array($service) ? $service : [];
                return collect([$service['name'] ?? $service['service'] ?? null])
                    ->merge(collect($service['addons'] ?? [])->map(fn ($addon) => is_array($addon) ? ($addon['name'] ?? null) : null));
            });
        })->map(fn ($name) => trim((string) $name))->filter()->unique()->values();
        $inventoryIds = $appointments->flatMap(function (Appointment $appointment) {
            return collect($appointment->services ?: [])->flatMap(function ($service) {
                $service = is_array($service) ? $service : [];
                return collect([$service['inventory_id'] ?? null])
                    ->merge(collect($service['addons'] ?? [])->map(fn ($addon) => is_array($addon) ? ($addon['inventory_id'] ?? null) : null));
            });
        })->filter()->unique()->values();

        $inventoryRows = Inventory::query()->where(function (Builder $query) use ($serviceNames, $inventoryIds) {
            $query->whereIn('name', $serviceNames);
            if ($inventoryIds->isNotEmpty()) $query->orWhereIn('id', $inventoryIds);
        })->get();
        $inventoriesByName = $inventoryRows->keyBy('name');
        $inventoriesById = $inventoryRows->keyBy('id');
        $materialPrices = $this->materialPrices();
        $rows = [];

        foreach ($appointments as $appointment) {
            $appointmentLines = $earningLines->get($appointment->id, collect());
            $calculatedLines = [];
            foreach (array_values($appointment->services ?: []) as $index => $service) {
                $service = is_array($service) ? $service : [];
                $lines = [[$service, false]];
                foreach (array_values($service['addons'] ?? []) as $addon) {
                    $lines[] = [is_array($addon) ? $addon : [], true];
                }

                foreach ($lines as [$line, $isAddon]) {
                    $name = trim((string) ($line['name'] ?? $line['service'] ?? ''));
                    if ($name === '') continue;

                    $matched = $appointmentLines->filter(fn (ResourceEarningLine $earning) =>
                        (int) $earning->service_line_index === $index
                        && (bool) $earning->is_addon === $isAddon
                        && trim((string) $earning->service_name) === $name
                    );
                    $inventory = (! empty($line['inventory_id']) ? $inventoriesById->get((int) $line['inventory_id']) : null)
                        ?: $inventoriesByName->get($name);
                    $quantity = $this->serviceQuantity($line);
                    if ($quantity <= 0) continue;
                    $gross = $matched->isNotEmpty()
                        ? (float) $matched->max('gross_amount')
                        : $this->number($line['price'] ?? $line['amount'] ?? $inventory?->amount ?? 0) * $quantity;
                    $adjustment = max(0, $this->number($line['discount'] ?? 0));
                    $isSurcharge = ($line['adjustment_mode'] ?? '') === 'surcharge';
                    $revenue = $matched->isNotEmpty()
                        ? (float) $matched->max('net_amount')
                        : max(0, $gross + ($isSurcharge ? $adjustment : -min($adjustment, $gross)));
                    $materialCost = $matched->isNotEmpty()
                        ? (float) $matched->max('material_cost')
                        : $this->serviceMaterialCost([...$line, 'addons' => []], $materialPrices);
                    $commission = (float) $matched->sum('amount');

                    $calculatedLines[] = compact('name', 'quantity', 'revenue', 'materialCost', 'commission');
                }
            }

            // Appointment amount is already net of service discounts. Wallet is
            // a payment method, so add it back; debt never changes recognized revenue.
            $rawRevenue = collect($calculatedLines)->sum('revenue');
            // همان درآمد نوبت در خلاصهٔ گزارش، تا جمع خدمات با درآمد کل یکی باشد.
            // فقط پولِ دریافت‌شدهٔ نوبت بین خدماتش تقسیم می‌شود.
            $targetRevenue = $this->incomeValue($appointment);
            // انجام‌شده ولی دریافت‌نشده؛ علت رایج سود منفی، چون مواد و پورسانت کامل کم می‌شوند.
            $unpaidTotal = max(0, $this->appointmentValue($appointment) - $targetRevenue);
            $weightTotal = collect($calculatedLines)->sum(fn (array $line) => max(1, $line['quantity']));

            foreach ($calculatedLines as $calculated) {
                $share = $rawRevenue > 0
                    ? $calculated['revenue'] / $rawRevenue
                    : ($weightTotal > 0 ? max(1, $calculated['quantity']) / $weightTotal : 0);
                $revenue = $targetRevenue * $share;
                $name = $calculated['name'];
                $rows[$name] ??= ['name'=>$name, 'count'=>0, 'revenue'=>0, 'material_cost'=>0, 'commission'=>0, 'profit'=>0, 'unpaid'=>0];
                $rows[$name]['unpaid'] += $unpaidTotal * $share;
                $rows[$name]['count'] += $calculated['quantity'];
                $rows[$name]['revenue'] += $revenue;
                $rows[$name]['material_cost'] += $calculated['materialCost'];
                $rows[$name]['commission'] += $calculated['commission'];
                $rows[$name]['profit'] += $revenue - $calculated['materialCost'] - $calculated['commission'];
                $this->audienceAdd($name, $appointment, $revenue);
            }
        }

        $result = collect($rows)->map(fn (array $row) => [
            ...$row,
            'count' => round($row['count'], 3),
            'revenue' => round($row['revenue']),
            'material_cost' => round($row['material_cost']),
            'commission' => round($row['commission']),
            'profit' => round($row['profit']),
            'unpaid' => round($row['unpaid']),
        ])->sortByDesc('revenue')->values();

        return [
            'rows' => $result,
            'sections' => $this->sectionTotals($result),
            'totals' => [
                'revenue' => (int) $result->sum('revenue'),
                'material_cost' => (int) $result->sum('material_cost'),
                'commission' => (int) $result->sum('commission'),
                'profit' => (int) $result->sum('profit'),
            ],
        ];
    }

    /** درآمد و سود هر بخش اصلی خدمات (گروه بالادستی در انبار) از جمع خدمات همان بخش. */
    private function sectionTotals(Collection $serviceRows): array
    {
        $sections = InventorySection::query()->get(['id', 'parent_id', 'name'])->keyBy('id');
        $rootName = function (?int $sectionId) use ($sections): string {
            $section = $sectionId ? $sections->get($sectionId) : null;
            for ($guard = 0; $section && $section->parent_id && $guard < 10; $guard++) {
                $section = $sections->get($section->parent_id) ?? $section;
            }
            return trim((string) ($section?->name ?? '')) ?: 'بدون بخش';
        };
        $sectionByService = Inventory::query()->whereIn('name', $serviceRows->pluck('name'))->get(['name', 'section_id'])
            ->mapWithKeys(fn (Inventory $item) => [$item->name => $rootName($item->section_id)]);

        $this->audienceSections = $serviceRows->mapWithKeys(fn (array $row) => [$row['name'] => $sectionByService->get($row['name'], 'بدون بخش')])->all();

        return $serviceRows->groupBy(fn (array $row) => $sectionByService->get($row['name'], 'بدون بخش'))
            ->map(fn (Collection $rows, string $name) => [
                'name' => $name,
                'revenue' => (int) $rows->sum('revenue'),
                'material_cost' => (int) $rows->sum('material_cost'),
                'commission' => (int) $rows->sum('commission'),
                'profit' => (int) $rows->sum('profit'),
                'unpaid' => (int) $rows->sum('unpaid'),
            ])->filter(fn (array $row) => $row['revenue'] != 0 || $row['profit'] != 0)->sortByDesc('revenue')->values()->all();
    }

    private function appointments(array $filters): Builder
    {
        return Appointment::query()->select([
            'id', 'month', 'day_num', 'lastname', 'phone', 'file_number', 'time', 'description',
            'status', 'done', 'amount', 'wallet_applied', 'debt', 'discount', 'services', 'payment_details', 'source', 'campaign_id',
            'new_customer', 'doctor', 'consultant', 'completed_at', 'created_at',
        ])->where(function(Builder $q) use($filters) {
            [$fm,$fd]=[substr($filters['from'],0,7),(int)substr($filters['from'],8,2)]; [$tm,$td]=[substr($filters['to'],0,7),(int)substr($filters['to'],8,2)];
            $q->where(fn($x)=>$x->where('month','>',$fm)->orWhere(fn($y)=>$y->where('month',$fm)->where('day_num','>=',$fd)))
              ->where(fn($x)=>$x->where('month','<',$tm)->orWhere(fn($y)=>$y->where('month',$tm)->where('day_num','<=',$td)));
        })->when($filters['doctor'],fn($q,$v)=>$q->where('doctor',$v))->when($filters['consultant'],fn($q,$v)=>$q->where('consultant',$v))->when($filters['campaign_id'],fn($q,$v)=>$q->where('campaign_id',$v))->when($filters['status'],fn($q,$v)=>$q->whereIn('status',$v))->when($filters['done'],fn($q,$v)=>$q->whereIn('done',$v));
    }

    private function statusCounts($rows): array
    {
        $arrived=$rows->filter(fn($r)=>trim((string) $r->status)==='آمد')->count();
        $cancelled=$rows->filter(fn($r)=>trim((string) $r->status)==='کنسل شد')->count();
        $noAnswer=$rows->filter(fn($r)=>trim((string) $r->status)==='پاسخ نداد')->count();
        $base=$arrived+$cancelled+$noAnswer;
        return ['arrived'=>$arrived,'cancelled'=>$cancelled,'no_answer'=>$noAnswer,'eligible'=>$base,'rate'=>$base?round((($cancelled+$noAnswer)/$base)*100,1):0];
    }

    private function forecast(array $filters, $appointments): array
    {
        $today=(new JalaliMonthWindow)->endingToday(1)['to'];
        $month=substr($today,0,7); [$year,$m]=array_map('intval',explode('-',$month)); $previous=sprintf('%04d-%02d',$m===1?$year-1:$year,$m===1?12:$m-1);
        $prior=Appointment::query()->where('month',$previous)->select(['id','status','amount','services'])->lazyById(500); $rate=$this->statusCounts($prior)['rate']/100;
        $scheduled=$appointments->filter(fn($r)=>AppointmentStatuses::isScheduledForReports($r->status) && $this->dateOf($r)>=$today);
        $gross=$scheduled->sum(fn($r)=>$this->appointmentValue($r));
        return ['scheduled_value'=>round($gross),'previous_month_cancellation_rate'=>round($rate*100,1),'value'=>round($gross*(1-$rate))];
    }

    private function resourceCosts(array $filters): array
    {
        $months = $this->monthsBetween($filters['from'], $filters['to']);
        // پورسانت فقط برای نوبت‌های همین بازه؛ ردیف‌های ماهانه (پاداش پلکانی و حضور و غیاب) کامل می‌آیند.
        $rangeAppointmentIds = $this->appointments($filters)->pluck('id');
        $lines = ResourceEarningLine::query()
            ->whereIn('month', $months)
            ->where('status', 'active')
            ->where(fn (Builder $nested) => $nested->whereNull('appointment_id')->orWhereIn('appointment_id', $rangeAppointmentIds))
            ->get()
            ->groupBy(fn ($row) => $row->resource_type.'-'.$row->resource_id);
        $adjustments = ResourceAdjustment::query()->whereIn('month', $months)->get()
            ->groupBy(fn ($row) => $row->resource_type.'-'.$row->resource_id);
        $resources = collect();
        foreach (Doctor::query()->get() as $doctor) $resources->put('doctor-'.$doctor->id, ['type'=>'doctor','id'=>$doctor->id,'name'=>$doctor->name,'base_salary'=>$this->number($doctor->salary)]);
        foreach (Staff::query()->get() as $staff) $resources->put('staff-'.$staff->id, ['type'=>'staff','id'=>$staff->id,'name'=>$staff->name,'base_salary'=>$this->number($staff->salary)]);
        foreach ($lines as $key => $items) if (! $resources->has($key)) $resources->put($key, ['type'=>$items->first()->resource_type,'id'=>$items->first()->resource_id,'name'=>$items->first()->resource_name,'base_salary'=>0]);
        foreach ($adjustments as $key => $items) if (! $resources->has($key)) $resources->put($key, ['type'=>$items->first()->resource_type,'id'=>$items->first()->resource_id,'name'=>'پرسنل حذف‌شده','base_salary'=>0]);
        $salaryRatio = $this->salaryRatio($filters);
        $rows = $resources->map(function ($resource, $key) use ($lines, $adjustments, $salaryRatio) {
            $items = $lines->get($key, collect());
            $savedSalary = (float) $items->where('earning_type', 'salary')->sum('amount');
            $salary = $savedSalary ?: $resource['base_salary'] * $salaryRatio;
            $commission = (float) $items->whereIn('earning_type', [...ResourceEarningLine::COMMISSION_TYPES, ResourceEarningLine::REFERRAL_TYPE, 'sales_bonus'])->sum('amount');
            $referralCommission = (float) $items->where('earning_type', ResourceEarningLine::REFERRAL_TYPE)->sum('amount');
            $salesBonus = (float) $items->where('earning_type', 'sales_bonus')->sum('amount');
            $attendance = (float) $items->whereIn('earning_type', ['attendance_overtime','attendance_shortage','attendance_absence'])->sum('amount');
            $adjustment = (float) $adjustments->get($key, collect())->sum('amount');
            $total = $salary + $commission + $attendance + $adjustment;
            // تارگت از پله‌های فروش منابع می‌آید؛ تحقق = وجود پاداش پلکانی در همان بازه.
            return [
                'type'=>$resource['type'],'id'=>$resource['id'],'name'=>$resource['name'],
                'salary'=>round($salary),'commission'=>round($commission),'referral_commission'=>round($referralCommission),
                'attendance'=>round($attendance),'adjustment'=>round($adjustment),'total'=>round($total),
                'sales_bonus'=>round($salesBonus),
                'target'=>null,
                'target_reached'=>$resource['type']==='staff' ? $salesBonus > 0 : null,
            ];
        })->values();
        // هزینهٔ منابعی که به یک نوبت مشخص وصل است (پورسانت‌ها) برای تایم‌لاین روزانهٔ سود.
        $countedTypes = ['salary', ...ResourceEarningLine::COMMISSION_TYPES, ResourceEarningLine::REFERRAL_TYPE, 'sales_bonus', 'attendance_overtime', 'attendance_shortage', 'attendance_absence'];
        $appointmentCosts = $lines->flatten(1)
            ->filter(fn ($line) => $line->appointment_id && in_array($line->earning_type, $countedTypes, true))
            ->groupBy('appointment_id')
            ->map(fn ($items) => (float) $items->sum('amount'));
        return ['resources'=>$rows,'doctor_total'=>$rows->where('type','doctor')->sum('total'),'staff_total'=>$rows->where('type','staff')->sum('total'),'appointment_costs'=>$appointmentCosts];
    }

    private function campaigns(array $filters, Collection $expenses): Collection
    {
        $appointmentCounts = $this->appointments($filters)
            ->whereNotNull('campaign_id')
            ->select('campaign_id')
            ->selectRaw('COUNT(*) AS aggregate_count')
            ->groupBy('campaign_id')
            ->pluck('aggregate_count', 'campaign_id');
        $expenseRows = $expenses->whereNotNull('campaign_id')->groupBy(fn ($row) => (string) $row->campaign_id);

        return Campaign::query()->where(fn (Builder $query) => $query->whereNull('note')->orWhere('note', '!=', '__system_general_followups__'))->get()->map(function (Campaign $campaign) use ($appointmentCounts, $expenseRows): array {
            $payload = is_array($campaign->ui_payload) ? $campaign->ui_payload : [];
            $rows = collect($payload['rows'] ?? [])->filter(fn ($row) => CampaignFollowupNotes::rowHasDescription($row) || collect([
                'fullName','phone','contactDate','followUpDate','gender','consultant',
                'source','status','interest','reason',
            ])->contains(fn ($key) => trim((string) data_get($row, $key, '')) !== ''));
            $scoredRows = $rows->filter(fn ($row) => filled(data_get($row, 'status')) || filled(data_get($row, 'interest')));
            $score = $scoredRows->sum(function ($row): int {
                $points = match ((string) data_get($row, 'status')) {
                    'پاسخ داد' => 20, 'پیگیری' => 10, 'اشتباه' => -5, default => 0,
                };
                $interest = $this->normalizeCampaignInterest(data_get($row, 'interest'));
                return $points + match ($interest) {
                    '1' => 15, '2' => 35, '3' => 60, 'ok' => 80, default => 0,
                };
            });
            $quality = $scoredRows->isNotEmpty() ? max(0, min(100, round($score / $scoredRows->count()))) : 0;
            $interestCounts = ['1' => 0, '2' => 0, '3' => 0];
            foreach ($rows as $row) {
                $interest = $this->normalizeCampaignInterest(data_get($row, 'interest'));
                if (array_key_exists($interest, $interestCounts)) $interestCounts[$interest]++;
            }
            $campaignAppointments = (int) ($appointmentCounts[$campaign->id] ?? 0);
            $cost = (float) $expenseRows->get((string) $campaign->id, collect())->sum('amount');

            return [
                'campaign_id' => $campaign->id,
                'name' => $campaign->name,
                'date' => $campaign->starts_on,
                'cost' => round($cost),
                'appointments' => $campaignAppointments,
                'cac' => $campaignAppointments > 0 ? round($cost / $campaignAppointments) : null,
                'quality' => $quality,
                'quality_label' => $quality >= 75 ? 'عالی' : ($quality >= 50 ? 'خوب' : ($quality >= 25 ? 'متوسط' : 'ضعیف')),
                'leads' => $rows->count(),
                'interest_counts' => $interestCounts,
            ];
        })->sortByDesc('quality')->values();
    }

    private function normalizeCampaignInterest(mixed $value): string
    {
        $value = trim((string) $value);
        if (in_array($value, ['1','کم','low'], true)) return '1';
        if (in_array($value, ['2','متوسط','medium'], true)) return '2';
        if (in_array($value, ['3','زیاد','high'], true)) return '3';
        if (in_array($value, ['ok','وقت داده شد','وقت داده‌شد','نوبت داده شد'], true)) return 'ok';
        return '';
    }
    private function channels($completed, Collection $expenses): Collection
    {
        $rows = [];
        foreach ($completed as $appointment) {
            if (! $this->isCompleted($appointment)) continue;
            $name = trim((string) $appointment->source) ?: 'بدون کانال';
            $rows[$name] ??= ['name'=>$name,'completed'=>0,'revenue'=>0,'cost'=>0,'cost_per_completed'=>null,'ratio'=>null];
            $rows[$name]['completed']++;
            $rows[$name]['revenue'] += $this->incomeValue($appointment);
        }
        foreach ($expenses as $expense) {
            $payload = is_array($expense->campaign?->ui_payload) ? $expense->campaign->ui_payload : [];
            $name = $expense->campaign_id
                ? (trim((string) ($payload['source'] ?? $payload['sourceName'] ?? '')) ?: 'بدون کانال')
                : self::UNASSIGNED_ADVERTISING;
            $rows[$name] ??= ['name'=>$name,'completed'=>0,'revenue'=>0,'cost'=>0,'cost_per_completed'=>null,'ratio'=>null];
            $rows[$name]['cost'] += (float) $expense->amount;
        }
        return collect($rows)->map(function ($row): array {
            $completedCount = (int) $row['completed'];
            $cost = (float) $row['cost'];
            $revenue = (float) $row['revenue'];
            return [
                ...$row,
                'cost' => round($cost),
                'revenue' => round($revenue),
                'cost_per_completed' => $completedCount > 0 ? round($cost / $completedCount) : null,
                'ratio' => $cost > 0 ? round($revenue / $cost, 2) : null,
            ];
        })->sortByDesc('completed')->values();
    }
    private function advertisingRoi(array $filters): array
    {
        $this->primeReceiptsFor($this->appointments($filters)->where('done', 'انجام شد'));
        $costs = $this->campaignAdvertisingCosts($filters)
            ->groupBy(fn ($row) => substr((string) $row->occurred_on, 0, 7))
            ->map(fn ($rows) => (float) $rows->sum('amount'));
        // درآمد تبلیغات: نوبت‌های انجام‌شده‌ای که کانالشان کانال یکی از کمپین‌هاست (مثلاً اینستاگرام).
        $advertisingChannels = $this->campaignChannels()->map(fn ($name) => mb_strtolower(trim($name)))->unique();
        $revenues = [];
        $this->appointments($filters)->lazyById(500)->each(function ($appointment) use (&$revenues, $advertisingChannels) {
            if (! $this->isCompleted($appointment)) return;
            if (! $advertisingChannels->contains(mb_strtolower(trim((string) $appointment->source)))) return;
            $month = (string) $appointment->month;
            $revenues[$month] = ($revenues[$month] ?? 0) + $this->incomeValue($appointment);
        });
        $timeline = collect($this->monthsBetween($filters['from'], $filters['to']))->map(fn ($month) => [
            'month' => $month,
            'cost' => round((float) ($costs[$month] ?? 0)),
            'revenue' => round((float) ($revenues[$month] ?? 0)),
        ]);
        $cost = (float) $timeline->sum('cost');
        $revenue = (float) $timeline->sum('revenue');

        return [
            'cost' => round($cost),
            'revenue' => round($revenue),
            'ratio' => $cost > 0 ? round($revenue / $cost, 2) : null,
            'returned' => $cost > 0 && $revenue >= $cost,
            'timeline' => $timeline,
        ];
    }

    private function customerAcquisition(array $filters): array
    {
        $advertisingCosts = $this->campaignAdvertisingCosts($filters);
        $campaignCosts = $advertisingCosts->mapWithKeys(fn ($row) => [$row->campaign_id => $row->amount]);
        $campaigns = Campaign::query()
            ->where(fn (Builder $query) => $query->whereNull('note')->orWhere('note', '!=', '__system_general_followups__'))
            ->get(['id', 'name', 'budget', 'ui_payload'])
            ->map(function (Campaign $campaign) use ($filters, $campaignCosts): array {
            $payload = is_array($campaign->ui_payload) ? $campaign->ui_payload : [];
            $rows = collect($payload['rows'] ?? [])->filter(function ($row) use ($filters): bool {
                $date = $this->campaignContactDate(data_get($row, 'contactDate'));
                return $date !== null && $date >= $filters['from'] && $date <= $filters['to'];
            });
            $uniqueLeads = $rows->map(fn ($row) => $this->campaignPhone(data_get($row, 'phone')))->filter()->unique();
            $bookedPhones = $rows
                ->filter(fn ($row) => $this->normalizeCampaignInterest(data_get($row, 'interest')) === 'ok')
                ->map(fn ($row) => $this->campaignPhone(data_get($row, 'phone')))
                ->filter()
                ->unique();
            // هزینه‌ای که موقع ساخت کمپین وارد شده (اگر کمپین در بازه شروع شده باشد).
            $cost = (float) ($campaignCosts[$campaign->id] ?? 0);
            $appointments = $bookedPhones->count();
            $leadCount = $uniqueLeads->count();

            return [
                'campaign_id' => (int) $campaign->id,
                'name' => $campaign->name ?: 'کمپین',
                'advertising_cost' => round($cost),
                'budget' => round((float) $campaign->budget),
                'appointments' => $appointments,
                'cost_per_appointment' => $appointments > 0 ? round($cost / $appointments) : null,
                'leads' => $leadCount,
                'acquisition_rate' => $leadCount > 0 ? round(($appointments / $leadCount) * 100, 1) : null,
            ];
        // The selected range is based on contact rows. A campaign with no
        // uniquely identifiable lead in the range must not contribute its
        // full creation cost to that range.
        })->filter(fn (array $row) => $row['leads'] > 0)->values();
        // کل هزینهٔ تبلیغات بازه: هزینهٔ کمپین‌هایی که در بازه شروع شده‌اند.
        $totalCost = (float) $advertisingCosts->sum('amount');
        $totalAppointments = (int) $campaigns->sum('appointments');
        $totalLeads = (int) $campaigns->sum('leads');

        return [
            'advertising_cost' => round($totalCost),
            'appointments' => $totalAppointments,
            'cost_per_appointment' => $totalAppointments > 0 ? round($totalCost / $totalAppointments) : null,
            'leads' => $totalLeads,
            'acquisition_rate' => $totalLeads > 0 ? round(($totalAppointments / $totalLeads) * 100, 1) : null,
            'campaigns' => $campaigns->all(),
        ];
    }

    private function campaignPhone(mixed $value): string
    {
        return preg_replace('/\D+/', '', strtr(trim((string) $value), [
            '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
            '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
        ])) ?: '';
    }

    private function campaignContactDate(mixed $value): ?string
    {
        $date = strtr(trim((string) $value), [
            '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','/'=>'-',
        ]);
        if (! preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $date, $parts)) return null;
        $year = (int) $parts[1];
        $month = (int) $parts[2];
        $day = (int) $parts[3];
        if ($year < 1700) return sprintf('%04d-%02d-%02d', $year, $month, $day);
        if (! checkdate($month, $day, $year)) return null;

        $offsets = [0,31,59,90,120,151,181,212,243,273,304,334];
        $leapYear = $month > 2 ? $year + 1 : $year;
        $days = 355666 + 365 * $year + intdiv($leapYear + 3, 4) - intdiv($leapYear + 99, 100)
            + intdiv($leapYear + 399, 400) + $day + $offsets[$month - 1];
        $jalaliYear = -1595 + 33 * intdiv($days, 12053);
        $days %= 12053;
        $jalaliYear += 4 * intdiv($days, 1461);
        $days %= 1461;
        if ($days > 365) {
            $jalaliYear += intdiv($days - 1, 365);
            $days = ($days - 1) % 365;
        }
        $jalaliMonth = $days < 186 ? 1 + intdiv($days, 31) : 7 + intdiv($days - 186, 30);
        $jalaliDay = 1 + ($days < 186 ? $days % 31 : ($days - 186) % 30);
        return sprintf('%04d-%02d-%02d', $jalaliYear, $jalaliMonth, $jalaliDay);
    }
    private function customerSegments($appointments, ?callable $progress = null, int $appointmentTotal = 0): Collection
    {
        $levels = collect([
            'silver' => ['key' => 'silver', 'label' => 'نقره‌ای', 'count' => 0, 'revenue' => 0],
            'blue' => ['key' => 'blue', 'label' => 'آبی', 'count' => 0, 'revenue' => 0],
            'gold' => ['key' => 'gold', 'label' => 'طلایی (CIP)', 'count' => 0, 'revenue' => 0],
            'problematic' => ['key' => 'problematic', 'label' => 'دردسرساز', 'count' => 0, 'revenue' => 0],
        ]);

        $customers = [];
        $processedAppointments = 0;
        foreach ($appointments as $appointment) {
            $processedAppointments++;
            $key = $appointment->file_number
                ? 'f:'.(string) $appointment->file_number
                : ($appointment->phone ? 'p:'.(string) $appointment->phone : null);
            if (! $key) continue;
            $customers[$key] ??= 0;
            $this->audienceRemember($key, $appointment);
            if ($this->isRevenueRecognized($appointment)) $customers[$key] += $this->incomeValue($appointment);
            if ($progress && $processedAppointments % 500 === 0) {
                $percent = $appointmentTotal ? 5 + (int) floor(($processedAppointments / $appointmentTotal) * 30) : 35;
                $progress(min(35, $percent), "بررسی {$processedAppointments} از {$appointmentTotal} نوبت");
            }
        }
        if ($customers === []) return $levels->values();

        // Scan patient records in small batches as well. Only matching patients
        // are decorated, and both patient models and their history are released
        // before the next batch is read.
        $patientTotal = Patient::query()->count();
        $processedPatients = 0;
        $matchedKeys = [];
        Patient::query()->select(['id', 'file_number', 'phone', 'customer_level'])
            ->chunkById(100, function (Collection $patients) use (&$levels, $customers, $progress, $patientTotal, &$processedPatients, &$matchedKeys) {
                $matching = $patients->filter(fn (Patient $patient) =>
                    ($patient->file_number && array_key_exists('f:'.$patient->file_number, $customers))
                    || ($patient->phone && array_key_exists('p:'.$patient->phone, $customers))
                )->values();
                $matching->chunk(25)->each(fn (Collection $chunk) => $this->customerLevels->decorate($chunk));
                foreach ($matching as $patient) {
                    // نوبت‌های یک بیمار ممکن است با پرونده یا فقط با تلفن ثبت شده باشند؛ هر دو جمع می‌شوند.
                    $keys = collect([$patient->file_number ? 'f:'.$patient->file_number : null, $patient->phone ? 'p:'.$patient->phone : null])
                        ->filter(fn ($key) => $key && array_key_exists($key, $customers) && ! array_key_exists($key, $matchedKeys));
                    if ($keys->isEmpty()) continue;
                    $level = in_array($patient->customer_level, ['silver', 'blue', 'gold', 'problematic'], true)
                        ? $patient->customer_level
                        : 'silver';
                    $row = $levels[$level];
                    $row['count']++;
                    $row['revenue'] += $keys->sum(fn ($key) => $customers[$key]);
                    $levels[$level] = $row;
                    $this->audienceAddKeys($level, $keys->all());
                    $keys->each(function ($key) use (&$matchedKeys) { $matchedKeys[$key] = true; });
                }
                $processedPatients += $patients->count();
                if ($progress && ($processedPatients % 500 === 0 || $processedPatients >= $patientTotal)) {
                    $percent = $patientTotal ? 40 + (int) floor(($processedPatients / $patientTotal) * 55) : 95;
                    $progress(min(95, $percent), "درجه‌بندی {$processedPatients} از {$patientTotal} مشتری");
                }
            });

        // مشتری‌ای که پرونده ندارد سطح خاصی ندارد و «نقره‌ای» حساب می‌شود؛ وگرنه درآمدش از گزارش جا می‌ماند.
        $unmatched = array_diff_key($customers, $matchedKeys);
        if ($unmatched !== []) {
            $row = $levels['silver'];
            $row['count'] += count($unmatched);
            foreach ($this->audience === null ? [] : array_keys($unmatched) as $key) $this->audienceAddKeys('silver', [(string) $key]);
            $row['revenue'] += array_sum($unmatched);
            $levels['silver'] = $row;
        }

        return $levels->map(function (array $row) {
            $row['revenue'] = round($row['revenue']);
            return $row;
        })->values();
    }
    private function loyalty($appointments): array
    {
        $currentKeys = $appointments
            ->filter(fn ($row) => $this->isRevenueRecognized($row))
            ->map(fn ($row) => $row->file_number ?: $row->phone)
            ->filter()->unique()->values();
        $customerKey = "COALESCE(NULLIF(file_number, ''), phone)";
        $paidHistory = $currentKeys->isEmpty() ? collect() : Appointment::query()
            ->where('done', 'انجام شد')
            ->whereIn(DB::raw($customerKey), $currentKeys->all())
            ->get(['id','file_number','phone','done','amount','wallet_applied','debt','services','payment_details'])
            ->filter(fn ($appointment) => $this->isRevenueRecognized($appointment));
        $loyal = $paidHistory
            ->groupBy(fn ($appointment) => $appointment->file_number ?: $appointment->phone)
            ->filter(fn ($visits) => $visits->count() >= 2)
            ->count();
        $allCompletedCustomers = Appointment::query()
            ->where('done', 'انجام شد')
            ->whereNotNull(DB::raw($customerKey))
            ->get(['id','file_number','phone','done','amount','wallet_applied','debt','services','payment_details'])
            ->filter(fn ($appointment) => $this->isRevenueRecognized($appointment))
            ->map(fn ($appointment) => $appointment->file_number ?: $appointment->phone)
            ->filter()->unique()->count();

        return [
            'completed_customers' => $currentKeys->count(),
            'loyal' => $loyal,
            'churned' => max(0, $allCompletedCustomers - $currentKeys->count()),
        ];
    }
    private function customers(array $filters): array
    {
        // جدید/قدیم بر اساس سابقهٔ پرداخت خدمت قبل از نوبت است، نه فقط پرچم ذخیره‌شده.
        $resolver = app(CustomerTypeResolver::class);
        $seen = [];
        $new = 0;
        $old = 0;
        foreach ($this->appointments($filters)->lazyById(500) as $appointment) {
            $key = trim((string) ($appointment->file_number ?: $appointment->phone));
            if ($key === '' || isset($seen[$key])) continue;
            $seen[$key] = true;
            if ($resolver->isNewForAppointment($appointment)) $new++;
            else $old++;
        }

        return ['new' => $new, 'old' => $old];
    }

    /**
     * محاسبهٔ مستقل یک باکس از مجموعهٔ overview (گنجایش، جنسیت، جدید/قدیم، وضعیت، انجام کار، برترین مشتریان).
     * هر part فقط دادهٔ همان باکس را برمی‌گرداند تا رفرش یکی بقیه را عوض نکند.
     *
     * @return array<string, mixed>
     */
    public function customerOverviewPartReport(array $filters, string $part): array
    {
        $part = trim($part);
        if ($part === 'capacity') {
            return $this->capacityOverviewReport($filters);
        }

        $allowed = ['gender', 'newold', 'status', 'workdone', 'topcust'];
        if (! in_array($part, $allowed, true)) {
            throw new \InvalidArgumentException('invalid_overview_part');
        }

        $overview = $this->customerOverview($filters, [$part]);

        return match ($part) {
            'gender' => ['gender' => $overview['gender']],
            'newold' => ['customers' => $overview['customers']],
            'status' => ['statuses' => $overview['statuses']],
            'workdone' => ['work_statuses' => $overview['work_statuses']],
            'topcust' => ['top_customers' => $overview['top_customers']],
        };
    }

    /** درآمد واقعی بازه فقط برای باکس گنجایش — بدون محاسبهٔ کامل dashboard-summary. */
    public function capacityOverviewReport(array $filters): array
    {
        $this->primeReceiptsFor($this->appointments($filters)->where('done', 'انجام شد'));
        $revenue = 0.0;
        foreach ($this->appointments($filters)->lazyById(500) as $appointment) {
            if ($this->isRevenueRecognized($appointment)) {
                $revenue += $this->incomeValue($appointment);
            }
        }

        return [
            'recognized_revenue' => round($revenue),
            'capacity' => $this->capacity($revenue),
        ];
    }

    /**
     * @param  list<string>|null  $parts  null = همه؛ در غیر این صورت فقط بخش‌های خواسته‌شده
     */
    private function customerOverview(array $filters, ?array $parts = null): array
    {
        // جنسیت و جدید/قدیم برای مشتریانی است که در همین بازه مراجعه کرده‌اند (آمد، مشاوره یا انجام کار).
        // مشتری قدیم = حداقل یک نوبت قبلی با خدمت و پرداخت ثبت‌شده؛ در غیر این صورت جدید.
        $wantAll = $parts === null;
        $needVisitors = $wantAll || array_intersect($parts, ['gender', 'newold']) !== [];
        $needStatus = $wantAll || in_array('status', $parts, true);
        $needWork = $wantAll || in_array('workdone', $parts, true);
        $needTop = $wantAll || in_array('topcust', $parts, true);

        $resolver = $needVisitors ? app(CustomerTypeResolver::class) : null;
        $genderOf = fn ($value) => match (trim((string) $value)) {
            'خانم', 'زن', 'female', 'Female' => 'female',
            'آقا', 'مرد', 'male', 'Male' => 'male',
            default => 'unknown',
        };
        $patientGender = [];
        if ($needVisitors) {
            foreach (Patient::query()->whereNotNull('gender')->get(['file_number', 'phone', 'gender']) as $patient) {
                if (trim((string) $patient->file_number) !== '') $patientGender['file:'.trim((string) $patient->file_number)] = $patient->gender;
                if ($this->campaignPhone($patient->phone) !== '') $patientGender['phone:'.$this->campaignPhone($patient->phone)] = $patient->gender;
            }
        }
        $fileByPhone = $needVisitors ? $this->uniqueFileByPhone() : [];
        $visitors = [];
        $statuses = [];
        $workOrder = ['انجام شد', 'انجام نشد', 'ترمیم', 'مشاوره'];
        $workStatuses = array_fill_keys($workOrder, 0);
        $paidByCustomer = [];
        // پرداخت واقعی نوبت‌های «انجام شد» برای رتبهٔ برترین مشتریان لازم است.
        if ($needTop) {
            $this->primeReceiptsFor($this->appointments($filters)->where('done', 'انجام شد'));
        }
        $query = $this->appointments($filters);
        if ($needVisitors) {
            $query = $query->addSelect('gender');
        }
        foreach ($query->lazyById(500) as $appointment) {
            $status = trim((string) $appointment->status) ?: 'بدون وضعیت';
            if ($needStatus) {
                $statuses[$status] = ($statuses[$status] ?? 0) + 1;
                $this->audienceAdd($status, $appointment);
            }
            $done = trim((string) $appointment->done);
            if ($needWork && array_key_exists($done, $workStatuses)) {
                $workStatuses[$done]++;
                $this->audienceAdd($done, $appointment);
            }
            if ($needTop) {
                $paid = $this->incomeValue($appointment);
                if ($paid > 0) {
                    $paidKey = $appointment->file_number
                        ? 'f:'.(string) $appointment->file_number
                        : ($appointment->phone ? 'p:'.(string) $appointment->phone : null);
                    if ($paidKey) {
                        $paidByCustomer[$paidKey] ??= [
                            'paid' => 0.0,
                            'name' => $this->patientName($appointment),
                            'file_number' => trim((string) ($appointment->file_number ?? '')),
                            'phone' => trim((string) ($appointment->phone ?? '')),
                        ];
                        $paidByCustomer[$paidKey]['paid'] += $paid;
                        $name = $this->patientName($appointment);
                        if ($name !== 'بدون نام') {
                            $paidByCustomer[$paidKey]['name'] = $name;
                        }
                        if ($paidByCustomer[$paidKey]['file_number'] === '' && trim((string) ($appointment->file_number ?? '')) !== '') {
                            $paidByCustomer[$paidKey]['file_number'] = trim((string) $appointment->file_number);
                        }
                        if ($paidByCustomer[$paidKey]['phone'] === '' && trim((string) ($appointment->phone ?? '')) !== '') {
                            $paidByCustomer[$paidKey]['phone'] = trim((string) $appointment->phone);
                        }
                    }
                }
            }
            if (! $needVisitors) {
                continue;
            }
            if (! $this->isVisit($appointment)) continue;
            $patientKey = $this->visitorKey($appointment, $fileByPhone);
            $this->audienceRemember($patientKey, $appointment);
            $date = $this->dateOf($appointment);
            $visitors[$patientKey] ??= [
                'new' => true,
                'gender' => 'unknown',
                'earliest' => $date,
                'file_number' => $appointment->file_number,
                'phone' => $appointment->phone,
                'appointment_id' => $appointment->id,
                'month' => $appointment->month,
                'day_num' => $appointment->day_num,
            ];
            if ($date < $visitors[$patientKey]['earliest']) {
                $visitors[$patientKey]['earliest'] = $date;
                $visitors[$patientKey]['appointment_id'] = $appointment->id;
                $visitors[$patientKey]['month'] = $appointment->month;
                $visitors[$patientKey]['day_num'] = $appointment->day_num;
                $visitors[$patientKey]['file_number'] = $appointment->file_number;
                $visitors[$patientKey]['phone'] = $appointment->phone;
            }
            $gender = $genderOf($appointment->gender ?: ($patientGender[$patientKey] ?? null));
            if ($gender !== 'unknown') $visitors[$patientKey]['gender'] = $gender;
        }
        if ($needVisitors) {
            foreach ($visitors as &$visitor) {
                $visitor['new'] = $resolver->isNewCustomer(
                    $visitor['file_number'] ?? null,
                    $visitor['phone'] ?? null,
                    isset($visitor['appointment_id']) ? (int) $visitor['appointment_id'] : null,
                    $visitor['month'] ?? null,
                    isset($visitor['day_num']) ? (int) $visitor['day_num'] : null,
                );
                unset($visitor['earliest'], $visitor['file_number'], $visitor['phone'], $visitor['appointment_id'], $visitor['month'], $visitor['day_num']);
            }
            unset($visitor);
        }
        foreach ($this->audience === null ? [] : $visitors as $key => $visitor) {
            if (in_array('gender', $parts ?? [], true)) $this->audienceAddKeys($visitor['gender'], [(string) $key]);
            if (in_array('newold', $parts ?? [], true)) $this->audienceAddKeys($visitor['new'] ? 'new' : 'old', [(string) $key]);
        }
        if ($needStatus) {
            arsort($statuses);
        }

        $new = count(array_filter($visitors, fn (array $visitor) => $visitor['new']));
        $old = count($visitors) - $new;
        $genders = $needVisitors ? array_count_values(array_column($visitors, 'gender')) : [];

        return [
            'gender' => [
                'female' => (int) ($genders['female'] ?? 0),
                'male' => (int) ($genders['male'] ?? 0),
                'unknown' => (int) ($genders['unknown'] ?? 0),
            ],
            'customers' => ['new' => $new, 'old' => $old, 'total' => $new + $old],
            'statuses' => collect($statuses)->map(fn (int $count, string $name) => ['name'=>$name, 'count'=>$count])->values()->all(),
            'work_statuses' => collect($workOrder)
                ->map(fn (string $name) => ['name' => $name, 'count' => (int) $workStatuses[$name]])
                ->values()
                ->all(),
            'top_customers' => $needTop ? $this->topCustomersByPaid($paidByCustomer) : [],
        ];
    }

    /**
     * رتبهٔ مشتریان بر اساس مجموع مبلغ پرداختی (درآمد دریافت‌شده برای نوبت‌های «انجام شد») در بازه.
     *
     * @param  array<string, array{paid:float,name:string,file_number:string,phone:string}>  $paidByCustomer
     * @return list<array{id:?int,name:string,paid:float,customer_level:string,avatar_url:?string,first_name:string,rank:int}>
     */
    private function topCustomersByPaid(array $paidByCustomer): array
    {
        if ($paidByCustomer === []) {
            return [];
        }

        $matchedKeys = [];
        $rows = [];
        $fileNumbers = collect($paidByCustomer)->pluck('file_number')->filter()->unique()->values();
        $phones = collect($paidByCustomer)->pluck('phone')->filter()->unique()->values();

        if ($fileNumbers->isNotEmpty() || $phones->isNotEmpty()) {
            Patient::query()
                ->select(['id', 'file_number', 'phone', 'first_name', 'last_name', 'customer_level', 'profile_photo_path', 'profile_thumbnail_path'])
                ->where(function (Builder $query) use ($fileNumbers, $phones) {
                    if ($fileNumbers->isNotEmpty()) {
                        $query->whereIn('file_number', $fileNumbers->all());
                    }
                    if ($phones->isNotEmpty()) {
                        $method = $fileNumbers->isNotEmpty() ? 'orWhereIn' : 'whereIn';
                        $query->{$method}('phone', $phones->all());
                    }
                })
                ->orderBy('id')
                ->chunkById(100, function (Collection $patients) use (&$rows, &$matchedKeys, $paidByCustomer) {
                    foreach ($patients as $patient) {
                        $keys = collect([
                            $patient->file_number ? 'f:'.(string) $patient->file_number : null,
                            $patient->phone ? 'p:'.(string) $patient->phone : null,
                        ])->filter(fn ($key) => $key && array_key_exists($key, $paidByCustomer) && ! array_key_exists($key, $matchedKeys));
                        if ($keys->isEmpty()) {
                            continue;
                        }
                        $paid = round($keys->sum(fn ($key) => (float) $paidByCustomer[$key]['paid']));
                        if ($paid <= 0) {
                            continue;
                        }
                        $fallbackName = (string) ($paidByCustomer[$keys->first()]['name'] ?? 'بدون نام');
                        $patientName = trim((string) (($patient->first_name ?? '').' '.($patient->last_name ?? '')));
                        $level = in_array($patient->customer_level, ['silver', 'blue', 'gold', 'problematic'], true)
                            ? $patient->customer_level
                            : 'silver';
                        $rows[] = [
                            'id' => (int) $patient->id,
                            'name' => $patientName !== '' ? $patientName : $fallbackName,
                            'paid' => $paid,
                            'customer_level' => $level,
                            'avatar_url' => $patient->avatar_url,
                            'first_name' => trim((string) ($patient->first_name ?? '')) ?: mb_substr($fallbackName, 0, 1),
                        ];
                        $keys->each(function ($key) use (&$matchedKeys) {
                            $matchedKeys[$key] = true;
                        });
                    }
                });
        }

        foreach ($paidByCustomer as $key => $customer) {
            if (array_key_exists($key, $matchedKeys)) {
                continue;
            }
            $paid = round((float) $customer['paid']);
            if ($paid <= 0) {
                continue;
            }
            $name = trim((string) ($customer['name'] ?? '')) ?: 'بدون نام';
            $rows[] = [
                'id' => null,
                'name' => $name,
                'paid' => $paid,
                'customer_level' => 'silver',
                'avatar_url' => null,
                'first_name' => mb_substr($name, 0, 1),
            ];
        }

        usort($rows, fn (array $a, array $b) => $b['paid'] <=> $a['paid'] ?: strcmp($a['name'], $b['name']));

        // رتبه از ۱ تا آخر فهرست، بر اساس مبلغ پرداختی نزولی.
        return array_values(array_map(
            fn (array $row, int $index) => [...$row, 'rank' => $index + 1],
            $rows,
            array_keys($rows)
        ));
    }
    /** answered_on میلادی ذخیره می‌شود؛ مثل گزارش رضایت‌مندی، تاریخ پاسخ به شمسی تبدیل و با بازه مقایسه می‌شود. */
    private function satisfaction(array $filters): Collection
    {
        return SatisfactionAnswer::query()->with('response:id,created_at,answered_on')->whereNotNull('score')->get()
            ->filter(function ($answer) use ($filters) {
                $date = $answer->response?->answered_on ?: $answer->response?->created_at;
                if (! $date) return false;
                $jalali = $this->gregorianToJalaliDate(Carbon::parse($date));
                return $jalali >= $filters['from'] && $jalali <= $filters['to'];
            })
            ->groupBy('question_key')
            ->map(fn ($r) => ['key'=>$r->first()->question_key,'label'=>$r->first()->question_label,'count'=>$r->count(),'percent'=>round($r->avg('score')/5*100,1)])
            ->values();
    }
    private function photoQuality(array $filters): Collection
    {
        $tags = [];
        $configuredTags = AppSetting::getByKey('service_tags', []);
        if (is_string($configuredTags)) $configuredTags = json_decode($configuredTags, true) ?: [];
        foreach ((array) $configuredTags as $configuredTag) {
            $name = trim((string) (is_array($configuredTag) ? ($configuredTag['name'] ?? '') : $configuredTag));
            if ($name !== '') $tags[$name] = ['tag'=>$name,'total'=>0,'qualified'=>0,'percent'=>0];
        }
        PatientMedia::query()
            ->where('media_type', 'image')
            ->whereNotNull('services')
            ->select(['id','services','is_featured','created_at'])
            ->lazyById(500)
            ->each(function (PatientMedia $media) use (&$tags, $filters): void {
                // فقط عکس‌هایی که در بازهٔ گزارش ثبت شده‌اند.
                if (! $media->created_at) return;
                $date = $this->gregorianToJalaliDate($media->created_at);
                if ($date < $filters['from'] || $date > $filters['to']) return;
                $mediaTags = collect($media->services ?: [])->map(function ($tag): string {
                    if (is_string($tag)) return trim($tag);
                    if (! is_array($tag)) return '';
                    return trim((string) ($tag['name'] ?? $tag['service'] ?? $tag['title'] ?? ''));
                })->filter()->unique();

                foreach ($mediaTags as $tag) {
                    $tags[$tag] ??= ['tag'=>$tag,'total'=>0,'qualified'=>0,'percent'=>0];
                    $tags[$tag]['total']++;
                    if ($media->is_featured) $tags[$tag]['qualified']++;
                }
            });

        return collect($tags)->map(function (array $row): array {
            $row['percent'] = $row['total'] > 0 ? round(($row['qualified'] / $row['total']) * 100, 1) : 0;
            return $row;
        })->sortByDesc('percent')->values();
    }
    private function services($completed, array $materialPrices): Collection
    {
        $out = [];
        foreach ($completed as $row) {
            $lines = collect($row->services ?: [])->filter(fn ($service) => is_array($service))->values();
            $grossTotal = $lines->sum(fn ($service) => $this->serviceGross($service, $materialPrices));
            $value = $this->incomeValue($row);
            foreach ($lines as $service) {
                $name = $service['name'] ?? $service['service'] ?? 'خدمت';
                $out[$name] ??= ['name' => $name, 'revenue' => 0, 'profit' => 0];
                // سهم هر خدمت از مبلغ نهایی نوبت (بعد از تخفیف) به نسبت قیمت آن.
                $revenue = $grossTotal > 0 ? $value * $this->serviceGross($service, $materialPrices) / $grossTotal : $value / max(1, $lines->count());
                $out[$name]['revenue'] += $revenue;
                $out[$name]['profit'] += $revenue - $this->serviceMaterialCost($service, $materialPrices);
            }
        }

        return collect($out)->map(fn ($r) => [...$r, 'revenue' => round($r['revenue']), 'profit' => round($r['profit'])])->sortByDesc('revenue')->values();
    }

    private const UNASSIGNED_ADVERTISING = 'تبلیغات بدون کمپین';

    /**
     * فاکتورهای هزینهٔ «سایر» برای KPI و دریل‌داون: type=expense در بازهٔ occurred_on،
     * بدون درآمد و بدون دسته‌هایی که شاخص مستقل روی داشبورد دارند.
     */
    private function otherClinicExpensesQuery(array $filters): Builder
    {
        return Expense::query()
            ->where('type', 'expense')
            ->whereBetween('occurred_on', [$filters['from'], $filters['to']])
            ->where(function (Builder $query) {
                $query->whereNull('category')->orWhere(function (Builder $inner) {
                    $inner->where('category', 'not like', '%تبلیغ%')
                        ->whereRaw('LOWER(TRIM(category)) != ?', ['advertising'])
                        ->where('category', 'not like', '%حقوق%')
                        ->where('category', 'not like', '%پرسنل%')
                        ->whereRaw('LOWER(category) not like ?', ['%salary%'])
                        ->whereRaw('LOWER(category) not like ?', ['%staff%'])
                        ->where('category', 'not like', '%پزشک%')
                        ->whereRaw('LOWER(category) not like ?', ['%doctor%'])
                        ->where('category', 'not like', '%مواد%')
                        ->where('category', 'not like', '%مصرفی%')
                        ->whereRaw('LOWER(category) not like ?', ['%material%'])
                        ->whereRaw('LOWER(category) not like ?', ['%consumable%']);
                });
            });
    }

    private function expenseDetailRow(Expense $row): array
    {
        return [
            'id' => (int) $row->id,
            'title' => trim((string) $row->title) ?: 'بدون عنوان',
            'amount' => round((float) $row->amount),
            'invoice_number' => ($invoice = trim((string) ($row->invoice_number ?? ''))) !== '' ? $invoice : null,
            'occurred_on' => (string) $row->occurred_on,
            'party' => ($party = trim((string) ($row->party ?? ''))) !== '' ? $party : null,
            'category' => trim((string) ($row->category ?? '')) ?: 'بدون دسته‌بندی',
            'payment_status' => (string) ($row->payment_status ?: 'paid'),
            'note' => ($note = trim((string) ($row->note ?? ''))) !== '' ? $note : null,
        ];
    }

    /**
     * هزینهٔ تبلیغات = هزینه‌ای که موقع ساخت کمپین وارد می‌شود (بودجهٔ کمپین)، به تاریخ شروع کمپین.
     * خروجی شبیه ردیف هزینه است: campaign_id، campaign، amount، occurred_on (شمسی).
     */
    private function campaignAdvertisingCosts(array $filters): Collection
    {
        return Campaign::query()
            ->where(fn (Builder $query) => $query->whereNull('note')->orWhere('note', '!=', '__system_general_followups__'))
            ->get(['id', 'name', 'budget', 'starts_on', 'ui_payload'])
            ->map(function (Campaign $campaign) {
                $payload = is_array($campaign->ui_payload) ? $campaign->ui_payload : [];
                $amount = (float) $campaign->budget ?: $this->number($payload['cost'] ?? 0);
                return (object) [
                    'campaign_id' => (int) $campaign->id,
                    'campaign' => $campaign,
                    'amount' => $amount,
                    'occurred_on' => $this->campaignContactDate($campaign->starts_on ?: ($payload['date'] ?? null)),
                ];
            })
            ->filter(fn ($row) => $row->amount > 0 && $row->occurred_on && $row->occurred_on >= $filters['from'] && $row->occurred_on <= $filters['to'])
            ->values();
    }

    /** ردیف‌های دستی دستهٔ تبلیغات کنار گذاشته و هزینهٔ کمپین‌ها با همان نام «تبلیغات» جایش می‌آید. */
    private function withCampaignAdvertising(Collection $items, float $advertisingTotal): Collection
    {
        $isAdvertising = fn ($category) => str_contains((string) $category, 'تبلیغ') || mb_strtolower(trim((string) $category)) === 'advertising';
        $items = $items->reject(fn ($row) => $isAdvertising($row->category))->values();
        if ($advertisingTotal > 0) $items->push((object) ['category' => 'تبلیغات', 'amount' => $advertisingTotal]);

        return $items->sortByDesc('amount')->values();
    }

    /** ردیف‌های دستی هزینه با دستهٔ «تبلیغ» یا advertising (فقط برای کنار گذاشتن از جمع هزینه‌ها). */
    private function advertisingExpenses(array $filters): Builder
    {
        return Expense::query()
            ->where('type', 'expense')
            ->whereBetween('occurred_on', [$filters['from'], $filters['to']])
            ->where(fn (Builder $query) => $query->where('category', 'like', '%تبلیغ%')->orWhereRaw('LOWER(TRIM(category)) = ?', ['advertising']));
    }

    /** کانال تبلیغاتی هر کمپین (مثلاً اینستاگرام) با کلید شناسهٔ کمپین. */
    private function campaignChannels(): Collection
    {
        return Campaign::query()
            ->where(fn (Builder $query) => $query->whereNull('note')->orWhere('note', '!=', '__system_general_followups__'))
            ->get(['id', 'ui_payload'])
            ->mapWithKeys(function (Campaign $campaign): array {
                $payload = is_array($campaign->ui_payload) ? $campaign->ui_payload : [];
                return [(int) $campaign->id => trim((string) ($payload['source'] ?? $payload['sourceName'] ?? '')) ?: 'بدون کانال'];
            });
    }

    /** مبلغ فروش یک خدمت: قیمت انبار × تعداد، منهای تخفیف یا به‌اضافهٔ مازاد. */
    private function serviceNet(array $service, array $materialPrices): float
    {
        $gross = $this->serviceGross($service, $materialPrices);
        $adjustment = max(0, $this->number($service['discount'] ?? 0));

        return ($service['adjustment_mode'] ?? '') === 'surcharge' ? $gross + $adjustment : max(0, $gross - min($adjustment, $gross));
    }

    /** قیمت فروش و هزینهٔ مواد خدمات و جانبی‌ها از انبار؛ همان مبنایی که حقوق با آن حساب می‌شود. */
    private function materialPrices(): array
    {
        return [
            'inventory' => Inventory::query()->get(['id', 'name', 'amount', 'price'])->keyBy('name'),
            'addons' => InventoryAddonDefinition::query()->get(['id', 'amount', 'price'])->keyBy('id'),
        ];
    }

    private function serviceItem(array $service, array $materialPrices): ?object
    {
        if (! empty($service['addon_definition_id'])) {
            return $materialPrices['addons']->get((int) $service['addon_definition_id']);
        }

        return $materialPrices['inventory']->get(trim((string) ($service['name'] ?? '')));
    }

    private function serviceQuantity(array $service): float
    {
        // تعداد خالی صفر است، مثل مبلغ نوبت؛ فقط داده‌ای که اصلاً cc ندارد از quantity (یا یک) می‌خواند.
        return max(0, $this->number(array_key_exists('cc', $service) ? ($service['cc'] ?? 0) : ($service['quantity'] ?? 1)));
    }

    private function serviceGross(array $service, array $materialPrices): float
    {
        $item = $this->serviceItem($service, $materialPrices);
        $unit = $item ? $this->number($item->amount) : $this->number($service['price'] ?? $service['amount'] ?? 0);

        return $unit * $this->serviceQuantity($service);
    }

    /** هزینهٔ مواد یک خدمت و جانبی‌هایش؛ اگر خدمت در انبار نباشد، مقدار ذخیره‌شده در نوبت. */
    private function serviceMaterialCost(array $service, array $materialPrices): float
    {
        $item = $this->serviceItem($service, $materialPrices);
        $cost = $item ? $this->number($item->price) * $this->serviceQuantity($service) : $this->number($service['material_cost'] ?? 0);

        return $cost + collect($service['addons'] ?? [])
            ->filter(fn ($addon) => is_array($addon))
            ->sum(fn ($addon) => $this->serviceMaterialCost($addon, $materialPrices));
    }

    private function appointmentMaterialCost($row, array $materialPrices): float
    {
        return collect($row->services ?: [])
            ->filter(fn ($service) => is_array($service))
            ->sum(fn ($service) => $this->serviceMaterialCost($service, $materialPrices));
    }

    /**
     * تایم‌لاین روزانهٔ درآمد و سود خالص برای همهٔ روزهای بازه (روز بدون فروش = صفر).
     * درآمد و مواد و پورسانت نوبت‌ها به روز همان نوبت، «سایر هزینه‌ها» به روز ثبت فاکتور می‌رسد؛
     * باقی هزینه‌های بدون تاریخ روزانه (حقوق ثابت، حضور، تعدیل، تبلیغات) مساوی بین روزهای بازه پخش می‌شود
     * تا جمع سود روزها دقیقاً برابر کارت «سود خالص» باشد.
     */
    private function salesTimeline(array $filters, $appointments, $completed, array $materialPrices, Collection $appointmentCosts, Builder $otherExpenseQuery, float $netProfit): Collection
    {
        $days = $this->daysBetween($filters['from'], $filters['to']);
        $out = [];
        foreach ($days as $date) $out[$date] = ['date' => $date, 'revenue' => 0.0, 'profit' => 0.0, 'count' => 0];
        $known = 0.0;
        foreach ($completed as $row) {
            $date = $this->dateOf($row);
            $out[$date] ??= ['date' => $date, 'revenue' => 0.0, 'profit' => 0.0, 'count' => 0];
            $income = $this->incomeValue($row);
            $materials = $this->appointmentMaterialCost($row, $materialPrices);
            $out[$date]['revenue'] += $income;
            $out[$date]['profit'] += $income - $materials;
            $out[$date]['count']++;
            $known += $income - $materials;
        }
        if ($appointmentCosts->isNotEmpty()) {
            foreach ($appointments as $row) {
                $cost = (float) $appointmentCosts->get($row->id, 0);
                if (! $cost) continue;
                $date = $this->dateOf($row);
                if (! isset($out[$date])) continue;
                $out[$date]['profit'] -= $cost;
                $known -= $cost;
            }
        }
        $expenses = (clone $otherExpenseQuery)->selectRaw('occurred_on, SUM(amount) AS amount')->groupBy('occurred_on')->get();
        foreach ($expenses as $expense) {
            $date = $this->normalizeDate(substr((string) $expense->occurred_on, 0, 10));
            if (! $date || ! isset($out[$date])) continue;
            $out[$date]['profit'] -= (float) $expense->amount;
            $known -= (float) $expense->amount;
        }
        ksort($out);
        // باقی‌ماندهٔ هزینه‌ها (بدون تاریخ روزانه) مساوی بین روزها؛ جمع نهایی = سود خالص کارت بالا.
        $count = max(1, count($out));
        $share = ($netProfit - $known) / $count;
        $rows = collect(array_values($out))->map(fn ($row) => [...$row, 'revenue' => round($row['revenue']), 'profit' => round($row['profit'] + $share)]);
        if ($rows->isNotEmpty()) {
            $drift = round($netProfit) - $rows->sum('profit');
            if ($drift) $rows->transform(fn ($row, $index) => $index === $rows->count() - 1 ? [...$row, 'profit' => $row['profit'] + $drift] : $row);
        }
        return $rows->values();
    }

    /** همهٔ روزهای شمسی بازه؛ برای بازه‌های خیلی بلند (بدون فیلتر تاریخ) خالی برمی‌گردد. */
    private function daysBetween(string $from, string $to): array
    {
        $calendar = new JalaliMonthWindow;
        $start = Carbon::parse($calendar->toGregorian($from));
        $end = Carbon::parse($calendar->toGregorian($to));
        if ($end->lt($start) || $start->diffInDays($end) > 731) return [];
        $days = [];
        for ($cursor = $start->copy(); $cursor->lte($end); $cursor->addDay()) $days[] = $calendar->date($cursor);
        return $days;
    }

    private function birthdays(array $filters): Collection { $month=(int)substr($filters['to'],5,2); return Patient::query()->whereNotNull('birth_date')->get()->filter(fn($p)=>preg_match('/(?:-|\/)(\d{1,2})(?:-|\/|$)/',(string)$p->birth_date,$m)&&(int)$m[1]===$month)->map(fn($p)=>['id'=>$p->id,'name'=>trim($p->first_name.' '.$p->last_name),'birth_date'=>$p->birth_date])->values(); }
    private function capacity(float $revenue): array { $limit=max(0,(float)AppSetting::getByKey('report_monthly_capacity',0)); return ['limit'=>round($limit),'revenue'=>round($revenue),'percent'=>$limit?round(min(100,$revenue/$limit*100),1):0]; }
    private function isCompleted($row):bool{return trim((string)$row->done)==='انجام شد';}
    private function recordedPaymentAmount($row):float{$details=is_array($row->payment_details??null)?$row->payment_details:[];if(array_key_exists('ledger_total',$details))return max(0,$this->number($details['ledger_total']));return max(0,$this->number($details['cash']??0)+$this->number($details['card']??0)+$this->number(data_get($details,'check.amount',0)));}

    /** جمع پرداخت‌ها و تسویه‌های بدهی ثبت‌شده در دفتر مالی هر نوبت (شامل پرداخت از کیف پول). */
    private function ledgerReceipts($appointmentIds): Collection
    {
        $ids = collect($appointmentIds)->filter()->values();
        if ($ids->isEmpty()) return collect();

        // union شناسهٔ نوبت را به‌عنوان کلید نگه می‌دارد (flatMap کلیدها را از نو شماره می‌زند).
        return $ids->chunk(1000)->reduce(fn (Collection $carry, $chunk) => $carry->union(AppointmentFinancialTransaction::query()
            ->whereIn('appointment_id', $chunk)
            ->whereIn('type', ['payment', 'debt_settlement'])
            ->whereNull('voided_at')
            ->selectRaw('appointment_id, SUM(amount) AS total')
            ->groupBy('appointment_id')
            ->pluck('total', 'appointment_id')
            ->map(fn ($total) => (float) $total)), collect());
    }

    /**
     * پولی که برای یک نوبت واقعاً دریافت شده: پرداخت‌ها و تسویهٔ بعدی بدهی (نقد، کارت، چک یا کیف پول)
     * به‌اضافهٔ کیف پولی که روی خود ردیف نوبت اعمال شده است.
     */
    private function receivedAmount($row, Collection $ledgerReceipts): float
    {
        $wallet = max(0, $this->number($row->wallet_applied ?? 0));
        if ($ledgerReceipts->has($row->id)) return $ledgerReceipts->get($row->id) + $wallet;

        $details = is_array($row->payment_details ?? null) ? $row->payment_details : [];
        $debtPayments = collect($details['debt_payments'] ?? [])->sum(fn ($payment) => is_array($payment) ? $this->number($payment['amount'] ?? 0) : 0);

        return $this->recordedPaymentAmount($row) + $debtPayments + $wallet;
    }

    /** نوبتی که «انجام شد» خورده (برای شمارش مراجعه‌ها و بدهی)؛ درآمد جدا با incomeValue حساب می‌شود. */
    private function isRevenueRecognized($row): bool
    {
        return $this->isCompleted($row);
    }

    /** @var array<string, float|null> جمع پرداخت‌های دفتر مالی هر نوبت (null یعنی تراکنشی ندارد)؛ کلید با شناسهٔ کلینیک. */
    private array $receiptCache = [];

    private function receiptKey(int|string $id): string
    {
        return (string) (tenant('id') ?? '').':'.(int) $id;
    }

    /**
     * درآمد یک نوبت: فقط پولی که واقعاً برای نوبتِ «انجام شد» دریافت شده (نقد، کارت، چک، کیف پول و
     * تسویهٔ بعدی بدهی)، حداکثر تا مبلغ نوبت. نوبت انجام‌شدهٔ پرداخت‌نشده درآمد ندارد و در «بدهی بیماران»
     * می‌آید؛ وقتی بدهی پرداخت شود، به درآمد همان نوبت اضافه می‌شود.
     */
    private function incomeValue($row): float
    {
        if (! $this->isCompleted($row)) return 0.0;
        $value = $this->appointmentValue($row);
        if ($value <= 0) return 0.0;

        return min($value, max(0.0, $this->receivedFor($row)));
    }

    /** همان قاعدهٔ درآمد برای جاهای دیگر (گزارش‌ساز، دستیار). */
    public function incomeForAppointment($row): float
    {
        return $this->incomeValue($row);
    }

    /** سهم درآمدِ دریافت‌شده از مبلغ نوبت (برای تقسیم درآمد بین خدمات، پزشکان و مشاوران). */
    private function incomeRatio($row): float
    {
        $value = $this->appointmentValue($row);

        return $value > 0 ? $this->incomeValue($row) / $value : 0.0;
    }

    private function receivedFor($row): float
    {
        $id = (int) ($row->id ?? 0);
        if ($id > 0 && ! array_key_exists($this->receiptKey($id), $this->receiptCache)) $this->primeReceipts([$id]);
        $total = $id > 0 ? $this->receiptCache[$this->receiptKey($id)] : null;

        return $this->receivedAmount($row, $total === null ? collect() : collect([$id => $total]));
    }

    /** جمع پرداخت‌های دفتر مالی نوبت‌ها را یک‌جا می‌خواند تا برای هر نوبت جدا کوئری نزند. */
    private function primeReceipts(iterable $appointmentIds): void
    {
        $ids = collect($appointmentIds)->map(fn ($id) => (int) $id)->filter()->unique()
            ->reject(fn (int $id) => array_key_exists($this->receiptKey($id), $this->receiptCache))->values();
        if ($ids->isEmpty()) return;
        $totals = $this->ledgerReceipts($ids);
        foreach ($ids as $id) $this->receiptCache[$this->receiptKey($id)] = $totals->has($id) ? (float) $totals->get($id) : null;
    }

    private function primeReceiptsFor(Builder $query): void
    {
        $this->primeReceipts((clone $query)->reorder()->pluck('id'));
    }

    private function patientName($row): string
    {
        return trim((string) ($row->lastname ?? '')) ?: 'بدون نام';
    }

    private function phoneLabel($row): string
    {
        $phone = trim((string) ($row->phone ?? ''));

        return $phone !== '' ? $phone : '—';
    }

    private function appointmentServiceNames($row): string
    {
        $names = collect($row->services ?: [])->flatMap(function ($service) {
            $service = is_array($service) ? $service : [];

            return collect([trim((string) ($service['name'] ?? $service['service'] ?? ''))])
                ->merge(collect($service['addons'] ?? [])->map(fn ($addon) => trim((string) (is_array($addon) ? ($addon['name'] ?? '') : ''))));
        })->filter()->unique()->values();

        return $names->isNotEmpty() ? $names->implode('، ') : '—';
    }

    private function outstandingReceivable($row, Collection $ledgerReceipts): float
    {
        $explicit = max(0, $this->number($row->debt ?? 0));
        if ($explicit > 0) {
            return $explicit;
        }

        $value = $this->appointmentValue($row);
        if ($value <= 0) {
            return 0;
        }

        return max(0, $value - $this->receivedAmount($row, $ledgerReceipts));
    }
    private function isCancelled($row):bool{$s=(string)$row->status;return str_contains($s,'کنسل')||str_contains($s,'لغو');} private function dateOf($row):string{return ($row->month?:'').'-'.str_pad((string)($row->day_num?:1),2,'0',STR_PAD_LEFT);} private function appointmentValue($row):float{
        // مبلغ نوبت پس از تخفیف است؛ کیف پول روش پرداخت است و به درآمد برمی‌گردد.
        $value=$this->number($row->amount)+max(0,$this->number($row->wallet_applied??0));
        if($value>0)return $value;
        $gross=collect($row->services?:[])->sum(fn($s)=>is_array($s)?$this->number($s['price']??$s['amount']??0)*max(1,$this->number($s['quantity']??$s['cc']??1)):0);
        return max(0,$gross-$this->number($row->discount??0));
    } private function number($value):float{return (float)str_replace([',','٬',' '],'',(string)$value);} private function normalizeDate($value):?string{$v=strtr(trim((string)$value),['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','/'=>'-']);return preg_match('/^1[34]\d{2}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/',$v)?$v:null;} private function monthsBetween($from,$to):array{$out=[];[$y,$m]=array_map('intval',explode('-',substr($from,0,7)));$end=substr($to,0,7);while(sprintf('%04d-%02d',$y,$m)<=$end){$out[]=sprintf('%04d-%02d',$y,$m);if(++$m===13){$m=1;$y++;}}return $out;} private function salaryRatio(array $filters):float { $months=$this->monthsBetween($filters['from'],$filters['to']); if(count($months)===1)return max(0,((int)substr($filters['to'],8,2)-(int)substr($filters['from'],8,2)+1)/30); return max(0, count($months)-2 + (31-(int)substr($filters['from'],8,2)+1)/30 + (int)substr($filters['to'],8,2)/30); }
}
