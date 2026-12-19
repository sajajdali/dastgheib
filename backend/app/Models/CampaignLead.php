<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampaignLead extends Model
{
    /** پرس‌وجوهای کمپین فقط ردیف‌های خود کمپین را می‌بینند؛ ردیف‌های وصل‌شده به نوبت/خدمت/لندینگ با withCenters(). */
    public const OWN_ROWS = 'own_rows';

    protected $fillable = [
        'campaign_id',
        'local_id',
        'center_type',
        'sort_order',
        'full_name',
        'phone',
        'gender',
        'consultant',
        'source',
        'status',
        'interest',
        'reason',
        'contact_date',
        'contact_time',
        'follow_up_date',
        'source_date',
        'subsection_id',
        'subsection_name',
        'appointment_registered',
        'appointment_done',
        'meaningful',
        'payload',
        'closed_at',
        'closed_reason',
    ];

    protected $casts = [
        'appointment_registered' => 'boolean',
        'appointment_done' => 'boolean',
        'meaningful' => 'boolean',
        'payload' => 'array',
        'subsection_id' => 'integer',
        'sort_order' => 'integer',
        'closed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(self::OWN_ROWS, fn (Builder $query) => $query->whereNull('campaign_leads.center_type'));
    }

    public static function withCenters(): Builder
    {
        return static::query()->withoutGlobalScope(self::OWN_ROWS);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }
}
