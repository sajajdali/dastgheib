<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PatientImportLookup extends Model
{
    protected $fillable = [
        'kind',
        'code',
        'label',
        'channel_name',
        'seen_count',
    ];

    protected $casts = [
        'seen_count' => 'integer',
    ];
}
