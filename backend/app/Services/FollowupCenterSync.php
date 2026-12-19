<?php

namespace App\Services;

use App\Http\Controllers\Api\FollowupAutoAssignController;
use App\Models\AppSetting;
use App\Models\Appointment;
use App\Models\Campaign;
use App\Models\CampaignLead;
use App\Models\Inventory;
use App\Models\LandingLead;
use App\Models\Patient;
use App\Models\ServiceFollowup;
use App\Models\Staff;
use App\Reporting\DynamicReports\JalaliMonthWindow;
use App\Support\AppointmentStatuses;
use App\Support\CampaignFollowupNotes;
use App\Support\FollowupCenters;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * نوبت‌های «در انتظار وقت»، دوره‌های پیگیری خدمات، پیگیری نوبت‌ها و لیدهای لندینگ را ردیف جدول مراکز می‌کند
 * و تغییر تاریخ/نتیجهٔ همان ردیف را به منبع اصلی برمی‌گرداند.
 *
 * قاعده‌ها:
 *  - هر منبع یک ردیف ثابت دارد (local_id از شناسهٔ منبع ساخته می‌شود).
 *  - تاریخ منبع فقط وقتی روی ردیف می‌نشیند که خود منبع عوض شده باشد (source_date)، پس تاریخی که کاربر در
 *    جدول گذاشته با بازخوانی پاک نمی‌شود.
 *  - منبعی که بیرون از این جدول تمام شود، ردیفش بسته می‌شود؛ ولی یادداشت‌ها می‌مانند.
 */
class FollowupCenterSync
{
    private const PULL_TTL = 30;
    public const CURSOR_KEY = 'followup_auto_assign_cursor';

    private const OPEN = ['pending', 'called'];

    public function __construct(private readonly CampaignLeadSync $leads) {}

    public function generalCampaign(): Campaign
    {
        return Campaign::query()->firstOrCreate(['note' => FollowupCenters::GENERAL_MARKER], [
            'name' => 'پیگیری کلی',
            'budget' => 0,
            'active' => true,
            'ui_payload' => [
                'title' => 'پیگیری کلی', 'source' => '', 'sourceName' => '', 'date' => '', 'cost' => '',
                'description' => '', 'banners' => [], 'campaignStatus' => 'active', 'pinned' => false,
                'isGeneralFollowup' => true, 'rows' => [],
            ],
        ]);
    }

    /** همگام‌سازی از منبع‌ها. شمارنده‌های منو پشت‌سرهم صدا می‌زنند، پس بدون force هر ۳۰ ثانیه یک بار اجرا می‌شود. */
    public function pull(bool $force = false): void
    {
        $key = 'followup-centers-pull:'.(tenant('id') ?? 'app');
        if (! $force && ! global_cache()->add($key, 1, self::PULL_TTL)) return;
        if ($force) global_cache()->put($key, 1, self::PULL_TTL);

        $campaign = $this->generalCampaign();
        $this->leads->ensureSyncedFromPayload($campaign);
        $this->reconcile($campaign, 'waiting', $this->waitingSources());
        if (Schema::hasTable('service_followups')) {
            $this->reconcile($campaign, 'period', $this->periodSources());
            $this->reconcile($campaign, 'booking', $this->bookingSources());
        }
        if (Schema::hasTable('landing_leads')) {
            $this->reconcile($campaign, 'landing', $this->landingSources());
        }
    }

    /** پیگیریِ ثبت‌شده در پنجرهٔ نوبت‌دهی: ردیف همان نوبت فوراً ساخته/به‌روز می‌شود و توضیح در یادداشت‌هایش می‌نشیند. */
    public function recordBookingFollowup(Appointment $appointment, string $dueDate, ?string $note, ?string $author): void
    {
        $campaign = $this->generalCampaign();
        $sources = $this->bookingSources($appointment->id);
        $this->reconcile($campaign, 'booking', $sources, partial: true);
        $lead = CampaignLead::withCenters()->where('campaign_id', $campaign->id)
            ->where('local_id', 'book-'.$appointment->id)->first();
        if (! $lead) return;

        $row = $this->leads->rowFromLead($lead);
        $row['followUpDate'] = substr($dueDate, 0, 10);
        // ثبت دوبارهٔ پیگیری یعنی کار قبلی بسته شده و این یک پیگیری تازه است.
        $row['status'] = '';
        $row['appointmentRegistered'] = false;
        if (trim((string) $note) !== '') {
            $row['notes'][] = $this->note(trim((string) $note), $author);
            unset($row['description']);
        }
        $this->write($lead, $row, ['source_date' => $row['followUpDate'], 'closed_at' => null, 'closed_reason' => null]);
    }

    /** تغییری که کاربر در جدول داده به منبع اصلی می‌رود. */
    public function push(CampaignLead $lead, array $before, ?int $userId = null): void
    {
        if (! $lead->center_type) return;
        $date = (string) $lead->follow_up_date;
        $dateChanged = $date !== (string) ($before['follow_up_date'] ?? '');
        $registered = (bool) $lead->appointment_registered;
        $becameRegistered = $registered && ! ($before['appointment_registered'] ?? false);
        $statusChanged = (string) $lead->status !== (string) ($before['status'] ?? '');
        $consultantChanged = (string) $lead->consultant !== (string) ($before['consultant'] ?? '');

        if (in_array($lead->center_type, ['period', 'booking'], true)) {
            if (! $dateChanged && ! $becameRegistered && ! $statusChanged) return;
            foreach ($this->followupsFor($lead)->get() as $followup) {
                $values = ['actioned_at' => now(), 'actioned_by' => $userId];
                if ($becameRegistered) $values['status'] = 'booked';
                elseif ($dateChanged && $date !== '') $values += ['due_date' => $date, 'status' => 'pending'];
                elseif ($dateChanged) $values['status'] = 'done';
                elseif ($followup->status === 'pending' && $lead->status) $values['status'] = 'called';
                $followup->update($values);
            }
            if ($dateChanged && $date !== '') $lead->forceFill(['source_date' => $date])->save();

            return;
        }

        if ($lead->center_type === 'landing') {
            $landing = LandingLead::query()->find($this->sourceId($lead));
            if (! $landing) return;
            $values = [];
            if ($consultantChanged) $values['consultant'] = $lead->consultant;
            if ($dateChanged) $values['follow_up_date'] = $date !== '' ? $date : null;
            if ($becameRegistered) $values['status'] = 'booked';
            elseif ($landing->status === 'new' && ($dateChanged || ($statusChanged && $lead->status))) $values['status'] = 'contacted';
            if ($values === []) return;
            $landing->update($values);
            $lead->forceFill(['source_date' => $this->landingDate($landing)])->save();
        }
    }

    /** تقسیم ردیف‌های بدون مشاور بین مشاوران انتخاب‌شده؛ شمارهٔ تکراری به مشاور قبلی خودش می‌رسد. */
    public function distribute(Collection $leads): int
    {
        $names = $this->participants();
        if ($names === []) return 0;
        $owners = $this->ownersByPhone($leads->pluck('phone'));
        $count = 0;
        foreach ($leads as $lead) {
            if (trim((string) $lead->consultant) !== '') continue;
            [$name, $auto] = $this->nextConsultant($names, $owners[$this->phoneKey($lead->phone)] ?? null);
            $before = $lead->only(['follow_up_date', 'appointment_registered', 'status', 'consultant']);
            $row = $this->leads->rowFromLead($lead);
            $row['consultant'] = $name;
            $row['consultantAutoSource'] = $auto;
            $this->write($lead, $row);
            $this->push($lead, $before);
            $count++;
        }

        return $count;
    }

    public function followupsFor(CampaignLead $lead)
    {
        $id = $this->sourceId($lead);
        if ($lead->center_type === 'booking' && ! str_starts_with($lead->local_id, 'book-sf')) {
            return ServiceFollowup::query()->where('appointment_id', $id)
                ->where('source_key', 'like', 'appointment-manual-followup|%');
        }

        return ServiceFollowup::query()->whereKey($id);
    }

    public function sourceId(CampaignLead $lead): int
    {
        return (int) preg_replace('/\D+/', '', $lead->local_id);
    }

    // ---------- منبع‌ها ----------

    /** @return array<string, array{open: bool, date: ?string, row: callable}> */
    private function waitingSources(): array
    {
        $appointments = Appointment::query()->where('status', AppointmentStatuses::WAITING_SLOT)
            ->where(fn ($query) => $query->where('lastname', '!=', '')->orWhere('phone', '!=', ''))
            ->orderByDesc('id')->limit(2000)->get();
        $window = new JalaliMonthWindow;

        return $appointments->mapWithKeys(function (Appointment $appointment) use ($window) {
            $date = preg_match('/^\d{4}-\d{2}$/', (string) $appointment->month) && $appointment->day_num
                ? $window->toGregorian($appointment->month.'-'.$appointment->day_num) : null;

            return ['wait-'.$appointment->id => [
                'open' => true,
                'date' => $date,
                'row' => fn () => $this->appointmentFields($appointment) + $this->contactFields($appointment->created_at)
                    + ['notes' => $this->seedNotes($appointment->description)],
            ]];
        })->all();
    }

    private function periodSources(): array
    {
        $followups = ServiceFollowup::query()->where('source_key', 'not like', 'appointment-manual-followup|%')
            ->whereIn('status', self::OPEN)->orderBy('id')->get();

        return $this->followupSources($followups, fn (ServiceFollowup $followup) => 'svc-'.$followup->id);
    }

    private function bookingSources(?int $appointmentId = null): array
    {
        $followups = ServiceFollowup::query()->where('source_key', 'like', 'appointment-manual-followup|%')
            ->when($appointmentId, fn ($query) => $query->where('appointment_id', $appointmentId))
            ->whereIn('status', self::OPEN)->orderBy('id')->get();

        return $this->followupSources($followups, fn (ServiceFollowup $followup) => $followup->appointment_id
            ? 'book-'.$followup->appointment_id : 'book-sf'.$followup->id);
    }

    /** چند خدمت یک نوبت، یک ردیف پیگیری است. */
    private function followupSources(Collection $followups, callable $key): array
    {
        $appointments = Appointment::query()->whereIn('id', $followups->pluck('appointment_id')->filter()->unique())->get()->keyBy('id');
        $patients = Patient::query()->whereIn('phone', $followups->pluck('patient_phone')->filter()->unique())
            ->get(['id', 'phone', 'gender', 'source', 'file_number'])->keyBy('phone');
        $inventories = Inventory::query()->whereIn('id', $followups->pluck('inventory_id')->filter()->unique())
            ->get(['id', 'name', 'section_id'])->keyBy('id');

        return $followups->groupBy($key)->map(function (Collection $group) use ($appointments, $patients, $inventories) {
            /** @var ServiceFollowup $first */
            $first = $group->first();
            $booking = str_starts_with((string) $first->source_key, 'appointment-manual-followup|');

            return [
                'open' => true,
                'date' => Carbon::parse($group->min('due_date'))->toDateString(),
                'row' => function () use ($first, $booking, $appointments, $patients, $inventories) {
                    $appointment = $appointments->get($first->appointment_id);
                    $patient = $patients->get($first->patient_phone);
                    $inventory = $inventories->get($first->inventory_id);
                    $base = $appointment ? $this->appointmentFields($appointment) : [];

                    return array_merge($base, array_filter([
                        'fullName' => $first->patient_name,
                        'phone' => $first->patient_phone,
                        'gender' => ($base['gender'] ?? '') ?: $patient?->gender,
                        'source' => ($base['source'] ?? '') ?: $patient?->source,
                    ]), $inventory ? [
                        'subsectionId' => $inventory->section_id,
                        'serviceId' => $inventory->id,
                        'serviceName' => $inventory->name,
                    ] : [], $booking ? $this->contactFields($first->created_at) : []);
                },
            ];
        })->all();
    }

    private function landingSources(): array
    {
        return LandingLead::query()->whereIn('status', ['new', 'contacted'])
            ->whereHas('landingPage', fn ($query) => $query->where('is_active', true))
            ->orderBy('id')->get()
            ->mapWithKeys(fn (LandingLead $landing) => ['land-'.$landing->id => [
                'open' => true,
                'date' => $this->landingDate($landing),
                'row' => fn () => [
                    'fullName' => $landing->name,
                    'phone' => $landing->phone,
                    'consultant' => (string) $landing->consultant,
                    'source' => 'لندینگ',
                    'gender' => (string) Patient::query()->where('phone', $landing->phone)->value('gender'),
                    'notes' => $this->seedNotes($landing->note),
                ] + $this->contactFields($landing->created_at),
            ]])->all();
    }

    /** درخواست تازه همان روز باید پیگیری شود؛ بعد از اولین تماس فقط تاریخی که مشاور گذاشته ملاک است. */
    private function landingDate(LandingLead $landing): ?string
    {
        if ($landing->follow_up_date) return Carbon::parse($landing->follow_up_date)->toDateString();

        return $landing->status === 'new' ? $landing->created_at?->toDateString() : null;
    }

    // ---------- نوشتن ردیف‌ها ----------

    /** @param array<string, array{open: bool, date: ?string, row: callable}> $sources */
    private function reconcile(Campaign $campaign, string $type, array $sources, bool $partial = false): void
    {
        $query = CampaignLead::withCenters()->where('campaign_id', $campaign->id)->where('center_type', $type);
        if ($partial) $query->whereIn('local_id', array_keys($sources));
        $existing = $query->get()->keyBy('local_id');

        foreach ($existing as $localId => $lead) {
            $source = $sources[$localId] ?? null;
            if (! $source) {
                // کاری که در همین جدول به نتیجه رسیده (نوبت گرفت / تاریخش برداشته شد) مثل ردیف کمپین در فهرست می‌ماند.
                $resolvedHere = $type !== 'waiting' && ($lead->appointment_registered || ! $lead->follow_up_date);
                if (! $lead->closed_at && ! $resolvedHere) {
                    $lead->forceFill(['closed_at' => now(), 'closed_reason' => 'source'])->save();
                }
                continue;
            }
            $dateMoved = (string) $lead->source_date !== (string) $source['date'];
            $reopen = $lead->closed_at && ($lead->closed_reason !== 'deleted' || $dateMoved);
            if (! $dateMoved && ! $reopen) continue;
            $row = $this->leads->rowFromLead($lead);
            if ($dateMoved || ! $row['followUpDate']) $row['followUpDate'] = (string) $source['date'];
            $this->write($lead, $row, ['source_date' => $source['date']]
                + ($reopen ? ['closed_at' => null, 'closed_reason' => null] : []));
        }

        $missing = array_diff_key($sources, $existing->all());
        if ($missing === []) return;
        $sort = (int) CampaignLead::withCenters()->where('campaign_id', $campaign->id)->max('sort_order');
        $rows = array_map(fn (array $source) => ($source["row"])(), $missing);
        $names = $this->participants(onlyWhenEnabled: true);
        $owners = $names === [] ? [] : $this->ownersByPhone(collect($rows)->pluck('phone'));
        $tree = app(FollowupSectionTree::class);

        foreach ($rows as $localId => $row) {
            $row = array_filter($row, fn ($value) => $value !== null);
            $row['_localId'] = $localId;
            $row['followUpDate'] = (string) $missing[$localId]['date'];
            if ($names !== [] && trim((string) ($row['consultant'] ?? '')) === '') {
                [$row['consultant'], $row['consultantAutoSource']] = $this->nextConsultant($names, $owners[$this->phoneKey($row['phone'] ?? '')] ?? null);
            }
            $row = $tree->enrichLeadRow(CampaignFollowupNotes::normalizeRow($row));
            $attributes = $this->leads->attributesFromRow($campaign->id, $row, ++$sort);
            $attributes['payload'] = json_encode($attributes['payload'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            // دو درخواست هم‌زمان ممکن است یک منبع را با هم بسازند؛ کلید یکتا یکی را نگه می‌دارد.
            CampaignLead::withCenters()->insertOrIgnore($attributes + ['center_type' => $type, 'source_date' => $missing[$localId]['date']]);
        }
    }

    private function write(CampaignLead $lead, array $row, array $extra = []): void
    {
        $row['_localId'] = $lead->local_id;
        $row = CampaignFollowupNotes::normalizeRow($row);
        $attributes = $this->leads->attributesFromRow($lead->campaign_id, $row, (int) $lead->sort_order);
        unset($attributes['created_at']);
        $lead->forceFill($attributes + $extra)->save();
        if (! $lead->center_type) $this->leads->mirrorLeadsIntoPayload($lead->campaign);
    }

    private function appointmentFields(Appointment $appointment): array
    {
        $service = collect($appointment->services ?: [])->first(fn ($item) => is_array($item) && (trim((string) ($item['name'] ?? '')) !== '' || ! empty($item['section_id'])));

        return array_filter([
            'fullName' => (string) $appointment->lastname,
            'phone' => (string) $appointment->phone,
            'file_number' => (string) $appointment->file_number,
            'gender' => (string) $appointment->gender,
            'consultant' => trim((string) ($appointment->consultant ?: ($service['consultant'] ?? ''))),
            'source' => (string) $appointment->source,
            'subsectionId' => $service['section_id'] ?? null,
            'serviceId' => $service['inventory_id'] ?? null,
            'serviceName' => (string) ($service['name'] ?? ''),
        ], fn ($value) => $value !== null && $value !== '');
    }

    private function contactFields($at): array
    {
        if (! $at) return [];
        $at = Carbon::parse($at);

        return ['contactDate' => $at->toDateString(), 'contactTime' => $at->format('H:i')];
    }

    private function seedNotes(?string $text): array
    {
        $text = trim((string) $text);

        return $text === '' ? [] : [$this->note($text, null)];
    }

    private function note(string $text, ?string $author): array
    {
        $now = now()->toIso8601String();

        return ['id' => 'note-'.Str::uuid()->toString(), 'text' => $text, 'created_at' => $now, 'updated_at' => $now, 'author' => $author];
    }

    // ---------- تقسیم خودکار ----------

    /** @return array<int, string> */
    private function participants(bool $onlyWhenEnabled = false): array
    {
        $raw = json_decode((string) AppSetting::getByKey(FollowupAutoAssignController::SETTING_KEY, '{}'), true) ?: [];
        if ($onlyWhenEnabled && ! ($raw['enabled'] ?? false)) return [];
        $ids = array_map('intval', $raw['staff_ids'] ?? []);
        if ($ids === []) return [];

        return Staff::query()->whereIn('id', $ids)->orderBy('id')->pluck('name')
            ->map(fn ($name) => trim((string) $name))->filter()->values()->all();
    }

    /** @return array{0: string, 1: string} */
    private function nextConsultant(array $names, ?string $owner): array
    {
        if ($owner) return [$owner, 'duplicate'];
        $last = (string) AppSetting::getByKey(self::CURSOR_KEY, '');
        $index = array_search($last, $names, true);
        $name = $names[$index === false ? 0 : ($index + 1) % count($names)];
        AppSetting::updateOrCreate(['key' => self::CURSOR_KEY], ['value' => $name]);

        return [$name, 'rotation'];
    }

    private function ownersByPhone(Collection $phones): array
    {
        $keys = $phones->map(fn ($phone) => $this->phoneKey($phone))->filter(fn ($key) => strlen($key) === 10)->unique();
        if ($keys->isEmpty()) return [];
        $staff = Staff::query()->pluck('name')->map(fn ($name) => trim((string) $name))->all();

        return CampaignLead::withCenters()
            ->whereIn('phone', $keys->flatMap(fn ($key) => [$key, '0'.$key, '98'.$key, '+98'.$key])->all())
            ->whereNotNull('consultant')->orderByDesc('id')->get(['phone', 'consultant'])
            ->filter(fn ($lead) => in_array(trim($lead->consultant), $staff, true))
            ->mapWithKeys(fn ($lead) => [$this->phoneKey($lead->phone) => trim($lead->consultant)])->all();
    }

    private function phoneKey(mixed $phone): string
    {
        return substr(FollowupAutomaticSmsService::normalizePhone($phone), -10);
    }
}
