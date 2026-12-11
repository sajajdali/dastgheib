<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasCustomerCommission;
use App\Models\Concerns\HasSaveVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Doctor extends Model
{
    use Auditable, HasCustomerCommission, HasSaveVersion;

    public function activitySection(): string { return 'پزشکان'; }

    protected $fillable = [
        'name',
        'user_id',
        'office_id',
        'bonus',
        'commission_customer_scope',
        'new_customer_bonus',
        'existing_customer_bonus',
        'commission_after_materials',
        'sales_bonus_enabled',
        'sales_bonus_tiers',
        'referral_commission_type',
        'referral_commission_value',
        'salary',
        'hourly_rate',
        'overtime_hourly_rate',
        'shortage_hourly_deduction',
        'absence_deduction',
        'allowed_shortage_hours',
        'available_days',
        'service_section_ids',
        'profile_photo_path',
        'profile_thumbnail_path',
        'personal_report_columns',
    ];

    protected $casts = [
        'available_days' => 'array',
        'service_section_ids' => 'array',
        'commission_after_materials' => 'boolean',
        'sales_bonus_enabled' => 'boolean',
        'sales_bonus_tiers' => 'array',
        'new_customer_bonus' => 'float',
        'existing_customer_bonus' => 'float',
        'allowed_shortage_hours' => 'decimal:2',
        'referral_commission_value' => 'float',
        'personal_report_columns' => 'array',
    ];

    protected $appends = ['profile_photo_url', 'profile_thumbnail_url', 'avatar_url', 'save_version'];

    public function getProfilePhotoUrlAttribute(): ?string
    {
        return $this->profile_photo_path
            ? Storage::disk('public')->url($this->profile_photo_path)
            : null;
    }

    public function getProfileThumbnailUrlAttribute(): ?string
    {
        return $this->profile_thumbnail_path
            ? Storage::disk('public')->url($this->profile_thumbnail_path)
            : null;
    }

    public function getAvatarUrlAttribute(): ?string
    {
        return $this->profile_thumbnail_url ?: $this->profile_photo_url;
    }

    public function office()
    {
        return $this->belongsTo(Office::class);
    }
}
