<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppointmentDayNote extends Model
{
    protected $fillable = [
        'month',
        'day_num',
        'body',
        'updated_by',
    ];

    protected $casts = [
        'day_num' => 'integer',
    ];

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
