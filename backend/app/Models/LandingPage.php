<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class LandingPage extends Model
{
    // تاریخچهٔ کامل محتوا لاگ نمی‌شود (ذخیرهٔ خودکار حجم سوابق را زیاد می‌کند)؛ کنترلر ایجاد/حذف را دستی ثبت می‌کند.

    protected $fillable = [
        'title', 'slug', 'kind', 'content', 'settings', 'is_active', 'is_suggested',
        'password_protected', 'page_password', 'sort_order', 'created_by', 'published_at',
    ];

    protected $hidden = [
        'page_password',
    ];

    protected $casts = [
        'content' => 'array',
        'settings' => 'array',
        'is_active' => 'boolean',
        'is_suggested' => 'boolean',
        'password_protected' => 'boolean',
        'published_at' => 'datetime',
    ];

    public const KIND_LANDING = 'landing';
    public const DEFAULT_LEAD_PHOTO_MAX = 3;
    public const MAX_LEAD_PHOTO_MAX = 10;

    public function leads(): HasMany { return $this->hasMany(LandingLead::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function formResponses(): HasMany { return $this->hasMany(FormResponse::class); }

    /**
     * حداکثر عکس فرم مشتری روی این صفحه.
     * اگر چند دکمهٔ فرم باشد، سقف بالاتر اعمال می‌شود؛ فرم بدون درخواست عکس صفر است.
     */
    public function leadPhotoLimit(): int
    {
        $max = 0;
        foreach (($this->content['containers'] ?? []) as $container) {
            foreach (($container['columns'] ?? []) as $column) {
                foreach ($column as $element) {
                    if (($element['type'] ?? '') !== 'button') {
                        continue;
                    }
                    $props = is_array($element['props'] ?? null) ? $element['props'] : [];
                    if (($props['action'] ?? 'form') !== 'form') {
                        continue;
                    }
                    $ask = $props['askPhoto'] ?? true;
                    if ($ask === false || $ask === 0 || $ask === '0' || $ask === 'false') {
                        continue;
                    }
                    $n = (int) ($props['photoMaxCount'] ?? self::DEFAULT_LEAD_PHOTO_MAX);
                    if ($n < 1) {
                        $n = self::DEFAULT_LEAD_PHOTO_MAX;
                    }
                    $max = max($max, min(self::MAX_LEAD_PHOTO_MAX, $n));
                }
            }
        }

        return $max;
    }

    public function events(): HasMany { return $this->hasMany(LandingEvent::class); }
    public function media(): HasMany { return $this->hasMany(LandingMedia::class); }
    public function spins(): HasMany { return $this->hasMany(LandingWheelSpin::class); }

    /** اسلاگ کوتاه ۴ تا ۶ کاراکتری تا لینک در پیامک کوتاه بماند (حروف مبهم مثل 0/O/l/1 حذف شده‌اند). */
    public static function generateSlug(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        for ($length = 4; $length <= 8; $length++) {
            for ($try = 0; $try < 6; $try++) {
                $slug = '';
                for ($i = 0; $i < $length; $i++) {
                    $slug .= $alphabet[random_int(0, strlen($alphabet) - 1)];
                }
                if (! static::where('slug', $slug)->exists()) {
                    return $slug;
                }
            }
        }

        return Str::lower(Str::random(10));
    }
}
