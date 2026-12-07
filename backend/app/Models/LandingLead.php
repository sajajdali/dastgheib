<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class LandingLead extends Model
{
    protected $fillable = [
        'landing_page_id', 'source', 'name', 'phone', 'photo_path', 'message', 'preferred_date',
        'consultant', 'status', 'note', 'follow_up_date', 'visitor',
    ];

    protected $casts = ['follow_up_date' => 'date:Y-m-d'];

    protected $appends = ['photo_url'];

    public function landingPage(): BelongsTo { return $this->belongsTo(LandingPage::class); }

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null;
    }
}
