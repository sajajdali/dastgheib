<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class LandingMedia extends Model
{
    protected $table = 'landing_media';

    protected $fillable = ['landing_page_id', 'kind', 'path', 'mime', 'size'];

    protected $appends = ['url'];

    public function getUrlAttribute(): string
    {
        return Storage::disk('public')->url($this->path);
    }
}
