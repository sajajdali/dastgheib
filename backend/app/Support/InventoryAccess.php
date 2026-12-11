<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * دسترسی جزئی «مدیریت خدمات و انبار».
 * در جدول inventories: amount = قیمت کالا/خدمت، price = هزینهٔ مواد مصرفی.
 */
class InventoryAccess
{
    /** مجوز ویرایش ⇐ کلیدهای ردیف کالا/خدمت در درخواست ذخیره. */
    private const ITEM_FIELDS = [
        'inventory.price.edit' => ['amount'],
        'inventory.cost.edit' => ['price'],
        'inventory.stock.edit' => ['stock', 'track_stock'],
        'inventory.min_stock.edit' => ['min_stock', 'minStock'],
        'inventory.item_commission.edit' => ['default_commission_type', 'defaultCommissionType', 'default_commission_value', 'defaultCommissionValue', 'commissions'],
        'inventory.update' => ['section_id', 'sectionId', 'name', 'service_tags', 'serviceTags', 'count', 'active',
            'followup_days', 'followupDays', 'sort_order', 'show_quantity', 'showQuantity',
            'default_addon_ids', 'defaultAddonIds', 'addon_definition_ids', 'addonDefinitionIds'],
    ];

    private const SECTION_COMMISSION_KEYS = [
        'commission_type', 'commissionType', 'commission_value', 'commissionValue', 'commissions',
    ];

    /**
     * @return array{items: array, sections: array, deleted_item_ids: array, deleted_section_ids: array}
     */
    public static function enforceStore(?User $user, array $items, array $sections, array $deletedItems, array $deletedSections): array
    {
        $can = fn (string $permission) => (bool) $user?->can($permission);

        $items = array_values(array_filter(array_map(function ($item) use ($can) {
            if (! is_array($item)) return null;
            $isNew = empty($item['id']);
            if ($isNew && ! $can('inventory.create')) return null;
            foreach (self::ITEM_FIELDS as $permission => $fields) {
                // ردیف جدید: نام، بخش و ترتیب برای ساخت لازم است و با «افزودن ردیف» مجاز است.
                if ($isNew && $permission === 'inventory.update') continue;
                if ($can($permission)) continue;
                foreach ($fields as $field) unset($item[$field]);
            }

            return $item;
        }, $items)));

        $sections = array_values(array_filter(array_map(function ($section) use ($can) {
            if (! is_array($section)) return null;
            if (empty($section['id'])) {
                $hasParent = ! empty($section['parent_id'] ?? $section['parentId'] ?? null);
                if (! $can($hasParent ? 'inventory.subsections.create' : 'inventory.sections.create')) return null;
            } elseif (! $can('inventory.update')) {
                $section = array_intersect_key($section, array_flip(['id', 'save_version', 'client_id', ...self::SECTION_COMMISSION_KEYS]));
            }
            if (! $can('inventory.section_commission.edit')) {
                foreach (self::SECTION_COMMISSION_KEYS as $key) unset($section[$key]);
            }

            return $section;
        }, $sections)));

        return [
            'items' => $items,
            'sections' => $sections,
            'deleted_item_ids' => $can('inventory.delete') ? $deletedItems : [],
            'deleted_section_ids' => $can('inventory.delete') ? $deletedSections : [],
        ];
    }

    /** پنهان‌سازی فیلدهای بدون «مشاهده» در فهرست کالا/خدمات. */
    public static function hideItems(Collection $items, ?User $user): Collection
    {
        $showPrice = $user?->canAny(['inventory.price.view', 'appointments.columns.amount.view']);
        $showCost = $user?->can('inventory.cost');
        $showStock = $user?->can('inventory.stock.view');
        $showMinStock = $user?->can('inventory.min_stock.view');
        $showCommission = $user?->can('inventory.item_commission.view');
        $showBooking = $user?->canAny(['inventory.booking.view', 'appointments.view']);

        return $items->each(function ($item) use ($showPrice, $showCost, $showStock, $showMinStock, $showCommission, $showBooking): void {
            if (! $showPrice) $item->setAttribute('amount', null);
            if (! $showCost) $item->setAttribute('price', null);
            if (! $showStock) $item->setAttribute('stock', null);
            if (! $showMinStock) $item->setAttribute('min_stock', null);
            if (! $showCommission) {
                $item->setAttribute('default_commission_type', null);
                $item->setAttribute('default_commission_value', null);
                $item->setRelation('commissions', collect());
            }
            if (! $showBooking) {
                $item->setRelation('bookingSetting', null);
                $item->setRelation('bookingResources', collect());
            }
        });
    }

    public static function hideSections(Collection $sections, ?User $user): Collection
    {
        if ($user?->can('inventory.section_commission.view')) return $sections;

        return $sections->each(function ($section): void {
            $section->setAttribute('commission_type', null);
            $section->setAttribute('commission_value', null);
            $section->setRelation('commissions', collect());
        });
    }
}
