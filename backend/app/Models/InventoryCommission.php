<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class InventoryCommission extends Model
{
    use Auditable;

    public function activitySection(): string { return 'پورسانت خدمات'; }

    protected $fillable = [
        'inventory_id',
        'inventory_section_id',
        'recipient_type',
        'recipient_id',
        'recipient_name',
        'commission_type',
        'commission_value',
    ];

    protected $casts = [
        'commission_value' => 'decimal:2',
    ];

    public function inventory()
    {
        return $this->belongsTo(Inventory::class);
    }

    public function section()
    {
        return $this->belongsTo(InventorySection::class, 'inventory_section_id');
    }
}
