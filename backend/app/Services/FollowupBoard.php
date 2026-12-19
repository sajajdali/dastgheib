<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Campaign;
use App\Models\CampaignLead;
use App\Models\LandingLead;
use App\Models\LandingWheelSpin;
use App\Models\User;
use App\Reporting\DynamicReports\JalaliMonthWindow;
use App\Support\FollowupCenters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/** جدول یکپارچهٔ «مراکز» (پنج منبع) و «عدم پیگیری» (شش منبع) با شمارنده‌ها. */
class FollowupBoard
{
    /** فیلدهای نمایشی که هرگز در ردیف ذخیره نمی‌شوند. */
    public const DISPLAY_FIELDS = ['centerType', 'centerDetails', 'centerPhotos', 'centerSummary', 'centerDue', 'historyCount', '_campaignId', 'campaignTitle', '_sourceAppointment'];

    /** وضعیت‌هایی که پیگیری امروز را انجام‌شده حساب می‌کنند (همان قاعدهٔ کمپین). */
    private const HANDLED = ['پاسخ داد', 'اشتباه'];

    private ?Collection $campaigns = null;

    public function __construct(private readonly CampaignLeadSync $leads, private readonly FollowupCenterSync $centers) {}

    /**
     * @param  array<int, string>  $types  انواع مجاز کاربر
     * @param  array<string, mixed>  $filters
     */
    public function query(string $view, array $types, array $filters = []): Builder
    {
        $query = $this->ofTypes($types);
        $view === 'missed' ? $this->overdue($query) : $this->notOverdue($query);
        if (! empty($filters['due_today'])) $this->dueToday($query);

        return $this->leads->applyFilters($query, $filters);
    }

    public function sort(Builder $query, ?string $key = null, ?string $direction = null): Builder
    {
        $column = ['contactDate' => 'contact_date', 'followUpDate' => 'follow_up_date'][$key ?? ''] ?? null;
        if ($column) {
            $direction = $direction === 'asc' ? 'asc' : 'desc';
            $query->orderByRaw("CASE WHEN {$column} IS NULL OR {$column} = '' THEN 1 ELSE 0 END")->orderBy($column, $direction);
            if ($column === 'contact_date') $query->orderBy('contact_time', $direction);

            return $query->orderByDesc('id');
        }
        // امروز، بعد آینده از نزدیک به دور، بعد بدون تاریخ، و آخر کارهای بسته‌شدهٔ قدیمی.
        $today = $this->today();

        return $query->orderByRaw("CASE WHEN follow_up_date = ? THEN 0 WHEN follow_up_date > ? THEN 1 WHEN follow_up_date IS NULL OR follow_up_date = '' THEN 2 ELSE 3 END", [$today, $today])
            ->orderBy('follow_up_date')->orderByDesc('sort_order')->orderByDesc('id');
    }

    /** تعداد هر نوع در یک نما، برای دکمه‌های فیلتر. @return array<string, int> */
    public function typeCounts(string $view, array $types): array
    {
        $counts = [];
        foreach ($types as $type) $counts[$type] = $this->query($view, [$type])->count();

        return ['all' => array_sum($counts), ...$counts];
    }

    /** نشان سه دکمهٔ اصلی. @return array<string, int> */
    public function badges(?User $user): array
    {
        $centers = FollowupCenters::visibleTypes($user, 'centers');
        $missed = FollowupCenters::visibleTypes($user, 'missed');

        return [
            'campaigns' => $this->dueToday($this->ofTypes(FollowupCenters::visibleTypes($user, 'campaigns')))->count(),
            'centers' => $this->dueToday($this->ofTypes($centers))->count(),
            'missed' => $this->overdue($this->ofTypes($missed))->count(),
        ];
    }

    /**
     * سابقهٔ هر ردیف در همهٔ کمپین‌ها و مراکز: همان پرونده، همان شماره پرونده یا همان شماره تماس.
     * ردیف‌های قدیمیِ بدون هیچ مشخصه‌ای فقط با نام یکسان تطبیق داده می‌شوند.
     *
     * @return array<int, array<int, int>> شناسهٔ ردیف ← شناسهٔ ردیف‌های سابقه
     */
    public function historyIds(Collection $leads): array
    {
        $keys = fn ($phone, $patient, $file) => array_filter([
            'phone' => trim((string) $phone), 'patient' => trim((string) $patient), 'file' => trim((string) $file),
        ], fn ($value) => ! in_array($value, ['', '0', 'null'], true));
        $wanted = $leads->mapWithKeys(fn (CampaignLead $lead) => [$lead->id => $keys(
            $lead->phone, data_get($lead->payload, 'patient_id'), data_get($lead->payload, 'file_number'))]);
        $values = fn (string $key) => $wanted->pluck($key)->filter()->unique()->values()->all();
        // در JSON شناسه گاهی عدد و گاهی متن ذخیره شده است.
        $both = fn (array $list) => array_merge($list, array_map('intval', array_filter($list, 'ctype_digit')));
        $names = $leads->map(fn ($lead) => trim((string) $lead->full_name))->filter(fn ($name) => mb_strlen($name) > 1)->unique()->values()->all();

        $found = CampaignLead::withCenters()->where(function (Builder $query) use ($values, $both, $names) {
            $query->whereIn('phone', $values('phone'))
                ->orWhereIn('payload->patient_id', $both($values('patient')))
                ->orWhereIn('payload->file_number', $both($values('file')))
                ->orWhere(fn (Builder $q) => $q->whereIn('full_name', $names)
                    ->where(fn (Builder $empty) => $empty->whereNull('phone')->orWhere('phone', '')));
        })->get(['id', 'phone', 'full_name', 'payload'])->map(fn (CampaignLead $lead) => [
            'id' => $lead->id, 'name' => trim((string) $lead->full_name),
            'keys' => $keys($lead->phone, data_get($lead->payload, 'patient_id'), data_get($lead->payload, 'file_number')),
        ]);

        return $leads->mapWithKeys(fn (CampaignLead $lead) => [$lead->id => $found->filter(
            fn ($item) => $item['id'] === $lead->id || array_intersect_assoc($item['keys'], $wanted[$lead->id])
                || (! $item['keys'] && mb_strlen($item['name']) > 1 && $item['name'] === trim((string) $lead->full_name)),
        )->pluck('id')->all()])->all();
    }

    /** ردیف‌های آماده برای مرورگر: شناسهٔ یکتا بین کمپین‌ها، برچسب نوع و جزئیات منبع. */
    public function rows(iterable $leads): array
    {
        $leads = collect($leads);
        $details = $this->details($leads);
        $today = $this->today();
        $history = $this->historyIds($leads);

        return $leads->map(function (CampaignLead $lead) use ($details, $today, $history) {
            $campaign = $this->campaigns()->get($lead->campaign_id);
            $type = FollowupCenters::typeOf($campaign, $lead->center_type);
            $row = array_diff_key($this->leads->rowFromLead($lead), array_flip(self::DISPLAY_FIELDS));

            return array_merge($row, [
                '_localId' => self::publicId($lead->campaign_id, $lead->local_id, $type),
                '_campaignId' => $lead->campaign_id,
                'campaignTitle' => $type === 'campaign' ? $this->title($campaign) : '',
                'centerType' => $type,
                'historyCount' => max(1, count($history[$lead->id] ?? [])),
                'centerDue' => $lead->follow_up_date === $today && ! $lead->appointment_registered && ! in_array($lead->status, self::HANDLED, true),
                'centerDetails' => [], 'centerPhotos' => [], 'centerSummary' => '', '_sourceAppointment' => null,
            ], $details[$lead->id] ?? []);
        })->values()->all();
    }

    /** شناسهٔ ردیف‌ها فقط داخل هر کمپین یکتاست؛ برای کمپین‌ها شمارهٔ کمپین جلویش می‌آید. */
    public static function publicId(int|string $campaignId, string $localId, string $type): string
    {
        return $type === 'campaign' ? "{$campaignId}~{$localId}" : $localId;
    }

    /** @return array{0: ?int, 1: string} */
    public static function parseId(string $id): array
    {
        return preg_match('/^(\d+)~(.+)$/s', $id, $match) ? [(int) $match[1], $match[2]] : [null, $id];
    }

    public static function strip(array $row): array
    {
        return array_diff_key($row, array_flip(self::DISPLAY_FIELDS));
    }

    // ---------- شرط‌ها ----------

    private function ofTypes(array $types): Builder
    {
        $general = $this->campaigns()->first(fn (Campaign $campaign) => $campaign->note === FollowupCenters::GENERAL_MARKER)?->id;
        $regular = $this->campaigns()->filter(fn (Campaign $campaign) => $campaign->id !== $general && $this->leads->isActiveCampaign($campaign))->keys()->all();
        $linked = array_values(array_intersect($types, ['waiting', 'period', 'booking', 'landing']));

        return CampaignLead::withCenters()->where('meaningful', true)->whereNull('closed_at')
            ->where(function (Builder $query) use ($types, $general, $regular, $linked): void {
                $query->whereRaw('1 = 0');
                if (in_array('campaign', $types, true)) {
                    $query->orWhere(fn (Builder $inner) => $inner->whereNull('center_type')->whereIn('campaign_id', $regular));
                }
                if (in_array('general', $types, true) && $general) {
                    $query->orWhere(fn (Builder $inner) => $inner->whereNull('center_type')->where('campaign_id', $general));
                }
                if ($linked !== []) $query->orWhereIn('center_type', $linked);
            });
    }

    /** همان منطق فعلی: تاریخ گذشته، نوبت نگرفته و تاریخش عوض یا برداشته نشده. */
    private function overdue(Builder $query): Builder
    {
        return $query->whereNotNull('follow_up_date')->where('follow_up_date', '!=', '')
            ->where('follow_up_date', '<', $this->today())->where('appointment_registered', false);
    }

    private function notOverdue(Builder $query): Builder
    {
        return $query->where(fn (Builder $inner) => $inner->whereNull('follow_up_date')->orWhere('follow_up_date', '')
            ->orWhere('follow_up_date', '>=', $this->today())->orWhere('appointment_registered', true));
    }

    private function dueToday(Builder $query): Builder
    {
        return $query->where('follow_up_date', $this->today())->where('appointment_registered', false)
            ->where(fn (Builder $inner) => $inner->whereNull('status')->orWhereNotIn('status', self::HANDLED));
    }

    private function today(): string
    {
        return now()->toDateString();
    }

    /** @return Collection<int, Campaign> */
    private function campaigns(): Collection
    {
        return $this->campaigns ??= Campaign::query()->get(['id', 'name', 'note', 'active', 'ui_payload'])->keyBy('id');
    }

    private function title(?Campaign $campaign): string
    {
        return trim((string) (data_get($campaign?->ui_payload, 'title') ?: $campaign?->name));
    }

    // ---------- جزئیات ستون توضیحات ----------

    /** @return array<int, array<string, mixed>> */
    private function details(Collection $leads): array
    {
        $byType = $leads->filter(fn (CampaignLead $lead) => $lead->center_type)->groupBy('center_type');

        return $this->waitingDetails($byType->get('waiting', collect()))
            + $this->followupDetails($byType->get('period', collect())->merge($byType->get('booking', collect())))
            + $this->landingDetails($byType->get('landing', collect()));
    }

    private function waitingDetails(Collection $leads): array
    {
        if ($leads->isEmpty()) return [];
        $appointments = $this->appointments($leads->map(fn ($lead) => $this->centers->sourceId($lead)));

        return $leads->mapWithKeys(function (CampaignLead $lead) use ($appointments) {
            $appointment = $appointments->get($this->centers->sourceId($lead));
            if (! $appointment) return [$lead->id => []];

            return [$lead->id => $this->pack([
                ['تاریخ مورد نظر', $this->appointmentDate($appointment)],
                ['ساعت مورد نظر', substr((string) $appointment->time, 0, 5)],
                ['خدمت درخواستی', $this->serviceNames($appointment)],
                ['توضیحات', $appointment->description],
            ], $appointment)];
        })->all();
    }

    private function followupDetails(Collection $leads): array
    {
        if ($leads->isEmpty()) return [];
        $followups = $leads->mapWithKeys(fn (CampaignLead $lead) => [$lead->id => $this->centers->followupsFor($lead)->orderBy('id')->get()]);
        $appointments = $this->appointments($followups->flatten()->pluck('appointment_id'));

        return $leads->mapWithKeys(function (CampaignLead $lead) use ($followups, $appointments) {
            $items = $followups[$lead->id];
            $first = $items->first();
            if (! $first) return [$lead->id => []];
            $appointment = $appointments->get($first->appointment_id);
            $services = $items->pluck('service_name')->filter()->unique()->reject(fn ($name) => $name === 'پیگیری نوبت')->implode('، ');
            $reason = $items->pluck('action_note')->filter()->unique()->implode('، ');

            if ($lead->center_type === 'booking') {
                return [$lead->id => $this->pack([
                    ['وضعیت نوبت', $appointment ? (trim((string) $appointment->status) ?: trim((string) $appointment->done)) : ''],
                    ['دلیل پیگیری', $reason],
                    ['خدمت', $services],
                    ['تاریخ نوبت', $appointment ? trim($this->appointmentDate($appointment).' '.substr((string) $appointment->time, 0, 5)) : ''],
                ], $appointment)];
            }

            return [$lead->id => $this->pack([
                ['خدمت', $services],
                ['تاریخ انجام', $this->jalali($first->completed_at)],
                ['دوره پیگیری', $first->followup_days ? self::fa($first->followup_days).' روز' : ''],
                ['موعد پیگیری', $this->jalali(Carbon::parse($first->completed_at)->addDays((int) $first->followup_days))],
                ['توضیحات خدمت', $reason],
            ], $appointment)];
        })->all();
    }

    private function landingDetails(Collection $leads): array
    {
        if ($leads->isEmpty()) return [];
        $landings = LandingLead::query()->with('landingPage:id,title')
            ->whereIn('id', $leads->map(fn ($lead) => $this->centers->sourceId($lead)))->get()->keyBy('id');
        $spins = Schema::hasTable('landing_wheel_spins')
            ? LandingWheelSpin::query()->whereIn('phone', $landings->pluck('phone')->filter()->unique())
                ->orderBy('id')->get()->groupBy(fn ($spin) => $spin->landing_page_id.'|'.$spin->phone)
            : collect();

        return $leads->mapWithKeys(function (CampaignLead $lead) use ($landings, $spins) {
            $landing = $landings->get($this->centers->sourceId($lead));
            if (! $landing) return [$lead->id => []];
            $spin = $spins->get($landing->landing_page_id.'|'.$landing->phone)?->last();
            $won = $spin && $spin->is_win;

            return [$lead->id => $this->pack([
                ['لندینگ', $landing->landingPage?->title],
                ['تاریخ ثبت', $this->jalali($landing->created_at).' '.$landing->created_at?->format('H:i')],
                ['نوع درخواست', ['form' => 'فرم', 'booking' => 'درخواست نوبت', 'wheel' => 'گردونه'][$landing->source] ?? 'فرم'],
                ['تاریخ و ساعت درخواستی', $landing->preferred_date],
                ['گردونه', $spin ? ($won ? 'شرکت کرده و برنده شده' : 'شرکت کرده، بدون جایزه') : ($landing->source === 'wheel' ? 'شرکت کرده' : '')],
                ['جایزه', $won ? $spin->prize : ''],
                ['کد تخفیف', $won ? $spin->code : ''],
                // متن خودکار برد گردونه تکرار جایزه و کد است.
                ['توضیحات مشتری', $landing->source === 'wheel' ? '' : $landing->message],
            ]) + ['centerPhotos' => $landing->photo_urls]];
        })->all();
    }

    private function pack(array $pairs, ?Appointment $appointment = null): array
    {
        $details = collect($pairs)->map(fn ($pair) => ['label' => $pair[0], 'value' => trim((string) $pair[1])])
            ->filter(fn ($item) => $item['value'] !== '')->values()->all();

        return [
            'centerDetails' => $details,
            'centerSummary' => collect($details)->map(fn ($item) => $item['label'].': '.$item['value'])->implode(' | '),
            '_sourceAppointment' => $appointment ? [
                'id' => $appointment->id, 'month' => $appointment->month, 'day_num' => $appointment->day_num,
                'time' => substr((string) $appointment->time, 0, 5),
            ] : null,
        ];
    }

    private function appointments(Collection $ids): Collection
    {
        return Appointment::query()->whereIn('id', $ids->filter()->unique())
            ->get(['id', 'month', 'day_num', 'time', 'status', 'done', 'services', 'description'])->keyBy('id');
    }

    private function appointmentDate(Appointment $appointment): string
    {
        return $appointment->month && $appointment->day_num
            ? self::fa(str_replace('-', '/', $appointment->month).'/'.sprintf('%02d', (int) $appointment->day_num)) : '';
    }

    private function serviceNames(Appointment $appointment): string
    {
        return collect($appointment->services ?: [])->map(fn ($service) => is_array($service) ? trim((string) ($service['name'] ?? '')) : '')
            ->filter()->unique()->implode('، ');
    }

    private function jalali($date): string
    {
        return $date ? self::fa(str_replace('-', '/', (new JalaliMonthWindow)->date(Carbon::parse($date)))) : '';
    }

    private static function fa(mixed $value): string
    {
        return strtr((string) $value, ['0'=>'۰', '1'=>'۱', '2'=>'۲', '3'=>'۳', '4'=>'۴', '5'=>'۵', '6'=>'۶', '7'=>'۷', '8'=>'۸', '9'=>'۹']);
    }
}
