<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LandingWheelSpin extends Model
{
    protected $fillable = ['landing_page_id', 'element_id', 'name', 'phone', 'prize', 'code', 'expires_at', 'redeemed_at'];

    protected $casts = ['redeemed_at' => 'datetime', 'expires_at' => 'datetime'];

    protected $appends = ['is_win', 'is_expired', 'validity'];

    /** حداکثر مدت اعتبار قابل تنظیم برای هر جایزه (روز). */
    public const MAX_VALID_DAYS = 3650;

    /** مدت اعتبار جایزهٔ یک بخش (روز)؛ ۰ یعنی بدون انقضا. */
    public static function validDays(array $segment): int
    {
        return max(0, min(self::MAX_VALID_DAYS, (int) ($segment['validDays'] ?? 0)));
    }

    /** پایان روزِ «تاریخ برنده‌شدن + مدت اعتبار» (به وقت کلینیک). */
    public static function expiryFor(int $days, $from = null): ?\Illuminate\Support\Carbon
    {
        return $days > 0 ? \Illuminate\Support\Carbon::parse($from ?? now())->addDays($days)->endOfDay() : null;
    }

    public function getIsExpiredAttribute(): bool
    {
        return $this->expires_at !== null && $this->redeemed_at === null && $this->expires_at->isPast();
    }

    /** وضعیت اعتبار: lose (پوچ)، used (استفاده‌شده)، expired (منقضی)، valid (معتبر). */
    public function getValidityAttribute(): string
    {
        if (! $this->is_win) return 'lose';
        if ($this->redeemed_at) return 'used';

        return $this->is_expired ? 'expired' : 'valid';
    }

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
