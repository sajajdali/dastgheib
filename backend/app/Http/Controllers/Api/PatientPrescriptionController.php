<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\PatientPrescription;
use App\Models\PatientPrescriptionItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PatientPrescriptionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'patient_id' => ['nullable', 'integer', 'exists:patients,id'],
            'appointment_id' => ['nullable', 'integer', 'exists:appointments,id'],
            'file_number' => ['nullable', 'string', 'max:50'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $patient = $this->resolvePatient($data);
        if (! $patient) {
            return response()->json([
                'patient' => null,
                'prescriptions' => [],
                'can_write' => $request->user()?->can('patients.profile.prescriptions.edit') ?? false,
            ]);
        }

        // Always list the patient's full prescription history so booking-chat
        // writes appear on the same patient file (and vice versa).
        $prescriptions = PatientPrescription::query()
            ->with(['items', 'doctor:id,name', 'creator:id,name'])
            ->where('patient_id', $patient->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (PatientPrescription $row) => $this->serialize($row, $patient));

        return response()->json([
            'patient' => $this->serializePatient($patient),
            'prescriptions' => $prescriptions,
            'can_write' => $request->user()?->can('patients.profile.prescriptions.edit') ?? false,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $payload = $this->validatedPayload($request);
        $patient = $this->resolvePatient($payload);
        if (! $patient) {
            throw ValidationException::withMessages([
                'patient_id' => 'برای ثبت نسخه، ابتدا پرونده بیمار را مشخص کنید.',
            ]);
        }

        $prescription = DB::transaction(function () use ($request, $payload, $patient) {
            $this->maybeSyncPatientMetrics($patient, $payload);

            $prescription = PatientPrescription::create([
                'patient_id' => $patient->id,
                'appointment_id' => $payload['appointment_id'] ?? null,
                'doctor_user_id' => $request->user()?->id,
                'drug_allergy' => $payload['drug_allergy'] ?? null,
                'weight' => $payload['weight'] ?? null,
                'height' => $payload['height'] ?? null,
                'recommendations' => $payload['recommendations'] ?? null,
                'created_by' => $request->user()?->id,
                'updated_by' => $request->user()?->id,
            ]);

            $this->syncItems($prescription, $payload['items']);

            return $prescription->fresh(['items', 'doctor:id,name', 'creator:id,name']);
        });

        return response()->json([
            'prescription' => $this->serialize($prescription, $patient->fresh()),
            'patient' => $this->serializePatient($patient->fresh()),
        ], 201);
    }

    public function update(Request $request, PatientPrescription $prescription): JsonResponse
    {
        $payload = $this->validatedPayload($request, updating: true);
        $patient = $prescription->patient;
        if (! $patient) {
            abort(404, 'پرونده بیمار این نسخه پیدا نشد.');
        }

        $prescription = DB::transaction(function () use ($request, $payload, $prescription, $patient) {
            $this->maybeSyncPatientMetrics($patient, $payload);

            $prescription->update([
                'appointment_id' => array_key_exists('appointment_id', $payload)
                    ? $payload['appointment_id']
                    : $prescription->appointment_id,
                'drug_allergy' => $payload['drug_allergy'] ?? null,
                'weight' => $payload['weight'] ?? null,
                'height' => $payload['height'] ?? null,
                'recommendations' => $payload['recommendations'] ?? null,
                'updated_by' => $request->user()?->id,
            ]);

            $this->syncItems($prescription, $payload['items']);

            return $prescription->fresh(['items', 'doctor:id,name', 'creator:id,name']);
        });

        return response()->json([
            'prescription' => $this->serialize($prescription, $patient->fresh()),
            'patient' => $this->serializePatient($patient->fresh()),
        ]);
    }

    public function destroy(PatientPrescription $prescription): JsonResponse
    {
        $prescription->delete();

        return response()->json(['ok' => true]);
    }

    private function validatedPayload(Request $request, bool $updating = false): array
    {
        return $request->validate([
            'patient_id' => [$updating ? 'nullable' : 'nullable', 'integer', 'exists:patients,id'],
            'appointment_id' => ['nullable', 'integer', 'exists:appointments,id'],
            'file_number' => ['nullable', 'string', 'max:50'],
            'phone' => ['nullable', 'string', 'max:30'],
            'drug_allergy' => ['nullable', 'string', 'max:5000'],
            'weight' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'height' => ['nullable', 'numeric', 'min:0', 'max:300'],
            'recommendations' => ['nullable', 'string', 'max:10000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.drug_name' => ['required', 'string', 'max:255'],
            'items.*.dose' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['nullable', 'string', 'max:255'],
            'items.*.usage_method' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function resolvePatient(array $data): ?Patient
    {
        if (! empty($data['patient_id'])) {
            return Patient::query()->find($data['patient_id']);
        }

        if (! empty($data['appointment_id'])) {
            $appointment = Appointment::query()->find($data['appointment_id']);
            if ($appointment) {
                $byFile = trim((string) $appointment->file_number);
                if ($byFile !== '') {
                    $patient = Patient::query()->where('file_number', $byFile)->first();
                    if ($patient) {
                        return $patient;
                    }
                }
                $phone = preg_replace('/\D+/', '', (string) $appointment->phone);
                if ($phone !== '') {
                    $patient = Patient::query()->where('phone', $phone)->first();
                    if ($patient) {
                        return $patient;
                    }
                }
            }
        }

        $fileNumber = trim((string) ($data['file_number'] ?? ''));
        if ($fileNumber !== '') {
            $patient = Patient::query()->where('file_number', $fileNumber)->first();
            if ($patient) {
                return $patient;
            }
        }

        $phone = preg_replace('/\D+/', '', (string) ($data['phone'] ?? ''));
        if ($phone !== '') {
            return Patient::query()->where('phone', $phone)->first();
        }

        return null;
    }

    private function syncItems(PatientPrescription $prescription, array $items): void
    {
        $prescription->items()->delete();
        foreach (array_values($items) as $index => $item) {
            $name = trim((string) ($item['drug_name'] ?? ''));
            if ($name === '') {
                continue;
            }
            PatientPrescriptionItem::create([
                'prescription_id' => $prescription->id,
                'drug_name' => $name,
                'dose' => $this->nullableString($item['dose'] ?? null),
                'quantity' => $this->nullableString($item['quantity'] ?? null),
                'usage_method' => $this->nullableString($item['usage_method'] ?? null),
                'sort_order' => $index,
            ]);
        }
    }

    private function maybeSyncPatientMetrics(Patient $patient, array $payload): void
    {
        $updates = [];
        if (array_key_exists('weight', $payload) && $payload['weight'] !== null) {
            $updates['weight'] = $payload['weight'];
        }
        if (array_key_exists('height', $payload) && $payload['height'] !== null) {
            $updates['height'] = $payload['height'];
        }
        if ($updates) {
            $patient->fill($updates)->save();
        }
    }

    private function serialize(PatientPrescription $prescription, ?Patient $patient = null): array
    {
        $patient ??= $prescription->patient;

        return [
            'id' => $prescription->id,
            'patient_id' => $prescription->patient_id,
            'appointment_id' => $prescription->appointment_id,
            'drug_allergy' => $prescription->drug_allergy,
            'weight' => $prescription->weight,
            'height' => $prescription->height,
            'recommendations' => $prescription->recommendations,
            'doctor_name' => $prescription->doctor?->name ?: $prescription->creator?->name,
            'created_at' => optional($prescription->created_at)?->toIso8601String(),
            'updated_at' => optional($prescription->updated_at)?->toIso8601String(),
            'items' => $prescription->items->map(fn (PatientPrescriptionItem $item) => [
                'id' => $item->id,
                'drug_name' => $item->drug_name,
                'dose' => $item->dose,
                'quantity' => $item->quantity,
                'usage_method' => $item->usage_method,
                'sort_order' => $item->sort_order,
            ])->values(),
            'patient' => $patient ? $this->serializePatient($patient) : null,
        ];
    }

    private function serializePatient(Patient $patient): array
    {
        return [
            'id' => $patient->id,
            'first_name' => $patient->first_name,
            'last_name' => $patient->last_name,
            'full_name' => trim(($patient->first_name ?? '').' '.($patient->last_name ?? '')),
            'file_number' => $patient->file_number,
            'phone' => $patient->phone,
            'birth_date' => $patient->birth_date,
            'medical_history' => $patient->medical_history,
            'weight' => $patient->weight,
            'height' => $patient->height,
            'gender' => $patient->gender,
        ];
    }

    private function nullableString(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : $text;
    }
}
