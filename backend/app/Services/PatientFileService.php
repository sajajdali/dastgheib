<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\PatientFileInvitation;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class PatientFileService
{
    public const TOGGLEABLE_PROFILE_FIELDS = [
        'national_id' => false,
        'foreign_national_code' => false,
        'marriage_date' => false,
        'marital_status' => false,
        'education' => false,
        'father_name' => false,
        'second_phone' => false,
        'address' => false,
        'city' => false,
        'weight' => false,
    ];

    public const DEFAULT_EDUCATION_OPTIONS = [
        'سیکل',
        'دیپلم',
        'کاردانی',
        'لیسانس',
        'فوق لیسانس',
        'دکتری',
        'تحصیلات تکمیلی',
    ];

    public function profileFields(): array
    {
        if (! Schema::hasTable('app_settings')) {
            return self::TOGGLEABLE_PROFILE_FIELDS;
        }

        $raw = AppSetting::getByKey('profile_fields');
        $decoded = $raw;

        if (is_string($decoded)) {
            $decoded = json_decode($decoded, true);
            if (is_string($decoded)) {
                $decoded = json_decode($decoded, true);
            }
        }

        return array_merge(
            self::TOGGLEABLE_PROFILE_FIELDS,
            is_array($decoded) ? array_map(fn ($value) => (bool) $value, $decoded) : [],
        );
    }

    public function requiredFields(): array
    {
        if (! Schema::hasTable('app_settings')) {
            return [];
        }

        $raw = AppSetting::getByKey('patient_required_fields', '{}');
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;

        return is_array($decoded)
            ? array_map(fn ($value) => (bool) $value, $decoded)
            : [];
    }

    public function educationOptions(): array
    {
        if (! Schema::hasTable('app_settings')) {
            return self::DEFAULT_EDUCATION_OPTIONS;
        }

        $raw = AppSetting::getByKey('education_options');
        $stored = is_string($raw) ? json_decode($raw, true) : $raw;

        if (! is_array($stored) || $stored === []) {
            return self::DEFAULT_EDUCATION_OPTIONS;
        }

        $options = collect($stored)
            ->filter(fn ($option) => is_string($option))
            ->map(fn (string $option) => trim($option))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return $options ?: self::DEFAULT_EDUCATION_OPTIONS;
    }

    public const LANDING_FIELD_VISIBILITY_KEY = 'patient_file_landing_fields';

    /**
     * Catalog of patient self-fill (SMS landing) fields.
     * `file_number` is excluded because the backend allocates it automatically.
     *
     * @return array<int, array<string, mixed>>
     */
    public function landingFieldCatalog(): array
    {
        $educationOptions = $this->educationOptions();

        return [
            ['key' => 'first_name', 'label' => 'نام', 'type' => 'text', 'max_length' => 255, 'placeholder' => 'نام خود را وارد کنید'],
            ['key' => 'last_name', 'label' => 'نام خانوادگی', 'type' => 'text', 'max_length' => 255, 'placeholder' => 'نام خانوادگی خود را وارد کنید'],
            ['key' => 'phone', 'label' => 'شماره تماس', 'type' => 'tel', 'max_length' => 11, 'inputmode' => 'tel', 'placeholder' => 'مثلاً 09123456789'],
            ['key' => 'gender', 'label' => 'جنسیت', 'type' => 'select', 'options' => ['زن', 'مرد']],
            ['key' => 'birth_date', 'label' => 'تاریخ تولد', 'type' => 'jalali_date', 'placeholder' => 'مثلاً ۱۳۷۰/۰۵/۱۲'],
            ['key' => 'area', 'label' => 'محدوده سکونت', 'type' => 'text', 'max_length' => 255, 'placeholder' => 'محله یا محدوده سکونت'],
            ['key' => 'city', 'label' => 'شهر', 'type' => 'city', 'toggleable' => true, 'placeholder' => 'انتخاب شهر'],
            ['key' => 'financial_status', 'label' => 'وضعیت مالی', 'type' => 'select', 'options' => ['ضعیف', 'متوسط', 'خوب', 'عالی']],
            ['key' => 'national_id', 'label' => 'کد ملی', 'type' => 'text', 'toggleable' => true, 'max_length' => 20, 'inputmode' => 'numeric', 'placeholder' => 'کد ملی ۱۰ رقمی'],
            ['key' => 'foreign_national_code', 'label' => 'کد اتباع', 'type' => 'text', 'toggleable' => true, 'max_length' => 30, 'inputmode' => 'numeric', 'placeholder' => 'کد اتباع خارجی'],
            ['key' => 'father_name', 'label' => 'نام پدر', 'type' => 'text', 'toggleable' => true, 'max_length' => 255, 'placeholder' => 'نام پدر'],
            ['key' => 'marital_status', 'label' => 'وضعیت تأهل', 'type' => 'select', 'toggleable' => true, 'options' => ['مجرد', 'متاهل']],
            ['key' => 'marriage_date', 'label' => 'تاریخ ازدواج', 'type' => 'jalali_date', 'toggleable' => true, 'placeholder' => 'مثلاً ۱۳۹۸/۰۴/۱۰'],
            ['key' => 'education', 'label' => 'تحصیلات', 'type' => 'select', 'toggleable' => true, 'options' => $educationOptions],
            ['key' => 'weight', 'label' => 'وزن (کیلوگرم)', 'type' => 'decimal', 'toggleable' => true, 'max_length' => 6, 'inputmode' => 'decimal', 'placeholder' => 'مثلاً ۶۵'],
            ['key' => 'second_phone', 'label' => 'شماره تماس دوم', 'type' => 'tel', 'toggleable' => true, 'max_length' => 11, 'inputmode' => 'tel', 'placeholder' => 'شماره تماس دوم (۱۱ رقم)'],
            ['key' => 'patient_history', 'label' => 'تیپ شخصیتی', 'type' => 'textarea', 'placeholder' => 'توضیحات تیپ شخصیتی'],
            ['key' => 'medical_history', 'label' => 'سوابق پزشکی', 'type' => 'textarea', 'placeholder' => 'بیماری‌ها، حساسیت‌ها یا داروهای مصرفی'],
            ['key' => 'address', 'label' => 'آدرس محل سکونت', 'type' => 'textarea', 'toggleable' => true, 'placeholder' => 'آدرس کامل محل سکونت'],
        ];
    }

    /**
     * Per-field visibility on the SMS patient self-fill page. Missing keys default to enabled.
     *
     * @return array<string, bool>
     */
    public function landingFieldVisibility(): array
    {
        $defaults = [];
        foreach ($this->landingFieldCatalog() as $field) {
            $defaults[$field['key']] = true;
        }

        if (! Schema::hasTable('app_settings')) {
            return $defaults;
        }

        $raw = AppSetting::getByKey(self::LANDING_FIELD_VISIBILITY_KEY);
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
        if (is_string($decoded)) {
            $decoded = json_decode($decoded, true);
        }
        if (! is_array($decoded)) {
            return $defaults;
        }

        $stored = [];
        foreach ($decoded as $key => $value) {
            if (! is_string($key) || ! array_key_exists($key, $defaults)) {
                continue;
            }
            $stored[$key] = (bool) $value;
        }

        return array_merge($defaults, $stored);
    }

    /**
     * Live patient-file field definitions for the SMS self-fill page.
     * Honors پرونده profile toggles plus patient_file_landing_fields visibility.
     *
     * @return array<int, array<string, mixed>>
     */
    public function landingFields(): array
    {
        $profileFields = $this->profileFields();
        $requiredFields = $this->requiredFields();
        $visibility = $this->landingFieldVisibility();

        $enabled = [];
        foreach ($this->landingFieldCatalog() as $field) {
            $isToggleable = (bool) ($field['toggleable'] ?? false);
            if ($isToggleable && empty($profileFields[$field['key']])) {
                continue;
            }
            if (empty($visibility[$field['key']])) {
                continue;
            }

            $enabled[] = [
                'key' => $field['key'],
                'label' => $field['label'],
                'type' => $field['type'],
                'required' => ! empty($requiredFields[$field['key']]),
                'options' => $field['options'] ?? [],
                'max_length' => $field['max_length'] ?? null,
                'inputmode' => $field['inputmode'] ?? null,
                'placeholder' => $field['placeholder'] ?? '',
            ];
        }

        return $enabled;
    }

    /**
     * Active required field keys derived from «تنظیمات داخلی ← پرونده»
     * (enabled toggleable fields intersected with `patient_required_fields`).
     *
     * @return array<int, string>
     */
    public function requiredActiveFieldKeys(): array
    {
        $required = [];
        foreach ($this->landingFields() as $field) {
            if (! empty($field['required'])) {
                $required[] = $field['key'];
            }
        }

        return $required;
    }

    /**
     * Missing required fields for a patient file, aligned with `parvande.vue`
     * (requires an existing file with `file_number` plus every active required field).
     *
     * @param  array<int, string>|null  $requiredKeys
     * @return array<int, string>
     */
    public function missingRequiredFields(?Patient $patient, ?array $requiredKeys = null): array
    {
        $requiredKeys ??= $this->requiredActiveFieldKeys();

        if (! $patient) {
            return array_values(array_unique(array_merge(['file_number'], $requiredKeys)));
        }

        $missing = [];
        if (trim((string) ($patient->file_number ?? '')) === '') {
            $missing[] = 'file_number';
        }

        foreach ($requiredKeys as $key) {
            $value = $patient->{$key} ?? null;
            if ($value === null || trim((string) $value) === '') {
                $missing[] = $key;
            }
        }

        return $missing;
    }

    /**
     * Whether the patient has an existing پرونده with `file_number` and every
     * clinic-configured active required field populated.
     *
     * @param  array<int, string>|null  $requiredKeys
     */
    public function isPatientFileComplete(?Patient $patient, ?array $requiredKeys = null): bool
    {
        return $patient !== null && $this->missingRequiredFields($patient, $requiredKeys) === [];
    }

    /**
     * Attach live patient-file flags plus identity meta used by نوبت‌دهی rows
     * (`has_patient_file`, `patient_file_complete`, `patient_id`, photo URLs, CIP level)
     * using normalized `file_number`, normalized `phone`, and linked invitations.
     *
     * @param  iterable<mixed>  $appointments
     */
    public function decorateAppointmentsCompleteness(iterable $appointments): void
    {
        $list = collect($appointments)
            ->filter(fn ($item) => $item instanceof Appointment)
            ->values();

        if ($list->isEmpty()) {
            return;
        }

        if (
            ! Schema::hasTable('patients')
            || ! Schema::hasColumn('patients', 'file_number')
            || ! Schema::hasColumn('patients', 'phone')
        ) {
            $list->each(fn (Appointment $appointment) => $this->clearAppointmentPatientMeta($appointment));

            return;
        }

        $requiredKeys = $this->requiredActiveFieldKeys();

        $fileNumbers = $list
            ->map(fn (Appointment $appointment) => $this->normalizeDigits($appointment->file_number ?? ''))
            ->filter()
            ->unique()
            ->values();

        $phones = $list
            ->map(fn (Appointment $appointment) => $this->normalizeDigits($appointment->phone ?? ''))
            ->filter()
            ->unique()
            ->values();

        $byFileNumber = collect();
        $byPhone = collect();

        if ($fileNumbers->isNotEmpty() || $phones->isNotEmpty()) {
            $patients = Patient::query()
                ->where(function ($query) use ($fileNumbers, $phones) {
                    if ($fileNumbers->isNotEmpty()) {
                        $placeholders = implode(',', array_fill(0, $fileNumbers->count(), '?'));
                        $query->whereRaw($this->normalizedDigitColumn('file_number')." IN ({$placeholders})", $fileNumbers->all());
                    }
                    if ($phones->isNotEmpty()) {
                        $placeholders = implode(',', array_fill(0, $phones->count(), '?'));
                        $method = $fileNumbers->isNotEmpty() ? 'orWhereRaw' : 'whereRaw';
                        $query->{$method}($this->normalizedDigitColumn('phone')." IN ({$placeholders})", $phones->all());
                    }
                })
                ->get();

            foreach ($patients as $patient) {
                $normFile = $this->normalizeDigits($patient->file_number ?? '');
                if ($normFile !== '' && ! $byFileNumber->has($normFile)) {
                    $byFileNumber->put($normFile, $patient);
                }
                $normPhone = $this->normalizeDigits($patient->phone ?? '');
                if ($normPhone !== '' && ! $byPhone->has($normPhone)) {
                    $byPhone->put($normPhone, $patient);
                }
            }
        }

        $unresolvedIds = $list
            ->filter(function (Appointment $appointment) use ($byFileNumber, $byPhone): bool {
                $normFile = $this->normalizeDigits($appointment->file_number ?? '');
                $normPhone = $this->normalizeDigits($appointment->phone ?? '');
                $patient = ($normFile !== '' ? $byFileNumber->get($normFile) : null)
                    ?? ($normPhone !== '' ? $byPhone->get($normPhone) : null);

                return $patient === null && $appointment->getKey() !== null;
            })
            ->pluck('id')
            ->filter()
            ->values();

        $byAppointmentId = collect();
        if ($unresolvedIds->isNotEmpty() && Schema::hasTable('patient_file_invitations')) {
            $invites = PatientFileInvitation::query()
                ->whereIn('appointment_id', $unresolvedIds)
                ->whereNotNull('patient_id')
                ->with('patient')
                ->get();

            foreach ($invites as $invite) {
                if ($invite->patient) {
                    $byAppointmentId->put((int) $invite->appointment_id, $invite->patient);
                }
            }
        }

        foreach ($list as $appointment) {
            $normFile = $this->normalizeDigits($appointment->file_number ?? '');
            $normPhone = $this->normalizeDigits($appointment->phone ?? '');
            $patient = ($normFile !== '' ? $byFileNumber->get($normFile) : null)
                ?? ($normPhone !== '' ? $byPhone->get($normPhone) : null)
                ?? ($appointment->getKey() ? $byAppointmentId->get((int) $appointment->getKey()) : null);

            $this->applyAppointmentPatientMeta(
                $appointment,
                $patient,
                $this->isPatientFileComplete($patient, $requiredKeys)
            );
        }
    }

    /**
     * Clear patient-linked display fields when no matching پرونده exists.
     */
    private function clearAppointmentPatientMeta(Appointment $appointment): void
    {
        $this->applyAppointmentPatientMeta($appointment, null, false);
    }

    /**
     * Copy live پرونده identity onto an appointment for list/show/realtime payloads.
     */
    private function applyAppointmentPatientMeta(
        Appointment $appointment,
        ?Patient $patient,
        bool $patientFileComplete
    ): void {
        $appointment->setAttribute('has_patient_file', $patient !== null);
        $appointment->setAttribute('patient_file_complete', $patientFileComplete);
        $appointment->setAttribute('patient_id', $patient?->id);
        $appointment->setAttribute('profile_thumbnail_url', $patient?->profile_thumbnail_url);
        $appointment->setAttribute('profile_photo_url', $patient?->profile_photo_url);
        $appointment->setAttribute('avatar_url', $patient?->avatar_url);
        $appointment->setAttribute('customer_level', $patient?->customer_level ?? 'silver');
        $appointment->setAttribute('wallet_balance', $patient?->wallet_balance ?? 0);
        $appointment->setAttribute('patient_outstanding_debt', $patient?->outstanding_debt ?? 0);
    }

    public function normalizeRequestDigits(Request $request): void
    {
        $fields = ['file_number', 'phone', 'second_phone', 'national_id', 'foreign_national_code', 'birth_date', 'marriage_date', 'weight'];
        $normalized = [];
        foreach ($fields as $field) {
            if ($request->has($field)) {
                $value = $this->normalizeDigits($request->input($field));
                if ($field === 'weight') {
                    $value = str_replace(['٫', '/', ','], '.', $value);
                }
                $normalized[$field] = $value === '' ? null : $value;
            }
        }
        $request->merge($normalized);
        if ($request->filled('birth_date')) {
            $request->merge(['birth_date' => $this->normalizeBirthDateForStorage((string) $request->input('birth_date'))]);
        }
    }

    /** Convert the Persian date-picker value to the Gregorian DATE stored by MySQL. */
    public function normalizeBirthDateForStorage(string $value): string
    {
        $normalized = str_replace('/', '-', $this->normalizeDigits($value));
        if (! preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $normalized, $parts)) {
            throw ValidationException::withMessages(['birth_date' => 'تاریخ تولد معتبر نیست.']);
        }

        [$year, $month, $day] = [(int) $parts[1], (int) $parts[2], (int) $parts[3]];
        if ($year >= 1700) {
            if (! checkdate($month, $day, $year)) {
                throw ValidationException::withMessages(['birth_date' => 'تاریخ تولد معتبر نیست.']);
            }
            return sprintf('%04d-%02d-%02d', $year, $month, $day);
        }

        $maxDay = $month <= 6 ? 31 : 30;
        if ($year < 1200 || $year > 1600 || $month < 1 || $month > 12 || $day < 1 || $day > $maxDay) {
            throw ValidationException::withMessages(['birth_date' => 'تاریخ تولد شمسی معتبر نیست.']);
        }

        $jy = $year + 1595;
        $days = -355668 + (365 * $jy) + (intdiv($jy, 33) * 8)
            + intdiv(($jy % 33) + 3, 4) + $day
            + ($month < 7 ? ($month - 1) * 31 : (($month - 7) * 30) + 186);
        $gy = 400 * intdiv($days, 146097);
        $days %= 146097;
        if ($days > 36524) {
            $gy += 100 * intdiv(--$days, 36524);
            $days %= 36524;
            if ($days >= 365) {
                $days++;
            }
        }
        $gy += 4 * intdiv($days, 1461);
        $days %= 1461;
        if ($days > 365) {
            $gy += intdiv($days - 1, 365);
            $days = ($days - 1) % 365;
        }
        $gd = $days + 1;
        $monthDays = [0, 31, (($gy % 4 === 0 && $gy % 100 !== 0) || $gy % 400 === 0) ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
        for ($gm = 1; $gm <= 12 && $gd > $monthDays[$gm]; $gm++) {
            $gd -= $monthDays[$gm];
        }

        return sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
    }

    public function normalizeDigits(mixed $value): string
    {
        return strtr(trim((string) $value), [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
    }

    public function normalizedDigitColumn(string $column): string
    {
        $expression = $column;
        foreach ([
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ] as $from => $to) {
            $expression = "REPLACE({$expression}, '{$from}', '{$to}')";
        }

        return $expression;
    }

    public const FILE_NUMBER_SEQUENCE_KEY = 'patient_file_number_next';

    /** Gap used to treat a file_number as an outlier relative to the normal band / sequence. */
    public const FILE_NUMBER_OUTLIER_GAP = 10000;

    public function parseFileNumberInt(?string $fileNumber): int
    {
        $digits = preg_replace('/\D+/', '', $this->normalizeDigits((string) $fileNumber)) ?? '';
        if ($digits === '') {
            return 0;
        }
        if (strlen($digits) > 12) {
            return PHP_INT_MAX;
        }

        return (int) $digits;
    }

    public function fileNumberTaken(string $fileNumber): bool
    {
        return Patient::withTrashed()->where('file_number', $fileNumber)->exists();
    }

    /**
     * Highest file_number in the contiguous/normal band (skips huge manual outliers).
     */
    public function normalBandMaxFileNumber(): int
    {
        $numbers = Patient::withTrashed()
            ->whereNotNull('file_number')
            ->where('file_number', '!=', '')
            ->pluck('file_number')
            ->map(fn ($value) => $this->parseFileNumberInt($value))
            ->filter(fn ($value) => $value > 0 && $value < PHP_INT_MAX)
            ->unique()
            ->sort()
            ->values();

        if ($numbers->isEmpty()) {
            return 0;
        }

        $maxNormal = (int) $numbers->first();
        foreach ($numbers as $number) {
            $number = (int) $number;
            if ($number <= $maxNormal) {
                continue;
            }
            if (($number - $maxNormal) > self::FILE_NUMBER_OUTLIER_GAP) {
                continue;
            }
            $maxNormal = $number;
        }

        return $maxNormal;
    }

    public function suspiciousFileNumberThreshold(?int $reference = null): int
    {
        $reference = max(1, $reference ?? $this->normalBandMaxFileNumber(), $this->peekSequenceNext() - 1);

        return max($reference + self::FILE_NUMBER_OUTLIER_GAP, $reference * 10);
    }

    public function isSuspiciouslyLargeFileNumber(string $fileNumber, ?int $reference = null): bool
    {
        $number = $this->parseFileNumberInt($fileNumber);

        return $number > 0 && $number > $this->suspiciousFileNumberThreshold($reference);
    }

    /**
     * Backfill / repair the dedicated sequence from the normal-band max.
     */
    public function repairFileNumberSequence(): int
    {
        return (int) DB::transaction(function () {
            $next = max(1, $this->normalBandMaxFileNumber() + 1);
            while ($this->fileNumberTaken((string) $next)) {
                $next++;
            }

            AppSetting::updateOrCreate(
                ['key' => self::FILE_NUMBER_SEQUENCE_KEY],
                ['value' => (string) $next]
            );

            return $next;
        });
    }

    public function ensureFileNumberSequenceInitialized(bool $forUpdate = false): void
    {
        $query = AppSetting::query()->where('key', self::FILE_NUMBER_SEQUENCE_KEY);
        $existing = $forUpdate ? (clone $query)->lockForUpdate()->first() : $query->first();

        if (! $existing || ! is_numeric($existing->value) || (int) $existing->value <= 0) {
            $this->repairFileNumberSequence();

            return;
        }

        $stored = (int) $existing->value;
        $normalMax = $this->normalBandMaxFileNumber();
        // Old MAX()+1 pollution: sequence sits far above the normal band because of an outlier.
        if ($stored > $normalMax + self::FILE_NUMBER_OUTLIER_GAP + 1) {
            $this->repairFileNumberSequence();
        }
    }

    public function peekSequenceNext(): int
    {
        $this->ensureFileNumberSequenceInitialized();
        $candidate = max(1, (int) AppSetting::getByKey(self::FILE_NUMBER_SEQUENCE_KEY, '1'));
        while ($this->fileNumberTaken((string) $candidate)) {
            $candidate++;
        }

        return $candidate;
    }

    public function peekNextFileNumberValue(): string
    {
        return (string) $this->peekSequenceNext();
    }

    /**
     * Allocate the next sequence value (advances the counter). Used when creating a patient
     * without a manual file_number — not for the GET preview endpoint.
     */
    public function nextFileNumberValue(): string
    {
        return (string) DB::transaction(function () {
            $this->ensureFileNumberSequenceInitialized(true);
            $setting = AppSetting::query()
                ->where('key', self::FILE_NUMBER_SEQUENCE_KEY)
                ->lockForUpdate()
                ->first();

            $candidate = max(1, (int) ($setting?->value ?? 1));
            while ($this->fileNumberTaken((string) $candidate)) {
                $candidate++;
            }

            AppSetting::updateOrCreate(
                ['key' => self::FILE_NUMBER_SEQUENCE_KEY],
                ['value' => (string) ($candidate + 1)]
            );

            return $candidate;
        });
    }

    /**
     * Advance the sequence past a manually chosen number when it is inside the normal band.
     * Oversized outliers must not jump the counter.
     */
    public function noteAllocatedFileNumber(string $fileNumber): void
    {
        $number = $this->parseFileNumberInt($fileNumber);
        if ($number <= 0 || $number >= PHP_INT_MAX) {
            return;
        }

        DB::transaction(function () use ($number) {
            $this->ensureFileNumberSequenceInitialized(true);
            $setting = AppSetting::query()
                ->where('key', self::FILE_NUMBER_SEQUENCE_KEY)
                ->lockForUpdate()
                ->first();
            $currentNext = max(1, (int) ($setting?->value ?? 1));
            $reference = max(1, $currentNext - 1, $this->normalBandMaxFileNumber());

            if ($number > $this->suspiciousFileNumberThreshold($reference)) {
                return;
            }

            if ($number < $currentNext) {
                return;
            }

            $next = $number + 1;
            while ($this->fileNumberTaken((string) $next)) {
                $next++;
            }

            AppSetting::updateOrCreate(
                ['key' => self::FILE_NUMBER_SEQUENCE_KEY],
                ['value' => (string) $next]
            );
        });
    }

    public function isFileNumberUniqueCollision(QueryException $exception): bool
    {
        if (! in_array((string) $exception->getCode(), ['23000', '23505', '19'], true)) {
            return false;
        }

        $message = strtolower($exception->getMessage());

        return str_contains($message, 'patients_file_number_unique')
            || str_contains($message, 'patients.file_number')
            || (
                str_contains($message, 'file_number')
                && (str_contains($message, 'unique') || str_contains($message, 'duplicate'))
            );
    }

    /**
     * Create a patient file using the canonical file_number allocator with
     * concurrency collision retries (identical to manual پرونده creation).
     */
    public function createPatientWithFileNumber(array $data, string $requestedFileNumber = ''): Patient
    {
        $requestedFileNumber = trim($requestedFileNumber);
        $data['customer_level'] = $data['customer_level'] ?? 'silver';

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $allocatedFromSequence = $requestedFileNumber === '';
            $data['file_number'] = $allocatedFromSequence
                ? $this->nextFileNumberValue()
                : $requestedFileNumber;

            try {
                $patient = DB::transaction(fn () => Patient::create($data));
                if (! $allocatedFromSequence) {
                    $this->noteAllocatedFileNumber((string) $patient->file_number);
                }

                return $patient;
            } catch (QueryException $exception) {
                $fileNumberCollision = $this->isFileNumberUniqueCollision($exception);
                if ($fileNumberCollision && $requestedFileNumber !== '') {
                    throw ValidationException::withMessages([
                        'file_number' => 'این شماره پرونده قبلاً ثبت شده است.',
                    ]);
                }
                if (! $fileNumberCollision || $attempt === 4) {
                    throw $exception;
                }
            }
        }

        throw new \RuntimeException('تخصیص شماره پرونده انجام نشد.');
    }
}
