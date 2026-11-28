<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasSaveVersion;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Inventory extends Model
{
    use HasFactory, Auditable, HasSaveVersion;

    protected $appends = ['save_version', 'content_save_version'];

    public function getContentSaveVersionAttribute(): string
    {
        $attributes = self::canonicalSaveAttributes($this);
        unset($attributes['stock'], $attributes['updated_at']);

        return hash('sha256', json_encode($attributes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function activitySection(): string { return 'انبار'; }

    protected $fillable = [
        'section_id',
        'name',
        'service_tags',
        'amount',
        'price',
        'count',
        'time',
        'stock',
        'track_stock',
        'min_stock',
        'active',
        'show_quantity',
        'followup_days',
        'sort_order',
        'default_commission_type',
        'default_commission_value',
    ];

    protected $casts = [
        'active' => 'boolean',
        'show_quantity' => 'boolean',
        'track_stock' => 'boolean',
        'service_tags' => 'array',
        'default_commission_value' => 'decimal:2',
    ];

    public function section()
    {
        return $this->belongsTo(InventorySection::class, 'section_id');
    }

    public function commissions()
    {
        return $this->hasMany(InventoryCommission::class);
    }

    public function defaultAddons(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'inventory_addons', 'inventory_id', 'addon_inventory_id')
            ->withTimestamps();
    }

    public function addonDefinitions(): BelongsToMany
    {
        return $this->belongsToMany(InventoryAddonDefinition::class, 'inventory_addon_assignments', 'inventory_id', 'inventory_addon_definition_id')
            ->withTimestamps();
    }

    public function bookingSetting() { return $this->hasOne(InventoryBookingSetting::class); }
    public function bookingResources() { return $this->hasMany(InventoryBookingResource::class); }
    public function bookingExceptions() { return $this->hasMany(InventoryBookingException::class); }
    public function bookingRules() { return $this->hasMany(InventoryBookingRule::class); }
    public function appointmentServiceBookings() { return $this->hasMany(AppointmentServiceBooking::class); }
}
