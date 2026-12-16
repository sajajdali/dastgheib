<?php

namespace App\Http\Controllers;

use App\Events\AppointmentChanged;
use App\Support\AppointmentColumnAccess;
use App\Support\CashPaymentPolicy;
use Illuminate\Http\Request;
use App\Models\Appointment;
use App\Models\AppointmentBalanceAudit;
use App\Models\AppointmentFinancialTransaction;
use App\Models\AppointmentNoteMessage;
use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\Channel;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Inventory;
use App\Models\InventorySection;
use App\Models\InventoryAddonDefinition;
use App\Models\ServiceFollowup;
use App\Models\ExtraAppointmentDay;
use App\Models\HiddenAppointmentDay;
use App\Models\InventoryMovement;
use App\Models\InventoryCommission;
use App\Models\ResourceEarningLine;
use App\Models\Staff;
use App\Models\WalletTransaction;
use App\Models\ReferralRewardLine;
use App\Models\AppSetting;
use Illuminate\Support\Facades\DB;
use App\Services\CustomerLevelService;
use App\Services\CustomerTypeResolver;
use App\Services\PatientFileService;
use App\Services\ShsmsService;
use App\Services\AppointmentAutomaticSmsService;
use App\Services\FinancialCheckoutBalanceService;
use App\Support\PatientPhoneVisibility;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use App\Support\AppointmentPastAccess;
use App\Support\AppointmentPhotosRequirement;
use App\Support\ClinicSchedule;
use App\Support\ActivityLogger;
use App\Models\User;
use Illuminate\Support\Str;

class AppointmentController extends Controller
{
    // دریافت نوبت‌های واقعی؛ اسلات‌های خالی از تنظیمات ساعات کاری در فرانت ساخته می‌شوند.
    public function getAppointments(Request $request, CustomerLevelService $levels)
    {
        $month = $request->validate([
            'month' => ['nullable', 'string', 'regex:/^1[34]\\d{2}-(0[1-9]|1[0-2])$/'],
        ])['month'] ?? null;

        $appointments = Appointment::query()
            ->when($month, fn ($query) => $query->where('month', $month))
            // نقشی که روزهای گذشته را نمی‌بیند، اطلاعات آن روزها را از API هم نمی‌گیرد.
            ->when(! AppointmentPastAccess::canView($request->user()), fn ($query) => AppointmentPastAccess::constrainToCurrentAndFuture($query))
            // Synthetic load-test rows must never enter the operational
            // calendar. Keeping them in the database is useful for audit and
            // diagnostics, but returning thousands of them can exhaust PHP's
            // memory and make the real appointments appear to have vanished.
            ->where(function ($query) {
                $query->whereNull('file_number')
                    ->orWhere('file_number', 'not like', 'LOADTEST-%');
            })
            ->where(fn ($query) => $this->constrainToMeaningfulAppointments($query))
            ->orderBy('month')
            ->orderBy('day_num')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        app(AppointmentAutomaticSmsService::class)->decorateAppointments($appointments);

        if ($appointments->isEmpty()) {
            return response()->json($this->hideAppointmentPhones($appointments, $request));
        }

        $appointments = $this->withPatientHistoryRegistrationMeta($appointments);

        $appointmentKeys = $appointments->map(fn (Appointment $appointment) => $this->appointmentNoteKey($appointment))->unique()->values();
        $noteStats = AppointmentNoteMessage::query()
            ->whereIn('appointment_key', $appointmentKeys)
            ->get()
            ->groupBy('appointment_key');
        $appointments->each(function (Appointment $appointment) use ($noteStats) {
            $messages = $noteStats->get($this->appointmentNoteKey($appointment), collect());
            $appointment->setAttribute('note_message_count', $messages->count());
            $appointment->setAttribute(
                'doctor_note_unread',
                $messages->contains(fn ($message) => $message->requires_secretary_attention && ! $message->secretary_seen_at)
            );
        });

        $fileNumbers = $appointments->pluck('file_number')->filter()->unique()->values();
        $phones = $appointments->pluck('phone')->filter()->unique()->values();

        if ($fileNumbers->isEmpty() && $phones->isEmpty()) {
            $appointments->each(fn (Appointment $appointment) =>
                $appointment->setAttribute('profile_thumbnail_url', null)
                    ->setAttribute('profile_photo_url', null)
                    ->setAttribute('has_patient_file', false)
                    ->setAttribute('patient_file_complete', false)
            );

            return response()->json($this->withScheduleReferrerCommission($appointments));
        }

        $patientFiles = app(PatientFileService::class);
        $requiredFieldKeys = $patientFiles->requiredActiveFieldKeys();
        $patientColumns = array_values(array_unique(array_merge(
            ['id', 'file_number', 'phone', 'customer_level', 'profile_photo_path', 'profile_thumbnail_path'],
            $requiredFieldKeys
        )));

        $patients = $levels->decorate(Patient::query()
            ->where(function ($query) use ($fileNumbers, $phones) {
                if ($fileNumbers->isNotEmpty()) {
                    $query->whereIn('file_number', $fileNumbers);
                }
                if ($phones->isNotEmpty()) {
                    $method = $fileNumbers->isNotEmpty() ? 'orWhereIn' : 'whereIn';
                    $query->{$method}('phone', $phones);
                }
            })
            ->get($patientColumns));

        $byFileNumber = $patients->filter->file_number->keyBy('file_number');
        $byPhone = $patients->filter->phone->keyBy('phone');
        $appointments->each(function (Appointment $appointment) use ($byFileNumber, $byPhone, $patientFiles, $requiredFieldKeys) {
            $patient = $byFileNumber->get($appointment->file_number)
                ?? $byPhone->get($appointment->phone);
            $appointment->setAttribute('profile_thumbnail_url', $patient?->profile_thumbnail_url);
            $appointment->setAttribute('profile_photo_url', $patient?->profile_photo_url);
            $appointment->setAttribute('avatar_url', $patient?->avatar_url);
            $appointment->setAttribute('customer_level', $patient?->customer_level ?? 'silver');
            $appointment->setAttribute('has_patient_file', (bool) $patient);
            $appointment->setAttribute('patient_file_complete', $patientFiles->isPatientFileComplete($patient, $requiredFieldKeys));
            $appointment->setAttribute('patient_id', $patient?->id);
            $appointment->setAttribute('wallet_balance', $patient?->wallet_balance ?? 0);
            $appointment->setAttribute('patient_outstanding_debt', $patient?->outstanding_debt ?? 0);
        });

        return response()->json($this->hideAppointmentPhones($this->withScheduleReferrerCommission($appointments), $request));
    }

    public function hiddenDays(Request $request)
    {
        $data = $request->validate(['month' => ['required', 'string', 'regex:/^1[34]\d{2}-(0[1-9]|1[0-2])$/']]);

        return response()->json(HiddenAppointmentDay::query()
            ->where('month', $data['month'])
            ->orderBy('day_num')
            ->pluck('day_num')
            ->map(fn ($day) => (int) $day)
            ->values());
    }

    public function hideDay(Request $request)
    {
        $data = $this->validateScheduleDay($request);
        AppointmentPastAccess::assertCanEdit($request->user(), $data['month'], $data['day_num']);
        HiddenAppointmentDay::query()->firstOrCreate($data);

        return response()->json(['message' => 'روز از برنامه پنهان شد.']);
    }

    public function restoreDay(Request $request)
    {
        $data = $this->validateScheduleDay($request);
        AppointmentPastAccess::assertCanEdit($request->user(), $data['month'], $data['day_num']);
        $restored = HiddenAppointmentDay::query()->where($data)->delete() > 0;

        return response()->json(['restored' => $restored]);
    }

    /** روزهای اضافه‌شده با «+» در یک ماه (بیرون از weekdayهای فعال تنظیمات). */
    public function extraDays(Request $request)
    {
        $data = $request->validate(['month' => ['required', 'string', 'regex:/^1[34]\d{2}-(0[1-9]|1[0-2])$/']]);

        return response()->json(ClinicSchedule::extraDays($data['month']));
    }

    /**
     * «+» کنار هر روز در نوبت‌دهی جدولی: فقط روزِ بلافاصله بعد از یک روز موجود اضافه می‌شود؛
     * نوبت‌گرفتن روی آن مثل روزهای کاری عادی مجاز می‌شود.
     */
    public function addExtraDay(Request $request)
    {
        $data = $this->validateScheduleDay($request);
        if (! $this->isRealJalaliDay($data['month'], (int) $data['day_num'])) {
            return response()->json(['message' => 'این تاریخ در ماه انتخاب‌شده وجود ندارد.'], 422);
        }
        // روزهای گذشته هم مجازند، ولی فقط برای نقشی که اجازهٔ ویرایش نوبت‌های گذشته را دارد.
        AppointmentPastAccess::assertCanEdit($request->user(), $data['month'], $data['day_num']);

        // روز کاری گذشته بدون نوبت هم خودکار ساخته نمی‌شود؛ پس همیشه ثبت می‌شود تا بعد از بارگذاری بماند.
        ExtraAppointmentDay::query()->firstOrCreate($data, ['created_by' => $request->user()?->id]);
        HiddenAppointmentDay::query()->where($data)->delete();

        return response()->json([
            'message' => 'روز به برنامهٔ نوبت‌دهی اضافه شد.',
            'extra_days' => ClinicSchedule::extraDays($data['month']),
        ]);
    }

    /** تاریخ شمسی واقعی است (مثلاً ۳۱ مهر یا ۳۰ اسفندِ غیرکبیسه رد می‌شود). */
    private function isRealJalaliDay(string $month, int $dayNum): bool
    {
        $jalali = sprintf('%s-%02d', $month, $dayNum);
        $window = new \App\Reporting\DynamicReports\JalaliMonthWindow();

        try {
            return $window->date(\Carbon\Carbon::parse($window->toGregorian($jalali), 'Asia/Tehran')) === $jalali;
        } catch (\Throwable) {
            return false;
        }
    }

    private function validateScheduleDay(Request $request): array
    {
        return $request->validate([
            'month' => ['required', 'string', 'regex:/^1[34]\d{2}-(0[1-9]|1[0-2])$/'],
            'day_num' => ['required', 'integer', 'between:1,31'],
        ]);
    }

    /**
     * Active «در انتظار وقت» bookings for the follow-up waiting list.
     * Confirmed («وقت داده شد») rows leave this list but keep appointment history.
     */
    public function waitingSlot(Request $request)
    {
        $appointments = Appointment::query()
            ->where('status', \App\Support\AppointmentStatuses::WAITING_SLOT)
            ->where(fn ($query) => $this->constrainToMeaningfulAppointments($query))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(500)
            ->get([
                'id', 'month', 'day_num', 'time', 'lastname', 'phone', 'file_number',
                'doctor', 'consultant', 'service_types', 'services', 'description',
                'status', 'created_at', 'updated_at',
            ]);

        $this->withPatientHistorySections($appointments);
        $followupsByPhone = $this->latestCampaignFollowupByPhone($appointments->pluck('phone'));

        $items = $appointments->map(function (Appointment $appointment) use ($followupsByPhone, $request) {
            $services = collect($appointment->services ?: [])
                ->map(fn ($service) => is_array($service) ? trim((string) ($service['name'] ?? '')) : '')
                ->filter()
                ->unique()
                ->values();
            $paths = collect($appointment->getAttribute('history_section_paths') ?: []);
            $sections = $paths->pluck('section')->filter()->unique()->values();
            $phone = (string) ($appointment->phone ?? '');
            $normalized = \App\Services\FollowupAutomaticSmsService::normalizePhone($phone);
            $lastFollowup = $normalized !== '' ? ($followupsByPhone[$normalized] ?? null) : null;

            return [
                'id' => $appointment->id,
                'name' => $appointment->lastname,
                'phone' => PatientPhoneVisibility::canView($request) ? $phone : PatientPhoneVisibility::hideValue($phone, $request),
                'file_number' => $appointment->file_number,
                'doctor' => $appointment->doctor,
                'consultant' => $appointment->consultant,
                'operator' => $appointment->consultant,
                'sections' => $sections->all(),
                'services' => $services->all(),
                'section_service' => trim(implode('، ', array_filter([
                    $sections->implode('، '),
                    $services->implode('، '),
                ]))),
                'month' => $appointment->month,
                'day_num' => $appointment->day_num,
                'time' => $appointment->time,
                'proposed_at' => trim(($appointment->month ?: '').'-'.str_pad((string) ($appointment->day_num ?: 0), 2, '0', STR_PAD_LEFT).' '.substr((string) ($appointment->time ?: ''), 0, 5)),
                'created_at' => optional($appointment->created_at)?->toDateTimeString(),
                'description' => $appointment->description,
                'note' => $appointment->description,
                'last_followup' => $lastFollowup,
                'status' => $appointment->status,
            ];
        })->values();

        return response()->json(['items' => $items, 'count' => $items->count()]);
    }

    /** Most recent campaign-row follow-up date per normalized phone. */
    private function latestCampaignFollowupByPhone($phones): array
    {
        $wanted = collect($phones)
            ->map(fn ($phone) => \App\Services\FollowupAutomaticSmsService::normalizePhone($phone))
            ->filter()
            ->unique()
            ->flip()
            ->all();
        if ($wanted === []) {
            return [];
        }

        $latest = [];
        Campaign::query()->orderByDesc('id')->limit(200)->get(['id', 'ui_payload', 'name'])
            ->each(function (Campaign $campaign) use (&$latest, $wanted) {
                $title = trim((string) (($campaign->ui_payload['title'] ?? null) ?: $campaign->name ?: ''));
                foreach ((array) ($campaign->ui_payload['rows'] ?? []) as $row) {
                    if (! is_array($row)) {
                        continue;
                    }
                    $phone = \App\Services\FollowupAutomaticSmsService::normalizePhone($row['phone'] ?? '');
                    if ($phone === '' || ! isset($wanted[$phone])) {
                        continue;
                    }
                    $date = trim((string) ($row['followUpDate'] ?? $row['follow_up_date'] ?? $row['contactDate'] ?? ''));
                    if ($date === '') {
                        continue;
                    }
                    $previous = $latest[$phone]['date'] ?? '';
                    if ($previous !== '' && strcmp($date, $previous) <= 0) {
                        continue;
                    }
                    $latest[$phone] = [
                        'date' => $date,
                        'campaign' => $title,
                        'note' => trim((string) ($row['description'] ?? $row['note'] ?? '')),
                    ];
                }
            });

        return $latest;
    }

    private function hideAppointmentPhones($appointments, Request $request)
    {
        AppointmentColumnAccess::hideForRequest($appointments, $request);
        if (PatientPhoneVisibility::canView($request)) {
            return $appointments;
        }

        return $appointments->each(function (Appointment $appointment) {
            $appointment->setAttribute('phone', '');
            $appointment->setAttribute('referrer_phone', '');
        });
    }

    /** Ignore legacy rows that only represent generated empty calendar slots. */
    private function constrainToMeaningfulAppointments($query): void
    {
        Appointment::constrainToMeaningful($query);
    }

    /**
     * Return the people whose calendars are occupied by an appointment.
     * The same clock time can legitimately be used by different doctors or
     * operators; only appointments sharing a resource should conflict.
     */
    private function appointmentResourceKeys(array|Appointment $appointment): array
    {
        $values = $appointment instanceof Appointment ? $appointment->toArray() : $appointment;
        $keys = [];
        $add = function (string $type, mixed $name) use (&$keys): void {
            $normalized = preg_replace('/\s+/u', ' ', trim((string) $name));
            if ($normalized !== '') {
                $keys[] = $type.':'.mb_strtolower($normalized, 'UTF-8');
            }
        };

        $add('doctor', $values['doctor'] ?? null);
        $add('operator', $values['consultant'] ?? null);

        $services = $values['services'] ?? [];
        if (is_string($services)) {
            $services = json_decode($services, true) ?: [];
        }
        foreach (is_array($services) ? $services : [] as $service) {
            if (! is_array($service)) continue;
            $add('doctor', $service['doctor'] ?? null);
            $add('operator', $service['consultant'] ?? null);
        }

        return array_values(array_unique($keys));
    }

    private function appointmentResourcesConflict(array $candidateResources, Appointment $other): bool
    {
        $otherResources = $this->appointmentResourceKeys($other);

        // An unassigned appointment has no separate calendar lane, so keep
        // the conservative global conflict rule for legacy/general bookings.
        return $candidateResources === []
            || $otherResources === []
            || array_intersect($candidateResources, $otherResources) !== [];
    }

    /**
     * Return active appointments whose clock range covers a transfer target.
     * A transfer marker is an audit row, not a booking, and must not make the
     * old slot look occupied. Transfers intentionally count every lane here:
     * the user must explicitly confirm stacking appointments at one time.
     */
    private function rescheduleSlotOccupants(array $incoming, string $month, Appointment $previous)
    {
        $candidateStart = $this->appointmentTimeMinutes((string) ($incoming['time'] ?? ''));
        if ($candidateStart === null) return collect();

        $candidateEnd = $candidateStart + max(1, (int) ($previous->duration_minutes ?: 1));

        return Appointment::query()
            ->where('month', $month)
            ->where('day_num', (int) ($incoming['day_num'] ?? 0))
            ->whereKeyNot($previous->getKey())
            ->where(fn ($query) => $query->whereNull('status')->orWhere('status', '<>', 'انتقال داده شده'))
            ->where(fn ($query) => $this->constrainToMeaningfulAppointments($query))
            ->lockForUpdate()
            ->get()
            ->filter(function (Appointment $appointment) use ($candidateStart, $candidateEnd): bool {
                $start = $this->appointmentTimeMinutes((string) $appointment->time);
                if ($start === null) return false;
                $end = $start + max(1, (int) ($appointment->duration_minutes ?: 1));

                return $candidateStart < $end && $candidateEnd > $start;
            })
            ->values();
    }

    /**
     * Append a Persian destination-date line onto توضیحات for the transfer marker.
     * Existing notes are kept; only a trailing transfer line is added.
     */
    private function appendTransferDestinationNote(?string $existing, string $month, int $dayNum, string $time): string
    {
        $jalaliDate = preg_replace('/^(\d{4})-(\d{2})$/', '$1/$2', $month)
            .'/'.str_pad((string) $dayNum, 2, '0', STR_PAD_LEFT);
        $transferLine = "منتقل‌شده به {$jalaliDate} ساعت {$time}";
        $existing = trim((string) $existing);

        return $existing === '' ? $transferLine : $existing."\n".$transferLine;
    }

    private function appointmentNoteKey(Appointment $appointment): string
    {
        return implode('|', [
            $appointment->month ?? '',
            $appointment->day_num ?? '',
            $appointment->file_number ?: ($appointment->phone ?? ''),
            $appointment->time ?? '',
        ]);
    }

    // ذخیره هوشمند نوبت‌ها
    public function saveAppointments(Request $request)
    {
        return $this->upsertAppointmentsSafely($request);

        $month = $request->input('month'); 
        $appointments = $request->input('appointments');

        if (is_string($appointments)) {
            $appointments = json_decode($appointments, true);
        }

        // اگر ماه ارسال نشده بود، از اولین رکورد داخل لیست سعی کن ماه را پیدا کنی
        if (!$month && !empty($appointments) && isset($appointments[0]['month'])) {
            $month = $appointments[0]['month'];
        }

        if (! $month) {
            return response()->json(['message' => 'ماه نوبت‌ها مشخص نشده است.'], 422);
        }

        // یک ردیف ممکن است به‌دلیل retry مرورگر یا دوبار کلیک در payload تکرار شود.
        // قبل از بازنویسی ماه، فقط نخستین نمونه از هر نوبت منطقی را نگه می‌داریم.
        $appointments = collect(is_array($appointments) ? $appointments : [])
            ->filter(fn ($appointment) => is_array($appointment))
            ->unique(fn (array $appointment) => $this->incomingAppointmentKey($appointment, $month))
            ->values()
            ->all();

        // ذخیره این صفحه کل ماه را بازنویسی می‌کند؛ درخواست‌های هم‌زمان نباید با هم تداخل کنند.
        $lockName = "appointments-month:{$month}";
        $lock = DB::selectOne('SELECT GET_LOCK(?, 10) AS acquired', [$lockName]);
        if (! ((int) ($lock->acquired ?? 0))) {
            return response()->json(['message' => 'ذخیره نوبت‌ها در حال انجام است؛ چند لحظه دیگر دوباره تلاش کنید.'], 423);
        }

        try {
            // 🟢 بخش حیاتی: جلوگیری از پاک شدن کل دیتابیس
            DB::transaction(function () use ($month, $appointments, $request) {
            $desiredWalletSources = [];
            $inventoryAppointmentPairs = [];
            $matchedPreviousAppointmentIds = [];
            
            if ($month) {
                // روزهای پنهان‌شده در نوبت‌دهی، حذف نرم هستند: رکوردهای آن‌ها
                // در بازنویسی ماه دست‌نخورده می‌مانند تا با بازگرداندن روز دوباره نمایش داده شوند.
                $hiddenDayNumbers = HiddenAppointmentDay::query()
                    ->where('month', $month)
                    ->pluck('day_num')
                    ->map(fn ($day) => (int) $day)
                    ->all();
                $hiddenAppointments = $hiddenDayNumbers
                    ? Appointment::query()
                        ->where('month', $month)
                        ->whereIn('day_num', $hiddenDayNumbers)
                        ->get()
                    : collect();
                foreach ($hiddenAppointments as $hiddenAppointment) {
                    $auditKey = $this->appointmentAuditKey($hiddenAppointment->toArray());
                    $desiredWalletSources[] = "referral|{$month}|".sha1($auditKey);
                    $desiredWalletSources[] = "wallet-use|{$month}|".sha1($auditKey);
                }

                // فقط و فقط نوبت‌های قابل‌نمایش همین ماه بازنویسی می‌شوند.
                $existingAppointments = Appointment::query()
                    ->where('month', $month)
                    ->when($hiddenDayNumbers, fn ($query) => $query->whereNotIn('day_num', $hiddenDayNumbers))
                    ->get();
                $existingById = $existingAppointments->keyBy('id');
                $existingByKey = $existingAppointments->keyBy(fn (Appointment $item) => $this->appointmentAuditKey($item->toArray()));

                $existingAppointments->each->delete();
                ResourceEarningLine::query()
                    ->where('month', $month)
                    ->whereNull('appointment_id')
                    ->delete();
            } else {
                // اگر اصلاً مشخص نیست چه ماهی است، هیچ کاری نکن و چیزی را پاک نکن
                return; 
            }

            if ($appointments && is_array($appointments)) {
                foreach ($appointments as $appt) {
                    $previousAppointmentId = $appt['appointment_id'] ?? $appt['id'] ?? null;
                    $previousAppointment = $previousAppointmentId
                        ? $existingById->get((int) $previousAppointmentId)
                        : null;
                    $previousAppointment ??= $existingByKey->get($this->appointmentAuditKey([
                        ...$appt,
                        'month' => $month,
                    ]));
                    // تبدیل فیلد خدمات به آرایه برای ذخیره در JSON
                    if (isset($appt['services']) && is_string($appt['services'])) {
                        $appt['services'] = json_decode($appt['services'], true);
                    }

                    // این فیلد فقط برای تصمیم‌گیری دربارهٔ ثبت پیگیری دوره‌ای استفاده می‌شود
                    // و ستونی در جدول نوبت‌ها ندارد.
                    $followupConfirmed = filter_var($appt['followup_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN);
                    unset($appt['followup_confirmed']);

                    if (! PatientPhoneVisibility::canView($request)) {
                        if ($previousAppointment) {
                            $appt['phone'] = $previousAppointment->phone;
                            $appt['referrer_phone'] = $previousAppointment->referrer_phone;
                        } else {
                            $appt['phone'] = '';
                            $appt['referrer_phone'] = '';
                        }
                    } elseif ($previousAppointment) {
                        if (PatientPhoneVisibility::looksMasked($appt['phone'] ?? '')) {
                            $appt['phone'] = $previousAppointment->phone;
                        }
                        if (PatientPhoneVisibility::looksMasked($appt['referrer_phone'] ?? '')) {
                            $appt['referrer_phone'] = $previousAppointment->referrer_phone;
                        }
                    }

                    $financial = $this->normalizeServiceDiscounts($appt['services'] ?? []);
                    $appt['services'] = $financial['services'];
                    if ($financial['calculated']) {
                        $appt['original_amount'] = $financial['original_amount'];
                        $appt['discount'] = $financial['discount'];
                        $appt['wallet_applied'] = min(
                            max(0, $this->signedMoneyToInteger($appt['wallet_applied'] ?? 0)),
                            max(0, $financial['original_amount'] + $financial['surcharge'] - $financial['discount'])
                        );
                        $appt['amount'] = max(0, $financial['original_amount'] + $financial['surcharge'] - $financial['discount'] - $appt['wallet_applied']);
                    }

                    $appt = [...$appt, ...$this->commissionFlagsForDraft($previousAppointment, $appt['source'] ?? null)];
                    // اطمینان از اینکه فیلد ماه در دیتابیس پر می‌شود
                    $appt['month'] = $month;
                    $appt['new_customer'] = $this->resolveAppointmentIsNewCustomer($appt, $previousAppointment);
                    $reward = $this->calculateReferralReward($appt);
                    $appt['referral_score'] = $reward['amount'];
                    $appt['referral_commission_type'] = $reward['type'];
                    $appt['referral_commission_value'] = $reward['value'];

                    // حذف ID قدیمی اگر وجود دارد تا رکورد جدید ساخته شود
                    unset($appt['appointment_id']);
                    unset($appt['id']);

                    $created = Appointment::create($appt);
                    $inventoryAppointmentPairs[] = ['previous' => $previousAppointment, 'current' => $created];
                    if ($previousAppointment) $matchedPreviousAppointmentIds[] = $previousAppointment->id;
                    $this->recordBalanceAudit($request, $created, $previousAppointment);
                    $this->syncResourceEarningLines($created);
                    if ($followupConfirmed) {
                        $this->syncServiceFollowups($created);
                    }

                    $auditKey = $this->appointmentAuditKey($created->toArray());
                    $referralSource = "referral|{$month}|".sha1($auditKey);
                    $walletSource = "wallet-use|{$month}|".sha1($auditKey);

                    if ($reward['patient'] && $reward['amount'] > 0) {
                        $this->syncWalletTransaction(
                            $request,
                            $reward['patient'],
                            $created,
                            $referralSource,
                            'referral_reward',
                            $reward['amount'],
                            "پاداش معرفی برای {$created->lastname}",
                            [
                                'month' => $month,
                                'patient_name' => $created->lastname,
                                'patient_phone' => $created->phone,
                                'referrer_phone' => $created->referrer_phone,
                                'services' => $reward['breakdown'],
                                'commission_type' => $reward['type'],
                                'commission_value' => $reward['value'],
                                'signature' => $reward['signature'],
                            ]
                        );
                        $desiredWalletSources[] = $referralSource;
                    }

                    $requestedWallet = max(0, $this->signedMoneyToInteger($appt['wallet_applied'] ?? 0));
                    $patient = $this->appointmentPatient($created);
                    if ($patient && $requestedWallet > 0) {
                        $previousUsage = WalletTransaction::query()
                            ->where('source_key', $walletSource)
                            ->whereNull('reversed_at')
                            ->where('type', 'withdraw')
                            ->first();
                        $available = max(0, (int) $patient->fresh()->wallet_balance)
                            + ($previousUsage && (int) $previousUsage->patient_id === (int) $patient->id ? (int) $previousUsage->amount : 0);
                        $applied = min($requestedWallet, $available);
                        if ($applied > 0) {
                            $created->update(['wallet_applied' => $applied]);
                            $this->syncWalletTransaction(
                                $request,
                                $patient,
                                $created,
                                $walletSource,
                                'appointment_payment',
                                $applied,
                                "پرداخت نوبت {$created->lastname} از کیف پول",
                                [
                                    'month' => $month,
                                    'patient_name' => $created->lastname,
                                    'services' => collect($created->services)->pluck('name')->filter()->values()->all(),
                                    'signature' => sha1($applied.'|'.json_encode($created->services, JSON_UNESCAPED_UNICODE)),
                                ],
                                'withdraw'
                            );
                            $desiredWalletSources[] = $walletSource;
                        }
                    }
                }

                $this->syncMonthlySalesBonusLines($month);
            }

            $deletedAppointments = $existingAppointments
                ->reject(fn (Appointment $appointment) => in_array($appointment->id, $matchedPreviousAppointmentIds, true));
            $this->syncAppointmentInventoryStock($inventoryAppointmentPairs, $deletedAppointments);

            WalletTransaction::query()
                ->whereNull('reversed_at')
                ->where(function ($query) use ($month) {
                    $query->where('source_key', 'like', "referral|{$month}|%")
                        ->orWhere('source_key', 'like', "wallet-use|{$month}|%");
                })
                ->whereNotIn('source_key', $desiredWalletSources ?: ['__none__'])
                ->lockForUpdate()
                ->get()
                ->each(fn (WalletTransaction $transaction) => $this->reverseWalletTransaction($request, $transaction, 'حذف نوبت یا خدمت مرتبط'));
            });
        } finally {
            DB::select('SELECT RELEASE_LOCK(?)', [$lockName]);
        }

        return response()->json(['message' => 'تغییرات این ماه با موفقیت ثبت شد']);
    }

    /**
     * The scheduler used to treat a browser payload as the complete truth for a
     * month.  A stale/empty payload could therefore delete unrelated records.
     * This endpoint is deliberately an upsert-only operation: omission is
     * never interpreted as deletion.  Deletion has its own explicit endpoint.
     */
    private function upsertAppointmentsSafely(Request $request)
    {
        $validated = $request->validate([
            'month' => ['required', 'string', 'regex:/^1[34]\\d{2}-(0[1-9]|1[0-2])$/'],
            'appointments' => ['required', 'array', 'min:1'],
            'appointments.*.appointment_id' => ['nullable', 'integer'],
            'appointments.*.lock_version' => ['nullable', 'integer', 'min:1'],
            'appointments.*.allow_clear' => ['nullable', 'boolean'],
            'appointments.*.description' => ['nullable', 'string', 'max:20000'],
            'appointments.*.services' => ['nullable', 'array'],
            'appointments.*.services.*.cc' => ['nullable', 'integer', 'min:0'],
            'appointments.*.services.*.addons' => ['nullable', 'array'],
            'appointments.*.services.*.addons.*.cc' => ['nullable', 'integer', 'min:0'],
        ]);
        // Laravel returns only nested keys which have explicit validation
        // rules. Using that result directly used to discard every appointment
        // field except id/version. Keep the submitted rows, then whitelist the
        // writable columns below before filling the model.
        $data = [
            'month' => $validated['month'],
            'appointments' => $request->input('appointments', []),
        ];

        $saved = $this->withAppointmentSlotLocks($data['appointments'], $data['month'], function () use ($data, $request) {
            return DB::transaction(function () use ($data, $request) {
            $saved = [];
            foreach ($data['appointments'] as $incoming) {
                if (! is_array($incoming)) continue;
                $id = $incoming['appointment_id'] ?? $incoming['id'] ?? null;
                $previous = $id ? Appointment::query()->lockForUpdate()->find($id) : null;
                $before = null;

                if ($id && ! $previous) {
                    // Structured code lets clients drop the stale row instead of
                    // treating this like a lock_version conflict and retry-looping.
                    abort(response()->json([
                        'message' => 'این نوبت دیگر وجود ندارد. لطفاً صفحه را تازه‌سازی کنید.',
                        'code' => 'appointment_missing',
                        'appointment_id' => (int) $id,
                    ], 409));
                }
                if ($previous && $previous->month !== $data['month']) {
                    abort(422, 'نوبت ارسالی متعلق به ماه انتخاب‌شده نیست.');
                }

                // Calendar slots are derived from clinic working hours in the
                // browser. They are not database records until a patient name
                // is entered, so old/bulk clients cannot recreate empty rows.
                if (! $previous && ! $this->incomingAppointmentHasMeaningfulData($incoming)) {
                    continue;
                }

                // نوبت جدید فقط روی weekdayهای فعال تنظیمات؛ نوبت‌های قبلی حتی روی روز غیرفعال قابل ویرایش می‌مانند.
                if (
                    ! $previous
                    && ! ClinicSchedule::isActiveWeekday($data['month'], $incoming['day_num'] ?? null)
                ) {
                    abort(422, 'این روز کاری در برنامه نوبت‌دهی غیرفعال است؛ ثبت نوبت جدید مجاز نیست. نوبت‌های قبلی حفظ می‌شوند.');
                }

                $this->assertAppointmentSlotAvailable($incoming, $data['month'], $previous);
                // «تأیید پیگیری دوره‌ای» ستونی در جدول نوبت ندارد. بعد از «انجام شد» نوبت یک بار ذخیره
                // می‌شود و تأیید پیگیری در ذخیرهٔ بعدیِ همان نوبتِ بدون تغییر می‌رسد؛ پس پیش از رد شدن
                // ردیف‌های بدون تغییر خوانده می‌شود تا پیگیری خدمات ثبت شود.
                $followupConfirmed = filter_var($incoming['followup_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $explicitClear = filter_var($incoming['allow_clear'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $currentLockVersion = $previous ? max(1, (int) $previous->lock_version) : null;

                // A delayed, buggy, or outdated browser request containing an
                // empty row must never wipe a persisted appointment — even when
                // lock_version matches. Paid or finalized appointments can
                // never be cleared via row upsert (must use explicit DELETE).
                if (
                    $previous
                    && $this->appointmentHasMeaningfulData($previous)
                    && ! $this->incomingAppointmentHasMeaningfulData($incoming)
                ) {
                    if ($this->appointmentIsProtectedFromRowClear($previous)) {
                        if (! $explicitClear && (int) ($incoming['lock_version'] ?? 0) !== $currentLockVersion) {
                            $saved[] = $previous->fresh();
                            continue;
                        }
                        abort(422, 'نوبت دارای مبلغ، پرداخت یا خدمت ثبت نهایی‌شده را نمی‌توان از طریق ذخیره ردیف خالی کرد. برای حذف از گزینه حذف نوبت استفاده کنید.');
                    }

                    if (! $explicitClear) {
                        if ((int) ($incoming['lock_version'] ?? 0) !== $currentLockVersion) {
                            $saved[] = $previous->fresh();
                            continue;
                        }
                        abort(422, 'پاک کردن کامل اطلاعات یک نوبت ثبت‌شده از طریق ذخیره ردیف مجاز نیست. برای حذف نوبت از دکمه حذف استفاده کنید.');
                    }
                }
                // The client currently sends the visible month as a payload.
                // Never write a row which is already identical: doing so would
                // increase its version merely by opening/using another row.
                if ($previous && $this->incomingAppointmentMatches($incoming, $previous)) {
                    if ($followupConfirmed) $this->syncServiceFollowups($previous);
                    $saved[] = $this->syncStoredCustomerType($previous, $incoming);
                    continue;
                }
                if ($previous && (int) ($incoming['lock_version'] ?? 0) !== $currentLockVersion) {
                    // The current screen submits a month payload. A stale
                    // version on an *unchanged* row must not reject a real
                    // edit to another row (nor turn merely opening the page
                    // into a conflict). Only a materially changed stale row
                    // is a genuine concurrent-edit conflict.
                    if ($this->incomingAppointmentMatches($incoming, $previous)) {
                        if ($followupConfirmed) $this->syncServiceFollowups($previous);
                        $saved[] = $this->syncStoredCustomerType($previous, $incoming);
                        continue;
                    }
                    abort(409, 'این نوبت در دستگاه یا مرورگر دیگری تغییر کرده است. صفحه را تازه‌سازی کنید.');
                }
                // نوبتِ روز گذشته (یا انتقال نوبت به روز گذشته) فقط با مجوز «ویرایش نوبت‌های گذشته» تغییر می‌کند.
                AppointmentPastAccess::assertCanEditAppointment($request->user(), $previous);
                AppointmentPastAccess::assertCanEdit($request->user(), $data['month'], $incoming['day_num'] ?? $previous?->day_num);

                unset($incoming['id'], $incoming['appointment_id'], $incoming['lock_version'], $incoming['followup_confirmed'], $incoming['allow_clear'], $incoming['_client_key']);
                $incoming = collect($incoming)->only([
                    'day_num', 'sort_order', 'lastname', 'gender', 'phone',
                    'file_number', 'time', 'duration_minutes', 'status', 'arrived_at', 'wait_minutes',
                    'doctor', 'consultant', 'source', 'campaign_id', 'description',
                    'doctor_note', 'done', 'completed_at', 'amount',
                    'original_amount', 'debt', 'payment_method', 'payment_account',
                    'payment_details', 'payment_link', 'payment_link_sent_count',
                    'payment_link_last_sent_at', 'referrer_phone', 'referrer_type', 'referrer_id', 'referral_score',
                    'wallet_applied', 'referral_commission_type',
                    'referral_commission_value', 'discount', 'new_customer',
                    'appointment_sms', 'info_sms', 'completion_sms_statuses',
                    'services', 'service_types',
                ])->all();
                $incoming['month'] = $data['month'];
                if (isset($incoming['services']) && is_string($incoming['services'])) {
                    $incoming['services'] = json_decode($incoming['services'], true) ?: [];
                }

                if (! PatientPhoneVisibility::canView($request) && $previous) {
                    $incoming['phone'] = $previous->phone;
                    $incoming['referrer_phone'] = $previous->referrer_phone;
                }
                foreach (['phone', 'referrer_phone'] as $phoneField) {
                    if (array_key_exists($phoneField, $incoming) && PatientPhoneVisibility::looksMasked($incoming[$phoneField])) {
                        $incoming[$phoneField] = $previous?->{$phoneField} ?? '';
                    }
                }
                // مجوز افزودن/ویرایش نوبت و دسترسی ستونی: ستون بدون «ویرایش» مقدار قبلی‌اش را نگه می‌دارد.
                AppointmentColumnAccess::assertCanWrite($request->user(), $previous);
                $incoming = AppointmentColumnAccess::enforceWrite($request->user(), $incoming, $previous);
                if ($previous && array_key_exists('payment_details', $incoming)) {
                    $submittedDetails = is_array($incoming['payment_details']) ? $incoming['payment_details'] : [];
                    $storedDetails = is_array($previous->payment_details) ? $previous->payment_details : [];
                    $incoming['payment_details'] = array_replace($storedDetails, $submittedDetails);
                }
                $incoming = $this->normalizeReferrer($incoming, $previous);
                $financial = $this->normalizeServiceDiscounts($incoming['services'] ?? []);
                $incoming['services'] = $this->enforceServiceFinalization($financial['services'], $previous, $request);
                if ($financial['calculated']) {
                    $manualOverage = max(0, $this->signedMoneyToInteger(data_get($incoming, 'payment_details.manual_overage', 0)));
                    $incoming['original_amount'] = $financial['original_amount'];
                    $incoming['discount'] = $financial['discount'];
                    $incoming['wallet_applied'] = min(max(0, $this->signedMoneyToInteger($incoming['wallet_applied'] ?? 0)), max(0, $financial['original_amount'] + $financial['surcharge'] + $manualOverage - $financial['discount']));
                    $incoming['amount'] = max(0, $financial['original_amount'] + $financial['surcharge'] + $manualOverage - $financial['discount'] - $incoming['wallet_applied']);
                }
                $incoming = [...$incoming, ...$this->commissionFlagsForDraft($previous, $incoming['source'] ?? null)];
                // نوع مشتری را سرور از سابقهٔ پرداختِ خدمت تعیین می‌کند؛ مقدار کلاینت نادیده گرفته می‌شود.
                $incoming['new_customer'] = $this->incomingAppointmentHasMeaningfulData($incoming)
                    ? $this->resolveAppointmentIsNewCustomer($incoming, $previous)
                    : false;
                $incoming = $this->normalizeAppointmentTracking($incoming, $previous);
                $reward = $this->calculateReferralReward($incoming);
                $incoming['referral_score'] = $reward['amount'];
                $incoming['referral_commission_type'] = $reward['type'];
                $incoming['referral_commission_value'] = $reward['value'];

                if ($previous) {
                    $before = clone $previous;
                    $previous->fill($incoming);
                    $previous->lock_version = $currentLockVersion + 1;
                    $previous->save();
                    $appointment = $previous;
                    $this->recordBalanceAudit($request, $appointment, $before);
                    $this->syncAppointmentInventoryStock([['previous' => $before, 'current' => $appointment]], collect());
                } else {
                    $incoming['lock_version'] = 1;
                    $appointment = Appointment::create($incoming);
                    $this->recordBalanceAudit($request, $appointment, null);
                    $this->syncAppointmentInventoryStock([['previous' => null, 'current' => $appointment]], collect());
                }
                $this->fillMissingPatientPhoneFromAppointment($appointment, $request);
                $reward = $this->calculateReferralReward($appointment->fresh()->toArray());
                $appointment->update([
                    'referral_score' => $reward['amount'],
                    'referral_commission_type' => $reward['type'],
                    'referral_commission_value' => $reward['value'],
                ]);
                $this->syncResourceEarningLines($appointment);
                $this->syncAppointmentWalletEffects($request, $appointment, $reward, $before ?? null);
                if ($followupConfirmed) $this->syncServiceFollowups($appointment);
                $saved[] = $appointment->fresh();
            }
            $this->syncMonthlySalesBonusLines($data['month']);
            return $saved;
            });
        });

        foreach ($saved as $appointment) {
            $this->broadcastAppointmentChange($appointment);
        }

        $saved = $this->withPatientHistoryRegistrationMeta($saved);
        app(AppointmentAutomaticSmsService::class)->decorateAppointments(collect($saved));
        app(PatientFileService::class)->decorateAppointmentsCompleteness($saved);
        $this->withScheduleReferrerCommission($saved);

        return response()->json(['message' => 'نوبت‌های تغییرکرده ثبت شدند.', 'appointments' => $this->hideAppointmentPhones(collect($saved), $request)->values()]);
    }

    /**
     * Keep the patient record complete when reception supplies a missing phone
     * while booking an existing file. Existing patient phones are never
     * overwritten from the appointment screen.
     */
    private function fillMissingPatientPhoneFromAppointment(Appointment $appointment, Request $request): void
    {
        if (! PatientPhoneVisibility::canView($request)) {
            return;
        }

        $fileNumber = trim((string) $appointment->file_number);
        $phone = trim((string) $appointment->phone);
        if ($fileNumber === '' || $phone === '') {
            return;
        }

        $patient = Patient::query()->where('file_number', $fileNumber)->lockForUpdate()->first();
        if (! $patient || trim((string) $patient->phone) !== '') {
            return;
        }

        $phoneBelongsToAnotherPatient = Patient::query()
            ->whereKeyNot($patient->getKey())
            ->where('phone', $phone)
            ->exists();
        if ($phoneBelongsToAnotherPatient) {
            return;
        }

        $patient->update(['phone' => $phone]);
    }

    /**
     * Lock logical calendar slots before checking/inserting them. Row locks
     * cannot protect an empty slot because there is no database row to lock.
     */
    private function withAppointmentSlotLocks(array $appointments, string $month, callable $callback): mixed
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return $callback();
        }

        $tenantId = (string) tenant('id');
        $locks = collect($appointments)
            ->filter(fn ($appointment) => is_array($appointment))
            ->map(function (array $appointment) use ($month, $tenantId): string {
                $day = (int) ($appointment['day_num'] ?? 0);
                $time = trim((string) ($appointment['time'] ?? ''));
                $slot = $time !== '' ? "time:{$time}" : 'row:'.(int) ($appointment['sort_order'] ?? 0);

                return 'appt-slot:'.sha1("{$tenantId}|{$month}|{$day}|{$slot}");
            })
            ->unique()
            ->sort()
            ->values();

        $acquired = [];
        try {
            foreach ($locks as $lockName) {
                $result = DB::selectOne('SELECT GET_LOCK(?, 10) AS acquired', [$lockName]);
                abort_unless((int) ($result->acquired ?? 0) === 1, 423,
                    'این ردیف در حال ثبت توسط کاربر دیگری است؛ چند لحظه دیگر دوباره تلاش کنید.');
                $acquired[] = $lockName;
            }

            return $callback();
        } finally {
            foreach (array_reverse($acquired) as $lockName) {
                DB::select('SELECT RELEASE_LOCK(?)', [$lockName]);
            }
        }
    }

    /**
     * Booking settings of the services on an appointment, keyed by inventory id.
     * Services are matched by inventory_id, and by name for older rows without it.
     *
     * @return array<int, \App\Models\InventoryBookingSetting>
     */
    private function appointmentServiceBookingSettings(array $services): array
    {
        $ids = [];
        $names = [];
        foreach ($services as $service) {
            if (! is_array($service)) continue;
            $id = (int) ($service['inventory_id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            } elseif (trim((string) ($service['name'] ?? '')) !== '') {
                $names[] = trim((string) $service['name']);
            }
        }
        if ($names !== []) {
            $ids = array_merge($ids, Inventory::query()->whereIn('name', array_unique($names))->pluck('id')->all());
        }
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) return [];
        $this->bookingSettingsTableExists ??= Schema::hasTable('inventory_booking_settings');
        if (! $this->bookingSettingsTableExists) return [];

        $this->bookingSettingsCache ??= [];
        $missing = array_diff($ids, array_keys($this->bookingSettingsCache));
        if ($missing !== []) {
            $found = \App\Models\InventoryBookingSetting::query()->whereIn('inventory_id', $missing)->get()->keyBy('inventory_id');
            foreach ($missing as $id) {
                $this->bookingSettingsCache[$id] = $found->get($id);
            }
        }

        return array_filter(array_intersect_key($this->bookingSettingsCache, array_flip($ids)));
    }

    /** @var array<int, \App\Models\InventoryBookingSetting|null>|null */
    private ?array $bookingSettingsCache = null;

    private ?bool $bookingSettingsTableExists = null;

    /**
     * Clock range an appointment occupies: its stored (manually extended)
     * duration or the booking duration of its services, whichever is longer.
     *
     * @return array{0:int,1:int,2:bool}|null [start, end, conflict-checked]
     */
    private function appointmentBookingWindow(array $values): ?array
    {
        $start = $this->appointmentTimeMinutes((string) ($values['time'] ?? ''));
        if ($start === null) return null;

        $services = $values['services'] ?? [];
        if (is_string($services)) $services = json_decode($services, true) ?: [];
        $settings = $this->appointmentServiceBookingSettings(is_array($services) ? $services : []);

        $serviceMinutes = 0;
        $guarded = false;
        foreach ($settings as $setting) {
            if (! $setting->booking_enabled) continue;
            $serviceMinutes += max(0, (int) $setting->slot_interval_minutes);
            $guarded = $guarded || (bool) $setting->conflict_check_enabled;
        }
        $duration = max(1, (int) ($values['duration_minutes'] ?? 0), $serviceMinutes);

        return [$start, $start + $duration, $guarded];
    }

    /**
     * «جلوگیری از تداخل»: when a service has conflict checking on, the same
     * doctor/operator cannot hold two appointments whose time ranges overlap.
     * Unlike the «same hour» prompt this cannot be confirmed past.
     */
    private function assertNoBookingResourceConflict(array $candidateValues, string $month, int $day, ?Appointment $previous): void
    {
        $candidateResources = $this->appointmentResourceKeys($candidateValues);
        // No doctor/operator yet: nothing to compare. The check runs again once one is set.
        if ($candidateResources === []) return;
        $candidateWindow = $this->appointmentBookingWindow($candidateValues);
        if ($candidateWindow === null) return;
        [$candidateStart, $candidateEnd, $candidateGuarded] = $candidateWindow;

        $others = Appointment::query()
            ->where('month', $month)
            ->where('day_num', $day)
            ->when($previous, fn ($query) => $query->whereKeyNot($previous->getKey()))
            ->where(fn ($query) => $query->whereNull('status')->orWhereNotIn('status', ['انتقال داده شده', 'کنسل شد']))
            ->where(fn ($query) => $this->constrainToMeaningfulAppointments($query))
            ->lockForUpdate()
            ->get();

        foreach ($others as $other) {
            $otherValues = $other->toArray();
            $shared = array_intersect($candidateResources, $this->appointmentResourceKeys($otherValues));
            if ($shared === []) continue;
            $otherWindow = $this->appointmentBookingWindow($otherValues);
            if ($otherWindow === null) continue;
            [$otherStart, $otherEnd, $otherGuarded] = $otherWindow;
            if (! $candidateGuarded && ! $otherGuarded) continue;
            if ($candidateStart >= $otherEnd || $otherStart >= $candidateEnd) continue;

            $resourceName = explode(':', (string) reset($shared), 2)[1] ?? '';
            $fmt = fn (int $minutes) => sprintf('%02d:%02d', intdiv($minutes, 60) % 24, $minutes % 60);
            $patient = trim((string) $other->lastname);
            throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json([
                'code' => 'booking_resource_conflict',
                'message' => "«{$resourceName}» "
                    .($otherEnd - $otherStart > 1
                        ? "از ساعت {$fmt($otherStart)} تا {$fmt($otherEnd)}"
                        : "ساعت {$fmt($otherStart)}")
                    .($patient !== '' ? " نوبت «{$patient}» را دارد" : ' نوبت دارد')
                    .' و این زمان پر است. ساعت یا پزشک/اپراتور دیگری انتخاب کنید.',
                'month' => $month,
                'day_num' => $day,
                'time' => $fmt($candidateStart),
                'conflict_appointment_id' => $other->id,
            ], 422));
        }
    }

    /** Reject a new booking or move when another appointment owns the slot. */
    private function assertAppointmentSlotAvailable(array $incoming, string $month, ?Appointment $previous): void
    {
        $day = (int) ($incoming['day_num'] ?? 0);
        $time = trim((string) ($incoming['time'] ?? ''));
        $sortOrder = (int) ($incoming['sort_order'] ?? 0);

        $candidateValues = $previous
            ? array_replace($previous->toArray(), $incoming)
            : $incoming;

        // تداخل پزشک/اپراتور هم روی نوبت جدید و جابه‌جایی بررسی می‌شود و هم وقتی
        // روی همان نوبت پزشک/اپراتور یا خدمت تازه انتخاب می‌شود (ثبت از جدول کلی
        // اول نام و ساعت را ذخیره می‌کند و خدمت/اپراتور بعداً روی همان ردیف می‌آید).
        $previousValues = $previous?->toArray();
        $resourcesOrServicesChanged = ! $previous
            || $this->appointmentResourceKeys($previousValues) !== $this->appointmentResourceKeys($candidateValues)
            || $this->appointmentBookingWindow($previousValues) !== $this->appointmentBookingWindow($candidateValues)
            || (string) $previous->month !== $month
            || (int) $previous->day_num !== $day;
        if ($resourcesOrServicesChanged
            && ! in_array(trim((string) ($candidateValues['status'] ?? '')), ['انتقال داده شده', 'کنسل شد'], true)) {
            $this->assertNoBookingResourceConflict($candidateValues, $month, $day, $previous);
        }

        $sameSlot = $previous
            && (string) $previous->month === $month
            && (int) $previous->day_num === $day
            && ($time !== ''
                ? trim((string) $previous->time) === $time
                : trim((string) $previous->time) === '' && (int) $previous->sort_order === $sortOrder);

        // Existing historical duplicates must remain editable in place. The
        // guard applies when claiming a new slot or moving to another slot.
        if ($sameSlot) return;

        $candidateResources = $this->appointmentResourceKeys($candidateValues);

        // A manually extended appointment owns every covered clock slot, even
        // though only its starting time is stored as a database row.
        $candidateMinute = $this->appointmentTimeMinutes($time);
        if ($candidateMinute !== null) {
            $coveredByExtendedAppointment = Appointment::query()
                ->where('month', $month)
                ->where('day_num', $day)
                ->when($previous, fn ($query) => $query->whereKeyNot($previous->getKey()))
                ->where(fn ($query) => $query->whereNull('status')->orWhere('status', '<>', 'انتقال داده شده'))
                ->where(fn ($query) => $this->constrainToMeaningfulAppointments($query))
                ->lockForUpdate()
                ->get()
                ->contains(function (Appointment $appointment) use ($candidateMinute, $candidateResources) {
                    $start = $this->appointmentTimeMinutes((string) $appointment->time);
                    $duration = (int) $appointment->duration_minutes;
                    // فقط ساعت‌های «داخل» یک نوبتِ واقعاً تمدیدشده قفل‌اند؛ نوبتی که
                    // دقیقاً همان ساعت شروع می‌شود ادغام‌شده نیست و چند نوبت هم‌ساعت مجاز است.
                    return $start !== null
                        && $duration > 1
                        && $candidateMinute > $start
                        && $candidateMinute < $start + $duration
                        && $this->appointmentResourcesConflict($candidateResources, $appointment);
                });
            abort_if($coveredByExtendedAppointment, 409,
                'این ساعت بخشی از یک نوبت ادغام‌شده است و امکان رزرو آن وجود ندارد.');
        }

        // چند مراجع در یک ساعت مجاز است (نوبت‌دهی موازی)، ولی فقط با تأیید صریح
        // کاربر: اگر آن ساعت قبلاً نوبت فعالی دارد و تأیید نیامده، 409 با کد
        // slot_occupied برمی‌گردد تا صفحه بپرسد «مطمئنید؟» و با تأیید دوباره بفرستد.
        if ($time !== '') {
            if (filter_var($incoming['confirm_occupied_slot'] ?? false, FILTER_VALIDATE_BOOLEAN)) return;
            $occupants = Appointment::query()
                ->where('month', $month)
                ->where('day_num', $day)
                ->where('time', $time)
                ->when($previous, fn ($query) => $query->whereKeyNot($previous->getKey()))
                ->where(fn ($query) => $query->whereNull('status')->orWhereNotIn('status', ['انتقال داده شده', 'کنسل شد']))
                ->where(fn ($query) => $this->constrainToMeaningfulAppointments($query))
                ->lockForUpdate()
                ->pluck('lastname')
                ->map(fn ($name) => trim((string) $name))
                ->filter()
                ->values();
            if ($occupants->isNotEmpty()) {
                throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json([
                    'code' => 'slot_occupied',
                    'message' => "نوبت روز {$day} ساعت {$time} قبلاً برای «".$occupants->take(3)->implode('»، «')."» ثبت شده است.",
                    'month' => $month, 'day_num' => $day, 'time' => $time,
                    'occupants' => $occupants->take(5)->all(), 'occupied_count' => $occupants->count(),
                ], 409));
            }
            return;
        }

        $occupied = Appointment::query()
            ->where('month', $month)
            ->where('day_num', $day)
            ->where(fn ($slot) => $slot->whereNull('time')->orWhere('time', ''))
            ->where('sort_order', $sortOrder)
            ->when($previous, fn ($query) => $query->whereKeyNot($previous->getKey()))
            ->where(fn ($query) => $query->whereNull('status')->orWhere('status', '<>', 'انتقال داده شده'))
            // Old versions persisted every generated empty slot. Those rows
            // are not bookings and must not block a real patient appointment.
            ->where(fn ($query) => $this->constrainToMeaningfulAppointments($query))
            ->lockForUpdate()
            ->get()
            ->contains(fn (Appointment $appointment) =>
                $this->appointmentResourcesConflict($candidateResources, $appointment)
            );

        abort_if($occupied, 409,
            'این ساعت همین حالا توسط کاربر دیگری رزرو شده است. اطلاعات صفحه به‌روزرسانی می‌شود.');
    }

    /**
     * Persist the identity/time fields of one table row synchronously.
     * Direct table entry must not share the debounced month-save queue.
     */
    public function reschedule(Request $request, Appointment $appointment)
    {
        $data = $request->validate([
            'lock_version' => ['required', 'integer', 'min:1'],
            'month' => ['required', 'string', 'regex:/^1[34]\d{2}-(0[1-9]|1[0-2])$/'],
            'day_num' => ['required', 'integer', 'between:1,31'],
            'time' => ['required', 'date_format:H:i'],
            'allow_occupied_slot' => ['sometimes', 'boolean'],
        ], $this->appointmentValidationMessages(), $this->appointmentValidationAttributes());
        AppointmentPastAccess::assertCanEditAppointment($request->user(), $appointment);
        AppointmentPastAccess::assertCanEdit($request->user(), $data['month'], $data['day_num']);
        $result = $this->withAppointmentSlotLocks([$data], $data['month'], function () use ($appointment, $data) {
            return DB::transaction(function () use ($appointment, $data) {
                $current = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
                abort_if((int) $current->lock_version !== (int) $data['lock_version'], 409,
                    'این نوبت تغییر کرده است. صفحه را تازه‌سازی کنید و دوباره انتقال دهید.');
                $occupants = $this->rescheduleSlotOccupants($data, $data['month'], $current);
                if ($occupants->isNotEmpty() && ! ($data['allow_occupied_slot'] ?? false)) {
                    return [
                        'confirmation_required' => true,
                        'occupied_count' => $occupants->count(),
                    ];
                }
                if ($occupants->isEmpty()) {
                    $this->assertAppointmentSlotAvailable($data, $data['month'], $current);
                }
                $before = clone $current;

                // Keep an explicit, non-financial marker in the source slot.
                // The original appointment id (and therefore its wallet,
                // ledger and service relations) moves to the destination.
                $sourceMarker = $current->replicate();
                $sourceMarkerReset = [
                    'status' => 'انتقال داده شده',
                    'duration_minutes' => null,
                    'arrived_at' => null,
                    'wait_minutes' => null,
                    'done' => null,
                    'completed_at' => null,
                    'before_photo_taken_at' => null,
                    'before_photo_taken_by_id' => null,
                    'before_photo_taken_by_name' => null,
                    'after_photo_taken_at' => null,
                    'after_photo_taken_by_id' => null,
                    'after_photo_taken_by_name' => null,
                    'amount' => 0,
                    'original_amount' => 0,
                    'debt' => 0,
                    'discount' => 0,
                    'wallet_applied' => 0,
                    'payment_method' => null,
                    'payment_account' => null,
                    'payment_details' => null,
                    'payment_link' => null,
                    'payment_link_sent_count' => 0,
                    'payment_link_last_sent_at' => null,
                    'referrer_phone' => null,
                    'referral_score' => 0,
                    'referral_commission_type' => null,
                    'referral_commission_value' => 0,
                    'new_customer' => false,
                    'appointment_sms' => null,
                    'info_sms' => null,
                    'completion_sms_statuses' => [],
                    'lock_version' => 1,
                    // Leave the transferred marker with a clear Persian note of
                    // the destination date/time, without wiping prior notes.
                    'description' => $this->appendTransferDestinationNote(
                        $current->description,
                        $data['month'],
                        (int) $data['day_num'],
                        $data['time'],
                    ),
                ];
                $sourceMarker->forceFill(collect($sourceMarkerReset)
                    ->filter(fn ($value, string $column) => Schema::hasColumn('appointments', $column))
                    ->all())->save();

                $destinationValues = [
                    'month' => $data['month'],
                    'day_num' => $data['day_num'],
                    'time' => $data['time'],
                    'status' => 'وقت داده شد',
                    'arrived_at' => null,
                    'wait_minutes' => null,
                    'done' => null,
                    'completed_at' => null,
                    'lock_version' => (int) $current->lock_version + 1,
                ];
                $current->update(collect($destinationValues)
                    ->filter(fn ($value, string $column) => Schema::hasColumn('appointments', $column))
                    ->all());
                $this->syncAppointmentInventoryStock([['previous' => $before, 'current' => $current]], collect());
                // پورسانت باید با نوبت به ماه و روز جدید برود و پاداش فروش هر دو ماه دوباره حساب شود.
                $this->syncResourceEarningLines($current);
                collect([$before->month, $current->month])->filter()->unique()
                    ->each(fn (string $month) => $this->syncMonthlySalesBonusLines($month));
                return [$before, $sourceMarker, $current];
            });
        });
        if (($result['confirmation_required'] ?? false) === true) {
            $count = (int) $result['occupied_count'];

            return response()->json([
                'message' => "در این ساعت {$count} نوبت ثبت شده است و این ساعت پر است.",
                'code' => 'appointment_slot_occupied_confirmation_required',
                'occupied_count' => $count,
            ], 409);
        }
        [$before, $sourceMarker, $updated] = $result;
        // The source marker and destination booking are both authoritative
        // calendar rows and must refresh in every connected client.
        $this->broadcastAppointmentChange($sourceMarker, 'rescheduled');
        $this->broadcastAppointmentChange($updated, 'rescheduled');
        return response()->json([
            'appointment_id' => $updated->id,
            'lock_version' => $updated->lock_version,
            'appointment' => $updated->fresh(),
            'source_marker' => $sourceMarker->fresh(),
        ]);
    }

    /** Extend an appointment into the immediately following empty timeline slot. */
    public function extend(Request $request, Appointment $appointment)
    {
        AppointmentPastAccess::assertCanEditAppointment($request->user(), $appointment);
        $data = $request->validate([
            'lock_version' => ['required', 'integer', 'min:1'],
            'next_time' => ['required', 'date_format:H:i'],
            'interval_minutes' => ['required', 'integer', 'between:1,240'],
            'current_duration_minutes' => ['required', 'integer', 'between:1,1440'],
        ], $this->appointmentValidationMessages(), [
            ...$this->appointmentValidationAttributes(),
            'next_time' => 'ساعت بعدی',
            'interval_minutes' => 'فاصله زمانی',
            'current_duration_minutes' => 'مدت فعلی نوبت',
        ]);

        abort_if(blank($appointment->time), 422, 'این نوبت ساعت مشخصی ندارد.');
        $lockRows = [[
            'day_num' => $appointment->day_num,
            'time' => $appointment->time,
        ], [
            'day_num' => $appointment->day_num,
            'time' => $data['next_time'],
        ]];

        $updated = $this->withAppointmentSlotLocks($lockRows, (string) $appointment->month, function () use ($appointment, $data) {
            return DB::transaction(function () use ($appointment, $data) {
                $current = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
                abort_if((int) $current->lock_version !== (int) $data['lock_version'], 409,
                    'این نوبت تغییر کرده است. صفحه را تازه‌سازی کنید و دوباره تلاش کنید.');

                $start = $this->appointmentTimeMinutes((string) $current->time);
                $storedDuration = max(0, (int) $current->duration_minutes);
                $currentDuration = max($storedDuration, (int) $data['current_duration_minutes']);
                $next = $this->appointmentTimeMinutes($data['next_time']);
                abort_if($start === null || $next === null || $next !== $start + $currentDuration, 422,
                    'ساعت انتخاب‌شده بلافاصله بعد از این نوبت نیست.');

                $extensionEnd = $next + (int) $data['interval_minutes'];
                $dayAppointments = Appointment::query()
                    ->where('month', $current->month)
                    ->where('day_num', $current->day_num)
                    ->whereKeyNot($current->id)
                    ->where(fn ($query) => $this->constrainToMeaningfulAppointments($query))
                    ->lockForUpdate()
                    ->get();

                $occupied = $dayAppointments->contains(function (Appointment $other) use ($next, $extensionEnd, $data) {
                    $otherStart = $this->appointmentTimeMinutes((string) $other->time);
                    if ($otherStart === null) return false;
                    $otherEnd = $otherStart + max((int) ($other->duration_minutes ?: $data['interval_minutes']), 1);
                    return $next < $otherEnd && $extensionEnd > $otherStart;
                });
                abort_if($occupied, 409, 'ساعت بعدی قبلاً رزرو شده است و امکان ادغام وجود ندارد.');

                $current->update([
                    'duration_minutes' => $currentDuration + (int) $data['interval_minutes'],
                    'lock_version' => (int) $current->lock_version + 1,
                ]);

                return $current->fresh();
            });
        });

        $this->broadcastAppointmentChange($updated);

        return response()->json(['appointment' => $this->hideAppointmentPhones(collect([$updated]), $request)->first()]);
    }

    private function appointmentTimeMinutes(string $time): ?int
    {
        if (! preg_match('/^(\d{2}):(\d{2})/', trim($time), $matches)) return null;
        $hour = (int) $matches[1];
        $minute = (int) $matches[2];
        if ($hour > 23 || $minute > 59) return null;
        return ($hour * 60) + $minute;
    }

    private function appointmentValidationMessages(): array
    {
        return [
            'required' => 'وارد کردن :attribute الزامی است.',
            'string' => ':attribute باید به‌صورت متن وارد شود.',
            'integer' => ':attribute باید عدد صحیح باشد.',
            'min' => ':attribute باید حداقل :min باشد.',
            'max' => ':attribute نباید بیشتر از :max کاراکتر باشد.',
            'between' => ':attribute باید بین :min و :max باشد.',
            'regex' => 'قالب :attribute معتبر نیست.',
            'date_format' => ':attribute را به‌صورت ساعت و دقیقه وارد کنید (مثلاً 09:30).',
        ];
    }

    private function appointmentValidationAttributes(): array
    {
        return [
            'appointment_id' => 'شناسه نوبت', 'lock_version' => 'نسخه نوبت',
            'month' => 'ماه نوبت', 'day_num' => 'روز نوبت', 'sort_order' => 'ترتیب نوبت',
            'lastname' => 'نام و نام خانوادگی', 'time' => 'ساعت نوبت',
            'phone' => 'شماره موبایل', 'gender' => 'جنسیت', 'doctor' => 'پزشک',
            'consultant' => 'مشاور', 'source' => 'نحوه آشنایی', 'description' => 'توضیحات',
        ];
    }

    public function saveRow(Request $request)
    {
        $request->validate([
            'appointment_id' => ['nullable', 'integer'],
            'lock_version' => ['nullable', 'integer', 'min:1'],
            'allow_clear' => ['nullable', 'boolean'],
            'month' => ['required', 'string', 'regex:/^1[34]\\d{2}-(0[1-9]|1[0-2])$/'],
            'day_num' => ['required', 'integer', 'between:1,31'],
            'sort_order' => ['required', 'integer', 'min:0'],
            'lastname' => ['nullable', 'string', 'max:255'],
            'time' => ['nullable', 'date_format:H:i'],
            'duration_minutes' => ['nullable', 'integer', 'between:1,1440'],
            'description' => ['nullable', 'string', 'max:20000'],
        ], $this->appointmentValidationMessages(), $this->appointmentValidationAttributes());

        $row = $request->except('appointments');
        $row['time'] = filled($row['time'] ?? null) ? $row['time'] : null;
        $request->merge(['appointments' => [$row]]);
        $response = $this->upsertAppointmentsSafely($request);
        $result = $response->getData(true);
        $appointment = $result['appointments'][0] ?? null;

        return response()->json([
            'message' => 'نوبت در دیتابیس ثبت شد.',
            'appointment' => $appointment,
        ]);
    }

    public function markPhotoTaken(Request $request, Appointment $appointment)
    {
        AppointmentPastAccess::assertCanEditAppointment($request->user(), $appointment);
        $data = $request->validate([
            'kind' => ['required', 'string', 'in:before,after'],
        ]);

        if (trim((string) $appointment->status) !== 'آمد') {
            return response()->json([
                'message' => 'ثبت عکس فقط بعد از تغییر وضعیت نوبت به «آمد» امکان‌پذیر است.',
            ], 422);
        }

        if (! AppointmentPhotosRequirement::forAppointment($appointment)) {
            return response()->json([
                'message' => 'برای این خدمت ثبت عکس قبل و بعد الزامی نیست.',
            ], 422);
        }

        $prefix = $data['kind'] === 'before' ? 'before_photo' : 'after_photo';
        $takenAtColumn = $prefix.'_taken_at';
        $takenByIdColumn = $prefix.'_taken_by_id';
        $takenByNameColumn = $prefix.'_taken_by_name';

        $wasTaken = (bool) $appointment->{$takenAtColumn};
        $user = $request->user();
        $appointment->forceFill([
            $takenAtColumn => $wasTaken ? null : now(),
            $takenByIdColumn => $wasTaken ? null : $user?->id,
            $takenByNameColumn => $wasTaken ? null : ($user?->name ?: 'سیستم'),
            'lock_version' => max(1, (int) $appointment->lock_version) + 1,
        ])->save();
        $appointment->refresh();
        $this->broadcastAppointmentChange($appointment);

        return response()->json([
            'message' => $wasTaken
                ? ($data['kind'] === 'before' ? 'تأیید عکس قبل لغو شد.' : 'تأیید عکس بعد لغو شد.')
                : ($data['kind'] === 'before' ? 'عکس قبل ثبت شد.' : 'عکس بعد ثبت شد.'),
            'appointment' => $appointment,
        ]);
    }

    /** A generated clock value alone is not an appointment; every user field is. */
    private function incomingAppointmentHasMeaningfulData(array $appointment): bool
    {
        $ignored = [
            'id', 'appointment_id', 'lock_version', '_client_key', 'confirm_occupied_slot',
            'allow_clear', 'followup_confirmed', 'month', 'day_num', 'sort_order', 'time',
            'new_customer', 'doctor_commission_enabled', 'staff_commission_enabled', 'referral_reward_enabled',
        ];

        foreach (collect($appointment)->except($ignored) as $value) {
            if (is_bool($value) && $value) return true;
            if (is_numeric($value) && (float) $value !== 0.0) return true;
            if (is_string($value) && trim($value) !== '' && trim($value) !== '0') return true;
            if (is_array($value) && $this->arrayHasMeaningfulAppointmentValue($value)) return true;
        }

        return false;
    }

    private function appointmentHasMeaningfulData(Appointment $appointment): bool
    {
        foreach ([
            'lastname', 'gender', 'phone', 'file_number', 'status',
            'doctor', 'consultant', 'source', 'description', 'doctor_note',
            'done', 'payment_method', 'payment_account', 'payment_link',
            'referrer_phone', 'referrer_type', 'appointment_sms', 'info_sms',
        ] as $column) {
            if (trim((string) ($appointment->getAttribute($column) ?? '')) !== '') {
                return true;
            }
        }

        foreach (['amount', 'original_amount', 'debt', 'discount', 'wallet_applied', 'payment_link_sent_count'] as $numericColumn) {
            if ((float) ($appointment->getAttribute($numericColumn) ?? 0) > 0) {
                return true;
            }
        }

        foreach (['services', 'service_types', 'payment_details', 'completion_sms_statuses'] as $arrayColumn) {
            $value = $appointment->getAttribute($arrayColumn);
            if (is_array($value) && $this->arrayHasMeaningfulAppointmentValue($value)) {
                return true;
            }
        }

        return false;
    }

    private function appointmentIsProtectedFromRowClear(Appointment $appointment): bool
    {
        if ($this->hasFinalizedServices($appointment->services ?? [])) {
            return true;
        }

        foreach (['amount', 'original_amount', 'debt', 'wallet_applied'] as $financialColumn) {
            if ((float) ($appointment->getAttribute($financialColumn) ?? 0) > 0) {
                return true;
            }
        }

        $details = is_array($appointment->payment_details) ? $appointment->payment_details : [];
        $detailsPaid = $this->signedMoneyToInteger($details['cash'] ?? 0)
            + $this->signedMoneyToInteger($details['card'] ?? 0)
            + $this->signedMoneyToInteger($details['deposit'] ?? 0)
            + $this->signedMoneyToInteger(data_get($details, 'check.amount', 0))
            + (int) collect($details['debt_payments'] ?? [])->sum(fn ($payment) => $this->signedMoneyToInteger($payment['amount'] ?? 0))
            + (int) collect($details['payment_breakdown'] ?? [])->sum(fn ($payment) => $this->signedMoneyToInteger($payment['amount'] ?? 0));
        if ($detailsPaid > 0) {
            return true;
        }

        if (
            Schema::hasTable('appointment_financial_transactions')
            && AppointmentFinancialTransaction::query()
                ->where('appointment_id', $appointment->id)
                ->whereIn('type', ['payment', 'debt_settlement'])
                ->whereNull('voided_at')
                ->where('amount', '>', 0)
                ->exists()
        ) {
            return true;
        }

        if (
            Schema::hasTable('wallet_transactions')
            && WalletTransaction::query()
                ->where('appointment_id', $appointment->id)
                ->where('type', 'withdraw')
                ->whereIn('source_type', ['appointment_payment', 'appointment_financial_payment', 'debt_settlement'])
                ->whereNull('reversed_at')
                ->where('amount', '>', 0)
                ->exists()
        ) {
            return true;
        }

        return false;
    }

    private function arrayHasMeaningfulAppointmentValue(array $values): bool
    {
        foreach ($values as $key => $value) {
            // These are structural/default service attributes and do not mean
            // the user filled the slot by themselves.
            if (is_string($key) && (
                str_starts_with($key, '_')
                || in_array($key, [
                    'adjustment_mode', 'surcharge_for_doctor_commission',
                    'section_id', 'root_section_id', 'discount_source',
                    'line_id', 'finalized_at', 'finalized_by_id', 'finalized_by_name',
                ], true)
            )) {
                continue;
            }
            if (is_array($value) && $this->arrayHasMeaningfulAppointmentValue($value)) return true;
            if (is_bool($value) && $value) return true;
            if (is_numeric($value) && (float) $value !== 0.0) return true;
            if (is_string($value) && trim($value) !== '' && trim($value) !== '0') return true;
        }

        return false;
    }

    /** Stamp status transitions on the server and calculate minutes from arrival to completion. */
    private function normalizeAppointmentTracking(array $appointment, ?Appointment $previous = null): array
    {
        $status = \App\Support\AppointmentStatuses::normalize($appointment['status'] ?? null);
        if ($status !== '') {
            $appointment['status'] = $status;
        }
        // Waiting for a slot is not a confirmed booking: never queue confirmation SMS.
        if (\App\Support\AppointmentStatuses::isWaitingSlot($status)) {
            if (($appointment['appointment_sms'] ?? null) === 'انتظار') {
                $appointment['appointment_sms'] = null;
            }
        }

        $arrived = $status === \App\Support\AppointmentStatuses::ARRIVED;
        $completed = trim((string) ($appointment['done'] ?? '')) === 'انجام شد';
        $recordedAt = now()->toDateTimeString();

        if ($arrived) {
            if (! $previous || trim((string) $previous->status) !== 'آمد') {
                $appointment['arrived_at'] = $recordedAt;
            } else {
                $appointment['arrived_at'] = ($appointment['arrived_at'] ?? null) ?: $previous->arrived_at;
            }
        } else {
            $appointment['arrived_at'] = null;
        }
        if ($completed) {
            if (! $previous || trim((string) $previous->done) !== 'انجام شد') {
                $appointment['completed_at'] = $recordedAt;
            } else {
                $appointment['completed_at'] = ($appointment['completed_at'] ?? null) ?: $previous->completed_at;
            }
        } else {
            $appointment['completed_at'] = null;
        }

        $appointment['wait_minutes'] = null;
        if (! empty($appointment['arrived_at']) && ! empty($appointment['completed_at'])) {
            try {
                $arrival = now()->parse($appointment['arrived_at']);
                $completion = now()->parse($appointment['completed_at']);
                if (! $completion->isBefore($arrival)) {
                    $appointment['wait_minutes'] = $arrival->diffInMinutes($completion);
                }
            } catch (\Throwable) {
                // Invalid legacy values are kept from breaking an appointment save.
            }
        }

        return $appointment;
    }

    private function incomingAppointmentMatches(array $incoming, Appointment $existing): bool
    {
        $fields = [
            'day_num', 'sort_order', 'lastname', 'gender', 'phone', 'file_number',
            'time', 'duration_minutes', 'status', 'arrived_at', 'wait_minutes', 'doctor', 'consultant',
            'source', 'campaign_id', 'description', 'doctor_note', 'done',
            'completed_at', 'amount', 'original_amount', 'debt', 'payment_method',
            'payment_account', 'payment_details', 'payment_link',
            'payment_link_sent_count', 'payment_link_last_sent_at', 'referrer_phone',
            'referrer_type', 'referrer_id', 'referral_score', 'wallet_applied', 'referral_commission_type',
            'referral_commission_value', 'discount',
            // new_customer سرور محاسبه می‌کند و در مقایسهٔ «بدون تغییر» لحاظ نمی‌شود.
            'appointment_sms', 'info_sms', 'completion_sms_statuses',
            'service_types', 'services',
        ];

        foreach ($fields as $field) {
            $incomingValue = $incoming[$field] ?? null;
            $existingValue = $existing->getAttribute($field);
            if ($field === 'services') {
                $incomingValue = $this->comparableServices($incomingValue);
                $existingValue = $this->comparableServices($existingValue);
            }
            if ($this->canonicalAppointmentValue($incomingValue) !== $this->canonicalAppointmentValue($existingValue)) {
                return false;
            }
        }

        return true;
    }

    /** اگر فقط پرچم جدید/قدیم غلط باشد، همان را درست می‌کند و در صورت نیاز پورسانت را نو می‌سازد. */
    private function syncStoredCustomerType(Appointment $appointment, array $incoming = []): Appointment
    {
        $isNew = $this->resolveAppointmentIsNewCustomer($incoming ?: $appointment->toArray(), $appointment);
        if ((bool) $appointment->new_customer === $isNew) {
            return $appointment;
        }

        $appointment->update(['new_customer' => $isNew]);
        $appointment = $appointment->fresh() ?: $appointment;
        if ($this->appointmentIsDone($appointment)) {
            $this->syncResourceEarningLines($appointment);
        }

        return $appointment;
    }

    /**
     * فیلدهایی که سرور خودش می‌سازد (شناسهٔ ردیف، زمان و نام ثبت نهایی، منبع پیش‌فرض تخفیف) نباید
     * ردیفِ بدون تغییر را «تغییرکرده» نشان دهند؛ وگرنه ذخیرهٔ ماه همهٔ نوبت‌های قدیمی را بازنویسی می‌کرد.
     */
    private function comparableServices(mixed $services): mixed
    {
        if (is_string($services)) $services = json_decode($services, true);
        if (! is_array($services)) return $services;
        $line = function ($line) {
            if (! is_array($line)) return $line;
            unset($line['line_id'], $line['finalized_at'], $line['finalized_by_id'], $line['finalized_by_name']);
            $line['finalized'] = filter_var($line['finalized'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $line['discount_source'] = ($line['adjustment_mode'] ?? 'discount') === 'surcharge'
                ? null
                : self::normalizeDiscountSource($line['discount_source'] ?? null);

            return $line;
        };

        return array_map(function ($service) use ($line) {
            $service = $line($service);
            if (is_array($service) && is_array($service['addons'] ?? null)) {
                $service['addons'] = array_map($line, $service['addons']);
            }

            return $service;
        }, $services);
    }

    private function canonicalAppointmentValue(mixed $value): string
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = json_last_error() === JSON_ERROR_NONE ? $decoded : trim($value);
        }
        if (is_array($value)) {
            $value = $this->canonicalizeAppointmentArray($value);
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        if (is_bool($value)) return $value ? '1' : '0';
        return trim((string) ($value ?? ''));
    }

    private function canonicalizeAppointmentArray(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) $value[$key] = $this->canonicalizeAppointmentArray($item);
            elseif (is_string($item)) $value[$key] = trim($item);
        }
        if (! array_is_list($value)) ksort($value);
        return $value;
    }

    /** Wallet source keys are based on the immutable appointment id, not mutable fields such as time/phone. */
    private function syncAppointmentWalletEffects(Request $request, Appointment $appointment, array $reward, ?Appointment $legacyAppointment = null, bool $syncPayment = true): void
    {
        $referralKey = "appointment-referral|{$appointment->id}";
        $walletKey = "appointment-wallet|{$appointment->id}";
        // Transactions written by the old replace-all scheduler used a mutable
        // month/key.  Convert their effect on first safe edit so rewards are
        // never paid twice during the rollout.
        if ($legacyAppointment) {
            $legacyKey = sha1($this->appointmentAuditKey($legacyAppointment->toArray()));
            $this->reverseAppointmentWalletSourceUnless($request, "referral|{$legacyAppointment->month}|{$legacyKey}", false);
            $this->reverseAppointmentWalletSourceUnless($request, "wallet-use|{$legacyAppointment->month}|{$legacyKey}", false);
        }
        $this->reverseAppointmentWalletSourceUnless($request, $referralKey, $reward['patient'] && $reward['amount'] > 0);
        if ($reward['patient'] && $reward['amount'] > 0) {
            $expiry = now()->addDays($reward['expiry_days'])->endOfDay();
            WalletTransaction::query()->where('patient_id', $reward['patient']->id)
                ->where('source_type', 'referral_reward')->whereNull('reversed_at')
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->update(['expires_at' => $expiry]);
            $transaction = $this->syncWalletTransaction($request, $reward['patient'], $appointment, $referralKey, 'referral_reward', $reward['amount'], "پاداش معرفی برای {$appointment->lastname}", [
                'month' => $appointment->month, 'signature' => $reward['signature'],
                'referred_patient_id' => $reward['referred_patient']?->id,
                'referred_name' => $appointment->lastname, 'services' => $reward['breakdown'],
                'received_amount' => $reward['received_amount'],
            ], 'deposit', $expiry);
            ReferralRewardLine::query()->where('wallet_transaction_id', $transaction->id)->delete();
            foreach ($reward['breakdown'] as $line) {
                ReferralRewardLine::create([
                    'wallet_transaction_id' => $transaction->id, 'appointment_id' => $appointment->id,
                    'referrer_patient_id' => $reward['patient']->id,
                    'referred_patient_id' => $reward['referred_patient']?->id,
                    'service_key' => $line['service_key'], 'service_name' => $line['service'],
                    'received_amount' => $line['received_amount'], 'reward_type' => $line['commission_type'],
                    'reward_value' => $line['commission_value'], 'reward_amount' => $line['reward_amount'],
                    'calculation_snapshot' => $line, 'earned_at' => now(),
                ]);
            }
            $this->queueReferralRewardSms($transaction, $reward['patient'], $expiry);
        }

        if (! $syncPayment) return;
        $requested = max(0, $this->signedMoneyToInteger($appointment->wallet_applied));
        $patient = $this->appointmentPatient($appointment);
        $existing = WalletTransaction::query()->where('source_key', $walletKey)->whereNull('reversed_at')->first();
        $available = $patient ? max(0, (int) $patient->fresh()->wallet_balance) + ($existing && (int) $existing->patient_id === (int) $patient->id ? (int) $existing->amount : 0) : 0;
        $applied = $patient ? min($requested, $available) : 0;
        $this->reverseAppointmentWalletSourceUnless($request, $walletKey, $patient && $applied > 0);
        if ($patient && $applied > 0) {
            if ((int) $appointment->wallet_applied !== $applied) $appointment->update(['wallet_applied' => $applied]);
            $this->syncWalletTransaction($request, $patient, $appointment, $walletKey, 'appointment_payment', $applied, "پرداخت نوبت {$appointment->lastname} از کیف پول", ['month' => $appointment->month], 'withdraw');
        }
    }

    private function reverseAppointmentWalletSourceUnless(Request $request, string $sourceKey, bool $keep): void
    {
        if ($keep) return;
        WalletTransaction::query()->where('source_key', $sourceKey)->whereNull('reversed_at')->lockForUpdate()->get()
            ->each(fn (WalletTransaction $transaction) => $this->reverseWalletTransaction($request, $transaction, 'اصلاح یا حذف نوبت'));
    }

    private function queueReferralRewardSms(WalletTransaction $transaction, Patient $referrer, $expiry): void
    {
        $metadata = is_array($transaction->metadata) ? $transaction->metadata : [];
        if (! empty($metadata['sms_sent_at']) || ! empty($metadata['sms_queued_at'])) return;
        $metadata['sms_queued_at'] = now()->toISOString();
        $transaction->update(['metadata' => $metadata]);
        $transactionId = $transaction->id;
        $phone = (string) $referrer->phone;
        DB::afterCommit(function () use ($transactionId, $phone, $expiry) {
            $transaction = WalletTransaction::find($transactionId);
            if (! $transaction || $phone === '') return;
            try {
                $raw = AppSetting::getByKey('referral_wallet_settings', '{}');
                $settings = is_string($raw) ? json_decode($raw, true) : $raw;
                $settings = is_array($settings) ? $settings : [];
                $smsEnabled = ! array_key_exists('sms_enabled', $settings) || filter_var($settings['sms_enabled'], FILTER_VALIDATE_BOOLEAN);
                if (! $smsEnabled) return;
                $template = trim((string) ($settings['sms_template_name'] ?? ''));
                if ($template === '') return;
                $patient = Patient::find($transaction->patient_id);
                app(ShsmsService::class)->sendTemplate($phone, $template, [
                    number_format((float) $transaction->amount),
                    number_format((float) ($patient?->wallet_balance ?? 0)),
                    $this->gregorianToJalali($expiry),
                    AppSetting::clinicName() ?: 'کلینیک',
                ]);
                $meta = $transaction->metadata ?: [];
                $meta['sms_sent_at'] = now()->toISOString();
                unset($meta['sms_error']);
                $transaction->update(['metadata' => $meta]);
            } catch (\Throwable $exception) {
                Log::warning('Referral wallet SMS failed without affecting reward.', ['transaction_id' => $transactionId, 'message' => $exception->getMessage()]);
                $meta = $transaction?->metadata ?: [];
                $meta['sms_error'] = $exception->getMessage();
                $transaction?->update(['metadata' => $meta]);
            }
        });
    }

    private function gregorianToJalali($date): string
    {
        $year=(int)$date->format('Y'); $month=(int)$date->format('n'); $day=(int)$date->format('j');
        $offsets=[0,31,59,90,120,151,181,212,243,273,304,334];
        $leap=$month>2?$year+1:$year;
        $days=355666+365*$year+intdiv($leap+3,4)-intdiv($leap+99,100)+intdiv($leap+399,400)+$day+$offsets[$month-1];
        $jy=-1595+33*intdiv($days,12053); $days%=12053; $jy+=4*intdiv($days,1461); $days%=1461;
        if($days>365){$jy+=intdiv($days-1,365);$days=($days-1)%365;}
        $jm=$days<186?1+intdiv($days,31):7+intdiv($days-186,30);
        $jd=1+($days<186?$days%31:($days-186)%30);
        return sprintf('%04d/%02d/%02d',$jy,$jm,$jd);
    }

    /**
     * پیش از حذف نوبت: چه مبلغی از این نوبت پرداخت شده که می‌تواند به کیف پول بیمار برگردد.
     * صفحهٔ نوبت‌دهی با این عدد از کاربر می‌پرسد مبلغ برگردد یا نه.
     */
    public function deletePreview(Request $request, Appointment $appointment)
    {
        AppointmentPastAccess::assertCanEditAppointment($request->user(), $appointment);
        $refundable = $this->appointmentRefundableAmounts($appointment);
        $patient = $this->appointmentPatient($appointment);

        return response()->json([
            'paid_amount' => $refundable['paid'],
            'wallet_amount' => $refundable['wallet'],
            'total' => $refundable['paid'] + $refundable['wallet'],
            'has_patient' => (bool) $patient,
            'patient_name' => $patient ? trim($patient->first_name.' '.$patient->last_name) : null,
            'wallet_balance' => (int) ($patient?->wallet_balance ?? 0),
            'payments' => $refundable['ledger']->map(fn (AppointmentFinancialTransaction $transaction) => [
                'type' => $transaction->type, 'method' => $transaction->payment_method, 'amount' => (int) $transaction->amount,
            ])->values(),
        ]);
    }

    /** Explicit deletion; a missing row in a browser payload can never delete data. */
    public function destroy(Request $request, Appointment $appointment)
    {
        $data = $request->validate([
            'lock_version' => ['required', 'integer', 'min:1'],
            // پرداخت‌های نوبت فقط با تأیید صریح کاربر به کیف پول بیمار برمی‌گردد.
            'refund_to_wallet' => ['nullable', 'boolean'],
        ]);
        AppointmentPastAccess::assertCanEditAppointment($request->user(), $appointment);
        if ($this->hasFinalizedServices($appointment->services ?? []) && ! $this->canEditFinalizedServices($request)) {
            return response()->json(['message' => 'این نوبت خدمت ثبت نهایی‌شده دارد؛ حذف آن فقط با مجوز «ویرایش خدمات ثبت نهایی‌شده» ممکن است.'], 403);
        }
        if ((int) $appointment->lock_version !== (int) $data['lock_version']) {
            return response()->json(['message' => 'این نوبت تغییر کرده است. صفحه را تازه‌سازی کنید.'], 409);
        }
        $refundable = $this->appointmentRefundableAmounts($appointment);
        if ($refundable['paid'] + $refundable['wallet'] > 0 && ! array_key_exists('refund_to_wallet', $data)) {
            return response()->json([
                'message' => 'این نوبت پرداخت ثبت‌شده دارد؛ مشخص کنید مبلغ به کیف پول بیمار برگردد یا نه.',
                'requires_refund_choice' => true,
            ], 422);
        }
        $refundToWallet = (bool) ($data['refund_to_wallet'] ?? false);
        $deletedAppointment = clone $appointment;
        DB::transaction(function () use ($appointment, $request, $refundToWallet) {
            $this->syncAppointmentInventoryStock([], collect([$appointment]));
            ResourceEarningLine::query()->where('appointment_id', $appointment->id)->delete();
            $this->reverseAppointmentWalletSourceUnless($request, "appointment-referral|{$appointment->id}", false);
            if ($refundToWallet) {
                $this->refundAppointmentPaymentsToWallet($request, $appointment);
            } else {
                $this->voidAppointmentPaymentsWithoutRefund($request, $appointment);
            }
            $appointment->delete();
            $this->syncMonthlySalesBonusLines($appointment->month);
        });
        $this->broadcastAppointmentChange($deletedAppointment, 'deleted');
        return response()->noContent();
    }

    /**
     * با حذف نوبت هیچ پولی گم نمی‌شود: هر چه از کیف پول برداشته شده برگشت می‌خورد و
     * پرداخت نقد، کارت یا چک (و تسویهٔ بدهی) به‌صورت اعتبار به کیف پول بیمار برمی‌گردد.
     */
    /**
     * خلاصهٔ نقد، کارت و چک از روی دفتر مالی. نام روش‌های پرداخت در تنظیمات هر کلینیک فرق دارد
     * (مثلاً «نقد» یا «نقدی»، «شبا» یا «پز»)؛ هر روشی جز نقد، چک و کیف پول کارت/انتقال بانکی حساب می‌شود.
     */
    private function paymentMethodTotals($paymentLedger): array
    {
        $isWallet = fn ($payment) => in_array($payment->payment_method, ['بیعانه / کیف پول', 'کیف پول'], true);
        $cashMethods = CashPaymentPolicy::configuredMethods();
        $isCash = fn ($payment) => CashPaymentPolicy::isCash($payment->payment_method, $cashMethods, false);
        $isCheck = fn ($payment) => str_contains((string) $payment->payment_method, 'چک');
        $checks = $paymentLedger->filter($isCheck);
        $check = $checks->first();

        return [
            'cash' => (int) $paymentLedger->filter($isCash)->sum('amount'),
            'card' => (int) $paymentLedger->reject(fn ($payment) => $isWallet($payment) || $isCash($payment) || $isCheck($payment))->sum('amount'),
            'check' => [
                'amount' => (int) $checks->sum('amount'),
                'number' => $check?->reference_number ?? '',
                'dueDate' => $check?->due_date?->format('Y-m-d') ?? '',
            ],
        ];
    }

    /**
     * مبلغی که حذف نوبت می‌تواند به کیف پول برگرداند: پرداخت نقد، کارت، چک و تسویهٔ بدهی (paid)
     * و برداشت‌هایی که برای همین نوبت از کیف پول شده است (wallet).
     */
    private function appointmentRefundableAmounts(Appointment $appointment, bool $lock = false): array
    {
        $walletQuery = WalletTransaction::query()
            ->where('appointment_id', $appointment->id)
            ->where('type', 'withdraw')
            ->whereIn('source_type', ['appointment_payment', 'appointment_financial_payment', 'debt_settlement'])
            ->whereNull('reversed_at');
        $ledgerQuery = AppointmentFinancialTransaction::query()
            ->where('appointment_id', $appointment->id)
            ->whereIn('type', ['payment', 'debt_settlement'])
            ->whereNull('voided_at');
        if ($lock) {
            $walletQuery->lockForUpdate();
            $ledgerQuery->lockForUpdate();
        }
        $walletDebits = $walletQuery->get();
        $ledger = $ledgerQuery->get();

        $paid = (int) $ledger->reject(fn (AppointmentFinancialTransaction $transaction) => in_array($transaction->payment_method, ['بیعانه / کیف پول', 'کیف پول'], true))
            ->sum('amount');
        if ($ledger->isEmpty()) {
            // نوبت‌های قدیمی که پرداختشان فقط در payment_details ثبت شده است.
            $details = is_array($appointment->payment_details) ? $appointment->payment_details : [];
            $paid = $this->signedMoneyToInteger($details['cash'] ?? 0) + $this->signedMoneyToInteger($details['card'] ?? 0)
                + $this->signedMoneyToInteger(data_get($details, 'check.amount', 0))
                + (int) collect($details['debt_payments'] ?? [])->sum(fn ($payment) => $this->signedMoneyToInteger($payment['amount'] ?? 0));
        }

        return ['paid' => max(0, $paid), 'wallet' => (int) $walletDebits->sum('amount'), 'wallet_debits' => $walletDebits, 'ledger' => $ledger];
    }

    /** حذف نوبت بدون برگشت پول: دفتر مالی نوبت باطل می‌شود و کیف پول دست نمی‌خورد. */
    private function voidAppointmentPaymentsWithoutRefund(Request $request, Appointment $appointment): void
    {
        AppointmentFinancialTransaction::query()
            ->where('appointment_id', $appointment->id)
            ->whereIn('type', ['payment', 'debt_settlement'])
            ->whereNull('voided_at')
            ->lockForUpdate()->get()
            ->each(fn (AppointmentFinancialTransaction $transaction) => $transaction->update(['voided_at' => now(), 'voided_by' => $request->user()?->id]));
    }

    private function refundAppointmentPaymentsToWallet(Request $request, Appointment $appointment): void
    {
        $refundable = $this->appointmentRefundableAmounts($appointment, true);
        $refundable['wallet_debits']
            ->each(fn (WalletTransaction $transaction) => $this->reverseWalletTransaction($request, $transaction, 'حذف نوبت'));

        $ledger = $refundable['ledger'];
        $paid = $refundable['paid'];

        if ($paid > 0) {
            $patient = $this->appointmentPatient($appointment);
            abort_unless($patient, 422, 'این نوبت پرداخت ثبت‌شده دارد ولی پروندهٔ بیمار مشخص نیست؛ ابتدا پرداخت‌ها را از پنل مالی حذف کنید.');
            WalletTransaction::create([
                'patient_id' => $patient->id, 'type' => 'deposit', 'amount' => $paid,
                'description' => "برگشت پرداخت نوبت حذف‌شده {$appointment->lastname} ({$appointment->month}-{$appointment->day_num})",
                'source_type' => 'appointment_refund', 'source_key' => "appointment-delete-refund|{$appointment->id}",
                'appointment_id' => $appointment->id, 'created_by' => $request->user()?->id,
                // دفتر مالی نوبت با حذف آن پاک می‌شود؛ ریز پرداخت‌ها همین‌جا می‌ماند.
                'metadata' => [
                    'payments' => $ledger->map(fn (AppointmentFinancialTransaction $transaction) => [
                        'type' => $transaction->type, 'method' => $transaction->payment_method,
                        'account' => $transaction->payment_account, 'amount' => (int) $transaction->amount,
                        'occurred_at' => $transaction->occurred_at?->toISOString(),
                    ])->values()->all(),
                    'ip' => $request->ip(),
                ],
            ]);
        }

        $ledger->each(fn (AppointmentFinancialTransaction $transaction) => $transaction->update(['voided_at' => now(), 'voided_by' => $request->user()?->id]));
    }

    /** Realtime delivery must never turn an already committed database write into an API failure. */
    private function broadcastAppointmentChange(Appointment $appointment, string $action = 'updated'): void
    {
        try {
            $this->withScheduleReferrerCommission([$appointment]);
            broadcast(AppointmentChanged::fromAppointment($appointment, $action))->toOthers();
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    /**
     * ثبت یک نوبت از بخش‌هایی مانند پیگیری، بدون بازنویسی کل ماه.
     */
    /** یک نوبت با همان فیلتر دسترسی فهرست؛ برای به‌روزرسانی لحظه‌ای بعد از رویداد broadcast. */
    public function show(Request $request, Appointment $appointment, CustomerLevelService $levels)
    {
        AppointmentPastAccess::assertCanViewAppointment($request->user(), $appointment);
        app(AppointmentAutomaticSmsService::class)->decorateAppointments(collect([$appointment]));
        app(PatientFileService::class)->decorateAppointmentsCompleteness([$appointment]);
        $items = $this->withPatientHistoryRegistrationMeta(collect([$appointment]));
        $this->withScheduleReferrerCommission($items);

        return response()->json(['appointment' => $this->hideAppointmentPhones(collect($items), $request)->first()]);
    }

    public function storeSingle(Request $request)
    {
        AppointmentColumnAccess::assertCanWrite($request->user(), null);
        $data = $request->validate([
            'month' => ['required', 'string', 'regex:/^1[34]\d{2}-(0[1-9]|1[0-2])$/'],
            'day_num' => ['required', 'integer', 'between:1,31'],
            'lastname' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'gender' => ['nullable', 'string', 'max:20'],
            'time' => ['required', 'date_format:H:i'],
            'doctor' => ['nullable', 'string', 'max:255'],
            'consultant' => ['nullable', 'string', 'max:255'],
            'source' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:20000'],
        ], $this->appointmentValidationMessages(), $this->appointmentValidationAttributes());
        // شمارهٔ ماسک‌شده (مثلاً لیدی که شماره‌اش برای این کاربر مخفی است) هرگز روی نوبت ذخیره نمی‌شود.
        if (PatientPhoneVisibility::looksMasked($data['phone'] ?? '')) $data['phone'] = null;
        AppointmentPastAccess::assertCanEdit($request->user(), $data['month'], $data['day_num']);
        if (! ClinicSchedule::isActiveWeekday($data['month'], $data['day_num'])) {
            return response()->json([
                'message' => 'این روز کاری در برنامه نوبت‌دهی غیرفعال است؛ ثبت نوبت جدید مجاز نیست. نوبت‌های قبلی حفظ می‌شوند.',
            ], 422);
        }

        $appointment = $this->withAppointmentSlotLocks([$data], $data['month'], function () use ($data) {
            return DB::transaction(function () use ($data) {
                $this->assertAppointmentSlotAvailable($data, $data['month'], null);
                $sortOrder = ((int) Appointment::query()
                    ->where('month', $data['month'])
                    ->where('day_num', $data['day_num'])
                    ->max('sort_order')) + 1;

                return Appointment::create([
                    ...$data,
                    'sort_order' => $sortOrder,
                    'status' => 'وقت داده شد',
                    'services' => [],
                    'service_types' => [],
                    'amount' => 0,
                    'original_amount' => 0,
                    'discount' => 0,
                    'debt' => 0,
                    'new_customer' => app(CustomerTypeResolver::class)->isNewCustomer(
                        $data['file_number'] ?? null,
                        $data['phone'] ?? null,
                        null,
                        $data['month'],
                        (int) $data['day_num'],
                    ),
                ]);
            });
        });

        $this->broadcastAppointmentChange($appointment, 'created');
        app(AppointmentAutomaticSmsService::class)->decorateAppointments(collect([$appointment]));
        app(PatientFileService::class)->decorateAppointmentsCompleteness([$appointment]);

        return response()->json(['appointment' => $this->hideAppointmentPhones(collect([$appointment]), $request)->first()], 201);
    }


    public function balanceAudits(Request $request)
    {
        $query = AppointmentBalanceAudit::query()
            ->with('changedBy:id,name,email,mobile')
            ->latest('id');

        if ($request->filled('month')) {
            $query->where('month', $request->month);
        }

        if ($request->filled('file_number')) {
            $query->where('file_number', $request->file_number);
        }

        if ($request->filled('phone')) {
            $query->where('phone', $request->phone);
        }

        return response()->json(
            $query->limit(200)->get()->map(fn (AppointmentBalanceAudit $audit) => [
                'id' => $audit->id,
                'appointment_id' => $audit->appointment_id,
                'previous_appointment_id' => $audit->previous_appointment_id,
                'month' => $audit->month,
                'day_num' => $audit->day_num,
                'sort_order' => $audit->sort_order,
                'patient_name' => $audit->patient_name,
                'phone' => PatientPhoneVisibility::hideValue($audit->phone, $request),
                'file_number' => $audit->file_number,
                'old_debt' => (int) $audit->old_debt,
                'new_debt' => (int) $audit->new_debt,
                'changed_by_id' => $audit->changed_by_id,
                'changed_by_name' => $audit->changed_by_name ?: $audit->changedBy?->name,
                'created_at' => $audit->created_at,
            ])
        );
    }

    public function financialContext(Request $request, Appointment $appointment)
    {
        AppointmentPastAccess::assertCanViewAppointment($request->user(), $appointment);
        $patient = $this->appointmentPatient($appointment);
        $previousDebts = collect();
        if ($patient) {
            $debtAppointments = Appointment::query()
                ->where('id', '<>', $appointment->id)
                ->where(function ($query) use ($appointment) {
                    $query->where('month', '<', $appointment->month)
                        ->orWhere(function ($sameMonth) use ($appointment) {
                            $sameMonth->where('month', $appointment->month)
                                ->where('day_num', '<', $appointment->day_num);
                        })
                        ->orWhere(function ($sameDay) use ($appointment) {
                            $sameDay->where('month', $appointment->month)
                                ->where('day_num', $appointment->day_num)
                                ->where('id', '<', $appointment->id);
                        });
                })
                ->where(function ($query) use ($patient) {
                    if ($patient->file_number) $query->where('file_number', $patient->file_number);
                    if ($patient->phone) $query->{$patient->file_number ? 'orWhere' : 'where'}('phone', $patient->phone);
                })
                ->orderBy('month')->orderBy('day_num')->orderBy('id')->get()->filter(fn ($item) => $this->signedMoneyToInteger($item->debt) > 0);
            $debtTransactions = AppointmentFinancialTransaction::query()->with(['allocations', 'createdBy:id,name'])
                ->whereIn('appointment_id', $debtAppointments->pluck('id'))->where('type', 'debt')
                ->whereNull('voided_at')->whereNull('settled_at')->get()->groupBy('appointment_id');
            $previousDebts = $debtAppointments->map(fn ($item) => [
                    'appointment_id' => $item->id, 'amount' => $this->signedMoneyToInteger($item->debt),
                    'date' => trim($item->month.'-'.str_pad((string) $item->day_num, 2, '0', STR_PAD_LEFT), '-'),
                    'services' => collect($item->services ?: [])->pluck('name')->filter()->values(),
                    'reason' => data_get($item->payment_details, 'debtDescription') ?: data_get($item->payment_details, 'debt_description'),
                    'details' => collect($debtTransactions->get($item->id, []))->map(fn ($transaction) => [
                        'amount' => (int) $transaction->amount, 'reason' => $transaction->reason,
                        'created_by_name' => $transaction->createdBy?->name ?: 'سیستم',
                        'created_at' => $transaction->occurred_at?->toISOString() ?: $transaction->created_at?->toISOString(),
                        'allocations' => $transaction->allocations,
                    ])->values(),
                    'is_settled' => false,
                    'settlement' => null,
                ])->values();

            // Keep settled debts in the history as well. The settlement is written
            // on the appointment where payment happened, while metadata points to
            // the original debt appointment.
            $settlements = AppointmentFinancialTransaction::query()
                ->with('createdBy:id,name')
                ->where('patient_id', $patient->id)
                ->where('type', 'debt_settlement')
                ->latest('occurred_at')->latest('id')->get()
                ->filter(fn ($transaction) => (int) data_get($transaction->metadata, 'debt_appointment_id') > 0)
                ->unique(fn ($transaction) => (int) data_get($transaction->metadata, 'debt_appointment_id'))
                ->keyBy(fn ($transaction) => (int) data_get($transaction->metadata, 'debt_appointment_id'));

            $settledAppointmentIds = $settlements->keys()
                ->reject(fn ($id) => (int) $id === (int) $appointment->id)
                ->values();
            $settledAppointments = Appointment::query()->whereIn('id', $settledAppointmentIds)->get()->keyBy('id');
            $settledDebtTransactions = AppointmentFinancialTransaction::query()->with(['allocations', 'createdBy:id,name'])
                ->whereIn('appointment_id', $settledAppointmentIds)->where('type', 'debt')->get()->groupBy('appointment_id');

            foreach ($settlements as $debtAppointmentId => $settlement) {
                $debtAppointment = $settledAppointments->get((int) $debtAppointmentId);
                if (! $debtAppointment) continue;
                $debtDetails = collect($settledDebtTransactions->get((int) $debtAppointmentId, []));
                $originalAmount = (int) ($debtDetails->sum('amount') ?: data_get($settlement->metadata, 'previous_debt', $settlement->amount));
                $historyRow = [
                    'appointment_id' => $debtAppointment->id,
                    'amount' => $originalAmount,
                    'date' => trim($debtAppointment->month.'-'.str_pad((string) $debtAppointment->day_num, 2, '0', STR_PAD_LEFT), '-'),
                    'services' => collect($debtAppointment->services ?: [])->pluck('name')->filter()->values(),
                    'reason' => data_get($debtAppointment->payment_details, 'debtDescription') ?: data_get($debtAppointment->payment_details, 'debt_description'),
                    'details' => $debtDetails->map(fn ($transaction) => [
                        'amount' => (int) $transaction->amount, 'reason' => $transaction->reason,
                        'created_by_name' => $transaction->createdBy?->name ?: 'سیستم',
                        'created_at' => $transaction->occurred_at?->toISOString() ?: $transaction->created_at?->toISOString(),
                        'allocations' => $transaction->allocations,
                    ])->values(),
                    'is_settled' => true,
                    'settlement' => [
                        'amount' => (int) $settlement->amount,
                        'payment_method' => $settlement->payment_method,
                        'payment_account' => $settlement->payment_account,
                        'created_by_name' => $settlement->createdBy?->name ?: 'سیستم',
                        'created_at' => $settlement->occurred_at?->toISOString() ?: $settlement->created_at?->toISOString(),
                    ],
                ];
                $existingIndex = $previousDebts->search(fn ($item) => (int) $item['appointment_id'] === (int) $debtAppointmentId);
                if ($existingIndex === false) $previousDebts->push($historyRow);
                else $previousDebts->put($existingIndex, $historyRow);
            }

            $previousDebts = $previousDebts->sortByDesc('date')->values();
        }

        $ledger = AppointmentFinancialTransaction::query()->with(['allocations', 'createdBy:id,name', 'voidedBy:id,name', 'settledBy:id,name'])
            ->where('appointment_id', $appointment->id)->latest('occurred_at')->latest('id')->get()
            ->map(fn (AppointmentFinancialTransaction $transaction) => [
                'id' => $transaction->id,
                'type' => $transaction->type,
                'amount' => (int) $transaction->amount,
                'payment_method' => $transaction->payment_method,
                'payment_account' => $transaction->payment_account,
                'reference_number' => $transaction->reference_number,
                'due_date' => $transaction->due_date?->format('Y-m-d'),
                'reason' => $transaction->reason,
                'metadata' => $transaction->metadata,
                'allocations' => $transaction->allocations,
                'created_by_id' => $transaction->created_by,
                'created_by_name' => $transaction->createdBy?->name
                    ?: data_get($transaction->metadata, 'registered_by_name')
                    ?: 'سیستم',
                'registered_by' => $transaction->created_by ?: data_get($transaction->metadata, 'registered_by'),
                'registered_by_name' => $transaction->createdBy?->name
                    ?: data_get($transaction->metadata, 'registered_by_name')
                    ?: 'سیستم',
                'registered_at' => data_get($transaction->metadata, 'registered_at')
                    ?: $transaction->created_at?->toISOString(),
                'voided_at' => $transaction->voided_at?->toISOString(),
                'voided_by' => $transaction->voided_by,
                'voided_by_name' => $transaction->voidedBy?->name,
                'settled_at' => $transaction->settled_at?->toISOString(),
                'settled_by' => $transaction->settled_by,
                'settled_by_name' => $transaction->settledBy?->name,
                'settlement_transaction_id' => $transaction->settlement_transaction_id,
                'occurred_at' => $transaction->occurred_at?->toISOString(),
                'created_at' => $transaction->created_at?->toISOString(),
            ]);

        return response()->json([
            'previous_debts' => $previousDebts,
            'wallet_balance' => (int) ($patient?->wallet_balance ?? 0),
            'outstanding_debt' => (int) ($patient?->outstanding_debt ?? 0),
            'transactions' => $ledger,
            // همان عددی که financialCheckout به‌عنوان «دریافت‌شدهٔ قبلی» استفاده می‌کند.
            'recorded_payment_total' => $this->appointmentPreviouslyReceived($appointment, app(FinancialCheckoutBalanceService::class)),
        ]);
    }

    private function appointmentPreviouslyReceived(Appointment $appointment, FinancialCheckoutBalanceService $balanceService): int
    {
        $totals = AppointmentFinancialTransaction::query()
            ->where('appointment_id', $appointment->id)
            ->whereIn('type', ['payment', 'debt_settlement'])
            ->whereNull('voided_at')
            ->selectRaw('type, SUM(amount) AS total')
            ->groupBy('type')
            ->pluck('total', 'type');

        return $balanceService->previouslyReceived(
            $totals->has('payment') ? (int) $totals['payment'] : null,
            $totals->has('debt_settlement') ? (int) $totals['debt_settlement'] : null,
            is_array($appointment->payment_details) ? $appointment->payment_details : [],
        );
    }

    public function financialCheckout(Request $request, Appointment $appointment, FinancialCheckoutBalanceService $balanceService)
    {
        AppointmentPastAccess::assertCanEditAppointment($request->user(), $appointment);
        $data = $request->validate([
            'payments' => ['array', 'max:10'], 'payments.*.method' => ['required', 'string', 'max:100'],
            'payments.*.amount' => ['required', 'integer', 'min:1'], 'payments.*.account' => ['nullable', 'string', 'max:100'],
            'payments.*.reference_number' => ['nullable', 'string', 'max:190'], 'payments.*.due_date' => ['nullable', 'date_format:Y-m-d'],
            'payments.*.allocations' => ['array', 'max:50'], 'payments.*.allocations.*.key' => ['required', 'string', 'max:190'], 'payments.*.allocations.*.amount' => ['required', 'integer', 'min:1'],
            'wallet_payment' => ['nullable', 'array'], 'wallet_payment.amount' => ['required_with:wallet_payment', 'integer', 'min:1'],
            'wallet_payment.allocations' => ['array', 'max:50'], 'wallet_payment.allocations.*.key' => ['required', 'string', 'max:190'],
            'wallet_payment.allocations.*.amount' => ['required', 'integer', 'min:1'],
            'debt_allocations' => ['array', 'max:50'], 'debt_allocations.*.amount' => ['required', 'integer', 'min:1'],
            'debt_allocations.*.reason' => ['required', 'string', 'max:1000'], 'debt_allocations.*.key' => ['nullable', 'string', 'max:190'],
            'deposit_allocations' => ['array', 'max:50'], 'deposit_allocations.*.amount' => ['required', 'integer', 'min:1'],
            'deposit_allocations.*.key' => ['nullable', 'string', 'max:190'],
            'deposit' => ['nullable', 'array'],
            'deposit.credit_amount' => ['nullable', 'integer', 'min:1'],
            'deposit.method' => ['nullable', 'string', 'max:100'],
            'deposit.account' => ['nullable', 'string', 'max:100'],
            'deposit.occurred_at' => ['nullable', 'date'],
            'service_lines' => ['array', 'max:50'], 'service_lines.*.key' => ['required', 'string', 'max:190'],
            'service_lines.*.service' => ['required', 'string', 'max:255'], 'service_lines.*.section' => ['nullable', 'string', 'max:255'],
            'service_lines.*.subsection' => ['nullable', 'string', 'max:255'], 'service_lines.*.parent_service' => ['nullable', 'string', 'max:255'],
            'service_lines.*.is_addon' => ['boolean'], 'service_lines.*.quantity' => ['numeric', 'min:0'],
            'service_lines.*.gross_amount' => ['integer', 'min:0'], 'service_lines.*.discount_amount' => ['integer', 'min:0'],
            'confirm_debt_overage' => ['nullable', 'boolean'],
            'confirm_overpayment' => ['nullable', 'boolean'],
        ]);

        $result = DB::transaction(function () use ($request, $appointment, $data, $balanceService) {
            $appointment = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            $patient = $this->appointmentPatient($appointment);
            $lines = collect($data['service_lines'] ?? [])->keyBy('key');
            $payments = collect($data['payments'] ?? [])
                ->map(fn ($payment) => [...$payment, 'account' => CashPaymentPolicy::resolveAccount($payment['method'] ?? null, $payment['account'] ?? null)]);
            $walletPayment = collect($data['wallet_payment'] ?? []);
            $debtRows = collect($data['debt_allocations'] ?? []);
            $depositMeta = collect($data['deposit'] ?? []);
            $depositRows = collect($data['deposit_allocations'] ?? [])
                ->map(fn ($row) => [...$row, 'amount' => (int) ($row['amount'] ?? 0)])
                ->filter(fn ($row) => $row['amount'] > 0 && filled($row['key'] ?? null))
                ->values();
            $depositCredit = max(0, (int) ($depositMeta->get('credit_amount') ?? 0));
            $walletPaymentAmount = (int) ($walletPayment->get('amount') ?? 0);
            $totalPayment = (int) $payments->sum('amount') + $walletPaymentAmount;
            $totalDeposit = (int) $depositRows->sum('amount') + $depositCredit;
            $payable = max(0, $this->signedMoneyToInteger($appointment->amount));
            $existingPaymentTotal = $this->appointmentPreviouslyReceived($appointment, $balanceService);
            if ($walletPaymentAmount > 0) {
                if (! $patient) abort(422, 'برای استفاده از بیعانه، پرونده بیمار باید مشخص باشد.');
                if ($walletPaymentAmount > (int) $patient->fresh()->wallet_balance) abort(422, 'مبلغ بیعانه از اعتبار موجود بیمار بیشتر است.');
                if ((int) collect($walletPayment->get('allocations', []))->sum('amount') !== $walletPaymentAmount) abort(422, 'جمع تخصیص بیعانه به خدمات صحیح نیست.');
            }
            $receivedTotal = $existingPaymentTotal + $totalPayment;
            $submittedDebt = (int) $debtRows->sum('amount');
            $storedDetails = is_array($appointment->payment_details) ? $appointment->payment_details : [];
            $previouslyConfirmedOverpayment = max(0, (int) ($storedDetails['overpayment_amount'] ?? 0));
            $balance = $balanceService->reconcile(
                $payable,
                $receivedTotal,
                $submittedDebt,
                filter_var($data['confirm_debt_overage'] ?? false, FILTER_VALIDATE_BOOLEAN),
                filter_var($data['confirm_overpayment'] ?? false, FILTER_VALIDATE_BOOLEAN)
                    || $previouslyConfirmedOverpayment >= max(0, $receivedTotal - $payable),
                $this->appointmentIsDone($appointment),
            );
            $payable = $balance['payable'];
            $totalDebt = $balance['total_debt'];
            $confirmedDebtOverage = $balance['confirmed_debt_overage'];
            $payableIncrease = $balance['payable_increase'];
            $overpayment = $balance['overpayment'];
            $debtReason = (string) ($debtRows->pluck('reason')->filter()->first() ?: 'مانده پرداخت این نوبت');
            if ($totalDeposit > 0 && ! $patient) abort(422, 'برای ثبت بیعانه، پرونده بیمار باید مشخص باشد.');
            $depositMethod = trim((string) ($depositMeta->get('method') ?? ''));
            $depositAccount = (string) CashPaymentPolicy::resolveAccount($depositMethod, $depositMeta->get('account'));
            $depositOccurredAt = $this->resolveDepositOccurredAt($depositMeta->get('occurred_at'));
            if ($totalDeposit > 0 && ($depositMethod === '' || $depositAccount === '')) {
                abort(422, 'برای ثبت بیعانه، روش پرداخت و حساب مقصد را مشخص کنید.');
            }

            $create = function (string $type, int $amount, array $extra = [], array $allocations = []) use ($request, $appointment, $patient, $lines) {
                $meta = ['ip' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 255)];
                if ($type === 'deposit') {
                    $meta['registered_by'] = $request->user()?->id;
                    $meta['registered_by_name'] = $request->user()?->name ?: 'سیستم';
                    $meta['registered_at'] = now()->toISOString();
                }
                $transaction = AppointmentFinancialTransaction::create([
                    'appointment_id' => $appointment->id, 'patient_id' => $patient?->id,
                    'created_by' => $request->user()?->id, 'type' => $type, 'amount' => $amount,
                    'payment_method' => $extra['method'] ?? null, 'payment_account' => $extra['account'] ?? null,
                    'reference_number' => $extra['reference_number'] ?? null, 'due_date' => $extra['due_date'] ?? null,
                    'reason' => $extra['reason'] ?? null,
                    'metadata' => $meta,
                    'occurred_at' => $extra['occurred_at'] ?? now(),
                ]);
                foreach ($allocations as $allocation) {
                    $line = $lines->get($allocation['key'] ?? '') ?: [];
                    $transaction->allocations()->create([
                        'service_key' => $allocation['key'] ?? null, 'section' => $line['section'] ?? null,
                        'subsection' => $line['subsection'] ?? null, 'service' => $line['service'] ?? null,
                        'parent_service' => $line['parent_service'] ?? null, 'is_addon' => (bool) ($line['is_addon'] ?? false),
                        'quantity' => $line['quantity'] ?? 1, 'gross_amount' => $line['gross_amount'] ?? 0,
                        'discount_amount' => $line['discount_amount'] ?? 0, 'allocated_amount' => $allocation['amount'],
                    ]);
                }
                return $transaction;
            };

            foreach ($payments as $payment) $create('payment', (int) $payment['amount'], $payment, $payment['allocations'] ?? []);
            if ($walletPaymentAmount > 0) {
                $walletTransaction = WalletTransaction::create([
                    'patient_id' => $patient->id, 'type' => 'withdraw', 'amount' => $walletPaymentAmount,
                    'description' => 'پرداخت خدمات نوبت #'.$appointment->id.' از بیعانه‌های گذشته',
                    'source_type' => 'appointment_financial_payment',
                    'source_key' => 'appointment-financial-wallet|'.$appointment->id.'|'.now()->format('YmdHisv'),
                    'appointment_id' => $appointment->id, 'created_by' => $request->user()?->id,
                    'occurred_at' => now(),
                    'metadata' => ['ip' => $request->ip(), 'services' => $walletPayment->get('allocations', [])],
                ]);
                $create('payment', $walletPaymentAmount, [
                    'method' => 'بیعانه / کیف پول',
                    'account' => 'اعتبار بیمار',
                    'reason' => 'کسر از بیعانه‌های گذشته',
                ], $walletPayment->get('allocations', []))->update([
                    'metadata' => ['wallet_transaction_id' => $walletTransaction->id, 'ip' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 255)],
                ]);
            }
            AppointmentFinancialTransaction::query()
                ->where('appointment_id', $appointment->id)
                ->where('type', 'debt')
                ->whereNull('voided_at')->whereNull('settled_at')
                ->update(['voided_at' => now(), 'voided_by' => $request->user()?->id]);
            if ($totalDebt > 0) {
                foreach ($debtRows as $debtRow) {
                    $create('debt', (int) $debtRow['amount'], ['reason' => $debtRow['reason']], [$debtRow]);
                }
            }
            $depositExtra = [
                'method' => $depositMethod ?: null,
                'account' => $depositAccount ?: null,
                'occurred_at' => $depositOccurredAt,
            ];
            foreach ($depositRows as $row) {
                $serviceName = (string) ($lines->get($row['key'])['service'] ?? '');
                $tx = $create('deposit', (int) $row['amount'], $depositExtra, [$row]);
                $lineMeta = $lines->get($row['key']) ?: [];
                WalletTransaction::create([
                    'patient_id' => $patient->id, 'type' => 'deposit', 'amount' => $row['amount'],
                    'payment_method' => $depositMethod ?: null, 'payment_account' => $depositAccount ?: null,
                    'description' => 'بیعانه خدمت '.($serviceName !== '' ? $serviceName : 'بدون نام'),
                    'source_type' => 'booking_deposit',
                    'source_key' => 'financial-ledger|'.$tx->id, 'appointment_id' => $appointment->id,
                    'created_by' => $request->user()?->id, 'occurred_at' => $depositOccurredAt,
                    'metadata' => [
                        'financial_transaction_id' => $tx->id,
                        'credit_only' => false,
                        'registered_by' => $request->user()?->id,
                        'registered_by_name' => $request->user()?->name ?: 'سیستم',
                        'registered_at' => now()->toISOString(),
                        'services' => $serviceName !== '' ? [[
                            'service_key' => $row['key'] ?? null,
                            'section' => $lineMeta['section'] ?? null,
                            'subsection' => $lineMeta['subsection'] ?? null,
                            'parent_service' => $lineMeta['parent_service'] ?? null,
                            'service' => $serviceName,
                            'amount' => (int) $row['amount'],
                        ]] : [],
                    ],
                ]);
            }
            if ($depositCredit > 0) {
                // بیعانه بدون خدمت فقط اعتبار بیمار است؛ درآمد خدمت/پورسانت/حقوق پزشک نمی‌سازد.
                $tx = $create('deposit', $depositCredit, $depositExtra, []);
                WalletTransaction::create([
                    'patient_id' => $patient->id, 'type' => 'deposit', 'amount' => $depositCredit,
                    'payment_method' => $depositMethod ?: null, 'payment_account' => $depositAccount ?: null,
                    'description' => 'بیعانه / اعتبار بیمار',
                    'source_type' => 'booking_deposit',
                    'source_key' => 'financial-ledger|'.$tx->id, 'appointment_id' => $appointment->id,
                    'created_by' => $request->user()?->id, 'occurred_at' => $depositOccurredAt,
                    'metadata' => [
                        'financial_transaction_id' => $tx->id,
                        'credit_only' => true,
                        'registered_by' => $request->user()?->id,
                        'registered_by_name' => $request->user()?->name ?: 'سیستم',
                        'registered_at' => now()->toISOString(),
                        'services' => [],
                    ],
                ]);
            }

            $before = clone $appointment;
            $details = is_array($appointment->payment_details) ? $appointment->payment_details : [];
            if ($confirmedDebtOverage > 0) {
                $details['manual_overage'] = max(0, (int) ($details['manual_overage'] ?? 0)) + $payableIncrease;
                $details['manual_overage_confirmations'] = array_values(array_merge($details['manual_overage_confirmations'] ?? [], [[
                    'amount' => $payableIncrease,
                    'debt_overage' => $confirmedDebtOverage,
                    'confirmed_by_id' => $request->user()?->id,
                    'confirmed_by_name' => $request->user()?->name ?: 'سیستم',
                    'confirmed_at' => now()->toISOString(),
                ]]));
            }
            $details['overpayment_amount'] = $overpayment;
            if ($overpayment > 0) {
                $details['overpayment_confirmed_by_id'] = $request->user()?->id;
                $details['overpayment_confirmed_by_name'] = $request->user()?->name ?: 'سیستم';
                $details['overpayment_confirmed_at'] = now()->toISOString();
            }
            $paymentLedger = AppointmentFinancialTransaction::query()
                ->where('appointment_id', $appointment->id)
                ->where('type', 'payment')
                ->whereNull('voided_at')
                ->get();
            $details['ledger_total'] = (int) $paymentLedger->sum('amount');
            $details['payment_breakdown'] = $paymentLedger->groupBy('payment_method')
                ->map(fn ($items) => (int) $items->sum('amount'))->all();
            $details['debtDescription'] = $totalDebt > 0
                ? $debtRows->map(fn ($row) => (($lines->get($row['key'])['service'] ?? 'خدمت').': '.$row['reason']))->implode(' | ')
                : '';
            $details['last_checkout_at'] = now()->toDateTimeString();
            $firstPayment = $payments->first();
            $details = [...$details, ...$this->paymentMethodTotals($paymentLedger)];
            $appointment->update([
                'amount' => $payable, 'debt' => $balance['balance'],
                'payment_method' => $firstPayment['method'] ?? $appointment->payment_method,
                'payment_account' => $firstPayment['account'] ?? $appointment->payment_account,
                'payment_details' => $details, 'lock_version' => max(1, (int) $appointment->lock_version) + 1,
            ]);
            $this->recordBalanceAudit($request, $appointment, $before);
            $appointment = $appointment->fresh();
            $reward = $this->calculateReferralReward($appointment->toArray());
            $appointment->update([
                'referral_score' => $reward['amount'], 'referral_commission_type' => $reward['type'],
                'referral_commission_value' => $reward['value'],
            ]);
            $this->syncAppointmentWalletEffects($request, $appointment, $reward, null, false);
            $appointment = $appointment->fresh();
            // ثبت پرداخت خدمت می‌تواند نوبت‌های بعدی همان بیمار را از «جدید» به «قدیم» تبدیل کند.
            $this->reclassifyPatientCustomerTypeAndEarnings($appointment);
            return ['appointment' => $appointment->fresh(), 'wallet_balance' => (int) ($patient?->fresh()->wallet_balance ?? 0), 'outstanding_debt' => (int) ($patient?->fresh()->outstanding_debt ?? 0)];
        });
        $this->broadcastAppointmentChange($result['appointment']);
        return response()->json($result);
    }

    public function deleteFinancialPayment(Request $request, Appointment $appointment, AppointmentFinancialTransaction $transaction)
    {
        AppointmentPastAccess::assertCanEditAppointment($request->user(), $appointment);
        abort_unless($transaction->appointment_id === $appointment->id && $transaction->type === 'payment' && ! $transaction->voided_at, 404);

        $result = DB::transaction(function () use ($request, $appointment, $transaction) {
            $appointment = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            $transaction = AppointmentFinancialTransaction::query()->lockForUpdate()->findOrFail($transaction->id);
            abort_unless($transaction->appointment_id === $appointment->id && $transaction->type === 'payment' && ! $transaction->voided_at, 404);

            $before = clone $appointment;
            $deletedAmount = (int) $transaction->amount;
            $originalTransaction = [
                'id' => $transaction->id,
                'created_by_id' => $transaction->created_by,
                'payment_method' => $transaction->payment_method,
                'payment_account' => $transaction->payment_account,
                'reference_number' => $transaction->reference_number,
                'due_date' => $transaction->due_date?->format('Y-m-d'),
                'occurred_at' => $transaction->occurred_at?->toISOString(),
            ];
            $walletTransactionId = (int) data_get($transaction->metadata, 'wallet_transaction_id', 0);
            if ($walletTransactionId > 0) {
                $walletTransaction = WalletTransaction::query()->lockForUpdate()->find($walletTransactionId);
                if ($walletTransaction && ! $walletTransaction->reversed_at) {
                    $this->reverseWalletTransaction($request, $walletTransaction, 'حذف پرداخت نوبت از محل بیعانه');
                }
            }
            AppointmentFinancialTransaction::create([
                'appointment_id' => $appointment->id, 'patient_id' => $transaction->patient_id,
                'created_by' => $request->user()?->id, 'type' => 'payment_void', 'amount' => $deletedAmount,
                'payment_method' => $transaction->payment_method, 'payment_account' => $transaction->payment_account,
                'reference_number' => $transaction->reference_number, 'due_date' => $transaction->due_date,
                'reason' => 'حذف پرداخت ثبت‌شده',
                'metadata' => [
                    'original_transaction' => $originalTransaction,
                    'deleted_by_id' => $request->user()?->id, 'deleted_by_name' => $request->user()?->name,
                    'deleted_at' => now()->toISOString(), 'ip' => $request->ip(),
                    'user_agent' => substr((string) $request->userAgent(), 0, 255),
                ],
                'occurred_at' => now(),
            ]);
            // Keep the original payment and its service allocations as an immutable
            // snapshot. Reports exclude voided rows but can still audit them later.
            $transaction->update(['voided_at' => now(), 'voided_by' => $request->user()?->id]);

            $paymentLedger = AppointmentFinancialTransaction::query()
                ->where('appointment_id', $appointment->id)
                ->where('type', 'payment')
                ->whereNull('voided_at')
                ->get();
            $paymentTotal = (int) $paymentLedger->sum('amount');
            $payable = max(0, $this->signedMoneyToInteger($appointment->amount));
            $debt = max(0, $payable - $paymentTotal);
            $details = is_array($appointment->payment_details) ? $appointment->payment_details : [];
            $details['ledger_total'] = $paymentTotal;
            $details['payment_breakdown'] = $paymentLedger->groupBy('payment_method')
                ->map(fn ($items) => (int) $items->sum('amount'))->all();
            $details = [...$details, ...$this->paymentMethodTotals($paymentLedger)];
            $details['debtDescription'] = $debt > 0 ? ((string) ($details['debtDescription'] ?? '') ?: 'مانده پرداخت این نوبت') : '';
            $latestPayment = $paymentLedger->sortByDesc('id')->first();

            AppointmentFinancialTransaction::query()->where('appointment_id', $appointment->id)->where('type', 'debt')
                ->whereNull('voided_at')->whereNull('settled_at')
                ->update(['voided_at' => now(), 'voided_by' => $request->user()?->id]);
            if ($debt > 0) {
                AppointmentFinancialTransaction::create([
                    'appointment_id' => $appointment->id, 'patient_id' => $this->appointmentPatient($appointment)?->id,
                    'created_by' => $request->user()?->id, 'type' => 'debt', 'amount' => $debt,
                    'reason' => $details['debtDescription'], 'metadata' => ['payment_deleted' => $transaction->id, 'ip' => $request->ip()],
                    'occurred_at' => now(),
                ]);
            }

            $appointment->update([
                'debt' => $debt, 'payment_details' => $details,
                'payment_method' => $latestPayment?->payment_method,
                'payment_account' => $latestPayment?->payment_account,
                'lock_version' => max(1, (int) $appointment->lock_version) + 1,
            ]);
            $this->recordBalanceAudit($request, $appointment, $before);
            $this->syncReferralAfterSettlement($request, $appointment);
            $appointment = $appointment->fresh();
            $this->reclassifyPatientCustomerTypeAndEarnings($appointment);

            return [
                'appointment' => $appointment->fresh(), 'deleted_amount' => $deletedAmount,
                'outstanding_debt' => (int) ($this->appointmentPatient($appointment)?->fresh()->outstanding_debt ?? 0),
            ];
        });

        $this->broadcastAppointmentChange($result['appointment']);
        return response()->json($result);
    }

    public function settlePreviousDebt(Request $request, Appointment $appointment)
    {
        $data = $request->validate(['debt_appointment_id' => ['required', 'integer'], 'payment_method' => ['required', 'string', 'max:100'], 'payment_account' => ['nullable', 'string', 'max:100']]);
        $data['payment_account'] = CashPaymentPolicy::resolveAccount($data['payment_method'], $data['payment_account'] ?? null);
        $patient = $this->appointmentPatient($appointment);
        abort_unless($patient, 422, 'پرونده بیمار مشخص نیست.');
        $debtAppointment = Appointment::query()->findOrFail($data['debt_appointment_id']);
        abort_if($debtAppointment->id === $appointment->id, 422, 'این گزینه فقط برای بدهی قبلی است.');
        abort_unless(($patient->file_number && $patient->file_number === $debtAppointment->file_number) || ($patient->phone && $patient->phone === $debtAppointment->phone), 403);
        $amount = $this->signedMoneyToInteger($debtAppointment->debt);
        abort_if($amount <= 0, 422, 'این بدهی قبلاً تسویه شده است.');

        $result = DB::transaction(function () use ($request, $appointment, $debtAppointment, $patient, $data, $amount) {
            $locked = Appointment::query()->lockForUpdate()->findOrFail($debtAppointment->id);
            abort_if($this->signedMoneyToInteger($locked->debt) !== $amount, 409, 'مبلغ بدهی تغییر کرده است؛ دوباره بررسی کنید.');
            $before = clone $locked;
            $details = is_array($locked->payment_details) ? $locked->payment_details : [];
            $details['debtDescription'] = '';
            $details['debt_settled_at'] = now()->toISOString();
            $details['debt_settled_by_id'] = $request->user()?->id;
            $details['debt_settled_by_name'] = $request->user()?->name ?: 'سیستم';
            $locked->update([
                'debt' => 0,
                'payment_details' => $details,
                'lock_version' => max(1, (int) $locked->lock_version) + 1,
            ]);
            $settlement = AppointmentFinancialTransaction::create([
                'appointment_id' => $locked->id, 'patient_id' => $patient->id, 'created_by' => $request->user()?->id,
                'type' => 'debt_settlement', 'amount' => $amount, 'payment_method' => $data['payment_method'],
                'payment_account' => $data['payment_account'] ?? null, 'reason' => 'تسویه بدهی نوبت #'.$locked->id,
                'metadata' => ['debt_appointment_id' => $locked->id, 'previous_debt' => $amount, 'ip' => $request->ip()], 'occurred_at' => now(),
            ]);
            AppointmentFinancialTransaction::query()
                ->where('appointment_id', $locked->id)->where('type', 'debt')
                ->whereNull('voided_at')->whereNull('settled_at')
                ->update([
                    'settled_at' => $settlement->occurred_at,
                    'settled_by' => $request->user()?->id,
                    'settlement_transaction_id' => $settlement->id,
                ]);
            $this->recordBalanceAudit($request, $locked, $before);
            $this->syncReferralAfterSettlement($request, $locked);
            return ['appointment' => $locked->fresh(), 'settlement' => $settlement->fresh()];
        });
        $this->broadcastAppointmentChange($result['appointment']);
        return response()->json([
            'message' => 'بدهی قبلی با جزئیات کامل تسویه شد.',
            'appointment' => $result['appointment'],
            'settlement' => [
                'id' => $result['settlement']->id,
                'amount' => (int) $result['settlement']->amount,
                'payment_method' => $result['settlement']->payment_method,
                'payment_account' => $result['settlement']->payment_account,
                'created_by_id' => $result['settlement']->created_by,
                'created_by_name' => $request->user()?->name ?: 'سیستم',
                'created_at' => $result['settlement']->occurred_at?->toISOString() ?: $result['settlement']->created_at?->toISOString(),
            ],
            'outstanding_debt' => (int) $patient->fresh()->outstanding_debt,
        ]);
    }

    public function settleDebtWithWallet(Request $request, Appointment $appointment)
    {
        $data = $request->validate(['amount' => ['required', 'integer', 'min:1']]);
        $result = DB::transaction(function () use ($request, $appointment, $data) {
            $locked = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            $patient = $this->appointmentPatient($locked);
            abort_unless($patient, 422, 'پرونده بیمار مشخص نیست.');
            $patient = Patient::query()->lockForUpdate()->findOrFail($patient->id);
            $debt = max(0, $this->signedMoneyToInteger($locked->debt));
            $balance = max(0, (int) $patient->wallet_balance);
            $amount = (int) $data['amount'];
            abort_if($amount > $debt || $amount > $balance, 422, 'مبلغ تسویه از بدهی یا موجودی بیعانه بیشتر است.');

            $before = clone $locked;
            $wallet = WalletTransaction::create([
                'patient_id' => $patient->id, 'type' => 'withdraw', 'amount' => $amount,
                'description' => 'تسویه بدهی نوبت #'.$locked->id.' از محل بیعانه',
                'source_type' => 'debt_settlement', 'source_key' => 'appointment-debt-wallet|'.$locked->id.'|'.now()->format('YmdHisv'),
                'appointment_id' => $locked->id, 'created_by' => $request->user()?->id,
                'metadata' => ['previous_debt' => $debt, 'remaining_debt' => $debt - $amount, 'ip' => $request->ip()],
            ]);
            $settlement = AppointmentFinancialTransaction::create([
                'appointment_id' => $locked->id, 'patient_id' => $patient->id, 'created_by' => $request->user()?->id,
                'type' => 'debt_settlement', 'amount' => $amount, 'payment_method' => 'بیعانه / کیف پول',
                'reason' => 'تسویه بدهی از محل بیعانه', 'metadata' => ['wallet_transaction_id' => $wallet->id, 'previous_debt' => $debt, 'remaining_debt' => $debt - $amount, 'ip' => $request->ip()],
                'occurred_at' => now(),
            ]);
            if ($debt - $amount === 0) {
                AppointmentFinancialTransaction::query()
                    ->where('appointment_id', $locked->id)->where('type', 'debt')
                    ->whereNull('voided_at')->whereNull('settled_at')
                    ->update(['settled_at' => $settlement->occurred_at, 'settled_by' => $request->user()?->id, 'settlement_transaction_id' => $settlement->id]);
            }
            $locked->update(['debt' => $debt - $amount, 'lock_version' => max(1, (int) $locked->lock_version) + 1]);
            $this->recordBalanceAudit($request, $locked, $before);
            $this->syncReferralAfterSettlement($request, $locked);
            return ['appointment' => $locked->fresh(), 'wallet_balance' => (int) $patient->fresh()->wallet_balance, 'outstanding_debt' => (int) $patient->fresh()->outstanding_debt];
        });
        $this->broadcastAppointmentChange($result['appointment']);
        return response()->json($result);
    }

    public function payPatientDebt(Request $request, Patient $patient)
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'payment_method' => ['required', 'string', 'max:100'],
            'payment_account' => ['nullable', 'string', 'max:100'],
        ]);
        // پرداخت نقدی حساب نمی‌خواهد و به صندوق مرکز ثبت می‌شود؛ بقیهٔ روش‌ها مثل قبل حساب لازم دارند.
        $data['payment_account'] = CashPaymentPolicy::resolveAccount($data['payment_method'], $data['payment_account'] ?? null);
        if ($data['payment_account'] === null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['payment_account' => ['حساب واریز را انتخاب کنید.']]);
        }

        $result = DB::transaction(function () use ($request, $patient, $data) {
            $remaining = (int) $data['amount'];
            $appointments = Appointment::query()
                ->where(function ($query) use ($patient) {
                    if ($patient->file_number) $query->where('file_number', $patient->file_number);
                    if ($patient->phone) $query->{$patient->file_number ? 'orWhere' : 'where'}('phone', $patient->phone);
                })
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->filter(fn (Appointment $appointment) => $this->signedMoneyToInteger($appointment->debt) > 0);

            $outstanding = $appointments->sum(fn (Appointment $appointment) => $this->signedMoneyToInteger($appointment->debt));
            if ($remaining > $outstanding) {
                abort(422, 'مبلغ پرداختی نباید از مانده بدهی بیشتر باشد.');
            }

            $updated = [];
            foreach ($appointments as $appointment) {
                if ($remaining <= 0) break;
                $before = clone $appointment;
                $debt = $this->signedMoneyToInteger($appointment->debt);
                $paid = min($debt, $remaining);
                $details = is_array($appointment->payment_details) ? $appointment->payment_details : [];
                $details['debt_payments'] = array_merge($details['debt_payments'] ?? [], [[
                    'amount' => $paid,
                    'method' => $data['payment_method'] ?? null,
                    'account' => $data['payment_account'] ?? null,
                    'paid_at' => now()->toDateTimeString(),
                    'paid_by_id' => $request->user()?->id,
                    'paid_by_name' => $request->user()?->name,
                ]]);
                if ($debt - $paid === 0) {
                    $details['debtDescription'] = '';
                    $details['debt_settled_at'] = now()->toISOString();
                    $details['debt_settled_by_id'] = $request->user()?->id;
                    $details['debt_settled_by_name'] = $request->user()?->name ?: 'سیستم';
                }
                $appointment->update([
                    'debt' => $debt - $paid,
                    'payment_method' => $data['payment_method'] ?? $appointment->payment_method,
                    'payment_account' => $data['payment_account'] ?? $appointment->payment_account,
                    'payment_details' => $details,
                    'lock_version' => max(1, (int) $appointment->lock_version) + 1,
                ]);
                $settlement = AppointmentFinancialTransaction::create([
                    'appointment_id' => $appointment->id, 'patient_id' => $patient->id,
                    'created_by' => $request->user()?->id, 'type' => 'debt_settlement', 'amount' => $paid,
                    'payment_method' => $data['payment_method'] ?? null, 'payment_account' => $data['payment_account'] ?? null,
                    'reason' => 'پرداخت بدهی بیمار',
                    'metadata' => ['previous_debt' => $debt, 'remaining_debt' => $debt - $paid, 'ip' => $request->ip()],
                    'occurred_at' => now(),
                ]);
                if ($debt - $paid === 0) {
                    AppointmentFinancialTransaction::query()
                        ->where('appointment_id', $appointment->id)->where('type', 'debt')
                        ->whereNull('voided_at')->whereNull('settled_at')
                        ->update(['settled_at' => $settlement->occurred_at, 'settled_by' => $request->user()?->id, 'settlement_transaction_id' => $settlement->id]);
                }
                $this->recordBalanceAudit($request, $appointment, $before);
                $this->syncReferralAfterSettlement($request, $appointment);
                $updated[] = [
                    'id' => $appointment->id,
                    'debt' => $debt - $paid,
                    'payment_details' => $details,
                    // نسخهٔ تازه برای صفحهٔ نوبت‌دهی؛ بدون آن ذخیرهٔ بعدی همین ردیف خطای تعارض می‌گرفت.
                    'lock_version' => (int) $appointment->fresh()->lock_version,
                ];
                $remaining -= $paid;
            }

            return $updated;
        });

        Appointment::query()->whereIn('id', collect($result)->pluck('id'))->get()
            ->each(fn (Appointment $appointment) => $this->broadcastAppointmentChange($appointment));

        return response()->json([
            'message' => 'پرداخت بدهی با موفقیت ثبت شد.',
            'appointments' => $result,
            'outstanding_debt' => $patient->fresh()->outstanding_debt,
        ]);
    }

    private function syncReferralAfterSettlement(Request $request, Appointment $appointment): void
    {
        $appointment = $appointment->fresh();
        $reward = $this->calculateReferralReward($appointment->toArray());
        $appointment->update([
            'referral_score' => $reward['amount'],
            'referral_commission_type' => $reward['type'],
            'referral_commission_value' => $reward['value'],
        ]);
        $this->syncAppointmentWalletEffects($request, $appointment, $reward, null, false);
    }

    private function recordBalanceAudit(Request $request, Appointment $appointment, ?Appointment $previousAppointment): void
    {
        $oldDebt = $this->signedMoneyToInteger($previousAppointment?->debt);
        $newDebt = $this->signedMoneyToInteger($appointment->debt);

        if ($oldDebt === $newDebt) {
            return;
        }

        $user = $request->user();

        AppointmentBalanceAudit::create([
            'appointment_id' => $appointment->id,
            'previous_appointment_id' => $previousAppointment?->id,
            'month' => $appointment->month,
            'day_num' => $appointment->day_num,
            'sort_order' => $appointment->sort_order,
            'patient_name' => $appointment->lastname,
            'phone' => $appointment->phone,
            'file_number' => $appointment->file_number,
            'old_debt' => $oldDebt,
            'new_debt' => $newDebt,
            'changed_by_id' => $user?->id,
            'changed_by_name' => $user?->name,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);
    }

    private function appointmentAuditKey(array $appointment): string
    {
        return implode('|', [
            $appointment['month'] ?? '',
            $appointment['day_num'] ?? '',
            $appointment['sort_order'] ?? '',
            $appointment['file_number'] ?? '',
            $appointment['phone'] ?? '',
            $appointment['time'] ?? '',
        ]);
    }

    private function incomingAppointmentKey(array $appointment, string $month): string
    {
        return implode('|', [
            // شناسه را وارد کلید نمی‌کنیم تا تکرارهای از قبل ثبت‌شده با
            // شناسه‌های متفاوت نیز در اولین ذخیره بعدی پاک‌سازی شوند.
            $month,
            $appointment['day_num'] ?? '',
            trim((string) ($appointment['file_number'] ?? '')),
            trim((string) ($appointment['phone'] ?? '')),
            trim((string) ($appointment['lastname'] ?? '')),
            trim((string) ($appointment['time'] ?? '')),
        ]);
    }

    private function normalizeServiceDiscounts(array $services): array
    {
        $names = collect($services)->flatMap(function ($service) {
            return collect([$service['name'] ?? null])
                ->merge(collect($service['addons'] ?? [])->pluck('name'));
        })->filter()->unique()->values();

        $inventoryIds = collect($services)->flatMap(fn ($service) => collect([$service['inventory_id'] ?? null])
            ->merge(collect($service['addons'] ?? [])->pluck('inventory_id')))->filter()->unique()->values();
        $addonDefinitionIds = collect($services)->flatMap(fn ($service) => collect($service['addons'] ?? [])
            ->pluck('addon_definition_id'))->filter()->unique()->values();
        $inventory = Inventory::query()
            ->where(function ($query) use ($names, $inventoryIds) {
                $query->whereIn('name', $names);
                if ($inventoryIds->isNotEmpty()) $query->orWhereIn('id', $inventoryIds);
            })->get();
        $prices = $inventory->pluck('amount', 'name');
        $inventoryById = $inventory->keyBy('id');
        $addonDefinitionsById = InventoryAddonDefinition::query()
            ->whereIn('id', $addonDefinitionIds)
            ->where('active', true)
            ->get()
            ->keyBy('id');

        $originalAmount = 0;
        $totalDiscount = 0;
        $totalSurcharge = 0;
        $normalizeLine = function (array $line) use ($prices, $inventoryById, $addonDefinitionsById, &$originalAmount, &$totalDiscount, &$totalSurcharge): array {
            $quantity = max(0, (float) ($line['cc'] ?? 0));
            $inventoryItem = ! empty($line['addon_definition_id'])
                ? $addonDefinitionsById->get((int) $line['addon_definition_id'])
                : (! empty($line['inventory_id']) ? $inventoryById->get((int) $line['inventory_id']) : null);
            if (! empty($line['addon_definition_id'])) {
                // جانبی‌ای که هنگام انتخاب «اضافه به مبلغ» نداشته، داخل مبلغ خدمت است.
                // خط‌های قدیمیِ بدون این کلید همان رفتار قبلی (اضافه شدن) را نگه می‌دارند تا مبلغ نوبت‌های ثبت‌شده عوض نشود.
                $line['charge_amount'] = array_key_exists('charge_amount', $line)
                    ? filter_var($line['charge_amount'], FILTER_VALIDATE_BOOLEAN)
                    : true;
            }
            $lineAmount = ($line['charge_amount'] ?? true)
                ? (int) round((float) ($inventoryItem?->amount ?? $prices[$line['name'] ?? ''] ?? 0) * $quantity)
                : 0;
            $adjustment = max(0, $this->signedMoneyToInteger($line['discount'] ?? 0));
            $line['adjustment_mode'] = ($line['adjustment_mode'] ?? '') === 'surcharge' ? 'surcharge' : 'discount';
            $line['surcharge_for_doctor_commission'] = $line['adjustment_mode'] === 'surcharge'
                && filter_var($line['surcharge_for_doctor_commission'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $discount = $line['adjustment_mode'] === 'discount' ? min($adjustment, $lineAmount) : 0;
            $surcharge = $line['adjustment_mode'] === 'surcharge' ? $adjustment : 0;
            $line['discount'] = $line['adjustment_mode'] === 'surcharge' ? $surcharge : $discount;
            // منبع تخفیف فقط برای حالت تخفیف معنا دارد؛ مقدار پیش‌فرض «مشترک» همان محاسبهٔ قبلی سیستم است.
            $line['discount_source'] = $line['adjustment_mode'] === 'discount'
                ? self::normalizeDiscountSource($line['discount_source'] ?? null)
                : null;
            if ($inventoryItem && empty($line['addon_definition_id'])) $line['inventory_id'] = $inventoryItem->id;
            $originalAmount += $lineAmount;
            $totalDiscount += $discount;
            $totalSurcharge += $surcharge;

            return $line;
        };

        $normalized = collect($services)->map(function ($service) use ($normalizeLine) {
            $service = $normalizeLine(is_array($service) ? $service : []);
            $service['addons'] = collect($service['addons'] ?? [])
                ->map(fn ($addon) => $normalizeLine(is_array($addon) ? $addon : []))
                ->values()
                ->all();

            return $service;
        })->values()->all();

        return [
            'services' => $normalized,
            'calculated' => $prices->isNotEmpty() || $addonDefinitionsById->isNotEmpty(),
            'original_amount' => $originalAmount,
            'discount' => $totalDiscount,
            'surcharge' => $totalSurcharge,
        ];
    }
    private function signedMoneyToInteger(mixed $value): int
    {
        $text = trim(strtr((string) $value, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]));

        $negative = str_starts_with($text, '-');
        // ستون‌های اعشاری مثل wallet_applied به شکل «2000000.00» خوانده می‌شوند؛
        // حذف نقطه آن‌ها را صد برابر می‌کرد.
        $plain = str_replace([',', '٬', '،', ' ', '٫'], ['', '', '', '', '.'], $text);
        if (preg_match('/^-?\d+\.\d+$/', $plain)) {
            return (int) round((float) $plain);
        }
        $digits = preg_replace('/[^0-9]/', '', $text);
        $amount = (int) ($digits ?: 0);

        return $negative ? -$amount : $amount;
    }

    /**
     * Reconciles stock against the difference between the old and newly saved
     * appointments. Saving the scheduler rewrites a month, so applying an
     * unconditional decrement here would consume the same service repeatedly.
     */
    private function syncAppointmentInventoryStock(array $pairs, $deletedAppointments): void
    {
        $movements = [];
        foreach ($pairs as $pair) {
            $previous = $this->inventoryUsageForAppointment($pair['previous'], true);
            $current = $this->inventoryUsageForAppointment($pair['current']);
            foreach (array_unique([...array_keys($previous), ...array_keys($current)]) as $key) {
                $delta = ($previous[$key] ?? 0) - ($current[$key] ?? 0);
                if ($delta === 0) continue;
                $appointment = $delta < 0 ? $pair['current'] : $pair['previous'];
                $movements[] = [
                    'key' => $key,
                    'quantity' => $delta,
                    'appointment' => $appointment,
                    'type' => $delta < 0 ? 'appointment_consumption' : 'appointment_reversal',
                    'description' => $delta < 0
                        ? "مصرف خدمت برای نوبت {$pair['current']->lastname} در {$pair['current']->month}/{$pair['current']->day_num}"
                        : "برگشت مصرف پس از ویرایش نوبت {$appointment?->lastname}",
                ];
            }
        }

        foreach ($deletedAppointments as $appointment) {
            foreach ($this->inventoryUsageForAppointment($appointment, true) as $key => $quantity) {
                $movements[] = [
                    'key' => $key,
                    'quantity' => $quantity,
                    'appointment' => $appointment,
                    'type' => 'appointment_reversal',
                    'description' => "برگشت مصرف پس از حذف نوبت {$appointment->lastname} در {$appointment->month}/{$appointment->day_num}",
                ];
            }
        }

        if ($movements === []) return;
        foreach ($movements as $movement) {
            [$kind, $id] = explode(':', $movement['key'], 2);
            $item = ($kind === 'addon' ? InventoryAddonDefinition::query() : Inventory::query())
                ->whereKey((int) $id)->lockForUpdate()->first();
            if (! $item || ! $item->track_stock) continue;
            $item->update(['stock' => (int) $item->stock + $movement['quantity']]);
            InventoryMovement::create([
                'inventory_id' => $kind === 'inventory' ? $item->id : null,
                'inventory_addon_definition_id' => $kind === 'addon' ? $item->id : null,
                'inventory_name' => $item->name,
                'quantity' => $movement['quantity'],
                'type' => $movement['type'],
                'appointment_id' => $movement['appointment']?->id,
                'description' => $movement['description'],
                'occurred_at' => now(),
            ]);
        }
    }

    private function syncServiceFollowups(Appointment $appointment): void
    {
        if (trim((string) $appointment->done) !== 'انجام شد') return;
        $services = collect($appointment->services ?? [])->pluck('name')->filter()->unique()->values();
        if ($services->isEmpty()) return;
        $completedAt = $appointment->completed_at ? now()->parse($appointment->completed_at) : now();
        Inventory::query()->whereIn('name', $services)->where('followup_days', '>', 0)->get()->each(function (Inventory $item) use ($appointment, $completedAt) {
            $sourceKey = sha1(implode('|', [$appointment->phone, $appointment->month, $appointment->day_num, $item->id]));
            // پیگیری‌ای که روی آن اقدام شده (تماس، نوبت، ...) با ذخیرهٔ دوبارهٔ نوبت به حالت اول برنمی‌گردد.
            $existing = ServiceFollowup::query()->where('source_key', $sourceKey)->first();
            if ($existing && $existing->status !== 'pending') return;
            ServiceFollowup::updateOrCreate(['source_key' => $sourceKey], [
                'appointment_id' => $appointment->id,
                'inventory_id' => $item->id,
                'service_name' => $item->name,
                'patient_name' => $appointment->lastname,
                'patient_phone' => $appointment->phone,
                'completed_at' => $completedAt,
                'due_date' => $completedAt->copy()->addDays((int) $item->followup_days)->toDateString(),
                'followup_days' => (int) $item->followup_days,
                'status' => 'pending',
            ]);
        });
    }

    private function inventoryUsageForServices(array $services): array
    {
        $usage = [];
        foreach ($services as $service) {
            if (! is_array($service)) continue;
            foreach ([$service, ...($service['addons'] ?? [])] as $line) {
                if (! is_array($line)) continue;
                $quantity = $line['cc'] ?? 0;
                if (! is_numeric($quantity) || (float) $quantity <= 0) continue;
                // Historical fractional values are ignored; all new writes are validated as integers.
                $quantity = (int) $quantity;
                if ($quantity === 0) continue;
                $key = $this->inventoryKeyForAppointmentLine($line);
                if ($key) $usage[$key] = ($usage[$key] ?? 0) + $quantity;
            }
        }
        return $usage;
    }

    private function inventoryKeyForAppointmentLine(array $line): ?string
    {
        if (! empty($line['addon_definition_id'])) {
            return 'addon:'.(int) $line['addon_definition_id'];
        }
        if (! empty($line['inventory_id'])) {
            return 'inventory:'.(int) $line['inventory_id'];
        }
        $name = trim((string) ($line['name'] ?? ''));
        if ($name === '') return null;
        $inventoryIds = Inventory::query()->where('name', $name)->limit(2)->pluck('id');
        if ($inventoryIds->count() === 1) return 'inventory:'.$inventoryIds->first();
        // Old completed appointments predate stored IDs; a consumption movement
        // retains the exact inventory ID even if the product was later renamed.
        return null;
    }

    private function inventoryUsageForAppointment(?Appointment $appointment, bool $previous = false): array
    {
        if (! $this->appointmentIsDone($appointment)) {
            return [];
        }

        $services = $appointment->services ?? [];
        if ($appointment->exists && $appointment->id && Schema::hasTable('inventory_movements')) {
            foreach ($services as &$service) {
                if (! is_array($service)) continue;
                foreach (['self', 'addons'] as $part) {
                    if ($part === 'self') {
                        $lines = [&$service];
                    } else {
                        $lines = &$service['addons'];
                        if (! is_array($lines)) continue;
                    }
                    foreach ($lines as &$line) {
                        if (! is_array($line) || ! empty($line['inventory_id']) || ! empty($line['addon_definition_id'])) continue;
                        $movement = InventoryMovement::query()->where('appointment_id', $appointment->id)
                            ->where('inventory_name', trim((string) ($line['name'] ?? '')))
                            ->where('type', 'appointment_consumption')->whereNotNull('inventory_id')
                            ->latest('id')->first();
                        if ($movement) $line['inventory_id'] = $movement->inventory_id;
                    }
                    unset($line, $lines);
                }
            }
            unset($service);
        }
        $usage = $this->inventoryUsageForServices($services);
        if (! $previous || ! $appointment->id || ! Schema::hasTable('inventory_movements')) return $usage;
        // A completed appointment created before tracking was enabled never
        // reduced stock, so editing or deleting it must not add phantom stock.
        $consumed = InventoryMovement::query()->where('appointment_id', $appointment->id)
            ->where('type', 'appointment_consumption')->get();
        return array_filter($usage, function ($quantity, $key) use ($consumed) {
            [$kind, $id] = explode(':', $key, 2);
            return $consumed->contains(fn (InventoryMovement $movement) =>
                (int) ($kind === 'addon' ? $movement->inventory_addon_definition_id : $movement->inventory_id) === (int) $id);
        }, ARRAY_FILTER_USE_BOTH);
    }

    private function appointmentIsDone(?Appointment $appointment): bool
    {
        return $appointment !== null && trim((string) $appointment->done) === 'انجام شد';
    }

    /**
     * ردیف‌های پورسانت نوبت را از نو می‌سازد. ردیفی که در صفحهٔ حقوق دستی ویرایش
     * یا حذف شده تا وقتی همان خدمت در نوبت هست حفظ می‌شود و فقط تاریخش به‌روز می‌شود.
     */
    private function syncResourceEarningLines(Appointment $appointment): void
    {
        $this->captureReferralCommissionSnapshot($appointment);
        $existing = ResourceEarningLine::query()->where('appointment_id', $appointment->id)->get();
        $kept = $existing
            ->filter(fn (ResourceEarningLine $line) => $line->manually_edited || $line->status !== 'active')
            ->values();
        $obsoleteIds = $existing->pluck('id')->diff($kept->pluck('id'));
        if ($obsoleteIds->isNotEmpty()) {
            ResourceEarningLine::query()->whereIn('id', $obsoleteIds)->delete();
        }

        foreach ($this->resourceEarningPayloads($appointment) as $payload) {
            $key = $this->earningLineKey($payload);
            $index = $kept->search(fn (ResourceEarningLine $line) => $this->earningLineKey($line->toArray()) === $key);
            if ($index === false) {
                ResourceEarningLine::create($payload);
                continue;
            }
            $kept->pull($index)->update(['month' => $payload['month'], 'day_num' => $payload['day_num']]);
        }

        // خدمت حذف‌شده یا نوبتی که دیگر انجام‌شده نیست پورسانتی ندارد.
        $kept->each->delete();
    }

    private function earningLineKey(array $line): string
    {
        return implode('|', [
            $line['resource_type'] ?? '',
            (int) ($line['resource_id'] ?? 0),
            $line['earning_type'] ?? '',
            (int) ($line['inventory_id'] ?? 0),
            (int) ($line['service_line_index'] ?? 0),
            (int) (bool) ($line['is_addon'] ?? false),
            trim((string) ($line['service_name'] ?? '')),
        ]);
    }

    /** پورسانت فقط برای نوبت انجام‌شده و دارای پرداخت ثبت‌شده محاسبه می‌شود؛ مثل کسر موجودی انبار. */
    /** تخمین سود هم فقط وقتی پرداخت ثبت شده باشد؛ بدون پرداخت درصد/پورسانت نداریم. */
    public function estimatedResourceCommission(Appointment $appointment): float
    {
        return (float) collect($this->resourceEarningPayloads($appointment, false))->sum('amount');
    }

    private function resourceEarningPayloads(Appointment $appointment, bool $requireDone = true): array
    {
        if ($requireDone && ! $this->appointmentIsDone($appointment)) {
            return [];
        }

        // تا قبل از ثبت پرداخت، دستمزد پزشک / پورسانت پرسنل / محاسبات وابسته ساخته نمی‌شود.
        if (! app(CustomerTypeResolver::class)->appointmentHasRegisteredPayment($appointment)) {
            return [];
        }

        $lines = $this->appointmentServiceLines($appointment->services ?? [], (float) ($appointment->discount ?? 0));
        if ($lines === []) {
            return [];
        }

        $names = collect($lines)->pluck('name')->filter()->unique()->values();
        $inventories = Inventory::with(['commissions', 'section.commissions', 'section.parent.commissions'])
            ->whereIn('name', $names)
            ->get()
            ->keyBy('name');
        // پورسانت درصدی روی مبلغ واقعاً پرداخت‌شده است؛ سهم هر خط به نسبت خالص کاتالوگ تخصیص می‌یابد.
        $paidTotal = $this->appointmentCommissionPaidAmount($appointment);
        $paidShares = $this->allocatePaidAcrossServiceLines($paidTotal, $lines, $inventories);
        $lines = array_map(function (array $line, int $index) use ($paidShares, $paidTotal) {
            $line['paid_share'] = (float) ($paidShares[$index] ?? 0);
            $line['paid_total'] = $paidTotal;

            return $line;
        }, $lines, array_keys($lines));

        $doctors = Doctor::query()->get()->keyBy(fn (Doctor $doctor) => $this->resourceKey($doctor->name));
        $staff = Staff::query()->get()->keyBy(fn (Staff $item) => $this->resourceKey($item->name));
        $doctorCommissionEnabled = (bool) ($appointment->doctor_commission_enabled ?? true);
        $staffCommissionEnabled = (bool) ($appointment->staff_commission_enabled ?? true);
        $payloads = [];

        foreach ($lines as $line) {
            // جانبی‌های مستقل فقط در مبلغ نوبت اثر دارند و پورسانت ندارند.
            // تعداد صفر در فاکتور مبلغی ندارد، پس پورسانتی هم ندارد.
            if (! empty($line['addon_definition_id']) || $line['quantity'] <= 0) {
                continue;
            }
            $inventory = $inventories->get($line['name']);
            if (! $inventory) {
                continue;
            }

            foreach ([
                ['type' => 'doctor', 'name' => $line['doctor'] ?: $appointment->doctor, 'map' => $doctors],
                ['type' => 'staff', 'name' => $line['consultant'] ?: $appointment->consultant, 'map' => $staff],
            ] as $target) {
                if (($target['type'] === 'doctor' && ! $doctorCommissionEnabled)
                    || ($target['type'] === 'staff' && ! $staffCommissionEnabled)) {
                    continue;
                }
                $resourceName = trim((string) $target['name']);
                if ($resourceName === '') {
                    continue;
                }

                $resource = $target['map']->get($this->resourceKey($resourceName));
                if (! $resource) {
                    continue;
                }

                array_push($payloads, ...$this->preferredCommissionPayloads($appointment, $line, $inventory, $target['type'], $resource));
            }
        }

        array_push($payloads, ...$this->referralCommissionPayloads($appointment, $lines, $inventories));

        return $payloads;
    }

    /**
     * مبلغ پرداخت‌شده نوبت برای مبنای پورسانت — هم‌منطق Time.vue / PayrollSettlement:
     * ledger_total (یا نقد/کارت/چک) + تسویه بدهی + کیف‌پول؛ اگر دفتر خالی بود fallback به amount.
     */
    private function appointmentCommissionPaidAmount(Appointment $appointment): float
    {
        $details = is_array($appointment->payment_details) ? $appointment->payment_details : [];
        $settledDebt = (float) collect($details['debt_payments'] ?? [])
            ->sum(fn ($payment) => max(0, $this->earningMoney(is_array($payment) ? ($payment['amount'] ?? 0) : 0)));

        $recorded = 0.0;
        if (array_key_exists('ledger_total', $details) && $details['ledger_total'] !== null && $details['ledger_total'] !== '') {
            $recorded = max(0, $this->earningMoney($details['ledger_total']));
        } else {
            $breakdown = is_array($details['payment_breakdown'] ?? null) ? $details['payment_breakdown'] : [];
            $breakdownTotal = (float) collect($breakdown)->sum(fn ($amount) => max(0, $this->earningMoney($amount)));
            $recorded = $breakdownTotal > 0
                ? $breakdownTotal
                : max(0, $this->earningMoney($details['cash'] ?? 0)
                    + $this->earningMoney($details['card'] ?? 0)
                    + $this->earningMoney(data_get($details, 'check.amount', 0)));
        }

        $wallet = max(0, $this->earningMoney($appointment->wallet_applied ?? 0));
        $paid = $recorded + $settledDebt + $wallet;

        return $paid > 0 ? $paid : max(0, $this->earningMoney($appointment->amount ?? 0));
    }

    /**
     * تخصیص مبلغ پرداخت‌شده بین خطوط خدمت به نسبت خالص کاتالوگ هر خط (قیمت×تعداد − تخفیف + اضافه‌مبلغ).
     * فقط خطوط قابل‌پورسانت وزن می‌گیرند (جانبی مستقل با addon_definition_id وزن صفر دارد تا پول پرداخت‌شده‌اش
     * به خدمات اصلی برسد؛ خودِ جانبی همچنان ردیف پورسانت نمی‌سازد).
     * خطوط با خالص صفر سهم ندارند؛ اگر همه صفر باشند ولی پرداخت مثبت باشد، سهم مساوی بین خطوط قابل‌پورسانت.
     * باقیماندهٔ گرد کردن ریالی به بزرگ‌ترین وزن داده می‌شود تا جمع سهم‌های قابل‌پورسانت دقیقاً برابر پرداخت شود.
     *
     * @return array<int, float> index => paid share
     */
    private function allocatePaidAcrossServiceLines(float $paid, array $lines, $inventories): array
    {
        $paid = max(0, round($paid));

        $weights = [];
        foreach ($lines as $index => $line) {
            // جانبی مستقل پورسانت ندارد؛ نباید سهم پرداخت را «ببلعد» و از مبنای خدمات اصلی کم کند.
            if (! empty($line['addon_definition_id']) || ($line['quantity'] ?? 0) <= 0) {
                $weights[$index] = 0.0;
                continue;
            }
            $unit = (float) ($inventories->get($line['name'])?->amount ?? 0);
            $gross = $unit * (float) $line['quantity'];
            $discount = min((float) ($line['discount'] ?? 0), $gross);
            $weights[$index] = max(0, $gross + (float) ($line['surcharge'] ?? 0) - $discount);
        }

        $totalWeight = array_sum($weights);
        $shares = array_fill_keys(array_keys($lines), 0.0);
        if ($paid <= 0 || $lines === []) {
            return $shares;
        }

        if ($totalWeight <= 0) {
            $eligible = collect($lines)
                ->filter(fn ($line) => empty($line['addon_definition_id']) && ($line['quantity'] ?? 0) > 0)
                ->keys()
                ->all();
            if ($eligible === []) {
                return $shares;
            }
            $each = intdiv((int) $paid, count($eligible));
            $remainder = (int) $paid - ($each * count($eligible));
            foreach ($eligible as $i => $index) {
                $shares[$index] = $each + ($i === 0 ? $remainder : 0);
            }

            return $shares;
        }

        $raw = [];
        $floored = [];
        $assigned = 0;
        foreach ($weights as $index => $weight) {
            $exact = $paid * $weight / $totalWeight;
            $raw[$index] = $exact;
            $floored[$index] = (int) floor($exact);
            $assigned += $floored[$index];
        }
        $remainder = (int) $paid - $assigned;
        arsort($raw);
        foreach (array_keys($raw) as $index) {
            if ($remainder <= 0) {
                break;
            }
            if (($weights[$index] ?? 0) <= 0) {
                continue;
            }
            $floored[$index]++;
            $remainder--;
        }

        foreach ($floored as $index => $share) {
            $shares[$index] = (float) $share;
        }

        return $shares;
    }

    /**
     * معرف نوبت را یکدست می‌کند: مشتری (بیمار)، پزشک یا پرسنل. نام معرف از دیتابیس خوانده می‌شود و
     * برای معرف مشتری شمارهٔ او هم در referrer_phone می‌ماند تا روند فعلی باشگاه مشتریان تغییر نکند.
     * نوبت‌های قدیمی که فقط شمارهٔ معرف دارند «مشتری» حساب می‌شوند.
     */
    private function normalizeReferrer(array $incoming, ?Appointment $previous): array
    {
        if (! array_key_exists('referrer_type', $incoming) && ! array_key_exists('referrer_phone', $incoming)) {
            return $incoming;
        }
        $type = trim((string) ($incoming['referrer_type'] ?? ''));
        // سلکت گاهی به‌جای شناسه، خودِ آبجکت پزشک/پرسنل را می‌فرستد.
        $rawId = $incoming['referrer_id'] ?? 0;
        if (is_array($rawId)) {
            $rawId = $rawId['id'] ?? 0;
        }
        $id = (int) $rawId;
        $clear = ['referrer_type' => null, 'referrer_id' => null, 'referrer_name' => null, 'referrer_phone' => null];

        if ($type === 'doctor' || $type === 'staff') {
            $resource = $id > 0 ? ($type === 'doctor' ? Doctor::query()->find($id) : Staff::query()->find($id)) : null;
            if ($resource) {
                return [...$incoming, 'referrer_type' => $type, 'referrer_id' => $resource->id, 'referrer_name' => $resource->name, 'referrer_phone' => null];
            }
            // نوع «پزشک» یا «پرسنل» قبل از انتخاب شخص ذخیره می‌شود. پاک کردن نوع، سلکت را
            // در پاسخ ذخیره به «بدون معرف» برمی‌گرداند و معرف انتخاب‌شده ثبت نمی‌شود.
            if ($id <= 0) {
                return [...$incoming, 'referrer_type' => $type, 'referrer_id' => null, 'referrer_name' => null, 'referrer_phone' => null];
            }

            return [...$incoming, ...$clear];
        }

        $patient = null;
        if ($type === 'customer' && $id) {
            $patient = Patient::query()->find($id);
        }
        if (! $patient && in_array($type, ['', 'customer'], true)) {
            $phone = $this->normalizePhoneDigits($incoming['referrer_phone'] ?? '');
            // نوع «مشتری» قبل از انتخاب شخص ذخیره می‌شود. پاک کردن نوع، سلکت را
            // در پاسخ ذخیره به «بدون معرف» برمی‌گرداند، مثل معرف پزشک.
            if ($phone === '' && $type === 'customer' && $id <= 0) {
                return [...$incoming, 'referrer_type' => 'customer', 'referrer_id' => null, 'referrer_name' => null, 'referrer_phone' => null];
            }
            if ($phone === '') return [...$incoming, ...$clear];
            $patient = $this->findPatientByNormalizedPhone($phone);
            if (! $patient) {
                // شماره‌ای که هنوز پرونده ندارد مثل قبل نگه داشته می‌شود.
                return [...$incoming, 'referrer_type' => 'customer', 'referrer_id' => null, 'referrer_name' => null];
            }
        }
        if (! $patient) return [...$incoming, ...$clear];

        // مشتری نمی‌تواند معرف خودش باشد.
        $referred = $this->appointmentPatient((new Appointment())->forceFill([...($previous?->toArray() ?? []), ...$incoming]));
        if ($referred && (int) $referred->id === (int) $patient->id) {
            return [...$incoming, ...$clear];
        }

        return [
            ...$incoming,
            'referrer_type' => 'customer',
            'referrer_id' => $patient->id,
            'referrer_name' => trim(($patient->first_name ?? '').' '.($patient->last_name ?? '')) ?: null,
            'referrer_phone' => $patient->phone ?: ($incoming['referrer_phone'] ?? null),
        ];
    }

    /** درصد یا مبلغ پورسانت معرفیِ معرف پزشک/پرسنل هنگام «انجام شد» روی نوبت ثبت می‌شود تا تغییر بعدی تنظیمات اثر نکند. */
    private function captureReferralCommissionSnapshot(Appointment $appointment): void
    {
        if (! Schema::hasColumn('appointments', 'referral_commission_snapshot')) return;
        $resource = $this->referralResource($appointment);
        if (! $resource || ! $this->appointmentIsDone($appointment)) return;
        $snapshot = $appointment->referral_commission_snapshot;
        if (is_array($snapshot) && ($snapshot['referrer_type'] ?? null) === $appointment->referrer_type && (int) ($snapshot['referrer_id'] ?? 0) === (int) $resource->id) {
            return;
        }
        $snapshot = [
            'referrer_type' => $appointment->referrer_type,
            'referrer_id' => $resource->id,
            'referrer_name' => $resource->name,
            'type' => $resource->referral_commission_type === 'fixed' ? 'fixed' : 'percent',
            'value' => (float) ($resource->referral_commission_value ?? 0),
            'captured_at' => now()->toIso8601String(),
        ];
        Appointment::query()->whereKey($appointment->id)->update(['referral_commission_snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE)]);
        $appointment->setAttribute('referral_commission_snapshot', $snapshot);
    }

    private function referralResource(Appointment $appointment): Doctor|Staff|null
    {
        $id = (int) ($appointment->referrer_id ?? 0);
        if (! $id) return null;

        return match ($appointment->referrer_type) {
            'doctor' => Doctor::query()->find($id),
            'staff' => Staff::query()->find($id),
            default => null,
        };
    }

    /**
     * خلاصهٔ معرف برای گزارش زمان‌بندی. بدون معرف null است.
     * مبلغ فقط بعد از «انجام شد» و پرداخت ثبت‌شده پر می‌شود؛ درصد/مبلغِ تنظیم‌شده همیشه همراه نام می‌آید.
     *
     * @param  \Illuminate\Support\Collection<int, ResourceEarningLine>|null  $earnedLines
     * @param  \Illuminate\Support\Collection<int, Doctor>|null  $doctors
     * @param  \Illuminate\Support\Collection<int, Staff>|null  $staff
     */
    public function scheduleReferrerCommission(Appointment $appointment, $earnedLines = null, $doctors = null, $staff = null): ?array
    {
        $type = trim((string) ($appointment->referrer_type ?? ''));
        $phone = trim((string) ($appointment->referrer_phone ?? ''));
        $name = trim((string) ($appointment->referrer_name ?? ''));
        $id = (int) ($appointment->referrer_id ?? 0);
        if ($type === '' && ($phone !== '' || $id > 0)) {
            $type = 'customer';
        }
        if (! in_array($type, ['customer', 'doctor', 'staff'], true)) {
            return null;
        }
        if ($type === 'customer' && $name === '' && $phone === '' && $id <= 0) {
            return null;
        }
        if (in_array($type, ['doctor', 'staff'], true) && $id <= 0 && $name === '') {
            return null;
        }

        $ready = $this->appointmentIsDone($appointment)
            && app(CustomerTypeResolver::class)->appointmentHasRegisteredPayment($appointment);

        if ($type === 'customer') {
            $settled = $this->scheduleCustomerRewardSettled($appointment);
            $amount = null;
            if ($ready) {
                $amount = (int) round((float) ($appointment->referral_score ?? 0));
                // امتیاز صفر به‌معنی «هنوز تسویه نشده» نیست؛ بعد از تسویه مبلغ را از درصد ذخیره‌شده حساب می‌کنیم.
                if ($settled && $amount <= 0) {
                    $amount = $this->customerReferrerRewardFromRate($appointment);
                }
            }

            return [
                'referrer_id' => $id > 0 ? $id : null,
                'name' => $name !== '' ? $name : 'مشتری معرف',
                'role' => 'مشتری',
                'type' => 'customer',
                'commission_type' => $appointment->referral_commission_type ?: null,
                'commission_value' => (float) ($appointment->referral_commission_value ?? 0),
                'settled' => $settled,
                'amount' => $amount,
            ];
        }

        $resource = match ($type) {
            'doctor' => $doctors ? $doctors->get($id) : Doctor::query()->find($id),
            'staff' => $staff ? $staff->get($id) : Staff::query()->find($id),
            default => null,
        };
        $snapshot = is_array($appointment->referral_commission_snapshot) ? $appointment->referral_commission_snapshot : [];
        $matchesSnapshot = $resource
            && ($snapshot['referrer_type'] ?? null) === $type
            && (int) ($snapshot['referrer_id'] ?? 0) === (int) $resource->id;
        if ($matchesSnapshot) {
            $commissionType = ($snapshot['type'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
            $commissionValue = (float) ($snapshot['value'] ?? 0);
        } elseif ($resource) {
            $commissionType = $resource->referral_commission_type === 'fixed' ? 'fixed' : 'percent';
            $commissionValue = (float) ($resource->referral_commission_value ?? 0);
        } else {
            $commissionType = null;
            $commissionValue = 0.0;
        }

        $amount = null;
        if ($ready) {
            if (! (bool) ($appointment->referral_reward_enabled ?? true) || $commissionValue <= 0) {
                $amount = 0;
            } else {
                if ($earnedLines === null && $appointment->id && Schema::hasTable('resource_earning_lines')) {
                    $earnedLines = ResourceEarningLine::query()
                        ->where('appointment_id', $appointment->id)
                        ->where('earning_type', ResourceEarningLine::REFERRAL_TYPE)
                        ->where('status', 'active')
                        ->get();
                }
                $earnedLines = collect($earnedLines);
                if ($earnedLines->isNotEmpty()) {
                    $amount = (int) round((float) $earnedLines->sum('amount'));
                } else {
                    $serviceLines = $this->appointmentServiceLines($appointment->services ?? [], (float) ($appointment->discount ?? 0));
                    $names = collect($serviceLines)->pluck('name')->filter()->unique()->values();
                    $inventories = $names->isEmpty()
                        ? collect()
                        : Inventory::query()->whereIn('name', $names)->get()->keyBy('name');
                    $amount = (int) round(collect($this->referralCommissionPayloads($appointment, $serviceLines, $inventories))->sum('amount'));
                }
            }
        }

        return [
            'referrer_id' => $id > 0 ? $id : null,
            'name' => $name !== '' ? $name : ($resource->name ?? ($type === 'doctor' ? 'پزشک معرف' : 'پرسنل معرف')),
            'role' => $type === 'doctor' ? 'پزشک' : 'پرسنل',
            'type' => $type,
            'commission_type' => $commissionValue > 0 ? $commissionType : null,
            'commission_value' => $commissionValue,
            'amount' => $amount,
        ];
    }

    /** تسویهٔ کامل از نگاه گزارش: بدهی نوبت صفر است و پرداخت ثبت‌شده به مبلغ خدمات رسیده. */
    private function scheduleCustomerRewardSettled(Appointment $appointment): bool
    {
        if ($this->signedMoneyToInteger($appointment->debt ?? 0) > 0) {
            return false;
        }

        $details = is_array($appointment->payment_details) ? $appointment->payment_details : [];
        $paid = (int) ($details['ledger_total'] ?? 0);
        if ($paid <= 0) {
            $breakdown = is_array($details['payment_breakdown'] ?? null) ? $details['payment_breakdown'] : [];
            $paid = (int) array_sum(array_map(fn ($amount) => max(0, (int) $amount), $breakdown));
        }
        if ($paid <= 0) {
            $paid = (int) (($details['cash'] ?? 0) + ($details['card'] ?? 0) + data_get($details, 'check.amount', 0));
        }
        $paid += (int) collect($details['debt_payments'] ?? [])->sum(fn ($payment) => max(0, (int) ($payment['amount'] ?? 0)));
        $paid += max(0, $this->signedMoneyToInteger($appointment->wallet_applied ?? 0));
        if ($paid <= 0) {
            return false;
        }

        $payable = max(0, $this->signedMoneyToInteger($appointment->amount ?? 0));

        return $payable <= 0 || $paid >= $payable;
    }

    /** وقتی referral_score صفر مانده، مبلغ پاداش را از درصد یا مبلغ ثابتِ ذخیره‌شده روی نوبت می‌سازد. */
    private function customerReferrerRewardFromRate(Appointment $appointment): int
    {
        $type = ($appointment->referral_commission_type ?? '') === 'fixed' ? 'fixed' : 'percent';
        $value = (float) ($appointment->referral_commission_value ?? 0);
        if ($value <= 0) {
            return 0;
        }
        if ($type === 'fixed') {
            return (int) round($value);
        }

        return (int) round(max(0, $this->signedMoneyToInteger($appointment->amount ?? 0)) * $value / 100);
    }

    /** پورسانت معرف را روی پاسخ نوبت می‌گذارد؛ نوبت بدون معرف مقدار null می‌گیرد تا بلوک گزارش پنهان بماند. */
    private function withScheduleReferrerCommission($appointments)
    {
        $appointments = collect($appointments)->filter(fn ($appointment) => $appointment instanceof Appointment)->values();
        if ($appointments->isEmpty()) {
            return $appointments;
        }

        $ids = $appointments->pluck('id')->filter()->map(fn ($id) => (int) $id)->unique()->values();
        $linesByAppointment = collect();
        if ($ids->isNotEmpty() && Schema::hasTable('resource_earning_lines')) {
            $linesByAppointment = ResourceEarningLine::query()
                ->whereIn('appointment_id', $ids)
                ->where('earning_type', ResourceEarningLine::REFERRAL_TYPE)
                ->where('status', 'active')
                ->get()
                ->groupBy(fn (ResourceEarningLine $line) => (int) $line->appointment_id);
        }

        $doctorIds = $appointments->where('referrer_type', 'doctor')->pluck('referrer_id')->filter()->unique()->values();
        $staffIds = $appointments->where('referrer_type', 'staff')->pluck('referrer_id')->filter()->unique()->values();
        $doctors = $doctorIds->isEmpty() ? collect() : Doctor::query()->whereIn('id', $doctorIds)->get()->keyBy('id');
        $staff = $staffIds->isEmpty() ? collect() : Staff::query()->whereIn('id', $staffIds)->get()->keyBy('id');

        return $appointments->each(function (Appointment $appointment) use ($linesByAppointment, $doctors, $staff) {
            $appointment->setAttribute(
                'referrer_commission',
                $this->scheduleReferrerCommission(
                    $appointment,
                    $linesByAppointment->get((int) $appointment->id, collect()),
                    $doctors,
                    $staff
                )
            );
            $appointment->syncOriginalAttribute('referrer_commission');
        });
    }

    /**
     * پورسانت معرفی مشتری برای پزشک یا پرسنل معرف؛ جدا از پورسانت انجام خدمت و با همان قاعدهٔ زمانی آن
     * (نوبت انجام‌شده). مبنای درصدی، مبلغ خدمات بعد از تخفیف است. کانالی که «پاداش معرف پرداخت نشود»
     * دارد پورسانت معرفی هم ندارد.
     */
    private function referralCommissionPayloads(Appointment $appointment, array $lines, $inventories): array
    {
        $resource = $this->referralResource($appointment);
        if (! $resource || ! (bool) ($appointment->referral_reward_enabled ?? true)) return [];

        $snapshot = is_array($appointment->referral_commission_snapshot) ? $appointment->referral_commission_snapshot : [];
        $matchesSnapshot = ($snapshot['referrer_type'] ?? null) === $appointment->referrer_type && (int) ($snapshot['referrer_id'] ?? 0) === (int) $resource->id;
        $type = $matchesSnapshot ? ($snapshot['type'] ?? 'percent') : ($resource->referral_commission_type === 'fixed' ? 'fixed' : 'percent');
        $value = (float) ($matchesSnapshot ? ($snapshot['value'] ?? 0) : ($resource->referral_commission_value ?? 0));
        if ($value <= 0) return [];

        $addonDefinitionIds = collect($lines)->pluck('addon_definition_id')->filter()->unique();
        $addonDefinitions = $addonDefinitionIds->isEmpty() ? collect() : InventoryAddonDefinition::query()
            ->whereIn('id', $addonDefinitionIds)->get()->keyBy('id');
        $gross = 0.0;
        $discount = 0.0;
        $catalogNet = 0.0;
        foreach ($lines as $line) {
            if ($line['quantity'] <= 0) continue;
            $price = $line['addon_definition_id']
                ? (float) ($addonDefinitions->get($line['addon_definition_id'])?->amount ?? 0)
                : (float) ($inventories->get($line['name'])?->amount ?? 0);
            $lineGross = $price * $line['quantity'];
            $lineDiscount = min($line['discount'], $lineGross);
            $gross += $lineGross;
            $discount += $lineDiscount;
            $catalogNet += max(0, $lineGross + $line['surcharge'] - $lineDiscount);
        }
        // پورسانت معرفی درصدی هم از مبلغ پرداخت‌شده است (نه خالص کاتالوگ).
        $paidTotal = array_key_exists('paid_total', $lines[0] ?? [])
            ? (float) $lines[0]['paid_total']
            : $this->appointmentCommissionPaidAmount($appointment);
        $commissionBase = $type === 'fixed' ? 0.0 : $paidTotal;
        $amount = $type === 'fixed' ? $value : $paidTotal * $value / 100;
        if ($amount <= 0) return [];

        $resourceType = $appointment->referrer_type === 'doctor' ? 'doctor' : 'staff';
        $valueLabel = $type === 'fixed' ? number_format($value).' تومان' : "{$value}%";

        return [[
            'appointment_id' => $appointment->id,
            'month' => $appointment->month,
            'day_num' => $appointment->day_num,
            'earned_at' => $appointment->created_at,
            'resource_type' => $resourceType,
            'resource_id' => $resource->id,
            'resource_name' => $resource->name,
            'earning_type' => ResourceEarningLine::REFERRAL_TYPE,
            'inventory_id' => null,
            'inventory_name' => null,
            'service_name' => 'پورسانت معرفی مشتری',
            'service_line_index' => null,
            'is_addon' => false,
            'quantity' => 1,
            'gross_amount' => $gross,
            'discount_amount' => $discount,
            'net_amount' => $paidTotal,
            'material_cost' => 0,
            'commission_base' => $commissionBase,
            'commission_type' => $type,
            'commission_value' => $value,
            'amount' => round($amount),
            'commission_after_materials' => false,
            'commission_customer_scope' => null,
            'appointment_new_customer' => (bool) $appointment->new_customer,
            'calculation_snapshot' => [
                'calculation_source' => 'referral',
                'calculation_source_label' => 'پورسانت معرفی مشتری',
                'commission_basis' => 'paid_amount',
                'commission_basis_label' => 'مبلغ پرداخت‌شده بیمار',
                'appointment_paid_total' => $paidTotal,
                'catalog_net' => $catalogNet,
                'referrer_type' => $resourceType,
                'referred_name' => $appointment->lastname,
                'settings_snapshot' => $matchesSnapshot ? $snapshot : null,
            ],
            'audit_events' => [[
                'event' => 'created_from_appointment',
                'at' => now()->toIso8601String(),
                'user_id' => auth()->id(),
                'user_name' => auth()->user()?->name,
                'appointment_id' => $appointment->id,
                'source' => 'referral',
            ]],
            'description' => "پورسانت معرفی مشتری {$valueLabel} برای {$appointment->lastname}",
        ]];
    }

    private function appointmentServiceLines(array $services, float $appointmentDiscount = 0): array
    {
        // نوبت‌های قدیمی تخفیف را فقط در سطح نوبت دارند؛ صفحهٔ نوبت‌ها آن را روی خدمت اول می‌گذارد.
        $hasLineAdjustment = collect($services)->contains(fn ($service) => is_array($service) && (
            $this->earningMoney($service['discount'] ?? 0) > 0
            || collect($service['addons'] ?? [])->contains(fn ($addon) => is_array($addon) && $this->earningMoney($addon['discount'] ?? 0) > 0)
        ));
        $lines = [];
        foreach (array_values($services) as $index => $service) {
            $service = is_array($service) ? $service : [];
            if ($index === 0 && ! $hasLineAdjustment && $appointmentDiscount > 0) {
                $service['discount'] = $appointmentDiscount;
                $service['adjustment_mode'] = 'discount';
            }
            $lines[] = $this->normalizeEarningServiceLine($service, $index, false);
            foreach (array_values($service['addons'] ?? []) as $addon) {
                $lines[] = $this->normalizeEarningServiceLine(is_array($addon) ? $addon : [], $index, true, $service);
            }
        }

        return collect($lines)->filter(fn ($line) => $line['name'] !== '')->values()->all();
    }

    private function normalizeEarningServiceLine(array $line, int $index, bool $isAddon, array $parent = []): array
    {
        $isSurcharge = ($line['adjustment_mode'] ?? '') === 'surcharge';
        $adjustment = max(0, $this->earningMoney($line['discount'] ?? 0));

        return [
            'name' => trim((string) ($line['name'] ?? '')),
            'addon_definition_id' => ! empty($line['addon_definition_id']) ? (int) $line['addon_definition_id'] : null,
            // تعداد خالی یعنی صفر، همان‌طور که مبلغ نوبت حساب می‌شود؛ فقط داده‌ای که اصلاً cc ندارد یک واحد است.
            'quantity' => max(0, (float) (array_key_exists('cc', $line) ? ($line['cc'] ?? 0) : ($line['quantity'] ?? 1))),
            // فیلد discount در حالت اضافه‌مبلغ، مبلغ اضافه را نگه می‌دارد نه تخفیف را.
            'discount' => $isSurcharge ? 0 : $adjustment,
            'surcharge' => $isSurcharge ? $adjustment : 0,
            'surcharge_for_doctor_commission' => (bool) ($line['surcharge_for_doctor_commission'] ?? false),
            'discount_source' => $isSurcharge ? null : self::normalizeDiscountSource($line['discount_source'] ?? null),
            'doctor' => trim((string) ($line['doctor'] ?? $parent['doctor'] ?? '')),
            'consultant' => trim((string) ($line['consultant'] ?? $parent['consultant'] ?? '')),
            'index' => $index,
            'is_addon' => $isAddon,
        ];
    }

    private function earningMoney(mixed $value): float
    {
        return (float) str_replace([',', '٬', ' '], '', (string) $value);
    }

    private function baseCommissionPayloads(Appointment $appointment, array $line, Inventory $inventory, string $type, Doctor|Staff $resource): array
    {
        // درصد منابع فقط برای نوع مشتری‌ای که برایش درصد تعریف شده اعمال می‌شود.
        if (! $this->resourceReceivesCommission($resource, (bool) $appointment->new_customer)) {
            return [];
        }

        $commissionValue = (float) ($resource->customerCommissionPercent((bool) $appointment->new_customer) ?? 0);
        [$amount, $amounts] = $this->lineCommission($type, 'percent', $commissionValue, $line, $inventory, $resource);
        if ($amount <= 0) {
            return [];
        }

        $resourceLabel = $type === 'doctor' ? 'پورسانت پیش‌فرض پزشک' : 'پورسانت پیش‌فرض پرسنل';

        return [$this->earningPayload(
            $appointment,
            $line,
            $inventory,
            $type,
            $resource,
            'base_commission',
            'percent',
            $commissionValue,
            $amount,
            $amounts,
            "{$resourceLabel} {$commissionValue}% برای {$line['name']}",
            [
                'calculation_source' => 'resource',
                'calculation_source_label' => $resourceLabel,
            ]
        )];
    }

    /**
     * اولویت قطعی: استثنای شخص روی خدمت، سپس (در هر سطح درخت از نزدیک‌ترین)
     * استثنای شخص روی بخش/زیربخش، سپس قانون عمومی همان سطح، سپس درصد پیش‌فرض منابع.
     * قانون‌های ساختار خدمات مستقل از نوع مشتری‌اند و تیک «بعد از کسر مواد» نیرو در همهٔ حالت‌های درصدی اعمال می‌شود.
     */
    private function preferredCommissionPayloads(Appointment $appointment, array $line, Inventory $inventory, string $type, Doctor|Staff $resource): array
    {
        if ($this->resourceInventoryCommissions($inventory, $type, $resource)->isNotEmpty()) {
            return $this->inventoryCommissionPayloads($appointment, $line, $inventory, $type, $resource);
        }

        $sectionRule = $this->resolveSectionCommissionRule($inventory, $type, $resource);
        if ($sectionRule) {
            $commissionType = $sectionRule['type'];
            $value = $sectionRule['value'];
            [$amount, $amounts] = $this->lineCommission($type, $commissionType, $value, $line, $inventory, $resource);
            if ($amount <= 0) {
                return [];
            }

            $source = $sectionRule['source'] ?? 'section';

            return [$this->earningPayload(
                $appointment,
                $line,
                $inventory,
                $type,
                $resource,
                'section_commission',
                $commissionType,
                $value,
                $amount,
                $amounts,
                "{$sectionRule['label']} {$value}".($commissionType === 'percent' ? '%' : ' تومان')." برای {$line['name']}",
                [
                    'calculation_source' => $source,
                    'calculation_source_label' => $sectionRule['label'],
                    'section_id' => $sectionRule['section_id'],
                    'section_name' => $sectionRule['section_name'],
                    'section_level' => $sectionRule['section_level'],
                ]
            )];
        }

        return $this->baseCommissionPayloads($appointment, $line, $inventory, $type, $resource);
    }

    /**
     * نزدیک‌ترین قانون پورسانت روی درخت بخش/زیربخش خدمت را برمی‌گرداند.
     * در هر سطح: اول پورسانت اختصاصی شخص، بعد قانون عمومی همان بخش/زیربخش.
     * @return array{type:string,value:float,label:string,section_id:int,section_name:string,section_level:int,source:string}|null
     */
    private function resolveSectionCommissionRule(Inventory $inventory, string $recipientType, Doctor|Staff $resource): ?array
    {
        $section = $inventory->relationLoaded('section')
            ? $inventory->section
            : ($inventory->section_id
                ? InventorySection::query()->with('commissions')->find($inventory->section_id)
                : null);

        while ($section) {
            if (! $section->relationLoaded('commissions')) {
                $section->load('commissions');
            }

            $level = (int) ($section->level ?? 1);
            $name = trim((string) ($section->name ?? '')) ?: 'بدون نام';
            $personal = $this->resourceSectionCommissions($section, $recipientType, $resource);
            if ($personal->isNotEmpty()) {
                $commission = $personal->first();
                $commissionType = $commission->commission_type === 'fixed' ? 'fixed' : 'percent';

                return [
                    'type' => $commissionType,
                    'value' => (float) ($commission->commission_value ?? 0),
                    'label' => $level <= 1
                        ? "استثنای اختصاصی بخش {$name}"
                        : "استثنای اختصاصی زیربخش {$name}",
                    'section_id' => (int) $section->id,
                    'section_name' => $name,
                    'section_level' => $level,
                    'source' => 'section_exception',
                ];
            }

            $generalType = $section->commission_type;
            if (in_array($generalType, ['percent', 'fixed'], true)) {
                return [
                    'type' => $generalType === 'fixed' ? 'fixed' : 'percent',
                    'value' => (float) ($section->commission_value ?? 0),
                    'label' => $level <= 1
                        ? "پورسانت بخش {$name}"
                        : "پورسانت زیربخش {$name}",
                    'section_id' => (int) $section->id,
                    'section_name' => $name,
                    'section_level' => $level,
                    'source' => 'section',
                ];
            }

            if ($section->relationLoaded('parent')) {
                $section = $section->parent;
                continue;
            }

            $section = $section->parent_id
                ? InventorySection::query()->with('commissions')->find($section->parent_id)
                : null;
        }

        return null;
    }

    /** استثناهای همین نیرو روی یک بخش/زیربخش (همان مدل inventory_commissions). */
    private function resourceSectionCommissions(InventorySection $section, string $type, Doctor|Staff $resource)
    {
        $commissions = $section->relationLoaded('commissions')
            ? $section->commissions
            : $section->commissions()->get();

        $direct = $commissions
            ->where('recipient_type', $type)
            ->filter(fn (InventoryCommission $commission) => $this->commissionMatchesResource($commission, $resource));
        if ($direct->isNotEmpty() || ! $resource->user_id) {
            return $direct;
        }

        return $commissions
            ->where('recipient_type', 'user')
            ->filter(fn (InventoryCommission $commission) => (int) $commission->recipient_id === (int) $resource->user_id);
    }

    private function inventoryCommissionPayloads(Appointment $appointment, array $line, Inventory $inventory, string $type, Doctor|Staff $resource): array
    {
        $commissions = $this->resourceInventoryCommissions($inventory, $type, $resource);
        $payloads = [];

        foreach ($commissions as $commission) {
            $commissionType = $commission->commission_type === 'fixed' ? 'fixed' : 'percent';
            $commissionValue = (float) $commission->commission_value;
            [$amount, $amounts] = $this->lineCommission($type, $commissionType, $commissionValue, $line, $inventory, $resource);
            if ($amount <= 0) {
                continue;
            }

            $payloads[] = $this->earningPayload(
                $appointment,
                $line,
                $inventory,
                $type,
                $resource,
                'inventory_commission',
                $commissionType,
                $commissionValue,
                $amount,
                $amounts,
                "استثنای اختصاصی خدمت {$commissionValue}".($commissionType === 'percent' ? '%' : ' تومان')." برای {$line['name']}",
                [
                    'calculation_source' => 'inventory_exception',
                    'calculation_source_label' => 'استثنای اختصاصی خدمت',
                ]
            );
        }

        return $payloads;
    }

    private function earningPayload(Appointment $appointment, array $line, Inventory $inventory, string $type, Doctor|Staff $resource, string $earningType, string $commissionType, float $commissionValue, float $amount, array $amounts, string $description, array $snapshotOverrides = []): array
    {
        $defaultSource = match (true) {
            $earningType === 'inventory_commission' => ['inventory_exception', 'استثنای اختصاصی خدمت'],
            $earningType === 'section_commission' => [
                $snapshotOverrides['calculation_source'] ?? 'section',
                $snapshotOverrides['calculation_source_label'] ?? 'پورسانت بخش',
            ],
            $earningType === 'inventory_default_commission' => ['inventory', 'پورسانت پیش‌فرض انبار'],
            default => ['resource', $type === 'doctor' ? 'پورسانت پیش‌فرض پزشک' : 'پورسانت پیش‌فرض پرسنل'],
        };

        $calculationSource = $snapshotOverrides['calculation_source'] ?? $defaultSource[0];
        $calculationSourceLabel = $snapshotOverrides['calculation_source_label'] ?? $defaultSource[1];

        return [
            'appointment_id' => $appointment->id,
            'month' => $appointment->month,
            'day_num' => $appointment->day_num,
            'earned_at' => $appointment->created_at,
            'resource_type' => $type,
            'resource_id' => $resource->id,
            'resource_name' => $resource->name,
            'earning_type' => $earningType,
            'inventory_id' => $inventory->id,
            'inventory_name' => $inventory->name,
            'service_name' => $line['name'],
            'service_line_index' => $line['index'],
            'is_addon' => $line['is_addon'],
            'quantity' => $line['quantity'],
            'gross_amount' => $amounts['gross'],
            'discount_amount' => $amounts['discount'],
            'net_amount' => $amounts['net'],
            'material_cost' => $amounts['materials'],
            'commission_base' => $amounts['base'],
            'commission_type' => $commissionType,
            'commission_value' => $commissionValue,
            'amount' => round($amount),
            'commission_after_materials' => (bool) ($resource->commission_after_materials ?? false),
            'commission_customer_scope' => $resource->commission_customer_scope ?? 'both',
            'appointment_new_customer' => (bool) $appointment->new_customer,
            'calculation_snapshot' => array_merge([
                'calculation_source' => $calculationSource,
                'calculation_source_label' => $calculationSourceLabel,
                'commission_basis' => 'paid_amount',
                'commission_basis_label' => 'مبلغ پرداخت‌شده بیمار',
                'appointment_paid_total' => array_key_exists('paid_total', $line) ? (float) $line['paid_total'] : null,
                'paid_share' => $amounts['paid_share'] ?? ($line['paid_share'] ?? null),
                'catalog_net' => $amounts['catalog_net'] ?? null,
                'resource_bonus' => (float) ($resource->customerCommissionPercent((bool) $appointment->new_customer) ?? 0),
                'resource_new_customer_bonus' => $resource->customerCommissionPercent(true),
                'resource_existing_customer_bonus' => $resource->customerCommissionPercent(false),
                'resource_sales_bonus_enabled' => (bool) ($resource->sales_bonus_enabled ?? false),
                'resource_sales_bonus_tiers' => $resource->sales_bonus_tiers ?? [],
                'inventory_amount' => (float) ($inventory->amount ?? 0),
                'inventory_material_price' => (float) ($inventory->price ?? 0),
                'inventory_default_commission_type' => $inventory->default_commission_type,
                'inventory_default_commission_value' => (float) $inventory->default_commission_value,
                'discount_source' => $amounts['discount_source'] ?? null,
                'commission_before_discount' => $amounts['commission_before_discount'] ?? null,
                'doctor_discount_deduction' => $amounts['doctor_discount_deduction'] ?? null,
            ], $snapshotOverrides),
            'audit_events' => [[
                'event' => 'created_from_appointment',
                'at' => now()->toIso8601String(),
                'user_id' => auth()->id(),
                'user_name' => auth()->user()?->name,
                'appointment_id' => $appointment->id,
                'source' => $calculationSource,
            ]],
            'description' => $description,
        ];
    }

    public const DISCOUNT_SOURCES = ['clinic', 'doctor', 'shared'];
    public const FINALIZED_SERVICES_PERMISSION = 'appointments.finalized_services_update';

    private function canEditFinalizedServices(Request $request): bool
    {
        $user = $request->user();

        return ! $user instanceof User || $user->can(self::FINALIZED_SERVICES_PERMISSION);
    }

    private function hasFinalizedServices(mixed $services): bool
    {
        return collect(is_array($services) ? $services : [])
            ->contains(fn ($service) => is_array($service) && filter_var($service['finalized'] ?? false, FILTER_VALIDATE_BOOLEAN));
    }

    /** اطلاعاتی از خدمت که بعد از «ثبت نهایی» قفل می‌شود. */
    private function finalizedServiceSignature(array $service): string
    {
        $scalar = fn ($value) => is_array($value) ? $value : trim((string) ($value ?? ''));
        $pick = fn (array $line, array $keys) => collect($keys)->mapWithKeys(fn ($key) => [$key => $scalar($line[$key] ?? null)])->all();
        $lineKeys = ['name', 'inventory_id', 'addon_definition_id', 'cc', 'discount', 'adjustment_mode', 'discount_source', 'surcharge_for_doctor_commission'];
        $signature = [
            ...$pick($service, [...$lineKeys, 'doctor', 'consultant']),
            'tags' => collect($service['tags'] ?? [])->map(fn ($tag) => trim((string) $tag))->sort()->values()->all(),
            'addons' => collect($service['addons'] ?? [])->filter(fn ($addon) => is_array($addon) && trim((string) ($addon['name'] ?? '')) !== '')
                ->map(fn (array $addon) => $pick($addon, $lineKeys))->values()->all(),
        ];
        $signature['surcharge_for_doctor_commission'] = filter_var($service['surcharge_for_doctor_commission'] ?? false, FILTER_VALIDATE_BOOLEAN) ? '1' : '0';

        return json_encode($signature, JSON_UNESCAPED_UNICODE);
    }

    /**
     * «ثبت نهایی» هر خدمت روی سرور: خدمت نهایی‌شده بدون مجوز «ویرایش خدمات ثبت نهایی‌شده» تغییر، حذف یا
     * بازگشایی نمی‌شود. نام و زمان ثبت‌کننده را خود سرور می‌نویسد و باز کردن قفل در سوابق فعالیت ثبت می‌شود.
     * ثبت نهایی هیچ اثر مالی، انباری یا پاداشی ندارد.
     */
    private function enforceServiceFinalization(array $services, ?Appointment $previous, Request $request): array
    {
        $previousServices = array_values(array_filter(is_array($previous?->services) ? $previous->services : [], 'is_array'));
        $previousById = collect($previousServices)->filter(fn ($line) => ! empty($line['line_id']))->keyBy('line_id');
        $usedIds = [];
        $user = $request->user();
        $canUnlock = $this->canEditFinalizedServices($request);
        $now = now()->toIso8601String();
        $deny = fn (string $name) => abort(403, "خدمت «{$name}» ثبت نهایی شده است؛ ویرایش آن فقط با مجوز «ویرایش خدمات ثبت نهایی‌شده» ممکن است.");

        $explicitIds = collect($services)->map(fn ($service) => is_array($service) ? trim((string) ($service['line_id'] ?? '')) : '')->filter()->flip();
        $services = array_values(array_map(function ($service, $index) use ($previousServices, $explicitIds, &$usedIds) {
            $service = is_array($service) ? $service : [];
            $id = trim((string) ($service['line_id'] ?? ''));
            // صفحه‌ای که هنوز شناسهٔ ردیف را نگرفته، ردیف را به همان جایگاه قبلی‌اش وصل می‌کند.
            if ($id === '' || isset($usedIds[$id])) {
                $candidate = trim((string) ($previousServices[$index]['line_id'] ?? ''));
                $id = $candidate !== '' && ! isset($usedIds[$candidate]) && ! $explicitIds->has($candidate) ? $candidate : '';
            }
            if ($id === '' || isset($usedIds[$id])) $id = (string) Str::uuid();
            $usedIds[$id] = true;
            $service['line_id'] = $id;

            return $service;
        }, $services, array_keys($services)));
        $incomingById = collect($services)->keyBy('line_id');

        foreach ($previousServices as $old) {
            if (! filter_var($old['finalized'] ?? false, FILTER_VALIDATE_BOOLEAN) || empty($old['line_id'])) continue;
            $name = trim((string) ($old['name'] ?? 'خدمت'));
            $current = $incomingById->get($old['line_id']);
            if (! $current) {
                if (! $canUnlock) $deny($name);
                ActivityLogger::manual('finalized_service_removed', 'نوبت‌دهی', $previous, ['service' => $name, 'line' => $old], [], ['line_id' => $old['line_id']]);
                continue;
            }
            $stillFinalized = filter_var($current['finalized'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $changed = $this->finalizedServiceSignature($old) !== $this->finalizedServiceSignature($current);
            if (! $stillFinalized || $changed) {
                if (! $canUnlock) $deny($name);
                ActivityLogger::manual($stillFinalized ? 'finalized_service_changed' : 'finalized_service_unlocked', 'نوبت‌دهی', $previous,
                    ['service' => $name, 'line' => $old], ['service' => trim((string) ($current['name'] ?? $name)), 'line' => $current], ['line_id' => $old['line_id']]);
            }
        }

        return array_map(function (array $service) use ($previousById, $user, $now) {
            $finalized = filter_var($service['finalized'] ?? false, FILTER_VALIDATE_BOOLEAN) && trim((string) ($service['name'] ?? '')) !== '';
            unset($service['finalized_at'], $service['finalized_by_id'], $service['finalized_by_name']);
            $service['finalized'] = $finalized;
            if (! $finalized) return $service;
            $old = $previousById->get($service['line_id']);
            $keep = $old && filter_var($old['finalized'] ?? false, FILTER_VALIDATE_BOOLEAN)
                && $this->finalizedServiceSignature($old) === $this->finalizedServiceSignature($service);

            return [
                ...$service,
                'finalized_at' => $keep ? ($old['finalized_at'] ?? $now) : $now,
                'finalized_by_id' => $keep ? ($old['finalized_by_id'] ?? null) : $user?->id,
                'finalized_by_name' => $keep ? ($old['finalized_by_name'] ?? null) : ($user?->name ?? 'سیستم'),
            ];
        }, $services);
    }

    public static function normalizeDiscountSource(mixed $value): string
    {
        $value = trim((string) $value);

        return in_array($value, self::DISCOUNT_SOURCES, true) ? $value : 'shared';
    }

    /**
     * پورسانت یک ردیف خدمت با درنظرگرفتن منبع تخفیف.
     * مبنا: سهم خط از مبلغ پرداخت‌شده بیمار (نه خالص کاتالوگ).
     * پرسنل (مشاور): درصد از سهم پرداخت.
     * پزشک: «کلینیک» = از سهم پرداخت مقیاس‌شده به قبل از تخفیف؛ «پزشک» = همان منهای کل تخفیف؛
     * «مشترک» = درصد از سهم پرداخت.
     *
     * @return array{0: float, 1: array}
     */
    private function lineCommission(string $type, string $commissionType, float $value, array $line, Inventory $inventory, Doctor|Staff $resource): array
    {
        $afterMaterials = (bool) $resource->commission_after_materials;
        $includeSurcharge = $type !== 'doctor' || $line['surcharge_for_doctor_commission'];
        $amounts = $this->earningAmounts($line, $inventory, $afterMaterials, $includeSurcharge);
        $discounted = $this->calculateCommissionAmount($commissionType, $value, $amounts['base'], $line['quantity']);
        if ($type !== 'doctor' || $amounts['discount'] <= 0) {
            return [$discounted, $amounts];
        }

        $source = self::normalizeDiscountSource($line['discount_source'] ?? null);
        // «قبل از تخفیف» را از روی سهم پرداخت و نسبت ناخالص/خالص کاتالوگ برمی‌گردانیم تا با مبلغ واقعی دریافتی هم‌خوان بماند.
        $preDiscountLine = [...$line, 'discount' => 0];
        if (array_key_exists('paid_share', $line)) {
            $catalogNet = (float) ($amounts['catalog_net'] ?? 0);
            $grossForScale = (float) ($amounts['gross'] ?? 0) + ($includeSurcharge ? (float) ($line['surcharge'] ?? 0) : 0);
            $preDiscountLine['paid_share'] = $catalogNet > 0
                ? max(0, (float) $line['paid_share'] * $grossForScale / $catalogNet)
                : (float) $line['paid_share'];
        }
        $full = $this->earningAmounts($preDiscountLine, $inventory, $afterMaterials, $includeSurcharge);
        $beforeDiscount = $this->calculateCommissionAmount($commissionType, $value, $full['base'], $line['quantity']);
        $amount = match ($source) {
            'clinic' => $beforeDiscount,
            'doctor' => max(0, $beforeDiscount - $amounts['discount']),
            // سهم ثابت هم به نسبت مبلغ پرداختی مشتری از تخفیف سهم می‌برد.
            default => $commissionType === 'fixed'
                ? ($full['net'] > 0 ? $beforeDiscount * $amounts['net'] / $full['net'] : 0)
                : $discounted,
        };
        if ($source !== 'shared') $amounts['base'] = $full['base'];

        return [$amount, [
            ...$amounts,
            'discount_source' => $source,
            'commission_before_discount' => round($beforeDiscount),
            'doctor_discount_deduction' => round(max(0, $beforeDiscount - $amount)),
        ]];
    }

    /**
     * مبالغ خط خدمت برای پورسانت.
     * gross/discount/catalog_net از کاتالوگ‌اند (نمایش و وزن تخصیص)؛
     * net و base از سهم پرداخت‌شدهٔ همان خط می‌آیند (مبلغ واقعی دریافتی).
     * اگر اضافه‌مبلغ برای پزشک در پورسانت نباشد، سهم پرداخت به نسبت خالص بدون اضافه‌مبلغ کوچک می‌شود.
     */
    private function earningAmounts(array $line, Inventory $inventory, bool $afterMaterials, bool $includeSurcharge = true): array
    {
        $gross = (float) ($inventory->amount ?? 0) * $line['quantity'];
        $discount = min($line['discount'], $gross);
        $surcharge = (float) ($line['surcharge'] ?? 0);
        $catalogNetFull = max(0, $gross + $surcharge - $discount);
        $catalogNet = max(0, $gross + ($includeSurcharge ? $surcharge : 0) - $discount);
        $paidShare = array_key_exists('paid_share', $line) ? max(0, (float) $line['paid_share']) : null;
        if ($paidShare !== null) {
            // تخصیص پرداخت با وزن شامل اضافه‌مبلغ است؛ برای پزشک بدون تیک، سهم اضافه‌مبلغ حذف می‌شود.
            $net = (! $includeSurcharge && $catalogNetFull > 0)
                ? max(0, $paidShare * $catalogNet / $catalogNetFull)
                : $paidShare;
        } else {
            // بدون سهم پرداخت (مثلاً محاسبهٔ فروش ماهانه) همان خالص کاتالوگ می‌ماند.
            $net = $catalogNet;
        }
        $materials = (float) ($inventory->price ?? 0) * $line['quantity'];
        $base = $afterMaterials ? max(0, $net - $materials) : $net;

        return [
            'gross' => $gross,
            'discount' => $discount,
            'net' => $net,
            'catalog_net' => $catalogNet,
            'materials' => $materials,
            'base' => $base,
            'paid_share' => $paidShare,
        ];
    }

    private function calculateCommissionAmount(string $type, float $value, float $base, float $quantity): float
    {
        return $type === 'fixed'
            ? max(0, $value) * max(1, $quantity)
            : max(0, $base) * max(0, $value) / 100;
    }

    /**
     * استثناهای همین نیرو روی خدمت. استثنای ثبت‌شده برای خود پزشک یا پرسنل مقدم است؛
     * اگر نبود، استثنای «کاربر سیستم» متصل به همین نیرو اعمال می‌شود.
     */
    private function resourceInventoryCommissions(Inventory $inventory, string $type, Doctor|Staff $resource)
    {
        $direct = $inventory->commissions
            ->where('recipient_type', $type)
            ->filter(fn (InventoryCommission $commission) => $this->commissionMatchesResource($commission, $resource));
        if ($direct->isNotEmpty() || ! $resource->user_id) {
            return $direct;
        }

        return $inventory->commissions
            ->where('recipient_type', 'user')
            ->filter(fn (InventoryCommission $commission) => (int) $commission->recipient_id === (int) $resource->user_id);
    }

    private function commissionMatchesResource(InventoryCommission $commission, Doctor|Staff $resource): bool
    {
        if ($commission->recipient_id && (int) $commission->recipient_id === (int) $resource->id) {
            return true;
        }

        return $this->resourceKey($commission->recipient_name) === $this->resourceKey($resource->name);
    }

    /** اگر برای این نوع مشتری (جدید/قدیمی) درصدی تعریف نشده باشد، هیچ پورسانتی محاسبه نمی‌شود. */
    private function resourceReceivesCommission(Doctor|Staff $resource, bool $newCustomer): bool
    {
        return $resource->receivesCommissionFor($newCustomer);
    }

    private function commissionFlagsForDraft(?Appointment $previous, ?string $source): array
    {
        if ($previous && ($this->resourceKey($previous->source) === $this->resourceKey($source)
            || trim((string) $previous->done) === 'انجام شد')) {
            return [
                'doctor_commission_enabled' => (bool) ($previous->doctor_commission_enabled ?? true),
                'staff_commission_enabled' => (bool) ($previous->staff_commission_enabled ?? true),
                'referral_reward_enabled' => (bool) ($previous->referral_reward_enabled ?? true),
            ];
        }

        return Channel::commissionFlagsForSource($source);
    }

    /** Rebuild persisted earning lines after a channel commission rule changes. */
    public function resyncResourceEarningsForSources(array $sources): void
    {
        $sourceKeys = collect($sources)
            ->map(fn ($source) => $this->resourceKey($source))
            ->filter()
            ->unique()
            ->values();
        if ($sourceKeys->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($sourceKeys) {
            $appointments = Appointment::query()->get()->filter(
                fn (Appointment $appointment) => $sourceKeys->contains($this->resourceKey($appointment->source))
            );
            $months = $appointments->pluck('month')->filter()->unique()->values();
            $appointments->each(fn (Appointment $appointment) => $this->syncResourceEarningLines($appointment));
            $months->each(fn (string $month) => $this->syncMonthlySalesBonusLines($month));
        });
    }

    /** Rebuild every appointment's earning lines after a calculation fix. */
    public function resyncAllResourceEarnings(): int
    {
        return DB::transaction(function () {
            $appointments = Appointment::query()->get();
            $appointments->each(fn (Appointment $appointment) => $this->syncResourceEarningLines($appointment));
            $appointments->pluck('month')->filter()->unique()
                ->each(fn (string $month) => $this->syncMonthlySalesBonusLines($month));

            return $appointments->count();
        });
    }

    private function syncMonthlySalesBonusLines(string $month): void
    {
        // Sales bonuses are derived rows. Rebuild them instead of appending a
        // duplicate every time an appointment or channel rule is saved; a row
        // edited or deleted on the payroll page stays as the manager left it.
        ResourceEarningLine::query()
            ->where('month', $month)
            ->where('earning_type', 'sales_bonus')
            ->where('status', 'active')
            ->where('manually_edited', false)
            ->delete();
        $kept = ResourceEarningLine::query()
            ->where('month', $month)
            ->where('earning_type', 'sales_bonus')
            ->get()
            ->keyBy(fn (ResourceEarningLine $line) => $line->resource_type.'-'.$line->resource_id);

        $resources = collect()
            ->merge(Doctor::query()->where('sales_bonus_enabled', true)->get()->map(fn (Doctor $doctor) => ['doctor', $doctor]))
            ->merge(Staff::query()->where('sales_bonus_enabled', true)->get()->map(fn (Staff $staff) => ['staff', $staff]))
            ->reject(fn (array $item) => $kept->has($item[0].'-'.$item[1]->id));
        if ($resources->isEmpty()) {
            return;
        }

        $salesByResource = $this->monthlyTargetSales($month);
        foreach ($resources as [$type, $resource]) {
            $sales = (float) ($salesByResource[$type.'-'.$resource->id] ?? 0);
            $tier = $this->reachedSalesTier($resource, $sales);
            if (! $tier) {
                continue;
            }

            ResourceEarningLine::create([
                'appointment_id' => null,
                'month' => $month,
                'earned_at' => now(),
                'resource_type' => $type,
                'resource_id' => $resource->id,
                'resource_name' => $resource->name,
                'earning_type' => 'sales_bonus',
                'gross_amount' => $sales,
                'net_amount' => $sales,
                'commission_base' => $sales,
                'commission_type' => 'tier',
                'commission_value' => (float) ($tier['sales_from'] ?? 0),
                'amount' => (float) ($tier['salary_addition'] ?? 0),
                'commission_after_materials' => true,
                'commission_customer_scope' => $resource->commission_customer_scope ?? 'both',
                'calculation_snapshot' => [
                    'monthly_sales' => $sales,
                    'sales_basis' => 'همهٔ خدمات انجام‌شده، بعد از تخفیف و کسر مواد',
                    'matched_tier' => $tier,
                    'all_tiers' => $resource->sales_bonus_tiers ?? [],
                ],
                'description' => 'پاداش پلکانی فروش ماهانه',
            ]);
        }
    }

    /** بالاترین پله‌ای که فروش ماه به آن رسیده است (رسیدن یعنی برابر یا بیشتر). */
    public function reachedSalesTier(Doctor|Staff $resource, float $sales): ?array
    {
        return collect($resource->sales_bonus_tiers ?? [])
            ->filter(fn ($item) => (float) ($item['sales_from'] ?? 0) > 0 && $sales >= (float) ($item['sales_from'] ?? 0))
            ->sortByDesc(fn ($item) => (float) ($item['sales_from'] ?? 0))
            ->first();
    }

    /**
     * فروش ماهانهٔ هر نیرو برای تارگت، با کلید «نوع-شناسه»: همهٔ خدمات نوبت‌های انجام‌شده‌ای که
     * پزشک یا مشاورش بوده (چه پورسانت گرفته باشد چه نه)، بعد از تخفیف، با اضافه‌مبلغ و پس از کسر مواد.
     */
    public function monthlyTargetSales(string $month): array
    {
        $appointments = Appointment::query()->where('month', $month)->get()
            ->filter(fn (Appointment $appointment) => $this->appointmentIsDone($appointment));
        $inventories = Inventory::query()->get()->keyBy('name');
        $doctors = Doctor::query()->get()->keyBy(fn (Doctor $doctor) => $this->resourceKey($doctor->name));
        $staff = Staff::query()->get()->keyBy(fn (Staff $item) => $this->resourceKey($item->name));
        $sales = [];

        foreach ($appointments as $appointment) {
            foreach ($this->appointmentServiceLines($appointment->services ?? [], (float) ($appointment->discount ?? 0)) as $line) {
                $inventory = $inventories->get($line['name']);
                if (! $inventory || ! empty($line['addon_definition_id']) || $line['quantity'] <= 0) {
                    continue;
                }

                $lineSales = $this->earningAmounts($line, $inventory, true)['base'];
                foreach ([
                    ['doctor', $line['doctor'] ?: $appointment->doctor, $doctors],
                    ['staff', $line['consultant'] ?: $appointment->consultant, $staff],
                ] as [$type, $name, $map]) {
                    $resource = $map->get($this->resourceKey($name));
                    if ($resource) {
                        $sales[$type.'-'.$resource->id] = ($sales[$type.'-'.$resource->id] ?? 0) + $lineSales;
                    }
                }
            }
        }

        return $sales;
    }

    /** بعد از تغییر درصد، کسر مواد یا پله‌های تارگت در منابع، فقط ماه جاری دوباره حساب می‌شود. */
    public function resyncMonthEarnings(string $month): int
    {
        return DB::transaction(function () use ($month) {
            $appointments = Appointment::query()->where('month', $month)->get();
            $appointments->each(fn (Appointment $appointment) => $this->syncResourceEarningLines($appointment));
            $this->syncMonthlySalesBonusLines($month);

            return $appointments->count();
        });
    }

    private function resourceKey(?string $name): string
    {
        return mb_strtolower(trim((string) $name));
    }

    private function calculateReferralReward(array $appointment): array
    {
        $settingsRaw = AppSetting::getByKey('referral_wallet_settings', '{}');
        $settings = is_string($settingsRaw) ? json_decode($settingsRaw, true) : $settingsRaw;
        $settings = is_array($settings) ? $settings : [];
        $phone = $this->normalizePhoneDigits($appointment['referrer_phone'] ?? '');
        $referrerType = trim((string) ($appointment['referrer_type'] ?? ''));
        // پاداش کیف پول فقط برای معرفِ «مشتری» است؛ معرف پزشک یا پرسنل پورسانت معرفی می‌گیرد.
        $referrer = match ($referrerType) {
            'customer' => ! empty($appointment['referrer_id']) ? Patient::query()->find((int) $appointment['referrer_id']) : $this->findPatientByNormalizedPhone($phone),
            '' => $this->findPatientByNormalizedPhone($phone),
            default => null,
        };
        $referred = $this->appointmentPatient((new Appointment())->forceFill($appointment));
        if ($referrer && $referred && (int) $referrer->id === (int) $referred->id) $referrer = null;
        $isCompleted = trim((string) ($appointment['done'] ?? '')) === 'انجام شد';
        $isSettled = false;
        $enabled = (bool) ($settings['enabled'] ?? false);
        $services = collect($appointment['services'] ?? []);
        $names = $services->flatMap(fn ($service) => collect([$service['name'] ?? null])
            ->merge(collect($service['addons'] ?? [])->pluck('name')))->filter()->unique()->values();
        $inventory = Inventory::query()->whereIn('name', $names)->get()->keyBy('name');
        $breakdown = [];
        $total = 0;
        $types = [];
        $values = [];

        $received = 0;
        $settledTotal = 0;
        if (! empty($appointment['id'])) {
            $financialQuery = AppointmentFinancialTransaction::query()->where('appointment_id', $appointment['id'])
                ->whereIn('type', ['payment', 'debt_settlement'])->whereNull('voided_at')
                ->whereNull('settled_at');
            $settledTotal = (int) (clone $financialQuery)->sum('amount');
            $received = (int) (clone $financialQuery)->whereNotIn('payment_method', ['بیعانه / کیف پول', 'کیف پول'])->sum('amount');
        }
        if ($received <= 0) {
            $details = is_array($appointment['payment_details'] ?? null) ? $appointment['payment_details'] : [];
            $received = (int) (($details['cash'] ?? 0) + ($details['card'] ?? 0) + data_get($details, 'check.amount', 0));
            $settledTotal = $received + max(0, $this->signedMoneyToInteger($appointment['wallet_applied'] ?? 0));
        }
        $payable = max(0, $this->signedMoneyToInteger($appointment['amount'] ?? 0));
        $isSettled = $this->signedMoneyToInteger($appointment['debt'] ?? 0) === 0 && $payable > 0 && $settledTotal >= $payable;
        $lineNet = function (array $line) use ($inventory): float {
            $gross = (float) ($inventory->get($line['name'] ?? '')?->amount ?? 0) * max((float) ($line['cc'] ?? 1), 1);
            $adjustment = max(0, $this->signedMoneyToInteger($line['discount'] ?? 0));
            return max(0, ($line['adjustment_mode'] ?? '') === 'surcharge' ? $gross + $adjustment : $gross - min($gross, $adjustment));
        };
        $grossTotal = max(1, $services->sum(function ($service) use ($lineNet) {
            $lines = collect([$service])->merge($service['addons'] ?? []);
            return $lines->sum(fn ($line) => $lineNet((array) $line));
        }));
        $overrides = collect($settings['service_overrides'] ?? [])->keyBy(fn ($rule) => (string) ($rule['service_id'] ?? ''));
        $calculate = function (array $serviceLine, string $serviceKey = '') use ($inventory, $settings, $overrides, $received, $grossTotal, $lineNet, &$breakdown, &$total, &$types, &$values) {
            $name = (string) ($serviceLine['name'] ?? '');
            $quantity = max((float) ($serviceLine['cc'] ?? 1), 1);
            $item = $inventory->get($name);
            if (! $item) return;
            $rule = $overrides->get((string) $item->id, []);
            $type = ($rule['type'] ?? $settings['default_type'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
            $value = (float) ($rule['value'] ?? $settings['default_value'] ?? 0);
            $base = $lineNet($serviceLine);
            $lineReceived = (int) round($received * $base / $grossTotal);
            $reward = $type === 'fixed' ? $value * max($quantity, 1) : ($lineReceived * $value / 100);
            $reward = (int) round(max(0, $reward));
            $total += $reward;
            $types[] = $type;
            $values[] = $value;
            $breakdown[] = [
                'service_key' => $serviceKey ?: sha1($name.'|'.count($breakdown)), 'service' => $name, 'quantity' => max($quantity, 1), 'service_amount' => $base,
                'received_amount' => $lineReceived,
                'commission_type' => $type, 'commission_value' => $value, 'reward_amount' => $reward,
            ];
        };

        foreach ($services as $serviceIndex => $service) {
            $calculate((array) $service, 'service-'.$serviceIndex);
            foreach (($service['addons'] ?? []) as $addonIndex => $addon) {
                $calculate((array) $addon, 'service-'.$serviceIndex.'-addon-'.$addonIndex);
            }
        }

        $uniqueTypes = array_values(array_unique($types));
        $uniqueValues = array_values(array_unique($values));
        return [
            'patient' => $referrer,
            'referred_patient' => $referred,
            'amount' => ($enabled && ($appointment['referral_reward_enabled'] ?? true) && $isCompleted && $isSettled && $received > 0 && $referrer) ? $total : 0,
            'received_amount' => $received,
            'expiry_days' => max(1, (int) ($settings['expiry_days'] ?? 30)),
            'type' => count($uniqueTypes) === 1 ? $uniqueTypes[0] : (count($uniqueTypes) ? 'mixed' : null),
            'value' => count($uniqueValues) === 1 ? $uniqueValues[0] : 0,
            'breakdown' => $breakdown,
            'signature' => sha1(json_encode([$phone, $breakdown], JSON_UNESCAPED_UNICODE)),
        ];
    }

    /**
     * مشتری قدیم فقط وقتی است که نوبت قبلی با خدمت و پرداخت ثبت‌شده داشته باشد؛ وگرنه جدید می‌ماند.
     */
    private function resolveAppointmentIsNewCustomer(array $incoming, ?Appointment $previous = null): bool
    {
        return app(CustomerTypeResolver::class)->isNewCustomer(
            $incoming['file_number'] ?? $previous?->file_number,
            $incoming['phone'] ?? $previous?->phone,
            $previous?->id ? (int) $previous->id : null,
            $incoming['month'] ?? $previous?->month,
            isset($incoming['day_num']) ? (int) $incoming['day_num'] : ($previous?->day_num !== null ? (int) $previous->day_num : null),
        );
    }

    /** بعد از تغییر پرداخت، پرچم جدید/قدیم و پورسانت وابسته را برای همان بیمار هم‌تراز می‌کند. */
    private function reclassifyPatientCustomerTypeAndEarnings(Appointment $appointment): void
    {
        $changed = app(CustomerTypeResolver::class)
            ->reclassifyPatientAppointments($appointment->file_number, $appointment->phone);

        $changed
            ->filter(fn (Appointment $row) => $this->appointmentIsDone($row))
            ->each(fn (Appointment $row) => $this->syncResourceEarningLines($row));

        // خود نوبت فعلی ممکن است پرچمش عوض نشده باشد ولی پورسانتش باید با پرچم به‌روز محاسبه شود.
        if ($this->appointmentIsDone($appointment) && ! $changed->contains(fn (Appointment $row) => (int) $row->id === (int) $appointment->id)) {
            $fresh = $appointment->fresh();
            if ($fresh) {
                $this->syncResourceEarningLines($fresh);
            }
        }
    }

    /** Persian/Arabic digits → ASCII and drop separators, so «۰۹۱۲ ۳۴۵ ۶۷۸۹» matches 09123456789. */
    private function normalizePhoneDigits(mixed $value): string
    {
        $digits = strtr(trim((string) $value), [
            '۰'=>'0', '۱'=>'1', '۲'=>'2', '۳'=>'3', '۴'=>'4', '۵'=>'5', '۶'=>'6', '۷'=>'7', '۸'=>'8', '۹'=>'9',
            '٠'=>'0', '١'=>'1', '٢'=>'2', '٣'=>'3', '٤'=>'4', '٥'=>'5', '٦'=>'6', '٧'=>'7', '٨'=>'8', '٩'=>'9',
        ]);

        return preg_replace('/\D+/', '', $digits) ?? '';
    }

    private function findPatientByNormalizedPhone(string $phone): ?Patient
    {
        if ($phone === '') return null;

        $patient = Patient::query()->where('phone', $phone)->first();
        if ($patient) return $patient;

        $column = 'phone';
        foreach (['۰'=>'0', '۱'=>'1', '۲'=>'2', '۳'=>'3', '۴'=>'4', '۵'=>'5', '۶'=>'6', '۷'=>'7', '۸'=>'8', '۹'=>'9', '٠'=>'0', '١'=>'1', '٢'=>'2', '٣'=>'3', '٤'=>'4', '٥'=>'5', '٦'=>'6', '٧'=>'7', '٨'=>'8', '٩'=>'9', ' '=>'', '-'=>''] as $from => $to) {
            $column = "REPLACE({$column}, '{$from}', '{$to}')";
        }

        return Patient::query()->whereRaw("{$column} = ?", [$phone])->first();
    }

    private function appointmentPatient(Appointment $appointment): ?Patient
    {
        // بدون شماره پرونده و تلفن، نوبت به هیچ بیماری وصل نیست؛ وگرنه شرط خالی اولین بیمار را برمی‌گرداند
        // و کیف پول، بدهی و پرداخت‌ها به نام او ثبت می‌شد.
        if (blank($appointment->file_number) && blank($appointment->phone)) {
            return null;
        }

        return Patient::query()->where(function ($query) use ($appointment) {
            if ($appointment->file_number) $query->where('file_number', $appointment->file_number);
            if ($appointment->phone) {
                $appointment->file_number ? $query->orWhere('phone', $appointment->phone) : $query->where('phone', $appointment->phone);
            }
        })->first();
    }

    /** تاریخ واقعی دریافت بیعانه؛ اگر فقط روز باشد برای امروز ساعت فعلی و برای گذشته ظهر همان روز. */
    private function resolveDepositOccurredAt(mixed $value): \Carbon\Carbon
    {
        $raw = trim((string) ($value ?? ''));
        if ($raw === '') return now();
        try {
            $parsed = \Carbon\Carbon::parse($raw);
        } catch (\Throwable) {
            return now();
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            return $parsed->isSameDay(now())
                ? now()
                : $parsed->copy()->setTime(12, 0, 0);
        }

        return $parsed->greaterThan(now()) ? now() : $parsed;
    }

    private function syncWalletTransaction(Request $request, Patient $patient, Appointment $appointment, string $sourceKey, string $sourceType, int $amount, string $description, array $metadata, string $type = 'deposit', $expiresAt = null): WalletTransaction
    {
        $existing = WalletTransaction::query()->where('source_key', $sourceKey)->whereNull('reversed_at')->lockForUpdate()->first();
        if ($existing && (int) $existing->patient_id === (int) $patient->id && (int) $existing->amount === $amount
            && data_get($existing->metadata, 'signature') === ($metadata['signature'] ?? null)) {
            $existing->update(['appointment_id' => $appointment->id]);
            if ($expiresAt) $existing->update(['expires_at' => $expiresAt]);
            return $existing;
        }
        if ($existing) $this->reverseWalletTransaction($request, $existing, 'اصلاح نوبت یا خدمات');

        return WalletTransaction::create([
            'patient_id' => $patient->id, 'type' => $type, 'amount' => $amount,
            'description' => $description, 'source_type' => $sourceType, 'source_key' => $sourceKey,
            'appointment_id' => $appointment->id, 'created_by' => $request->user()?->id, 'metadata' => $metadata,
            'occurred_at' => now(), 'expires_at' => $expiresAt,
        ]);
    }

    private function reverseWalletTransaction(Request $request, WalletTransaction $transaction, string $reason): void
    {
        if ($transaction->reversed_at) return;
        $reverse = WalletTransaction::create([
            'patient_id' => $transaction->patient_id,
            'type' => $transaction->type === 'deposit' ? 'withdraw' : 'deposit',
            'amount' => $transaction->amount,
            'description' => "برگشت: {$transaction->description}",
            'source_type' => 'reversal',
            'source_key' => $transaction->source_key.'|reversal|'.now()->format('YmdHisv'),
            'appointment_id' => $transaction->appointment_id,
            'reversed_transaction_id' => $transaction->id,
            'created_by' => $request->user()?->id,
            'metadata' => ['reason' => $reason, 'original' => $transaction->metadata],
        ]);
        $transaction->update(['reversed_at' => now(), 'reversed_transaction_id' => $reverse->id]);
    }

    public function patientHistory(Request $request)
    {
        $query = Appointment::query();

        if ($request->filled('file_number')) {
            $query->where('file_number', $request->file_number);
        }

        if ($request->filled('phone')) {
            $query->orWhere('phone', $request->phone);
        }

        $columns = [
            'id',
            'month',
            'day_num',
            'lastname',
            'phone',
            'file_number',
            'time',
            'status',
            'arrived_at',
            'done',
            'completed_at',
            'source',
            'services',
            'service_types',
            'amount',
            'debt',
            'payment_method',
            'payment_account',
            'payment_details',
            'payment_link',
            'payment_link_sent_count',
            'payment_link_last_sent_at',
            'referrer_phone',
            'referral_score',
            'discount',
            'original_amount',
            'description',
            'doctor_note',
            'created_at',
        ];

        if ($request->filled('per_page')) {
            $perPage = min(50, max(5, (int) $request->integer('per_page', 15)));
            $page = max(1, (int) $request->integer('page', 1));
            $total = (clone $query)->count();
            $items = $query
                ->orderByDesc('created_at')
                ->skip(($page - 1) * $perPage)
                ->take($perPage)
                ->get($columns);

            $items = $this->withPatientHistorySections($items);
            $items = $this->withPatientHistoryRegistrationMeta($items);
            app(AppointmentAutomaticSmsService::class)->decorateAppointments($items);

            return response()->json([
                'data' => $this->hideAppointmentPhones($items, $request),
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'has_more' => ($page * $perPage) < $total,
            ]);
        }

        $items = $query
            ->orderByDesc('created_at')
            ->get($columns);

        $items = $this->withPatientHistorySections($items);
        $items = $this->withPatientHistoryRegistrationMeta($items);
        app(AppointmentAutomaticSmsService::class)->decorateAppointments($items);

        return response()->json($this->hideAppointmentPhones($items, $request));
    }

    /** Resolve every saved service path, including appointments with multiple sections. */
    private function withPatientHistorySections($appointments)
    {
        $appointments = collect($appointments);
        if ($appointments->isEmpty()) return $appointments;

        $sections = InventorySection::query()
            ->get(['id', 'parent_id', 'name'])
            ->keyBy('id');

        return $appointments->each(function (Appointment $appointment) use ($sections) {
            $paths = [];
            $usedRoots = [];
            foreach ($appointment->services ?: [] as $service) {
                if (! is_array($service)) continue;
                $sectionId = $service['section_id'] ?? $service['sectionId'] ?? null;
                $names = [];
                $seen = [];
                while ($sectionId && ! isset($seen[$sectionId]) && ($section = $sections->get($sectionId))) {
                    $seen[$sectionId] = true;
                    array_unshift($names, $section->name);
                    $sectionId = $section->parent_id;
                }
                if (! $names) {
                    $names = array_values(array_filter([
                        $service['section'] ?? null,
                        $service['subsection'] ?? null,
                    ]));
                }
                if (! $names) continue;
                $root = $names[0];
                $subsection = implode(' / ', array_slice($names, 1));
                $usedRoots[$root] = true;
                $paths[$root.'|'.$subsection] = [
                    'section' => $root,
                    'subsection' => $subsection,
                ];
            }

            foreach ($appointment->service_types ?: [] as $rootId) {
                $root = $sections->get($rootId);
                if (! $root || isset($usedRoots[$root->name])) continue;
                $usedRoots[$root->name] = true;
                $paths[$root->name.'|'] = [
                    'section' => $root->name,
                    'subsection' => '',
                ];
            }

            $appointment->setAttribute('history_section_paths', array_values($paths));
        });
    }

    /**
     * اطلاعات ثبت اولیهٔ نوبت را فقط برای راهنمای hover سوابق برمی‌گرداند.
     */
    private function withPatientHistoryRegistrationMeta($appointments)
    {
        // Batch saves build their response as a plain PHP array, while list
        // endpoints pass an Eloquent collection. Normalize both shapes before
        // using collection operations such as pluck()/each().
        $appointments = collect($appointments);
        $appointmentIds = $appointments->pluck('id')->filter()->values();
        if ($appointmentIds->isEmpty()) {
            return $appointments;
        }

        $logs = ActivityLog::query()
            ->where('subject_type', Appointment::class)
            ->whereIn('event', ['created', 'updated'])
            ->whereIn('subject_id', $appointmentIds)
            ->orderBy('id')
            ->get(['subject_id', 'event', 'user_name', 'created_at'])
            ->groupBy('subject_id');

        return $appointments->each(function (Appointment $appointment) use ($logs) {
            $appointmentLogs = $logs->get($appointment->id, collect());
            $created = $appointmentLogs->firstWhere('event', 'created');
            $updated = $appointmentLogs->where('event', 'updated')->last();
            $appointment->setAttribute('registered_by', $created?->user_name ?: null);
            $appointment->setAttribute('registered_at', $created?->created_at?->toDateTimeString() ?: $appointment->created_at?->toDateTimeString());
            $appointment->setAttribute('last_edited_by', $updated?->user_name ?: null);
            $appointment->setAttribute('last_edited_at', $updated?->created_at?->toDateTimeString());
        });
    }
}
