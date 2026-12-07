<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class LandingPage extends Model
{
    // تاریخچهٔ کامل محتوا لاگ نمی‌شود (ذخیرهٔ خودکار حجم سوابق را زیاد می‌کند)؛ کنترلر ایجاد/حذف را دستی ثبت می‌کند.

    protected $fillable = [
        'title', 'slug', 'content', 'settings', 'is_active', 'is_suggested', 'sort_order', 'created_by', 'published_at',
    ];

    protected $casts = [
        'content' => 'array',
        'settings' => 'array',
        'is_active' => 'boolean',
        'is_suggested' => 'boolean',
        'published_at' => 'datetime',
    ];

    public function leads(): HasMany { return $this->hasMany(LandingLead::class); }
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
