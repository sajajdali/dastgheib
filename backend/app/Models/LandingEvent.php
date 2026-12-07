<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LandingEvent extends Model
{
    public const UPDATED_AT = null;

    public const TYPES = ['view', 'lead', 'video_play', 'audio_play', 'button_click', 'call_click', 'wheel_spin', 'social_click', 'location_click'];

    protected $fillable = ['landing_page_id', 'type', 'visitor', 'created_at'];
}
