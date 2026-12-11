<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasSaveVersion;
use Illuminate\Database\Eloquent\Model;

class InventorySection extends Model
{
    use Auditable, HasSaveVersion;

    protected $appends = ['save_version'];

    public function activitySection(): string { return 'بخش‌های خدمات'; }

    protected $fillable = [
        'parent_id',
        'level',
        'name',
        'color',
        'photos_required',
        'commission_type',
        'commission_value',
        'sort_order',
    ];

    protected $casts = [
        'level' => 'integer',
        'photos_required' => 'boolean',
        'commission_value' => 'decimal:2',
    ];

    public function inventories()
    {
        return $this->hasMany(Inventory::class, 'section_id');
    }

    public function commissions()
    {
        return $this->hasMany(InventoryCommission::class, 'inventory_section_id');
    }

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parent_id');
    }
}
