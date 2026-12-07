<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LandingWheelSpin extends Model
{
    protected $fillable = ['landing_page_id', 'element_id', 'name', 'phone', 'prize', 'code', 'redeemed_at'];

    protected $casts = ['redeemed_at' => 'datetime'];

    protected $appends = ['is_win'];

    public function landingPage(): BelongsTo { return $this->belongsTo(LandingPage::class); }

    /**
     * بخش «پوچ» کد تخفیف نمی‌دهد: یا تیک «پوچ» خورده، یا متنش «پوچ» / «بدون جایزه» است
     * (تا اگر مدیر فقط متن را «پوچ» نوشت و تیکش را نزد، باز هم کد صادر نشود).
     */
    public static function isEmptySegment(array $segment): bool
    {
        return ! empty($segment['empty']) || self::isEmptyLabel((string) ($segment['label'] ?? ''));
    }

    public static function isEmptyLabel(string $label): bool
    {
        $normalized = preg_replace('/[\s\x{200C}\x{200F}\x{200E}!.،…:\-]+/u', '', $label) ?? $label;
        $normalized = strtr($normalized, ['ي' => 'ی', 'ك' => 'ک']);

        return str_contains($normalized, 'پوچ') || str_contains($normalized, 'بدونجایزه');
    }

    /** کد چرخش پوچ = «X» + کد ۶ حرفی (۷ کاراکتر). کدهای برنده ۶ کاراکترند و ممکن است تصادفاً با X شروع شوند. */
    public static function isLosingCode(string $code): bool
    {
        return strlen($code) === 7 && str_starts_with($code, 'X');
    }

    /** چرخش برنده: کد پوچ ندارد و جایزه‌اش هم پوچ نیست (برای رکوردهای قدیمی). */
    public function getIsWinAttribute(): bool
    {
        return ! self::isLosingCode((string) $this->code) && ! self::isEmptyLabel((string) $this->prize);
    }

}
