<?php

namespace App\Services\Concerns;

use App\Models\CampaignLead;
use App\Models\Patient;
use Illuminate\Support\Collection;

/**
 * فهرست مشتریانِ پشت هر بخش نمودار.
 *
 * خود محاسبهٔ داشبورد هنگام شمردن هر نوبت/مشتری آن را به گروهش اضافه می‌کند؛ پس تعریف هر گروه
 * یک‌جاست و فهرست با عدد نمودار فرق نمی‌کند. بیرون از audience() این متدها هیچ کاری نمی‌کنند.
 */
trait CollectsReportAudience
{
    public const LEAD_REASONS = ['هزینه', 'کمبود وقت', 'تصمیم‌گیری', 'ترس', 'مسیر', 'تردید', 'غیره'];
    public const NO_REASON = 'بدون علت';

    /** داشبوردهایی که بخش‌های نمودارشان فهرست مشتری دارد. */
    public const AUDIENCE_DASHBOARDS = ['ctype', 'loyal', 'cancel', 'adch', 'age', 'city', 'topsvc', 'sect', 'gender', 'newold', 'status', 'workdone', 'reasons'];

    private const AUDIENCE_LABELS = [
        'silver' => 'نقره‌ای', 'blue' => 'آبی', 'gold' => 'طلایی (CIP)', 'problematic' => 'دردسرساز',
        '3:total' => 'کل مشتریان ۳ ماه', '3:returned' => 'برگشتی ۳ ماه', '3:churned' => 'ریزش ۳ ماه',
        '6:total' => 'کل مشتریان ۶ ماه', '6:returned' => 'برگشتی ۶ ماه', '6:churned' => 'ریزش ۶ ماه',
        'attended' => 'آمدند', 'cancelled' => 'کنسل کردند',
        'female' => 'خانم', 'male' => 'آقا', 'unknown' => 'جنسیت ثبت‌نشده',
        'new' => 'جدید', 'old' => 'قدیمی',
    ];

    /** @var array<string, array<string, array>>|null گروه → مشتری؛ null یعنی در حال جمع‌آوری نیستیم. */
    private ?array $audience = null;

    /** @var array<string, array> */
    private array $audienceFacts = [];

    /** @var array<string, string> */
    private array $audienceSections = [];

    /**
     * @return list<array{key:string,label:string,customers:int,visits:int,rows:list<array>}>
     */
    public function audience(string $dashboard, array $filters): array
    {
        if ($dashboard === 'reasons') {
            return $this->audienceGroups($this->leadsByReason($filters));
        }

        $this->audience = [];
        $this->audienceFacts = [];
        try {
            match ($dashboard) {
                'ctype' => $this->customerSegmentsReport($filters),
                'loyal' => $this->loyaltyReport($filters),
                'cancel' => $this->audienceCancellation($filters),
                'adch' => $this->advertisingChannelsReport($filters),
                'age' => $this->ageStatisticsReport($filters),
                'city' => $this->cityStatisticsReport($filters),
                'topsvc', 'sect' => $this->topServicesReport($filters),
                'gender', 'newold', 'status', 'workdone' => $this->customerOverviewPartReport($filters, $dashboard),
                default => abort(404, 'این داشبورد فهرست مشتری ندارد.'),
            };
            $groups = $dashboard === 'sect' ? $this->audienceBySection($this->audience) : $this->audience;
        } finally {
            $this->audience = null;
            $this->audienceFacts = [];
        }

        $groups = $this->audienceFillPatients($groups);

        // در شمارش نوبتی، نوبت بدون شمارهٔ پرونده با پروندهٔ همان شماره تلفن یکی می‌شود تا یک نفر دو بار نیاید.
        if (! in_array($dashboard, ['ctype', 'loyal', 'gender', 'newold', 'age'], true)) {
            $groups = array_map(fn (array $rows) => $this->audienceMergeByPhone($rows), $groups);
        }

        return $this->audienceGroups(array_map(fn (array $rows) => array_map(fn (array $row) => $this->audienceRow($row), $rows), $groups));
    }

    public function leadReasonsReport(array $filters): array
    {
        $groups = $this->leadsByReason($filters);
        $counts = collect(self::LEAD_REASONS)->mapWithKeys(fn (string $reason) => [$reason => 0])->all();
        foreach ($groups as $reason => $rows) $counts[$reason] = count($rows);
        $without = $counts[self::NO_REASON] ?? 0;
        unset($counts[self::NO_REASON]);
        $total = array_sum($counts);

        return [
            'rows' => collect($counts)->map(fn (int $count, string $reason) => [
                'reason' => $reason,
                'count' => $count,
                'percent' => $total ? round($count / $total * 100, 1) : 0,
            ])->sortByDesc('count')->values()->all(),
            'total' => $total,
            'without_reason' => $without,
        ];
    }

    /** لیدهای جدول کمپین‌ها در بازهٔ تاریخ تماس، به تفکیک ستون «علت»؛ هر شماره در هر علت یک بار. */
    private function leadsByReason(array $filters): array
    {
        $groups = [];
        CampaignLead::query()
            ->with('campaign:id,name')
            ->whereHas('campaign', fn ($query) => $query->where(fn ($q) => $q->whereNull('note')->orWhere('note', '!=', '__system_general_followups__')))
            ->whereNotNull('contact_date')
            ->select(['id', 'campaign_id', 'full_name', 'phone', 'consultant', 'reason', 'contact_date'])
            ->lazyById(1000)
            ->each(function (CampaignLead $lead) use (&$groups, $filters): void {
                $date = $this->campaignContactDate($lead->contact_date);
                $phone = $this->campaignPhone($lead->phone);
                $name = trim((string) $lead->full_name);
                if ($date === null || $date < $filters['from'] || $date > $filters['to'] || ($phone === '' && $name === '')) return;
                $reason = trim((string) $lead->reason) ?: self::NO_REASON;
                $key = $phone !== '' ? 'phone:'.$phone : 'lead:'.$lead->id;
                $current = $groups[$reason][$key] ?? null;
                if ($current && $current['last_date'] > $date) return;
                $groups[$reason][$key] = [
                    'name' => $name ?: 'بدون نام',
                    'phone' => trim((string) $lead->phone),
                    'file_number' => '',
                    'visits' => 1,
                    'paid' => 0,
                    'last_date' => $date,
                    'campaign' => trim((string) $lead->campaign?->name),
                    'consultant' => trim((string) $lead->consultant),
                ];
            });

        return $groups;
    }

    /** همان تعریف نرخ کنسلی: «پاسخ نداد» هم جزو کنسلی‌هاست. */
    private function audienceCancellation(array $filters): void
    {
        $this->primeReceiptsFor($this->appointments($filters)->where('done', 'انجام شد'));
        foreach ($this->appointments($filters)->whereIn('status', ['آمد', 'کنسل شد', 'پاسخ نداد'])->lazyById(500) as $appointment) {
            $this->audienceAdd(trim((string) $appointment->status) === 'آمد' ? 'attended' : 'cancelled', $appointment);
        }
    }

    private function audienceAdd(string $group, $appointment, ?float $amount = null): void
    {
        if ($this->audience === null) return;
        $key = $this->reportPatientKey($appointment) ?: 'appointment:'.$appointment->id;
        $this->audience[$group][$key] = $this->audienceMerge($this->audience[$group][$key] ?? null, $appointment, $amount);
    }

    private function audienceRemember(string $key, $appointment): void
    {
        if ($this->audience === null) return;
        $this->audienceFacts[$key] = $this->audienceMerge($this->audienceFacts[$key] ?? null, $appointment, null);
    }

    /** چند کلید (پرونده و تلفن) که یک مشتری‌اند، یک ردیف می‌شوند. */
    private function audienceAddKeys(string $group, array $keys): void
    {
        if ($this->audience === null || $keys === []) return;
        $row = null;
        foreach ($keys as $key) {
            if (isset($this->audienceFacts[$key])) $row = $this->audienceCombine($row, $this->audienceFacts[$key]);
        }
        if ($row) $this->audience[$group][reset($keys)] = $row;
    }

    private function audienceMerge(?array $row, $appointment, ?float $amount): array
    {
        $isNew = ! isset($row['ids'][$appointment->id]);
        $name = trim((string) $appointment->lastname);

        return $this->audienceCombine($row, [
            'name' => $name,
            'phone' => trim((string) $appointment->phone),
            'file_number' => trim((string) $appointment->file_number),
            'ids' => [$appointment->id => true],
            'paid' => $amount ?? ($isNew ? $this->incomeValue($appointment) : 0.0),
            'last_date' => $this->dateOf($appointment),
        ]);
    }

    private function audienceCombine(?array $row, array $next): array
    {
        if ($row === null) return $next;
        [$newer, $older] = $next['last_date'] >= $row['last_date'] ? [$next, $row] : [$row, $next];

        return [
            'name' => $newer['name'] ?: $older['name'],
            'phone' => $newer['phone'] ?: $older['phone'],
            'file_number' => $newer['file_number'] ?: $older['file_number'],
            'ids' => $row['ids'] + $next['ids'],
            'paid' => $row['paid'] + $next['paid'],
            'last_date' => $newer['last_date'],
        ];
    }

    private function audienceBySection(array $services): array
    {
        $sections = [];
        foreach ($services as $service => $rows) {
            $section = $this->audienceSections[$service] ?? 'بدون بخش';
            foreach ($rows as $key => $row) {
                $sections[$section][$key] = $this->audienceCombine($sections[$section][$key] ?? null, $row);
            }
        }

        return $sections;
    }

    private function audienceMergeByPhone(array $rows): array
    {
        $fileByPhone = [];
        foreach ($rows as $key => $row) {
            $phone = $this->campaignPhone($row['phone']);
            if ($phone !== '' && str_starts_with((string) $key, 'file:')) $fileByPhone[$phone] ??= $key;
        }
        foreach ($rows as $key => $row) {
            $target = str_starts_with((string) $key, 'phone:') ? ($fileByPhone[$this->campaignPhone($row['phone'])] ?? null) : null;
            if ($target === null) continue;
            $rows[$target] = $this->audienceCombine($rows[$target], $row);
            unset($rows[$key]);
        }

        return $rows;
    }

    /** نام یا شماره‌ای که روی نوبت نبوده از پروندهٔ بیمار کامل می‌شود. */
    private function audienceFillPatients(array $groups): array
    {
        $files = collect($groups)->flatMap(fn (array $rows) => collect($rows)
            ->filter(fn (array $row) => $row['file_number'] !== '' && ($row['phone'] === '' || $row['name'] === ''))
            ->pluck('file_number'))->unique()->values();
        $patients = $files->chunk(1000)->reduce(fn (Collection $all, $chunk) => $all->concat(
            Patient::query()->whereIn('file_number', $chunk->values())->get(['id', 'file_number', 'first_name', 'last_name', 'phone'])
        ), collect())->keyBy(fn ($patient) => trim((string) $patient->file_number));

        foreach ($groups as $group => $rows) {
            foreach ($rows as $key => $row) {
                $patient = $patients->get($row['file_number']);
                if ($patient) {
                    $row['phone'] = $row['phone'] ?: trim((string) $patient->phone);
                    $row['name'] = $row['name'] ?: trim($patient->first_name.' '.$patient->last_name);
                }
                $groups[$group][$key] = $row;
            }
        }

        return $groups;
    }

    private function audienceRow(array $row): array
    {
        return [
            'name' => $row['name'] ?: 'بدون نام',
            'phone' => $row['phone'],
            'file_number' => $row['file_number'],
            'visits' => count($row['ids']),
            'paid' => round($row['paid']),
            'last_date' => $row['last_date'],
        ];
    }

    private function audienceGroups(array $groups): array
    {
        return collect($groups)->map(function (array $rows, $key) {
            $rows = collect($rows)->sortByDesc('last_date')->values();

            return [
                'key' => (string) $key,
                'label' => self::AUDIENCE_LABELS[$key] ?? (string) $key,
                'customers' => $rows->count(),
                'visits' => (int) $rows->sum('visits'),
                'rows' => $rows->all(),
            ];
        })->sortByDesc('customers')->values()->all();
    }
}
