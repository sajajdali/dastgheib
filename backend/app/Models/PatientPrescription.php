<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Concerns\Auditable;

class PatientPrescription extends Model
{
    use Auditable;

    public function activitySection(): string
    {
        return 'نسخه الکترونیک';
    }

    public function activityLabel(): string
    {
        $patient = $this->patient;
        $name = $patient
            ? trim(($patient->first_name ?? '').' '.($patient->last_name ?? ''))
            : '';

        return $name !== '' ? 'نسخه '.$name : 'نسخه #'.$this->getKey();
    }

    protected $fillable = [
        'patient_id',
        'appointment_id',
        'doctor_user_id',
        'drug_allergy',
        'weight',
        'height',
        'recommendations',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'weight' => 'float',
        'height' => 'float',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'doctor_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PatientPrescriptionItem::class, 'prescription_id')->orderBy('sort_order')->orderBy('id');
    }
}
