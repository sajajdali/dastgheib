<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Database\QueryException;
use App\Services\CustomerLevelService;
use App\Services\CustomerTypeResolver;
use App\Models\AppSetting;
use App\Models\BeautyAnnotation;
use App\Services\WalletAllocationService;
use App\Support\PatientPhoneVisibility;
use Carbon\Carbon;

class PatientController extends Controller
{
    private function educationOptions(): array
    {
        $defaults = ['سیکل', 'دیپلم', 'کاردانی', 'لیسانس', 'فوق لیسانس', 'دکتری', 'تحصیلات تکمیلی'];
        $raw = AppSetting::getByKey('education_options');
        $stored = is_string($raw) ? json_decode($raw, true) : $raw;

        if (! is_array($stored) || $stored === []) {
            return $defaults;
        }

        $options = collect($stored)
            ->filter(fn ($option) => is_string($option))
            ->map(fn (string $option) => trim($option))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return $options ?: $defaults;
    }

    public function nextFileNumber()
    {
        return response()->json([
            'file_number' => $this->nextFileNumberValue()
        ]);
    }

    public function checkDuplicate(Request $request)
    {
        $fileNumber = $this->normalizeDigits($request->query('file_number'));
        $phone = $this->normalizeDigits($request->query('phone'));

        return response()->json([
            'file_number_exists' => $fileNumber
                ? Patient::withTrashed()->whereRaw($this->normalizedDigitColumn('file_number').' = ?', [$fileNumber])->exists()
                : false,

            'phone_exists' => $phone
                ? Patient::withTrashed()->whereRaw($this->normalizedDigitColumn('phone').' = ?', [$phone])->exists()
                : false,
        ]);
    }

    public function store(Request $request)
    {
        $this->normalizePatientRequestDigits($request);
        $requiredFields = json_decode((string) AppSetting::getByKey('patient_required_fields', '{}'), true) ?: [];
        $presence = fn (string $field) => ! empty($requiredFields[$field]) ? 'required' : 'nullable';
        $data = $request->validate([
            'first_name' => $presence('first_name').'|string|max:255',
            'last_name' => $presence('last_name').'|string|max:255',
            'phone' => [
                $presence('phone'),
                'string',
                'max:30',
                Rule::unique('patients', 'phone'),
            ],
            'file_number' => ['nullable', 'string', 'max:50', Rule::unique('patients', 'file_number')],
            'gender' => $presence('gender').'|string|max:20',
            'birth_date' => $presence('birth_date').'|date_format:Y-m-d',
            'area' => $presence('area').'|string|max:255',
            'city' => $presence('city').'|string|max:255',
            'financial_status' => $presence('financial_status').'|string|in:ضعیف,متوسط,خوب,عالی',
            'customer_level' => 'nullable|in:problematic,blue,silver,gold',
            'patient_history' => $presence('patient_history').'|string',
            'medical_history' => $presence('medical_history').'|string',
            'national_id' => $presence('national_id').'|string|max:20',
            'foreign_national_code' => $presence('foreign_national_code').'|string|max:30',
            'father_name' => $presence('father_name').'|string|max:255',
            'marital_status' => $presence('marital_status').'|string|in:مجرد,متاهل',
            'marriage_date' => $presence('marriage_date').'|string|max:20',
            'education' => [$presence('education'), 'string', 'max:100', Rule::in($this->educationOptions())],
            'weight' => [$presence('weight'), 'numeric', 'between:1,500'],
            'second_phone' => $presence('second_phone').'|string|max:30',
            'address' => $presence('address').'|string',
            'source' => 'nullable|string|max:255',
        ], [
            'phone.unique' => 'شماره موبایل تکراری است',
            'file_number.unique' => 'این شماره پرونده قبلاً ثبت شده است.',
            'education.in' => 'تحصیلات را از گزینه‌های تعریف‌شده در تنظیمات انتخاب کنید.',
            'weight.required' => 'وزن را وارد کنید.',
            'weight.numeric' => 'وزن باید عدد باشد.',
            'weight.between' => 'وزن باید بین ۱ تا ۵۰۰ کیلوگرم باشد.',
        ]);

        // شماره پیشنهادی خودکار است، اما کاربر می‌تواند شماره آزاد دیگری
        // انتخاب کند. قید unique دیتابیس نیز جلوی تداخل درخواست‌های هم‌زمان را می‌گیرد.
        $requestedFileNumber = trim((string) ($data['file_number'] ?? ''));
        $data['customer_level'] = 'silver';
        $patient = null;
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $data['file_number'] = $requestedFileNumber !== ''
                ? $requestedFileNumber
                : $this->nextFileNumberValue();

            try {
                $patient = Patient::create($data);
                break;
            } catch (QueryException $exception) {
                // در ثبت هم‌زمان، شمارهٔ تازه محاسبه و دوباره امتحان می‌شود.
                $fileNumberCollision = $this->isFileNumberUniqueCollision($exception);
                if ($fileNumberCollision && $requestedFileNumber !== '') {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'file_number' => 'این شماره پرونده قبلاً ثبت شده است.',
                    ]);
                }
                if (! $fileNumberCollision || $attempt === 4) {
                    throw $exception;
                }
            }
        }

        return response()->json([
            'message' => 'پرونده با موفقیت ثبت شد',
            'patient' => $this->hidePatientPhones($patient, $request)
        ], 201);
    }

    public function findByPhone(Request $request, $phone, CustomerLevelService $levels, CustomerTypeResolver $customerTypes)
    {
        $phone = $this->normalizeDigits($phone);
        $patient = Patient::whereRaw($this->normalizedDigitColumn('phone').' = ?', [$phone])->first();

        if (!$patient) {
            return response()->json(null, 404);
        }

        $levels->decorate(collect([$patient]));
        $this->decorateCustomerType(collect([$patient]), $customerTypes);
        return response()->json([
            'id' => $patient->id,
            'first_name' => $patient->first_name,
            'last_name' => $patient->last_name,
            'phone' => PatientPhoneVisibility::hideValue($patient->phone, $request),
            'file_number' => $patient->file_number,
            'gender' => $patient->gender,
            'profile_thumbnail_url' => $patient->profile_thumbnail_url,
            'avatar_url' => $patient->avatar_url,
            'profile_photo_url' => $patient->profile_photo_url,
            'wallet_balance' => $patient->wallet_balance,
            'outstanding_debt' => $patient->outstanding_debt,
            'customer_level' => $patient->customer_level,
            'source' => $patient->source,
            'is_new_customer' => (bool) $patient->getAttribute('is_new_customer'),
        ]);
    }

    public function search(Request $request, CustomerLevelService $levels, CustomerTypeResolver $customerTypes)
    {
        $query = Patient::query();

        if ($request->filled('q')) {
            $term = trim((string) $request->q);
            $compact = preg_replace('/[\s\-_.\/]/u', '', $term) ?? '';
            $digitTerm = $this->normalizeDigits($compact);
            // رقم‌ها (از جمله فارسی) → کد ملی به‌صورت پیش‌فرض؛ حروف فارسی/لاتین → نام و نام‌خانوادگی.
            $isDigitQuery = $digitTerm !== ''
                && preg_match('/^\d+$/', $digitTerm) === 1
                && preg_match('/\p{L}/u', $compact) !== 1;

            if ($isDigitQuery) {
                $query->where(function ($inner) use ($digitTerm) {
                    $inner->whereRaw($this->normalizedDigitColumn('national_id').' LIKE ?', ["%{$digitTerm}%"])
                        ->orWhereRaw($this->normalizedDigitColumn('file_number').' LIKE ?', ["%{$digitTerm}%"]);
                });
            } else {
                $query->where(function ($inner) use ($term) {
                    $inner->where('first_name', 'like', "%{$term}%")
                        ->orWhere('last_name', 'like', "%{$term}%")
                        ->orWhereRaw("CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, '')) LIKE ?", ["%{$term}%"]);
                });
            }
        }

        if ($request->filled('file_number')) {
            $value = $this->normalizeDigits($request->file_number);
            $query->whereRaw($this->normalizedDigitColumn('file_number').' = ?', [$value]);
        }

        if ($request->filled('phone')) {
            $value = $this->normalizeDigits($request->phone);
            // جست‌وجوی جزئی شماره مثل نام: از ۳ رقم به بعد پیشنهاد می‌دهد.
            if (strlen($value) >= 3) {
                $query->whereRaw($this->normalizedDigitColumn('phone').' LIKE ?', ["%{$value}%"]);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        if ($request->filled('national_id')) {
            $value = $this->normalizeDigits($request->national_id);
            $query->whereRaw($this->normalizedDigitColumn('national_id').' LIKE ?', ["%{$value}%"]);
        }

        $limit = max(1, min(100, (int) $request->query('limit', 50)));
        $patients = $levels->decorate($query->limit($limit)->get());
        $this->decorateCustomerType($patients, $customerTypes);

        if ($request->boolean('with_beauty')) {
            $patientIds = $patients->pluck('id')->filter()->all();
            $withPlan = $patientIds === []
                ? []
                : BeautyAnnotation::query()
                    ->whereIn('patient_id', $patientIds)
                    ->distinct()
                    ->pluck('patient_id')
                    ->all();
            $withPlanLookup = array_fill_keys(array_map('intval', $withPlan), true);
            $patients->each(function (Patient $patient) use ($withPlanLookup) {
                $patient->setAttribute('has_beauty_plan', isset($withPlanLookup[(int) $patient->id]));
            });
        }

        return response()->json($this->hidePatientPhones($patients, $request));
    }

    public function upcomingBirthdays(Request $request)
    {
        $days = max(0, min(30, (int) $request->query('days', 7)));
        $today = Carbon::today();
        $gregorianDates = collect(range(0, $days))->map(fn ($offset) => $today->copy()->addDays($offset));
        $gregorianMonthDays = $gregorianDates
            ->map(fn (Carbon $date) => $date->format('m-d'))
            ->all();
        $jalaliMonthDays = $gregorianDates
            ->map(fn (Carbon $date) => $this->gregorianToJalaliMonthDay($date))
            ->all();

        $patients = Patient::query()
            ->whereNotNull('birth_date')
            ->where('birth_date', '!=', '')
            ->get(['id', 'first_name', 'last_name', 'gender', 'phone', 'file_number', 'birth_date']);

        return response()->json($patients
            ->map(function (Patient $patient) use ($gregorianMonthDays, $jalaliMonthDays) {
                $birthDate = $this->normalizeDateText($patient->birth_date);
                $monthDay = substr($birthDate, 5, 5);
                if (! in_array($monthDay, $gregorianMonthDays, true) && ! in_array($monthDay, $jalaliMonthDays, true)) {
                    return null;
                }

                return $patient;
            })
            ->filter()
            ->values()
            ->tap(fn ($items) => $this->hidePatientPhones($items, $request)));
    }

    private function normalizeDateText(?string $value): string
    {
        return strtr(trim((string) $value), [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '/' => '-',
        ]);
    }

    private function gregorianToJalaliMonthDay(Carbon $date): string
    {
        $gy = (int) $date->format('Y') - 1600;
        $gm = (int) $date->format('n') - 1;
        $gd = (int) $date->format('j') - 1;
        $gregorianMonthDays = [31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
        $jalaliMonthDays = [31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29];

        $days = 365 * $gy + intdiv($gy + 3, 4) - intdiv($gy + 99, 100) + intdiv($gy + 399, 400);
        for ($i = 0; $i < $gm; $i += 1) {
            $days += $gregorianMonthDays[$i];
        }

        $year = $gy + 1600;
        if ($gm > 1 && ($year % 4 === 0 && ($year % 100 !== 0 || $year % 400 === 0))) {
            $days += 1;
        }
        $days += $gd - 79;

        $days %= 12053;
        $days %= 1461;
        if ($days >= 366) {
            $days = ($days - 1) % 365;
        }

        for ($jm = 0; $jm < 11 && $days >= $jalaliMonthDays[$jm]; $jm += 1) {
            $days -= $jalaliMonthDays[$jm];
        }

        return str_pad((string) ($jm + 1), 2, '0', STR_PAD_LEFT).'-'.str_pad((string) ($days + 1), 2, '0', STR_PAD_LEFT);
    }

    public function update(Request $request, $id)
    {
        $patient = Patient::findOrFail($id);
        $this->normalizePatientRequestDigits($request);

        $requiredFields = json_decode((string) AppSetting::getByKey('patient_required_fields', '{}'), true) ?: [];
        $presence = fn (string $field) => ! empty($requiredFields[$field]) ? 'required' : 'nullable';
        $updates = $request->validate([
            'first_name' => [$presence('first_name'), 'string', 'max:255'],
            'last_name' => [$presence('last_name'), 'string', 'max:255'],
            'phone' => [$presence('phone'), 'string', 'max:30', Rule::unique('patients', 'phone')->ignore($patient->id)],
            'file_number' => ['nullable', 'string', 'max:50', Rule::unique('patients', 'file_number')->ignore($patient->id)],
            'gender' => [$presence('gender'), 'string', 'max:20'],
            'birth_date' => [$presence('birth_date'), 'date_format:Y-m-d'],
            'area' => [$presence('area'), 'string', 'max:255'],
            'city' => [$presence('city'), 'string', 'max:255'],
            'financial_status' => [$presence('financial_status'), 'string', Rule::in(['ضعیف', 'متوسط', 'خوب', 'عالی'])],
            'customer_level' => ['nullable', 'in:problematic,blue,silver,gold'],
            'patient_history' => [$presence('patient_history'), 'string'],
            'medical_history' => [$presence('medical_history'), 'string'],
            'national_id' => [$presence('national_id'), 'string', 'max:20'],
            'foreign_national_code' => [$presence('foreign_national_code'), 'string', 'max:30'],
            'father_name' => [$presence('father_name'), 'string', 'max:255'],
            'marital_status' => [$presence('marital_status'), 'string', Rule::in(['مجرد', 'متاهل'])],
            'marriage_date' => [$presence('marriage_date'), 'string', 'max:20'],
            'education' => [$presence('education'), 'string', 'max:100', Rule::in($this->educationOptions())],
            'weight' => [$presence('weight'), 'numeric', 'between:1,500'],
            'second_phone' => [$presence('second_phone'), 'string', 'max:30'],
            'address' => [$presence('address'), 'string'],
            'source' => ['nullable', 'string', 'max:255'],
        ], [
            'phone.unique' => 'شماره موبایل تکراری است',
            'file_number.unique' => 'این شماره پرونده قبلاً ثبت شده است.',
            'education.in' => 'تحصیلات را از گزینه‌های تعریف‌شده در تنظیمات انتخاب کنید.',
            'weight.required' => 'وزن را وارد کنید.',
            'weight.numeric' => 'وزن باید عدد باشد.',
            'weight.between' => 'وزن باید بین ۱ تا ۵۰۰ کیلوگرم باشد.',
        ]);

        $oldFileNumber = (string) ($patient->file_number ?? '');
        $newFileNumber = $request->exists('file_number')
            ? $this->normalizeDigits($updates['file_number'] ?? '')
            : $this->normalizeDigits($oldFileNumber);
        $fileNumberChanged = $newFileNumber !== $this->normalizeDigits($oldFileNumber);
        if ($fileNumberChanged) {
            if (AppSetting::getByKey('appointment_file_number_locked', '1') !== '0') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'file_number' => 'ویرایش شماره پرونده در تنظیمات غیرفعال است.',
                ]);
            }
            if ($newFileNumber === '') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'file_number' => 'شماره پرونده جدید را وارد کنید.',
                ]);
            }
            if (Patient::query()->whereKeyNot($patient->id)
                ->whereRaw($this->normalizedDigitColumn('file_number').' = ?', [$newFileNumber])->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'file_number' => 'این شماره پرونده قبلاً ثبت شده است.',
                ]);
            }
            $updates['file_number'] = $newFileNumber;
        } else {
            unset($updates['file_number']);
        }

        if (! PatientPhoneVisibility::canView($request) || PatientPhoneVisibility::looksMasked($updates['phone'] ?? '')) {
            $updates['phone'] = $patient->phone;
            $updates['second_phone'] = $patient->second_phone;
        }

        try {
            DB::transaction(function () use ($patient, $updates, $oldFileNumber, $fileNumberChanged, $newFileNumber) {
                $current = Patient::query()->whereKey($patient->id)->lockForUpdate()->firstOrFail();
                if ($fileNumberChanged && (string) ($current->file_number ?? '') !== $oldFileNumber) {
                    abort(409, 'شماره پرونده در این فاصله تغییر کرده است؛ صفحه را به‌روز کنید.');
                }

                $current->update($updates);
                if ($fileNumberChanged && $oldFileNumber !== '') {
                    DB::table('appointments')->where('file_number', $oldFileNumber)->update(['file_number' => $newFileNumber]);
                    DB::table('services')->where('file_number', $oldFileNumber)->update(['file_number' => $newFileNumber]);
                }
            });
        } catch (QueryException $exception) {
            if ($fileNumberChanged && $this->isFileNumberUniqueCollision($exception)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'file_number' => 'این شماره پرونده قبلاً ثبت شده است.',
                ]);
            }
            throw $exception;
        }

        return response()->json([
            'success' => true
        ]);
    }

    public function destroy(Patient $patient)
    {
        $patient->delete();

        return response()->json(['message' => 'پرونده حذف شد. اطلاعات آن برای بازیابی در دیتابیس نگهداری می‌شود.']);
    }

    private function normalizePatientRequestDigits(Request $request): void
    {
        $fields = ['file_number', 'phone', 'second_phone', 'national_id', 'foreign_national_code', 'birth_date', 'marriage_date', 'weight'];
        $normalized = [];
        foreach ($fields as $field) {
            if ($request->has($field)) {
                $value = $this->normalizeDigits($request->input($field));
                // ConvertEmptyStringsToNull runs before this controller. Do
                // not turn those nullable values back into an empty string,
                // because MySQL DATE columns reject ''.
                if ($field === 'weight') $value = str_replace(['٫', '/', ','], '.', $value);
                $normalized[$field] = $value === '' ? null : $value;
            }
        }
        $request->merge($normalized);
        if ($request->filled('birth_date')) {
            $request->merge(['birth_date' => $this->normalizeBirthDateForStorage((string) $request->input('birth_date'))]);
        }
    }

    /** Convert the Persian date-picker value to the Gregorian DATE stored by MySQL. */
    private function normalizeBirthDateForStorage(string $value): string
    {
        $normalized = str_replace('/', '-', $this->normalizeDigits($value));
        if (! preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $normalized, $parts)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['birth_date' => 'تاریخ تولد معتبر نیست.']);
        }

        [$year, $month, $day] = [(int) $parts[1], (int) $parts[2], (int) $parts[3]];
        if ($year >= 1700) {
            if (! checkdate($month, $day, $year)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['birth_date' => 'تاریخ تولد معتبر نیست.']);
            }
            return sprintf('%04d-%02d-%02d', $year, $month, $day);
        }

        $maxDay = $month <= 6 ? 31 : 30;
        if ($year < 1200 || $year > 1600 || $month < 1 || $month > 12 || $day < 1 || $day > $maxDay) {
            throw \Illuminate\Validation\ValidationException::withMessages(['birth_date' => 'تاریخ تولد شمسی معتبر نیست.']);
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
            if ($days >= 365) $days++;
        }
        $gy += 4 * intdiv($days, 1461);
        $days %= 1461;
        if ($days > 365) {
            $gy += intdiv($days - 1, 365);
            $days = ($days - 1) % 365;
        }
        $gd = $days + 1;
        $monthDays = [0, 31, (($gy % 4 === 0 && $gy % 100 !== 0) || $gy % 400 === 0) ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
        for ($gm = 1; $gm <= 12 && $gd > $monthDays[$gm]; $gm++) $gd -= $monthDays[$gm];

        return sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
    }

    private function normalizeDigits(mixed $value): string
    {
        return strtr(trim((string) $value), [
            '۰'=>'0', '۱'=>'1', '۲'=>'2', '۳'=>'3', '۴'=>'4',
            '۵'=>'5', '۶'=>'6', '۷'=>'7', '۸'=>'8', '۹'=>'9',
            '٠'=>'0', '١'=>'1', '٢'=>'2', '٣'=>'3', '٤'=>'4',
            '٥'=>'5', '٦'=>'6', '٧'=>'7', '٨'=>'8', '٩'=>'9',
        ]);
    }

    private function normalizedDigitColumn(string $column): string
    {
        $expression = $column;
        foreach (['۰'=>'0', '۱'=>'1', '۲'=>'2', '۳'=>'3', '۴'=>'4', '۵'=>'5', '۶'=>'6', '۷'=>'7', '۸'=>'8', '۹'=>'9', '٠'=>'0', '١'=>'1', '٢'=>'2', '٣'=>'3', '٤'=>'4', '٥'=>'5', '٦'=>'6', '٧'=>'7', '٨'=>'8', '٩'=>'9'] as $from => $to) {
            $expression = "REPLACE({$expression}, '{$from}', '{$to}')";
        }
        return $expression;
    }

    private function nextFileNumberValue(): string
    {
        $lastFileNumber = Patient::withTrashed()
            ->whereNotNull('file_number')
            ->where('file_number', '!=', '')
            ->selectRaw('MAX(CAST(file_number AS UNSIGNED)) AS last_number')
            ->value('last_number');

        $candidate = max(1, ((int) $lastFileNumber) + 1);

        // بعضی داده‌های قدیمی ممکن است شماره‌های نامنظم داشته باشند؛
        // تا اولین شمارهٔ آزاد جلو می‌رویم تا خطای unique رخ ندهد.
        while (Patient::withTrashed()->where('file_number', (string) $candidate)->exists()) {
            $candidate++;
        }

        return (string) $candidate;
    }

    /**
     * تشخیص برخورد یکتایی شماره پرونده از روی SQLSTATE/کد درایور و نام قید،
     * نه فقط وجود رشتهٔ file_number در متن خطا (که می‌تواند مثبت کاذب بدهد).
     */
    private function isFileNumberUniqueCollision(QueryException $exception): bool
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

    private function hidePatientPhones($patients, Request $request)
    {
        // موجودی کیف پول و بدهی فقط برای کسی که کیف پول یا ستون مالی نوبت‌دهی را می‌بیند.
        if (! $request->user()?->canAny(['patients.wallet.view', 'appointments.columns.amount.view'])) {
            $hideMoney = fn (Patient $patient) => $patient->makeHidden(['wallet_balance', 'outstanding_debt']);
            $patients instanceof Patient ? $hideMoney($patients) : $patients->each($hideMoney);
        }

        if (PatientPhoneVisibility::canView($request)) {
            return $patients;
        }

        $hideOne = function (Patient $patient) {
            $patient->setAttribute('phone', '');
            $patient->setAttribute('second_phone', '');

            return $patient;
        };

        if ($patients instanceof Patient) {
            return $hideOne($patients);
        }

        return $patients->each($hideOne);
    }

    /** is_new_customer = هنوز نوبت قبلی با خدمت و پرداخت ثبت‌شده ندارد. */
    private function decorateCustomerType($patients, CustomerTypeResolver $customerTypes): void
    {
        $items = $patients instanceof Patient ? collect([$patients]) : collect($patients);
        $items->each(function (Patient $patient) use ($customerTypes) {
            $patient->setAttribute(
                'is_new_customer',
                $customerTypes->isNewCustomer($patient->file_number, $patient->phone)
            );
        });
    }

    public function updateCustomerLevel(Request $request, Patient $patient, CustomerLevelService $levels)
    {
        $data = $request->validate([
            'customer_level' => ['nullable', 'in:problematic,blue,silver,gold'],
        ]);

        $patient->update([
            'customer_level' => $data['customer_level'] ?? null,
        ]);

        // با برداشتن برچسب دردسرساز، سطح خودکار (نقره‌ای/آبی/طلایی) برگردانده می‌شود.
        $patient = $patient->fresh();
        $levels->decorate(collect([$patient]));

        return response()->json([
            'success' => true,
            'patient' => $this->hidePatientPhones($patient, $request),
        ]);
    }

    public function uploadProfilePhoto(Request $request, Patient $patient)
    {
        $data = $request->validate([
            'photo' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
            'thumbnail' => 'required|image|mimes:jpg,jpeg,png,webp|max:30|dimensions:width=50,height=50',
        ]);

        Storage::disk('public')->delete(array_filter([
            $patient->profile_photo_path,
            $patient->profile_thumbnail_path,
        ]));

        $path = $request->file('photo')->store("patients/{$patient->id}/profile", 'public');
        $thumbnail = $request->file('thumbnail');
        $thumbnailExtension = match ($thumbnail->getMimeType()) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            default => 'webp',
        };
        $thumbnailPath = $thumbnail->storeAs(
            "patients/{$patient->id}/profile",
            'thumbnail-'.Str::uuid().'.'.$thumbnailExtension,
            'public'
        );
        $patient->update([
            'profile_photo_path' => $path,
            'profile_thumbnail_path' => $thumbnailPath,
        ]);

        $patient = $patient->fresh();

        return response()->json([
            'message' => 'عکس پروفایل با موفقیت ذخیره شد.',
            'patient' => $patient,
            'profile_photo_url' => $patient->profile_photo_url,
            'profile_thumbnail_url' => $patient->profile_thumbnail_url,
        ]);
    }

    public function depositWallet(Request $request, $id)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|min:1',
            'description' => 'nullable|string|max:255',
            'payment_method' => 'nullable|string|max:100',
            'payment_account' => 'nullable|string|max:100',
            'occurred_at' => 'nullable|date',
            'allocations' => 'nullable|array|max:50',
            'allocations.*.amount' => 'required_with:allocations|numeric|min:1',
            'allocations.*.section' => 'nullable|string|max:255',
            'allocations.*.subsection' => 'nullable|string|max:255',
            'allocations.*.service' => 'required_with:allocations|string|max:255',
            'allocations.*.parent_service' => 'nullable|string|max:255',
            'services' => 'nullable|array|max:50',
            'services.*.section' => 'nullable|string|max:255',
            'services.*.subsection' => 'nullable|string|max:255',
            'services.*.service' => 'required_with:services|string|max:255',
            'services.*.amount' => 'required_with:services|numeric|min:1',
        ]);

        if (! empty($data['allocations'])) {
            $allocationsTotal = collect($data['allocations'])->sum(fn (array $allocation) => (float) $allocation['amount']);
            if (round($allocationsTotal, 2) !== round((float) $data['amount'], 2)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'allocations' => ['جمع بیعانهٔ زیرخدمت‌ها باید با مبلغ کل برابر باشد.'],
                ]);
            }
        }

        if (! empty($data['services'])) {
            $servicesTotal = collect($data['services'])->sum(fn (array $service) => (float) $service['amount']);
            if (round($servicesTotal, 2) !== round((float) $data['amount'], 2)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'services' => ['جمع بیعانهٔ خدمات باید با مبلغ کل برابر باشد.'],
                ]);
            }
        }

        $patient = Patient::findOrFail($id);
        $occurredAt = $this->resolveWalletDepositOccurredAt($data['occurred_at'] ?? null);
        $paymentMethod = trim((string) ($data['payment_method'] ?? '')) ?: null;
        $paymentAccount = trim((string) ($data['payment_account'] ?? '')) ?: null;

        DB::transaction(function () use ($patient, $data, $request, $occurredAt, $paymentMethod, $paymentAccount) {
            $allocations = collect($data['allocations'] ?? []);
            if ($allocations->isNotEmpty()) {
                $allocations->each(function (array $allocation) use ($patient, $request, $occurredAt, $paymentMethod, $paymentAccount) {
                    $service = [
                        'section' => trim((string) ($allocation['section'] ?? '')),
                        'subsection' => trim((string) ($allocation['subsection'] ?? '')),
                        'service' => trim((string) ($allocation['service'] ?? '')),
                        'parent_service' => trim((string) ($allocation['parent_service'] ?? '')),
                        'amount' => (float) $allocation['amount'],
                    ];
                    $patient->walletTransactions()->create([
                        'amount' => $allocation['amount'],
                        'type' => 'deposit',
                        'payment_method' => $paymentMethod,
                        'payment_account' => $paymentAccount,
                        'description' => 'بیعانه '.$service['service'],
                        'source_type' => 'booking_deposit',
                        'created_by' => $request->user()?->id,
                        'occurred_at' => $occurredAt,
                        'metadata' => [
                            'ip' => $request->ip(),
                            'credit_only' => false,
                            'registered_by' => $request->user()?->id,
                            'registered_by_name' => $request->user()?->name ?: 'سیستم',
                            'registered_at' => now()->toISOString(),
                            'services' => [$service],
                        ],
                    ]);
                });

                return;
            }

            $hasServices = ! empty($data['services']);
            $patient->walletTransactions()->create([
                'amount' => $data['amount'],
                'type' => 'deposit',
                'payment_method' => $paymentMethod,
                'payment_account' => $paymentAccount,
                'description' => $data['description'] ?? ($hasServices ? 'واریز به کیف پول' : 'بیعانه / اعتبار بیمار'),
                'source_type' => $hasServices ? 'booking_deposit' : 'manual',
                'created_by' => $request->user()?->id,
                'occurred_at' => $occurredAt,
                'metadata' => [
                    'ip' => $request->ip(),
                    'credit_only' => ! $hasServices,
                    'registered_by' => $request->user()?->id,
                    'registered_by_name' => $request->user()?->name ?: 'سیستم',
                    'registered_at' => now()->toISOString(),
                    'services' => collect($data['services'] ?? [])->map(fn (array $service) => [
                        'service_key' => $service['service_key'] ?? $service['key'] ?? null,
                        'section' => trim((string) ($service['section'] ?? '')),
                        'subsection' => trim((string) ($service['subsection'] ?? '')),
                        'parent_service' => trim((string) ($service['parent_service'] ?? '')),
                        'service' => trim((string) ($service['service'] ?? '')),
                        'amount' => (float) ($service['amount'] ?? 0),
                    ])->values()->all(),
                ],
            ]);
        });

        $patient->refresh();

        return response()->json([
            'success' => true,
            'message' => 'مبلغ با موفقیت به کیف پول واریز شد.',
            'wallet_balance' => $patient->wallet_balance // موجودی جدید را برمی‌گردانیم
        ]);
    }

    // متد برداشت از کیف پول
    public function withdrawWallet(Request $request, $id)
    {
        $request->validate([
            'amount' => 'required|numeric|min:1',
        ]);

        $patient = Patient::findOrFail($id);

        // چک کردن موجودی در سمت سرور (امنیت اصلی کار اینجاست)
        if ($patient->wallet_balance < $request->amount) {
            return response()->json([
                'success' => false,
                'message' => 'موجودی کیف پول بیمار برای این برداشت کافی نیست.'
            ], 422);
        }

        $transaction = $patient->walletTransactions()->create([
            'amount' => $request->amount,
            'type' => 'withdraw',
            'description' => $request->description ?? 'برداشت از کیف پول',
            'source_type' => 'manual',
            'created_by' => $request->user()?->id,
            'metadata' => ['ip' => $request->ip()],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'مبلغ با موفقیت از کیف پول برداشت شد.',
            'wallet_balance' => $patient->wallet_balance
        ]);
    }

    public function walletTransactions(Patient $patient, WalletAllocationService $allocations)
    {
        $allocations->sync($patient);
        $rewardExpiry = $patient->walletTransactions()->where('type', 'deposit')->where('source_type', 'referral_reward')
            ->whereNull('reversed_at')->where('expires_at', '>', now())->max('expires_at');
        $transactions = $patient->walletTransactions()
            ->with(['createdBy:id,name', 'referralRewardLines.appointment:id,month,day_num,completed_at',
                'referralRewardLines.referrer:id,first_name,last_name', 'referralRewardLines.referred:id,first_name,last_name',
                'creditAllocations'])
            ->latest('id')->limit(250)->get();
        $rewards = $transactions->where('type', 'deposit')->where('source_type', 'referral_reward');
        return response()->json([
            'wallet_balance' => $patient->wallet_balance,
            'reward_expires_at' => $rewardExpiry,
            'reward_total' => (float) $rewards->whereNull('reversed_at')->sum('amount'),
            'referred_people' => $this->referredPeople($patient),
            'referral_rewards' => $rewards->flatMap(function ($transaction) use ($patient) {
                $usedAmount = (float) $transaction->creditAllocations->sum('amount');
                $usedAt = $transaction->creditAllocations->max('used_at');
                $lines = $transaction->referralRewardLines;
                if ($lines->isEmpty()) {
                    return [[
                        'id' => 'tx-'.$transaction->id,
                        'transaction_id' => $transaction->id,
                        'reversed' => (bool) $transaction->reversed_at,
                        'referrer_name' => trim($patient->first_name.' '.$patient->last_name),
                        'referred_patient_id' => data_get($transaction->metadata, 'referred_patient_id'),
                        'referred_name' => data_get($transaction->metadata, 'referred_name', '-'),
                        'service_date' => null,
                        'service_name' => null,
                        'received_amount' => (float) data_get($transaction->metadata, 'received_amount', 0),
                        'reward_type' => null,
                        'reward_value' => 0,
                        'reward_amount' => (float) $transaction->amount,
                        'used_amount' => $usedAmount,
                        'used_at' => $usedAt,
                        'earned_at' => $transaction->created_at,
                    ]];
                }

                return $lines->map(function ($line) use ($transaction, $patient, $usedAmount, $usedAt) {
                    $appointment = $line->appointment;
                    return [
                        'id' => $line->id,
                        'transaction_id' => $transaction->id,
                        'reversed' => (bool) $transaction->reversed_at,
                        'referrer_name' => trim(($line->referrer?->first_name ?? $patient->first_name).' '.($line->referrer?->last_name ?? $patient->last_name)),
                        'referred_patient_id' => $line->referred_patient_id,
                        'referred_name' => trim(($line->referred?->first_name ?? '').' '.($line->referred?->last_name ?? '')) ?: data_get($transaction->metadata, 'referred_name', '-'),
                        'service_date' => $appointment ? sprintf('%s-%02d', $appointment->month, $appointment->day_num) : null,
                        'service_name' => $line->service_name,
                        'received_amount' => (float) $line->received_amount,
                        'reward_type' => $line->reward_type,
                        'reward_value' => (float) $line->reward_value,
                        'reward_amount' => (float) $line->reward_amount,
                        'used_amount' => $usedAmount,
                        'used_at' => $usedAt,
                        'earned_at' => $line->earned_at,
                    ];
                });
            })->values(),
            'transactions' => $transactions
                ->map(fn ($transaction) => [
                    'id' => $transaction->id,
                    'type' => $transaction->type,
                    'amount' => (float) $transaction->amount,
                    'payment_method' => $transaction->payment_method,
                    'payment_account' => $transaction->payment_account,
                    'description' => $transaction->description,
                    'source_type' => $transaction->source_type,
                    'source_key' => $transaction->source_key,
                    'appointment_id' => $transaction->appointment_id,
                    'reversed_transaction_id' => $transaction->reversed_transaction_id,
                    'reversed_at' => $transaction->reversed_at,
                    'expires_at' => $transaction->expires_at,
                    'occurred_at' => $transaction->occurred_at ?: $transaction->created_at,
                    'metadata' => $transaction->metadata,
                    'reward_lines' => $transaction->referralRewardLines,
                    'remaining_amount' => $transaction->type === 'deposit' ? (float) $patient->walletCreditRemaining($transaction->id) : 0,
                    'used_amount' => $transaction->type === 'deposit' ? (float) $transaction->creditAllocations->sum('amount') : 0,
                    'used_at' => $transaction->type === 'deposit' ? $transaction->creditAllocations->max('used_at') : null,
                    'can_reverse' => $transaction->type === 'deposit' && ! $transaction->reversed_at && (float) $patient->walletCreditRemaining($transaction->id) > 0,
                    'created_by' => $transaction->created_by,
                    'created_by_name' => $transaction->createdBy?->name ?: data_get($transaction->metadata, 'registered_by_name'),
                    'created_at' => $transaction->created_at,
                    'registered_by' => $transaction->created_by ?: data_get($transaction->metadata, 'registered_by'),
                    'registered_by_name' => $transaction->createdBy?->name
                        ?: data_get($transaction->metadata, 'registered_by_name')
                        ?: 'سیستم',
                    'registered_at' => data_get($transaction->metadata, 'registered_at')
                        ?: optional($transaction->created_at)?->toISOString(),
                ]),
        ]);
    }

    private function resolveWalletDepositOccurredAt(mixed $value): \Carbon\Carbon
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

    private function referredPeople(Patient $patient): array
    {
        $appointments = Appointment::query()
            ->where('referrer_type', 'customer')
            ->where(function ($query) use ($patient) {
                $query->where('referrer_id', $patient->id);
                $phone = trim((string) $patient->phone);
                if ($phone !== '') {
                    $query->orWhere(fn ($inner) => $inner->whereNull('referrer_id')->where('referrer_phone', $phone));
                }
            })
            ->get(['id', 'lastname', 'file_number', 'phone', 'referral_score']);

        $appointmentIds = $appointments->pluck('id');
        $lineRows = $appointmentIds->isEmpty()
            ? collect()
            : DB::table('referral_reward_lines as lines')
                ->join('wallet_transactions as transactions', 'transactions.id', '=', 'lines.wallet_transaction_id')
                ->whereIn('lines.appointment_id', $appointmentIds)
                ->get(['lines.appointment_id', 'lines.referred_patient_id', 'lines.reward_amount', 'transactions.reversed_at']);
        $linesByAppointment = $lineRows->groupBy('appointment_id');
        $people = [];

        foreach ($appointments as $appointment) {
            $lines = $linesByAppointment->get($appointment->id, collect());
            $referredId = $lines->pluck('referred_patient_id')->filter()->first();
            $key = $referredId ? 'patient-'.$referredId : 'file-'.($appointment->file_number ?: $appointment->phone ?: $appointment->id);
            $earned = $lines->isNotEmpty()
                ? (float) $lines->whereNull('reversed_at')->sum('reward_amount')
                : (float) $appointment->referral_score;
            if (! isset($people[$key])) {
                $people[$key] = [
                    'key' => $key,
                    'name' => trim((string) $appointment->lastname) ?: 'بدون نام',
                    'amount' => 0,
                ];
            }
            $people[$key]['amount'] += $earned;
            if (trim((string) $appointment->lastname) !== '') {
                $people[$key]['name'] = trim((string) $appointment->lastname);
            }
        }

        return array_values($people);
    }

    public function deleteReferralReward(Request $request, Patient $patient, WalletTransaction $transaction)
    {
        if ($transaction->source_type !== 'referral_reward') abort(404);
        return $this->deleteWalletDeposit($request, $patient, $transaction);
    }

    public function deleteBookingDeposit(Request $request, Patient $patient, WalletTransaction $transaction)
    {
        if ($transaction->source_type !== 'booking_deposit') abort(404);
        return $this->deleteWalletDeposit($request, $patient, $transaction);
    }

    public function deleteWalletDeposit(Request $request, Patient $patient, WalletTransaction $transaction)
    {
        if ((int) $transaction->patient_id !== (int) $patient->id || $transaction->type !== 'deposit' || $transaction->source_type === 'reversal' || $transaction->reversed_at) abort(404);

        try {
            $balance = DB::transaction(function () use ($request, $patient, $transaction) {
                $original = WalletTransaction::query()->lockForUpdate()->findOrFail($transaction->id);
                $lockedPatient = Patient::query()->lockForUpdate()->findOrFail($patient->id);

                if ($original->reversed_at) throw new \RuntimeException('این واریزی پیش‌تر برگشت داده شده است.');
                $remaining = (float) $lockedPatient->walletCreditRemaining($original->id);
                if ($remaining <= 0) throw new \RuntimeException('این واریزی مصرف یا منقضی شده و مانده‌ای برای برگشت ندارد.');

                $reverse = $lockedPatient->walletTransactions()->create([
                    'type' => 'withdraw',
                    'amount' => $remaining,
                    'description' => 'برگشت واریزی: '.$original->description,
                    'source_type' => 'reversal',
                    'source_key' => 'wallet-deposit-delete-'.$original->id.'-'.now()->format('YmdHisv'),
                    'appointment_id' => $original->appointment_id,
                    'reversed_transaction_id' => $original->id,
                    'created_by' => $request->user()?->id,
                    'metadata' => ['reason' => 'برگشت واریزی توسط مدیر', 'original_amount' => (float) $original->amount, 'reversed_amount' => $remaining, 'original' => $original->metadata],
                ]);
                $original->update(['reversed_at' => now(), 'reversed_transaction_id' => $reverse->id]);

                return $lockedPatient->fresh()->wallet_balance;
            });
        } catch (\RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['success' => true, 'wallet_balance' => $balance]);
    }
}
