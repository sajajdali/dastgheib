<?php

namespace App\Http\Controllers\Api;

use App\Events\AppointmentChanged;
use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\PatientFileInvitation;
use App\Services\PatientFileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PatientFileLandingController extends Controller
{
    public function __construct(private PatientFileService $patientFiles)
    {
    }

    public function show(Request $request, string $token): JsonResponse
    {
        $normalizedToken = $this->normalizeTokenOrAbort($token);
        $invite = PatientFileInvitation::with(['appointment', 'patient'])
            ->where('token', $normalizedToken)
            ->first();

        abort_unless($invite && $invite->appointment, 404, 'لینک تکمیل پرونده معتبر نیست.');
        abort_if($invite->expires_at?->isPast(), 410, 'مهلت تکمیل این فرم به پایان رسیده است.');

        if (! $invite->opened_at) {
            $invite->update(['opened_at' => now()]);
        }

        $appointment = $invite->appointment;
        $patient = $this->resolveExistingPatient($invite, $appointment, false);
        $fields = $this->patientFiles->landingFields();

        $clinicName = AppSetting::clinicName();
        $logo = (string) AppSetting::getByKey('company_logo', '');
        $logoUrl = $logo === '' ? '' : (parse_url($logo, PHP_URL_PATH) ?: $logo);

        return response()->json([
            'clinic_name' => $clinicName,
            'logo_url' => $logoUrl,
            'submitted' => filled($invite->submitted_at),
            'submitted_at' => $invite->submitted_at?->toIso8601String(),
            'file_number' => $patient?->file_number ?: ($appointment->file_number ?: null),
            'patient_name' => $this->displayPatientName($patient, $appointment),
            'fields' => $fields,
            'values' => $this->prefillValues($fields, $patient, $appointment),
        ]);
    }

    public function submit(Request $request, string $token): JsonResponse
    {
        $normalizedToken = $this->normalizeTokenOrAbort($token);
        $invite = PatientFileInvitation::where('token', $normalizedToken)->first();
        abort_unless($invite, 404, 'لینک تکمیل پرونده معتبر نیست.');
        abort_if($invite->expires_at?->isPast(), 410, 'مهلت تکمیل این فرم به پایان رسیده است.');

        $this->patientFiles->normalizeRequestDigits($request);
        $fields = $this->patientFiles->landingFields();
        $validated = $this->validateSubmission($request, $fields);

        $result = DB::transaction(function () use ($invite, $fields, $validated): array {
            $lockedInvite = PatientFileInvitation::whereKey($invite->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_if($lockedInvite->expires_at?->isPast(), 410, 'مهلت تکمیل این فرم به پایان رسیده است.');

            $appointment = Appointment::whereKey($lockedInvite->appointment_id)
                ->lockForUpdate()
                ->firstOrFail();

            $alreadySubmitted = filled($lockedInvite->submitted_at);
            $appointmentPhone = $this->patientFiles->normalizeDigits($appointment->phone ?? '');
            $submittedPhone = $this->patientFiles->normalizeDigits($validated['phone'] ?? '');

            $patient = $this->resolveExistingPatient($lockedInvite, $appointment, true);
            if (! $patient && $appointmentPhone === '' && $submittedPhone !== '') {
                $patient = $this->findPatientByNormalizedColumn('phone', $submittedPhone, true);
            }

            $effectivePhone = $submittedPhone !== ''
                ? $submittedPhone
                : ($this->patientFiles->normalizeDigits($patient?->phone ?? '') ?: ($appointmentPhone !== '' ? $appointmentPhone : null));

            if ($effectivePhone !== null) {
                $phoneTaken = Patient::query()
                    ->when($patient, fn ($query) => $query->whereKeyNot($patient->id))
                    ->whereRaw($this->patientFiles->normalizedDigitColumn('phone').' = ?', [$effectivePhone])
                    ->exists();

                if ($phoneTaken) {
                    throw ValidationException::withMessages([
                        'phone' => 'این شماره موبایل قبلاً برای پروندهٔ دیگری ثبت شده است.',
                    ]);
                }
            }

            $enabledKeys = array_column($fields, 'key');
            $attributes = [];
            foreach ($enabledKeys as $key) {
                if (array_key_exists($key, $validated)) {
                    $attributes[$key] = $validated[$key];
                }
            }
            if ($effectivePhone !== null) {
                $attributes['phone'] = $effectivePhone;
            }

            if ($patient) {
                if (blank($patient->file_number)) {
                    $attributes['file_number'] = $this->patientFiles->nextFileNumberValue();
                }
                $patient->fill($attributes);
                $patient->save();
                $created = false;
            } else {
                $attributes['customer_level'] = 'silver';
                if (filled($appointment->source)) {
                    $attributes['source'] = $appointment->source;
                }
                $patient = $this->patientFiles->createPatientWithFileNumber($attributes);
                $created = true;
            }

            $fullName = trim(($patient->first_name ?? '').' '.($patient->last_name ?? ''));
            $appointment->file_number = $patient->file_number;
            if ($fullName !== '') {
                $appointment->lastname = $fullName;
            }
            if (filled($patient->gender)) {
                $appointment->gender = $patient->gender;
            }
            if (filled($patient->phone)) {
                $appointment->phone = $patient->phone;
            }
            if (isset($appointment->lock_version)) {
                $appointment->lock_version = ((int) $appointment->lock_version) + 1;
            }
            $appointment->save();

            $lockedInvite->patient_id = $patient->id;
            if (! $lockedInvite->submitted_at) {
                $lockedInvite->submitted_at = now();
            }
            $lockedInvite->save();

            return [
                'patient' => $patient,
                'appointment' => $appointment,
                'created' => $created,
                'already_submitted' => $alreadySubmitted,
            ];
        });

        /** @var Patient $patient */
        $patient = $result['patient'];
        /** @var Appointment $appointment */
        $appointment = $result['appointment'];

        if (tenant('id')) {
            try {
                broadcast(AppointmentChanged::fromAppointment($appointment, 'updated'));
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return response()->json([
            'message' => $result['already_submitted']
                ? 'اطلاعات پروندهٔ شما با موفقیت به‌روزرسانی شد.'
                : 'اطلاعات شما با موفقیت ثبت و پروندهٔ شما تکمیل شد.',
            'already_submitted' => $result['already_submitted'],
            'file_number' => $patient->file_number,
            'patient_id' => $patient->id,
            'patient_name' => $this->displayPatientName($patient, $appointment),
        ], $result['created'] ? 201 : 200);
    }

    private function normalizeTokenOrAbort(string $token): string
    {
        $normalized = strtoupper(trim($token));
        abort_unless(preg_match('/^[A-Z0-9]{8}$/', $normalized) === 1, 404, 'لینک تکمیل پرونده معتبر نیست.');

        return $normalized;
    }

    private function validateSubmission(Request $request, array $fields): array
    {
        $educationOptions = $this->patientFiles->educationOptions();
        $rules = [];
        $attributes = [];

        foreach ($fields as $field) {
            $key = $field['key'];
            $presence = ! empty($field['required']) ? 'required' : 'nullable';
            $attributes[$key] = $field['label'];

            $rules[$key] = match ($key) {
                'first_name', 'last_name', 'area', 'city', 'father_name' => [$presence, 'string', 'max:255'],
                'phone', 'second_phone' => [$presence, 'string', 'max:30', 'regex:/^09\d{9}$/'],
                'gender' => [$presence, 'string', Rule::in(['زن', 'مرد'])],
                'birth_date' => [$presence, 'date_format:Y-m-d'],
                'financial_status' => [$presence, 'string', Rule::in(['ضعیف', 'متوسط', 'خوب', 'عالی'])],
                'national_id' => [$presence, 'string', 'max:20'],
                'foreign_national_code' => [$presence, 'string', 'max:30'],
                'marital_status' => [$presence, 'string', Rule::in(['مجرد', 'متاهل'])],
                'marriage_date' => [$presence, 'string', 'max:20'],
                'education' => [$presence, 'string', 'max:100', Rule::in($educationOptions)],
                'weight' => [$presence, 'numeric', 'between:1,500'],
                'patient_history', 'medical_history' => [$presence, 'string', 'max:5000'],
                'address' => [$presence, 'string', 'max:2000'],
                default => [$presence, 'string', 'max:255'],
            };
        }

        return $request->validate($rules, [
            'required' => 'تکمیل فیلد «:attribute» الزامی است.',
            'phone.regex' => 'شماره تماس باید ۱۱ رقم و با ۰۹ شروع شود.',
            'second_phone.regex' => 'شماره تماس دوم باید ۱۱ رقم و با ۰۹ شروع شود.',
            'gender.in' => 'لطفاً جنسیت را از گزینه‌های موجود انتخاب کنید.',
            'financial_status.in' => 'وضعیت مالی انتخاب‌شده معتبر نیست.',
            'marital_status.in' => 'وضعیت تأهل انتخاب‌شده معتبر نیست.',
            'education.in' => 'تحصیلات را از گزینه‌های تعریف‌شده انتخاب کنید.',
            'weight.numeric' => 'وزن باید عدد باشد.',
            'weight.between' => 'وزن باید بین ۱ تا ۵۰۰ کیلوگرم باشد.',
            'birth_date.date_format' => 'تاریخ تولد معتبر نیست.',
        ], $attributes);
    }

    private function resolveExistingPatient(PatientFileInvitation $invite, Appointment $appointment, bool $forUpdate): ?Patient
    {
        if ($invite->patient_id) {
            $query = Patient::query()->whereKey($invite->patient_id);
            if ($forUpdate) {
                $query->lockForUpdate();
            }
            $linked = $query->first();
            if ($linked) {
                return $linked;
            }
        }

        $fileNumber = $this->patientFiles->normalizeDigits($appointment->file_number ?? '');
        if ($fileNumber !== '') {
            $byFile = $this->findPatientByNormalizedColumn('file_number', $fileNumber, $forUpdate);
            if ($byFile) {
                return $byFile;
            }
        }

        $phone = $this->patientFiles->normalizeDigits($appointment->phone ?? '');
        if ($phone !== '') {
            $byPhone = $this->findPatientByNormalizedColumn('phone', $phone, $forUpdate);
            if ($byPhone) {
                return $byPhone;
            }
        }

        return null;
    }

    private function findPatientByNormalizedColumn(string $column, string $normalizedValue, bool $forUpdate): ?Patient
    {
        $query = Patient::query()
            ->whereRaw($this->patientFiles->normalizedDigitColumn($column).' = ?', [$normalizedValue]);

        if ($forUpdate) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    private function prefillValues(array $fields, ?Patient $patient, Appointment $appointment): array
    {
        [$fallbackFirst, $fallbackLast] = $this->splitName((string) ($appointment->lastname ?? ''));
        $fallbackPhone = $this->patientFiles->normalizeDigits($appointment->phone ?? '');
        $rawGender = trim((string) ($appointment->gender ?? ''));
        $fallbackGender = in_array($rawGender, ['زن', 'مرد'], true) ? $rawGender : '';

        $fallbacks = [
            'first_name' => $fallbackFirst,
            'last_name' => $fallbackLast,
            'phone' => $fallbackPhone,
            'gender' => $fallbackGender,
        ];

        $values = [];
        foreach ($fields as $field) {
            $key = $field['key'];
            $patientValue = $patient?->{$key};
            if ($patientValue !== null && trim((string) $patientValue) !== '') {
                $values[$key] = (string) $patientValue;
                continue;
            }
            $values[$key] = $fallbacks[$key] ?? '';
        }

        return $values;
    }

    private function splitName(string $fullName): array
    {
        $parts = preg_split('/\s+/u', trim($fullName), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($parts) === 0) {
            return ['', ''];
        }
        if (count($parts) === 1) {
            return [$parts[0], ''];
        }

        return [$parts[0], implode(' ', array_slice($parts, 1))];
    }

    private function displayPatientName(?Patient $patient, Appointment $appointment): string
    {
        $name = $patient ? trim(($patient->first_name ?? '').' '.($patient->last_name ?? '')) : '';

        return $name !== '' ? $name : trim((string) ($appointment->lastname ?? ''));
    }
}
