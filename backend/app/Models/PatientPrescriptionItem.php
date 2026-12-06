<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientPrescriptionItem extends Model
{
    protected $fillable = [
        'prescription_id',
        'drug_name',
        'dose',
        'quantity',
        'usage_method',
        'sort_order',
    ];

    public function prescription(): BelongsTo
    {
        return $this->belongsTo(PatientPrescription::class, 'prescription_id');
    }
}
