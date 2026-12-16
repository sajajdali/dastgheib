<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class LandingLead extends Model
{
    protected $fillable = [
        'landing_page_id', 'source', 'name', 'phone', 'photo_path', 'photo_paths', 'message', 'preferred_date',
        'consultant', 'status', 'note', 'follow_up_date', 'visitor',
    ];

    protected $casts = ['follow_up_date' => 'date:Y-m-d', 'photo_paths' => 'array'];

    protected $appends = ['photo_url', 'photo_urls'];

    public function landingPage(): BelongsTo { return $this->belongsTo(LandingPage::class); }

    /** مسیرهای ذخیره‌شده؛ لیدهای قدیمی فقط photo_path دارند. */
    public function storedPhotoPaths(): array
    {
        $paths = array_values(array_filter((array) ($this->photo_paths ?: []), fn ($path) => is_string($path) && $path !== ''));
        if (! $paths && is_string($this->photo_path) && $this->photo_path !== '') {
            $paths = [$this->photo_path];
        }

        return $paths;
    }

    public function getPhotoUrlAttribute(): ?string
    {
        $path = $this->storedPhotoPaths()[0] ?? null;

        return $path ? Storage::disk('public')->url($path) : null;
    }

    public function getPhotoUrlsAttribute(): array
    {
        return array_map(fn (string $path) => Storage::disk('public')->url($path), $this->storedPhotoPaths());
    }
}
