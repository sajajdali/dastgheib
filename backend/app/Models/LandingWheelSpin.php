<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LandingWheelSpin extends Model
{
    protected $fillable = ['landing_page_id', 'element_id', 'name', 'phone', 'prize', 'code', 'redeemed_at'];

    protected $casts = ['redeemed_at' => 'datetime'];

    public function landingPage(): BelongsTo { return $this->belongsTo(LandingPage::class); }
}
