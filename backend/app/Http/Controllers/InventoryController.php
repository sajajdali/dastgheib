<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Doctor;
use App\Models\Inventory;
use App\Models\InventoryCommission;
use App\Models\InventoryAddon;
use App\Models\InventoryAddonDefinition;
use App\Models\InventoryMovement;
use App\Models\InventoryBookingResource;
use App\Models\InventorySection;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

use App\Support\InventoryAccess;

class InventoryController extends Controller
{
    public function index(Request $request)
    {
        // Large demo/stress trees can exceed the default 128M ceiling while serializing relations.
        if (function_exists('ini_set')) {
            @ini_set('memory_limit', '512M');
        }

        $items = Inventory::with(['section', 'commissions', 'defaultAddons', 'addonDefinitions', 'bookingSetting', 'bookingResources.availabilities.breaks'])
            ->orderBy('section_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        InventoryAccess::hideItems($items, $request->user());
        InventoryAccess::hideSections($items->pluck('section')->filter()->values(), $request->user());

        return response()->json($items);
    }

    public function context(Request $request)
    {
        if (function_exists('ini_set')) {
            @ini_set('memory_limit', '512M');
        }

        $sectionQuery = InventorySection::query()->orderBy('sort_order')->orderBy('id');
        if (Schema::hasTable('inventory_commissions') && Schema::hasColumn('inventory_commissions', 'inventory_section_id')) {
            $sectionQuery->with('commissions');
        }

        return response()->json([
            'sections' => InventoryAccess::hideSections($sectionQuery->get(), $request->user()),
            'doctors' => Doctor::query()->orderBy('name')->get(['id', 'name', 'available_days']),
            'staff' => Staff::query()->orderBy('name')->get(['id', 'name']),
            'users' => User::query()->orderBy('name')->get(['id', 'name', 'mobile']),
            'service_tags' => app(HumanResourceController::class)->serviceTags(),
            'addons' => InventoryAddonDefinition::query()->orderBy('sort_order')->orderBy('name')->get(),
            // ستون «مراقبت‌ها» در خدمات و گزینهٔ ارسال مراقبت فقط برای مراکزی که ماژول را دارند.
            'care' => ['enabled' => \App\Support\CarePages::enabled(), 'pages' => \App\Support\CarePages::options()],
        ]);
    }

    private ?bool $addonChargeColumn = null;

    private function addonChargeColumnExists(): bool
    {
        return $this->addonChargeColumn ??= Schema::hasColumn('inventory_addon_definitions', 'charge_patient');
    }

    public function storeAddonDefinitions(Request $request)
    {
        $data = $request->validate([
            'items' => ['required', 'array'],
            'items.*.id' => ['nullable', 'integer', 'distinct'],
            'items.*.save_version' => ['nullable', 'string'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.amount' => ['nullable'],
            'items.*.price' => ['nullable'],
            'items.*.charge_patient' => ['nullable', 'boolean'],
            'items.*.stock' => ['nullable', 'integer'],
            'items.*.track_stock' => ['nullable', 'boolean'],
            'items.*.min_stock' => ['nullable', 'integer', 'min:0'],
            'items.*.minStock' => ['nullable', 'integer', 'min:0'],
            'items.*.active' => ['nullable', 'boolean'],
            'deleted_ids' => ['nullable', 'array'],
            'deleted_ids.*' => ['integer', 'distinct'],
        ]);

        $user = $request->user();
        $data['items'] = array_map(function (array $item) use ($user) {
            foreach (['inventory.price.edit' => ['amount', 'charge_patient'], 'inventory.cost.edit' => ['price'],
                'inventory.stock.edit' => ['stock', 'track_stock'], 'inventory.min_stock.edit' => ['min_stock', 'minStock']] as $permission => $fields) {
                if (! $user?->can($permission)) foreach ($fields as $field) unset($item[$field]);
            }

            return $item;
        }, $data['items']);
        if (! $user?->can('inventory.delete')) $data['deleted_ids'] = [];

        DB::transaction(function () use ($data) {
            foreach (array_values($data['items']) as $index => $item) {
                $record = ! empty($item['id'])
                    ? InventoryAddonDefinition::query()->lockForUpdate()->find($item['id'])
                    : null;
                if (! $record && ! empty($item['id'])) {
                    throw ValidationException::withMessages(['items' => 'یکی از جانبی‌ها دیگر وجود ندارد. صفحه را تازه‌سازی کنید.']);
                }
                if ($record && (empty($item['save_version']) || ! hash_equals($record->save_version, $item['save_version']))) {
                    throw ValidationException::withMessages(['items' => 'این جانبی در صفحهٔ دیگری تغییر کرده است. صفحه را تازه‌سازی کنید.']);
                }
                if (! $record) $record = new InventoryAddonDefinition();
                $previousStock = (int) ($record->stock ?? 0);
                $record->fill([
                    'name' => trim($item['name']),
                    'amount' => $item['amount'] ?? ($record->amount ?? 0),
                    'price' => $item['price'] ?? ($record->price ?? 0),
                    'stock' => isset($item['stock']) ? (int) $item['stock'] : ($record->stock ?? 0),
                    'track_stock' => $item['track_stock'] ?? ($record->track_stock ?? ((int) ($item['stock'] ?? 0) !== 0)),
                    'min_stock' => $item['min_stock'] ?? $item['minStock'] ?? ($record->min_stock ?? 5),
                    'active' => $item['active'] ?? true,
                    'sort_order' => $item['sort_order'] ?? $index,
                ]);
                if (array_key_exists('charge_patient', $item) && $this->addonChargeColumnExists()) {
                    $record->charge_patient = (bool) $item['charge_patient'];
                }
                if (! $record->exists || $record->isDirty()) $record->save();
                $this->recordSetStockMovement($record, $previousStock);
            }
            foreach ($data['deleted_ids'] ?? [] as $id) {
                $record = InventoryAddonDefinition::query()->lockForUpdate()->find($id);
                if (! $record) continue;
                if ($record->inventories()->exists()) {
                    throw ValidationException::withMessages(['items' => "جانبی «{$record->name}» در خدمات استفاده می‌شود؛ ابتدا ارتباط آن را بردارید."]);
                }
                if (InventoryMovement::query()->where('inventory_addon_definition_id', $record->id)->exists()) {
                    throw ValidationException::withMessages(['items' => "جانبی «{$record->name}» سابقهٔ گردش موجودی دارد؛ آن را غیرفعال کنید."]);
                }
                $record->delete();
            }
        });

        return response()->json([
            'message' => 'جانبی‌ها ذخیره شدند.',
            'addons' => InventoryAddonDefinition::query()->orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'items' => ['nullable', 'array'],
            'items.*.id' => ['nullable', 'integer', 'distinct'],
            'items.*.save_version' => ['nullable', 'string'],
            'items.*.content_save_version' => ['nullable', 'string'],
            'sections' => ['nullable', 'array'],
            'sections.*.id' => ['nullable', 'integer', 'distinct'],
            'sections.*.save_version' => ['nullable', 'string'],
            'deleted_item_ids' => ['nullable', 'array'],
            'deleted_item_ids.*' => ['integer', 'distinct'],
            'deleted_section_ids' => ['nullable', 'array'],
            'deleted_section_ids.*' => ['integer', 'distinct'],
            // موجودی منفی نشان‌دهنده کمبود ثبت‌شده توسط خدمات انجام‌شده است.
            'items.*.stock' => ['nullable', 'integer'],
            'items.*.track_stock' => ['nullable', 'boolean'],
            'items.*.min_stock' => ['nullable', 'integer', 'min:0'],
            'items.*.minStock' => ['nullable', 'integer', 'min:0'],
        ]);
        // هر فیلد (قیمت، هزینهٔ مواد، موجودی، پورسانت و...) فقط با مجوز ویرایش همان فیلد ذخیره می‌شود.
        $allowed = InventoryAccess::enforceStore(
            $request->user(),
            (array) $request->input('items', []),
            (array) $request->input('sections', []),
            (array) $request->input('deleted_item_ids', []),
            (array) $request->input('deleted_section_ids', []),
        );
        $request->merge(['deleted_item_ids' => $allowed['deleted_item_ids'], 'deleted_section_ids' => $allowed['deleted_section_ids']]);
        $items = $allowed['items'];
        $sections = $allowed['sections'];

        $this->ensureItemsBelongToSubsections($items, $sections);

        $savedIds = DB::transaction(function () use ($items, $sections, $request) {
            $sectionIdMap = [];
            foreach (array_values($sections) as $index => $section) {
                if (empty($section['id']) && empty($section['name'])) continue;
                $record = ! empty($section['id'])
                    ? InventorySection::query()->lockForUpdate()->find($section['id'])
                    : null;
                if (! $record && ! empty($section['id'])) {
                    throw ValidationException::withMessages(['sections' => 'یکی از بخش‌ها دیگر وجود ندارد. صفحه را تازه‌سازی کنید.']);
                }
                if ($record && (empty($section['save_version']) || ! hash_equals($record->save_version, $section['save_version']))) {
                    throw ValidationException::withMessages(['sections' => 'این بخش در صفحهٔ دیگری تغییر کرده است. صفحه را تازه‌سازی کنید.']);
                }
                if (! $record) $record = new InventorySection();
                $sectionAttributes = [
                    'name' => trim($section['name'] ?? ''),
                    'color' => $section['color'] ?? null,
                    'sort_order' => $section['sort_order'] ?? $index,
                ];
                if (Schema::hasColumn('inventory_sections', 'photos_required')) {
                    $sectionAttributes['photos_required'] = array_key_exists('photos_required', $section)
                        ? filter_var($section['photos_required'], FILTER_VALIDATE_BOOLEAN)
                        : (array_key_exists('photosRequired', $section)
                            ? filter_var($section['photosRequired'], FILTER_VALIDATE_BOOLEAN)
                            : true);
                }
                if (Schema::hasColumn('inventory_sections', 'commission_type')) {
                    $rawType = $section['commission_type'] ?? $section['commissionType'] ?? null;
                    $rawValue = $section['commission_value'] ?? $section['commissionValue'] ?? null;
                    $hasRuleKey = array_key_exists('commission_type', $section)
                        || array_key_exists('commissionType', $section)
                        || array_key_exists('commission_value', $section)
                        || array_key_exists('commissionValue', $section);
                    if ($hasRuleKey) {
                        $type = in_array($rawType, ['percent', 'fixed'], true) ? $rawType : null;
                        $sectionAttributes['commission_type'] = $type;
                        $sectionAttributes['commission_value'] = $type === null ? null : (float) $rawValue;
                    }
                }
                if ($record->exists) {
                    $sectionAttributes = array_filter($sectionAttributes, function ($key) use ($section) {
                        if ($key === 'photos_required') {
                            return array_key_exists('photos_required', $section) || array_key_exists('photosRequired', $section);
                        }
                        if ($key === 'commission_type' || $key === 'commission_value') {
                            return array_key_exists('commission_type', $section)
                                || array_key_exists('commissionType', $section)
                                || array_key_exists('commission_value', $section)
                                || array_key_exists('commissionValue', $section);
                        }

                        return array_key_exists($key, $section);
                    }, ARRAY_FILTER_USE_KEY);
                }
                $record->fill($sectionAttributes);
                if (! $record->exists || $record->isDirty()) $record->save();
                if (array_key_exists('commissions', $section)
                    && Schema::hasTable('inventory_commissions')
                    && Schema::hasColumn('inventory_commissions', 'inventory_section_id')) {
                    $this->syncSectionCommissions($record, $section['commissions'] ?? []);
                }
                foreach (['id', 'client_id'] as $key) {
                    if (! empty($section[$key])) $sectionIdMap[(string) $section[$key]] = $record->id;
                }
            }
            foreach ($sections as $section) {
                $key = (string) ($section['id'] ?? $section['client_id'] ?? '');
                if (! isset($sectionIdMap[$key])) continue;
                $record = InventorySection::query()->findOrFail($sectionIdMap[$key]);
                $parentKey = $section['parent_id'] ?? $section['parentId'] ?? null;
                $parentId = $this->resolveSectionId($parentKey, $sectionIdMap);
                if ($parentId && ! InventorySection::query()->whereKey($parentId)->exists()) {
                    throw ValidationException::withMessages(['sections' => 'بخش والد پیدا نشد. صفحه را تازه‌سازی کنید.']);
                }
                if ($parentId === $record->id) {
                    throw ValidationException::withMessages(['sections' => 'بخش نمی‌تواند والد خودش باشد.']);
                }
                if (array_key_exists('parent_id', $section) || array_key_exists('parentId', $section) || empty($section['id'])) {
                    $record->parent_id = $parentId;
                    $record->level = $parentId ? (int) InventorySection::query()->whereKey($parentId)->value('level') + 1 : 1;
                }
                if ($record->isDirty()) $record->save();
            }

            $inventoryIdMap = [];
            $pendingAddonIds = [];
            $pendingAddonDefinitionIds = [];
            foreach (array_values($items) as $index => $item) {
                if (empty($item['id']) && empty($item['name']) && empty($item['amount']) && empty($item['price']) && empty($item['stock'])) continue;
                $sectionKey = $item['section_id'] ?? $item['sectionId'] ?? null;
                $inventory = ! empty($item['id']) ? Inventory::query()->lockForUpdate()->find($item['id']) : null;
                if (! $inventory && ! empty($item['id'])) {
                    throw ValidationException::withMessages(['items' => 'یکی از خدمات دیگر وجود ندارد. صفحه را تازه‌سازی کنید.']);
                }
                if ($inventory && (empty($item['save_version']) || ! hash_equals($inventory->save_version, $item['save_version']))) {
                    $stockOnlyChange = ! array_key_exists('stock', $item)
                        && ! empty($item['content_save_version'])
                        && hash_equals($inventory->content_save_version, $item['content_save_version']);
                    if (! $stockOnlyChange) {
                        throw ValidationException::withMessages(['items' => 'این خدمت در صفحهٔ دیگری تغییر کرده است. صفحه را تازه‌سازی کنید.']);
                    }
                }
                if (! $inventory) $inventory = new Inventory();
                $previousStock = (int) ($inventory->stock ?? 0);
                $attributes = [
                    'section_id' => $this->resolveSectionId($sectionKey, $sectionIdMap),
                    'name' => $item['name'] ?? null,
                    'service_tags' => $this->normalizeServiceTags(
                        array_key_exists('service_tags', $item) ? $item['service_tags'] : ($item['serviceTags'] ?? [])
                    ),
                    'amount' => $item['amount'] ?? null,
                    'price' => $item['price'] ?? null,
                    'count' => $item['count'] ?? 0,
                    'stock' => isset($item['stock']) ? (int) $item['stock'] : null,
                    'track_stock' => $item['track_stock'] ?? ((int) ($item['stock'] ?? 0) !== 0),
                    'min_stock' => $item['min_stock'] ?? $item['minStock'] ?? 5,
                    'active' => $item['active'] ?? true,
                    'followup_days' => max(0, (int) ($item['followup_days'] ?? $item['followupDays'] ?? 0)),
                    'sort_order' => $item['sort_order'] ?? $index,
                    'default_commission_type' => $item['default_commission_type'] ?? $item['defaultCommissionType'] ?? 'percent',
                    'default_commission_value' => $item['default_commission_value'] ?? $item['defaultCommissionValue'] ?? 0,
                ];
                if (Schema::hasColumn('inventories', 'show_quantity')) {
                    if (array_key_exists('show_quantity', $item) || array_key_exists('showQuantity', $item)) {
                        $attributes['show_quantity'] = array_key_exists('show_quantity', $item)
                            ? filter_var($item['show_quantity'], FILTER_VALIDATE_BOOLEAN)
                            : filter_var($item['showQuantity'], FILTER_VALIDATE_BOOLEAN);
                    } elseif (! $inventory->exists) {
                        $attributes['show_quantity'] = true;
                    }
                }
                if ($inventory->exists) {
                    $aliases = [
                        'section_id' => ['section_id', 'sectionId'], 'name' => ['name'],
                        'service_tags' => ['service_tags', 'serviceTags'], 'amount' => ['amount'],
                        'price' => ['price'], 'count' => ['count'], 'stock' => ['stock'], 'track_stock' => ['track_stock'],
                        'min_stock' => ['min_stock', 'minStock'], 'active' => ['active'],
                        'show_quantity' => ['show_quantity', 'showQuantity'],
                        'followup_days' => ['followup_days', 'followupDays'], 'sort_order' => ['sort_order'],
                        'default_commission_type' => ['default_commission_type', 'defaultCommissionType'],
                        'default_commission_value' => ['default_commission_value', 'defaultCommissionValue'],
                    ];
                    $attributes = array_filter($attributes, fn ($key) => collect($aliases[$key])
                        ->contains(fn ($alias) => array_key_exists($alias, $item)), ARRAY_FILTER_USE_KEY);
                }
                $inventory->fill($attributes);
                if ((array_key_exists('care_page_id', $item) || array_key_exists('carePageId', $item))
                    && \App\Support\CarePages::enabled() && Schema::hasColumn('inventories', 'care_page_id')) {
                    $rawCarePage = $item['care_page_id'] ?? $item['carePageId'] ?? null;
                    $carePageId = $rawCarePage ? (int) $rawCarePage : null;
                    // فقط صفحهٔ مراقبتی واقعی؛ شناسهٔ لندینگ عادی یا حذف‌شده ذخیره نمی‌شود.
                    if ($carePageId && ! \App\Models\LandingPage::query()->whereKey($carePageId)->where('kind', \App\Support\CarePages::KIND)->exists()) {
                        $carePageId = null;
                    }
                    $inventory->care_page_id = $carePageId;
                }
                if (! $inventory->exists || $inventory->isDirty()) $inventory->save();
                $this->recordSetStockMovement($inventory, $previousStock);

                foreach (['id', 'client_id', 'clientId'] as $key) {
                    if (! empty($item[$key])) {
                        $inventoryIdMap[(string) $item[$key]] = $inventory->id;
                    }
                }
                if (array_key_exists('default_addon_ids', $item) || array_key_exists('defaultAddonIds', $item))
                    $pendingAddonIds[$inventory->id] = $item['default_addon_ids'] ?? $item['defaultAddonIds'] ?? [];
                if (array_key_exists('addon_definition_ids', $item) || array_key_exists('addonDefinitionIds', $item))
                    $pendingAddonDefinitionIds[$inventory->id] = $item['addon_definition_ids'] ?? $item['addonDefinitionIds'] ?? [];
                if (array_key_exists('commissions', $item)) $this->syncCommissions($inventory, $item['commissions'] ?? []);
            }

            $inventories = Inventory::query()->whereKey(array_unique(array_merge(
                array_keys($pendingAddonIds),
                collect($pendingAddonIds)->flatten()->filter(fn ($id) => is_numeric($id))->map(fn ($id) => (int) $id)->all(),
                array_values($inventoryIdMap)
            )))->get()->keyBy('id');
            foreach ($pendingAddonIds as $inventoryId => $rawAddonIds) {
                $inventory = $inventories->get($inventoryId);
                if (! $inventory) {
                    continue;
                }
                $addonIds = collect(is_array($rawAddonIds) ? $rawAddonIds : [])
                    ->map(fn ($id) => $inventoryIdMap[(string) $id] ?? (is_numeric($id) ? (int) $id : null))
                    ->filter(fn ($id) => $id && $id !== $inventory->id && $inventories->has($id))
                    ->unique()
                    ->values()
                    ->all();
                if ($inventory->defaultAddons()->pluck('inventories.id')->map(fn ($id) => (int) $id)->sort()->values()->all() !== collect($addonIds)->sort()->values()->all())
                    $inventory->defaultAddons()->sync($addonIds);
            }

            $availableAddonIds = InventoryAddonDefinition::query()->pluck('id')->map(fn ($id) => (int) $id)->all();
            foreach ($pendingAddonDefinitionIds as $inventoryId => $rawAddonIds) {
                $inventory = $inventories->get($inventoryId);
                if (! $inventory) continue;
                $addonIds = collect(is_array($rawAddonIds) ? $rawAddonIds : [])
                    ->map(fn ($id) => is_numeric($id) ? (int) $id : null)
                    ->filter(fn ($id) => $id && in_array($id, $availableAddonIds, true))
                    ->unique()->values()->all();
                if ($inventory->addonDefinitions()->pluck('inventory_addon_definitions.id')->map(fn ($id) => (int) $id)->sort()->values()->all() !== collect($addonIds)->sort()->values()->all())
                    $inventory->addonDefinitions()->sync($addonIds);
            }
            foreach ($request->input('deleted_item_ids', []) as $id) $this->deleteInventoryIfUnused((int) $id);
            $pendingSections = collect($request->input('deleted_section_ids', []))->map(fn ($id) => (int) $id)->all();
            while ($pendingSections) {
                $leafIndex = null;
                foreach ($pendingSections as $index => $id) {
                    if (! InventorySection::query()->where('parent_id', $id)->exists()) {
                        $leafIndex = $index;
                        break;
                    }
                }
                if ($leafIndex === null) {
                    throw ValidationException::withMessages(['sections' => 'برای حذف بخش، ابتدا زیرشاخه‌های آن را حذف کنید.']);
                }
                $id = $pendingSections[$leafIndex];
                array_splice($pendingSections, $leafIndex, 1);
                $section = InventorySection::query()->lockForUpdate()->find($id);
                if (! $section) continue;
                if ($section->inventories()->exists()) {
                    throw ValidationException::withMessages(['sections' => 'برای حذف بخش، ابتدا خدمات آن را حذف کنید.']);
                }
                if (Schema::hasTable('patient_media_folders') && Schema::hasColumn('patient_media_folders', 'inventory_section_id')
                    && DB::table('patient_media_folders')->where(fn ($used) => $used->where('inventory_section_id', $id)
                        ->when(Schema::hasColumn('patient_media_folders', 'inventory_section_ids'), fn ($json) => $json->orWhereJsonContains('inventory_section_ids', (int) $id)))->exists()) {
                    throw ValidationException::withMessages(['sections' => 'این بخش به پوشه‌های پرونده متصل است و قابل حذف نیست.']);
                }
                $section->delete();
            }
            return ['section_ids' => $sectionIdMap, 'item_ids' => $inventoryIdMap];
        });

        return response()->json(['message' => 'اطلاعات انبار با موفقیت ذخیره شد.', ...$savedIds]);
    }

    public function destroyCommission(Request $request)
    {
        $data = $request->validate([
            'inventory_ids' => ['required_without:commission_id', 'array', 'min:1'],
            'inventory_ids.*' => ['integer', 'distinct'],
            'commission_id' => ['required_without:inventory_ids', 'integer'],
        ]);

        $result = DB::transaction(function () use ($data) {
            if (! empty($data['commission_id'])) {
                $commission = InventoryCommission::query()->lockForUpdate()->find($data['commission_id']);
                if (! $commission) {
                    throw ValidationException::withMessages(['commission_id' => 'این پورسانت دیگر وجود ندارد.']);
                }

                $inventoryId = $commission->inventory_id;
                $sectionId = $commission->inventory_section_id;
                $commission->delete();

                if ($sectionId) {
                    $section = InventorySection::query()->lockForUpdate()->find($sectionId);
                    return [
                        'items' => [],
                        'sections' => $section ? [$this->sectionCommissionDeletionPayload($section)] : [],
                    ];
                }

                $inventory = $inventoryId ? Inventory::query()->lockForUpdate()->find($inventoryId) : null;

                return [
                    'items' => $inventory ? [$this->commissionDeletionPayload($inventory)] : [],
                    'sections' => [],
                ];
            }

            $inventories = Inventory::query()->whereIn('id', $data['inventory_ids'])->lockForUpdate()->get();
            if ($inventories->isEmpty()) {
                throw ValidationException::withMessages(['inventory_ids' => 'خدمتی برای حذف پورسانت پیدا نشد.']);
            }

            return [
                'items' => $inventories->map(function (Inventory $inventory) {
                    if ((float) $inventory->default_commission_value !== 0.0) {
                        $inventory->default_commission_value = 0;
                        $inventory->save();
                    }

                    return $this->commissionDeletionPayload($inventory);
                })->all(),
                'sections' => [],
            ];
        });

        return response()->json([
            'message' => 'پورسانت حذف شد.',
            'items' => $result['items'],
            'sections' => $result['sections'],
        ]);
    }

    public function bulkPriceIncreases(Request $request, int $section)
    {
        $section = InventorySection::query()->findOrFail($section);
        if (! Schema::hasTable('activity_logs')) {
            return response()->json(['history' => []]);
        }

        $user = $request->user();
        $showPrice = ! $user || $user->canAny(['inventory.price.view', 'appointments.columns.amount.view']);
        $showCost = ! $user || $user->can('inventory.cost');

        $logs = ActivityLog::query()
            ->where('event', 'bulk_price_increase')
            ->where('subject_type', InventorySection::class)
            ->where('subject_id', $section->id)
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(function (ActivityLog $log) use ($showPrice, $showCost): array {
                $meta = is_array($log->metadata) ? $log->metadata : [];
                $items = collect($meta['items'] ?? [])->map(function ($row) use ($showPrice, $showCost): array {
                    return [
                        'inventory_id' => $row['inventory_id'] ?? null,
                        'name' => (string) ($row['name'] ?? ''),
                        'old_amount' => $showPrice ? ($row['old_amount'] ?? null) : null,
                        'new_amount' => $showPrice ? ($row['new_amount'] ?? null) : null,
                        'old_price' => $showCost ? ($row['old_price'] ?? null) : null,
                        'new_price' => $showCost ? ($row['new_price'] ?? null) : null,
                    ];
                })->values()->all();

                return [
                    'id' => $log->id,
                    'user_id' => $log->user_id,
                    'user_name' => $log->user_name ?: 'سیستم',
                    'created_at' => $log->created_at,
                    'section_id' => $meta['section_id'] ?? $log->subject_id,
                    'section_name' => $meta['section_name'] ?? $log->subject_label,
                    'section_path' => $meta['section_path'] ?? $log->subject_label,
                    'method' => $meta['method'] ?? null,
                    'value' => $meta['value'] ?? null,
                    'apply_price' => (bool) ($meta['apply_price'] ?? false),
                    'apply_cost' => (bool) ($meta['apply_cost'] ?? false),
                    'column_labels' => $meta['column_labels'] ?? [],
                    'rounding' => $meta['rounding'] ?? 'half_up_integer_toman',
                    'updated_count' => (int) ($meta['updated_count'] ?? count($items)),
                    'changed_count' => (int) ($meta['changed_count'] ?? count($items)),
                    'skipped_inactive_count' => (int) ($meta['skipped_inactive_count'] ?? 0),
                    'items' => $items,
                ];
            })
            ->values();

        return response()->json([
            'section_id' => $section->id,
            'section_name' => $section->name,
            'history' => $logs,
        ]);
    }

    public function bulkPriceIncrease(Request $request, int $section)
    {
        $section = InventorySection::query()->findOrFail($section);
        $data = $request->validate([
            'method' => ['required', 'in:percent,fixed'],
            'value' => ['required', 'numeric', 'gt:0'],
            'apply_price' => ['required', 'boolean'],
            'apply_cost' => ['required', 'boolean'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ], [
            'method.required' => 'روش افزایش را انتخاب کنید.',
            'method.in' => 'روش افزایش نامعتبر است.',
            'value.required' => 'مقدار افزایش را وارد کنید.',
            'value.numeric' => 'مقدار افزایش باید عددی باشد.',
            'value.gt' => 'مقدار افزایش باید بزرگ‌تر از صفر باشد.',
        ]);

        $method = (string) $data['method'];
        $rawValue = (float) $data['value'];
        $applyPrice = (bool) $data['apply_price'];
        $applyCost = (bool) $data['apply_cost'];
        $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));

        if (! $applyPrice && ! $applyCost) {
            throw ValidationException::withMessages([
                'columns' => 'حداقل یکی از ستون‌های «قیمت کالا / خدمت» یا «هزینه مواد» را انتخاب کنید.',
            ]);
        }

        if ($method === 'percent') {
            if ($rawValue > 1000) {
                throw ValidationException::withMessages([
                    'value' => 'درصد افزایش نمی‌تواند بیشتر از ۱۰۰۰ درصد باشد.',
                ]);
            }
            if (abs($rawValue * 100 - round($rawValue * 100)) > 1e-6) {
                throw ValidationException::withMessages([
                    'value' => 'درصد افزایش حداکثر می‌تواند تا ۲ رقم اعشار داشته باشد.',
                ]);
            }
            $normalizedValue = round($rawValue, 2);
        } else {
            if (abs($rawValue - round($rawValue)) > 1e-6 || $rawValue < 1 || $rawValue > 1000000000000) {
                throw ValidationException::withMessages([
                    'value' => 'مبلغ ثابت باید یک عدد صحیح و معتبر به تومان باشد.',
                ]);
            }
            $normalizedValue = (int) round($rawValue);
        }

        $user = $request->user();
        if ($applyPrice && $user && ! $user->can('inventory.price.edit')) {
            return response()->json(['message' => 'شما مجوز ویرایش قیمت کالا / خدمت را ندارید.'], 403);
        }
        if ($applyCost && $user && ! $user->can('inventory.cost.edit')) {
            return response()->json(['message' => 'شما مجوز ویرایش هزینه مواد را ندارید.'], 403);
        }

        if (! $section->parent_id) {
            throw ValidationException::withMessages([
                'section_id' => 'افزایش گروهی قیمت فقط برای زیربخش‌ها مجاز است.',
            ]);
        }

        $result = DB::transaction(function () use ($request, $section, $method, $normalizedValue, $applyPrice, $applyCost, $idempotencyKey, $user) {
            $lockedSection = InventorySection::query()->lockForUpdate()->findOrFail($section->id);
            $sectionPath = $this->inventorySectionPath($lockedSection);

            if ($idempotencyKey !== '' && Schema::hasTable('activity_logs')) {
                $existingAudit = ActivityLog::query()
                    ->where('event', 'bulk_price_increase')
                    ->where('subject_type', InventorySection::class)
                    ->where('subject_id', $lockedSection->id)
                    ->latest('id')
                    ->limit(25)
                    ->get()
                    ->first(fn (ActivityLog $log) => data_get($log->metadata, 'idempotency_key') === $idempotencyKey);

                if ($existingAudit) {
                    $meta = is_array($existingAudit->metadata) ? $existingAudit->metadata : [];
                    $currentItems = $this->loadSectionInventoriesForResponse($lockedSection->id, $user);

                    return [
                        'idempotent_replay' => true,
                        'audit_id' => $existingAudit->id,
                        'summary' => [
                            'section_id' => $lockedSection->id,
                            'section_name' => (string) $lockedSection->name,
                            'section_path' => (string) ($meta['section_path'] ?? $sectionPath),
                            'method' => (string) ($meta['method'] ?? $method),
                            'value' => $meta['value'] ?? $normalizedValue,
                            'apply_price' => (bool) ($meta['apply_price'] ?? $applyPrice),
                            'apply_cost' => (bool) ($meta['apply_cost'] ?? $applyCost),
                            'rounding' => (string) ($meta['rounding'] ?? 'half_up_integer_toman'),
                            'updated_count' => (int) ($meta['updated_count'] ?? $currentItems->count()),
                            'changed_count' => (int) ($meta['changed_count'] ?? 0),
                            'skipped_inactive_count' => (int) ($meta['skipped_inactive_count'] ?? 0),
                            'created_at' => $existingAudit->created_at,
                        ],
                        'items' => $currentItems->values(),
                    ];
                }
            }

            // Scope: direct active services of this subsection only (inactive rows act as soft-retired services).
            $activeItems = Inventory::query()
                ->where('section_id', $lockedSection->id)
                ->where('active', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $skippedInactiveCount = Inventory::query()
                ->where('section_id', $lockedSection->id)
                ->where('active', false)
                ->count();

            if ($activeItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'section_id' => 'خدمت فعالی در این زیربخش برای افزایش قیمت پیدا نشد.',
                ]);
            }

            $auditItems = [];
            $oldTotalAmount = 0;
            $newTotalAmount = 0;
            $oldTotalPrice = 0;
            $newTotalPrice = 0;
            $changedCount = 0;

            foreach ($activeItems as $inventory) {
                $oldAmount = $this->parseInventoryMoney($inventory->amount);
                $oldPrice = $this->parseInventoryMoney($inventory->price);
                $newAmount = $applyPrice
                    ? $this->computeBulkIncreasedMoney($oldAmount, $method, $normalizedValue)
                    : $oldAmount;
                $newPrice = $applyCost
                    ? $this->computeBulkIncreasedMoney($oldPrice, $method, $normalizedValue)
                    : $oldPrice;

                $oldTotalAmount += $oldAmount;
                $newTotalAmount += $newAmount;
                $oldTotalPrice += $oldPrice;
                $newTotalPrice += $newPrice;

                $dirty = false;
                if ($applyPrice && (string) $inventory->amount !== (string) $newAmount) {
                    $inventory->amount = (string) $newAmount;
                    $dirty = true;
                }
                if ($applyCost && (string) $inventory->price !== (string) $newPrice) {
                    $inventory->price = (string) $newPrice;
                    $dirty = true;
                }
                if ($dirty) {
                    $inventory->save();
                    $changedCount++;
                }

                $auditItems[] = [
                    'inventory_id' => $inventory->id,
                    'name' => (string) ($inventory->name ?? ''),
                    'old_amount' => $oldAmount,
                    'new_amount' => $newAmount,
                    'old_price' => $oldPrice,
                    'new_price' => $newPrice,
                ];
            }

            $columnKeys = array_values(array_filter([
                $applyPrice ? 'amount' : null,
                $applyCost ? 'price' : null,
            ]));
            $columnLabels = array_values(array_filter([
                $applyPrice ? 'قیمت کالا / خدمت' : null,
                $applyCost ? 'هزینه مواد' : null,
            ]));

            $oldSummary = [];
            $newSummary = [
                'method' => $method,
                'method_label' => $method === 'percent' ? 'درصدی' : 'مبلغ ثابت',
                'value' => $normalizedValue,
                'columns' => $columnLabels,
                'updated_count' => $activeItems->count(),
                'changed_count' => $changedCount,
                'skipped_inactive_count' => $skippedInactiveCount,
            ];
            if ($applyPrice) {
                $oldSummary['total_amount'] = $oldTotalAmount;
                $newSummary['total_amount'] = $newTotalAmount;
            }
            if ($applyCost) {
                $oldSummary['total_price'] = $oldTotalPrice;
                $newSummary['total_price'] = $newTotalPrice;
            }

            $auditLog = ActivityLog::query()->create([
                'event' => 'bulk_price_increase',
                'section' => 'انبار',
                'subject_type' => InventorySection::class,
                'subject_id' => $lockedSection->id,
                'subject_label' => $sectionPath,
                'user_id' => $user?->id,
                'user_name' => $user?->name,
                'user_email' => $user?->email,
                'old_values' => $oldSummary,
                'new_values' => $newSummary,
                'metadata' => [
                    'section_id' => $lockedSection->id,
                    'section_name' => (string) $lockedSection->name,
                    'section_path' => $sectionPath,
                    'scope' => 'direct_active_services',
                    'method' => $method,
                    'value' => $normalizedValue,
                    'apply_price' => $applyPrice,
                    'apply_cost' => $applyCost,
                    'columns' => $columnKeys,
                    'column_labels' => $columnLabels,
                    'rounding' => 'half_up_integer_toman',
                    'updated_count' => $activeItems->count(),
                    'changed_count' => $changedCount,
                    'skipped_inactive_count' => $skippedInactiveCount,
                    'idempotency_key' => $idempotencyKey !== '' ? $idempotencyKey : null,
                    'items' => $auditItems,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            ]);

            $reloadedItems = $this->loadSectionInventoriesForResponse($lockedSection->id, $user);

            return [
                'idempotent_replay' => false,
                'audit_id' => $auditLog->id,
                'summary' => [
                    'section_id' => $lockedSection->id,
                    'section_name' => (string) $lockedSection->name,
                    'section_path' => $sectionPath,
                    'method' => $method,
                    'value' => $normalizedValue,
                    'apply_price' => $applyPrice,
                    'apply_cost' => $applyCost,
                    'rounding' => 'half_up_integer_toman',
                    'updated_count' => $activeItems->count(),
                    'changed_count' => $changedCount,
                    'skipped_inactive_count' => $skippedInactiveCount,
                    'created_at' => $auditLog->created_at,
                ],
                'items' => $reloadedItems->values(),
            ];
        });

        return response()->json([
            'message' => 'افزایش گروهی قیمت با موفقیت اعمال شد.',
            ...$result,
        ]);
    }

    private function loadSectionInventoriesForResponse(int $sectionId, ?User $user)
    {
        $relations = ['section'];
        if (Schema::hasTable('inventory_commissions')) $relations[] = 'commissions';
        if (Schema::hasTable('inventory_addons')) $relations[] = 'defaultAddons';
        if (Schema::hasTable('inventory_addon_definitions') && Schema::hasTable('inventory_addon_assignments')) $relations[] = 'addonDefinitions';
        if (Schema::hasTable('inventory_booking_settings')) $relations[] = 'bookingSetting';
        if (Schema::hasTable('inventory_booking_resources') && Schema::hasTable('inventory_booking_availabilities') && Schema::hasTable('inventory_booking_breaks')) {
            $relations[] = 'bookingResources.availabilities.breaks';
        }

        $items = Inventory::with($relations)
            ->where('section_id', $sectionId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        if ($user) {
            InventoryAccess::hideItems($items, $user);
            InventoryAccess::hideSections($items->pluck('section')->filter()->values(), $user);
        }

        return $items;
    }

    private function parseInventoryMoney(mixed $raw): int
    {
        if ($raw === null || $raw === '') {
            return 0;
        }
        $normalized = strtr((string) $raw, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            ',' => '', '،' => '', ' ' => '',
        ]);
        if (! is_numeric($normalized)) {
            return 0;
        }

        return max(0, (int) round((float) $normalized, 0, PHP_ROUND_HALF_UP));
    }

    private function computeBulkIncreasedMoney(int $current, string $method, float|int $value): int
    {
        if ($method === 'fixed') {
            return max(0, $current + (int) $value);
        }

        if ($current <= 0) {
            return 0;
        }

        // Exact half-up integer rounding in basis points (percent up to 2 decimal places).
        $basisPoints = (int) round((float) $value * 100, 0, PHP_ROUND_HALF_UP);
        $multiplier = 10000 + $basisPoints;
        if ($current <= 50000000000000) {
            return intdiv(($current * $multiplier) + 5000, 10000);
        }

        return (int) round(($current * $multiplier) / 10000, 0, PHP_ROUND_HALF_UP);
    }

    private function inventorySectionPath(InventorySection $section): string
    {
        $names = [];
        $current = $section;
        $visited = [];
        while ($current && ! in_array($current->id, $visited, true)) {
            $visited[] = $current->id;
            $label = trim((string) ($current->name ?? ''));
            if ($label !== '') {
                array_unshift($names, $label);
            }
            $current = $current->parent_id ? InventorySection::query()->find($current->parent_id) : null;
        }

        return implode(' / ', $names) ?: ('زیربخش #'.$section->id);
    }

    private function commissionDeletionPayload(Inventory $inventory): array
    {
        $inventory->unsetRelation('commissions');
        $inventory->load('commissions');

        return [
            'id' => $inventory->id,
            'default_commission_type' => $inventory->default_commission_type,
            'default_commission_value' => (float) $inventory->default_commission_value,
            'save_version' => $inventory->save_version,
            'updated_at' => $inventory->updated_at,
            'commissions' => $inventory->commissions,
        ];
    }

    private function syncCommissions(Inventory $inventory, array $commissions): void
    {
        $existing = $inventory->commissions()->get();
        $used = [];
        foreach ($commissions as $commission) {
            if (empty($commission['recipient_type']) || empty($commission['recipient_name'])) continue;
            $match = $existing->first(fn ($record) => ! in_array($record->id, $used, true)
                && $record->recipient_type === $commission['recipient_type']
                && ((! empty($commission['recipient_id']) && (string) $record->recipient_id === (string) $commission['recipient_id'])
                    || $record->recipient_name === $commission['recipient_name']));
            if (! $match) $match = new InventoryCommission(['inventory_id' => $inventory->id]);
            $match->fill([
                'inventory_id' => $inventory->id,
                'inventory_section_id' => null,
                'recipient_type' => $commission['recipient_type'],
                'recipient_id' => $commission['recipient_id'] ?? null,
                'recipient_name' => $commission['recipient_name'],
                'commission_type' => $commission['commission_type'] ?? 'percent',
                'commission_value' => $commission['commission_value'] ?? 0,
            ]);
            if (! $match->exists || $match->isDirty()) $match->save();
            $used[] = $match->id;
        }
        $existing->whereNotIn('id', $used)->each->delete();
    }

    private function syncSectionCommissions(InventorySection $section, array $commissions): void
    {
        $existing = $section->commissions()->get();
        $used = [];
        foreach ($commissions as $commission) {
            if (empty($commission['recipient_type']) || empty($commission['recipient_name'])) {
                continue;
            }
            $match = $existing->first(fn ($record) => ! in_array($record->id, $used, true)
                && $record->recipient_type === $commission['recipient_type']
                && ((! empty($commission['recipient_id']) && (string) $record->recipient_id === (string) $commission['recipient_id'])
                    || $record->recipient_name === $commission['recipient_name']));
            if (! $match) {
                $match = new InventoryCommission(['inventory_section_id' => $section->id]);
            }
            $match->fill([
                'inventory_id' => null,
                'inventory_section_id' => $section->id,
                'recipient_type' => $commission['recipient_type'],
                'recipient_id' => $commission['recipient_id'] ?? null,
                'recipient_name' => $commission['recipient_name'],
                'commission_type' => $commission['commission_type'] ?? 'percent',
                'commission_value' => $commission['commission_value'] ?? 0,
            ]);
            if (! $match->exists || $match->isDirty()) {
                $match->save();
            }
            $used[] = $match->id;
        }
        $existing->whereNotIn('id', $used)->each->delete();
    }

    private function sectionCommissionDeletionPayload(InventorySection $section): array
    {
        $section->unsetRelation('commissions');
        $section->load('commissions');

        return [
            'id' => $section->id,
            'save_version' => $section->save_version,
            'updated_at' => $section->updated_at,
            'commission_type' => $section->commission_type,
            'commission_value' => $section->commission_value !== null ? (float) $section->commission_value : null,
            'commissions' => $section->commissions,
        ];
    }

    private function deleteInventoryIfUnused(int $id): void
    {
        $inventory = Inventory::query()->lockForUpdate()->find($id);
        if (! $inventory) return;
        foreach (['appointment_service_bookings', 'inventory_movements', 'service_followups', 'resource_earning_lines', 'patient_media_folders'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->where('inventory_id', $id)->exists()) {
                throw ValidationException::withMessages(['items' => "خدمت «{$inventory->name}» سابقه دارد و قابل حذف نیست؛ آن را غیرفعال کنید."]);
            }
        }
        if (InventoryAddon::query()->where('addon_inventory_id', $id)->exists()) {
            throw ValidationException::withMessages(['items' => "خدمت «{$inventory->name}» به‌عنوان جانبی استفاده شده است؛ ابتدا ارتباط جانبی را بردارید."]);
        }
        if ($inventory->bookingSetting()->exists() || $inventory->bookingResources()->exists()
            || $inventory->bookingExceptions()->exists() || $inventory->bookingRules()->exists()) {
            throw ValidationException::withMessages(['items' => "خدمت «{$inventory->name}» تنظیمات نوبت‌دهی دارد؛ برای حفظ آن، خدمت را غیرفعال کنید."]);
        }
        $inventory->delete();
    }

    public function duplicate(Request $request, Inventory $inventory)
    {
        if (! $inventory->section?->parent_id) {
            throw ValidationException::withMessages([
                'section_id' => 'خدمت را نمی‌توان در بخش اصلی تعریف کرد؛ ابتدا آن را به یک زیر‌بخش منتقل کنید.',
            ]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('inventories', 'name')],
        ], [
            'name.required' => 'نام خدمت جدید را وارد کنید.',
            'name.unique' => 'خدمتی با این نام از قبل وجود دارد.',
        ]);

        $copy = DB::transaction(function () use ($inventory, $data) {
            $inventory->load([
                'commissions', 'defaultAddons', 'addonDefinitions', 'bookingSetting',
                'bookingResources.availabilities.breaks', 'bookingExceptions', 'bookingRules',
            ]);

            $copy = $inventory->replicate();
            $copy->name = trim($data['name']);
            // A copied service is a new inventory item, not a second copy of
            // the physical units held by the source service.
            $copy->stock = 0;
            $copy->sort_order = (int) Inventory::query()->max('sort_order') + 1;
            $copy->save();

            foreach ($inventory->commissions as $commission) {
                $copy->commissions()->create(
                    $commission->only(['recipient_type', 'recipient_id', 'recipient_name', 'commission_type', 'commission_value'])
                );
            }

            $copy->defaultAddons()->sync($inventory->defaultAddons->modelKeys());
            $copy->addonDefinitions()->sync($inventory->addonDefinitions->modelKeys());

            if ($inventory->bookingSetting) {
                $copy->bookingSetting()->create(
                    collect($inventory->bookingSetting->getAttributes())
                        ->except(['id', 'inventory_id', 'created_at', 'updated_at'])->all()
                );
            }

            foreach ($inventory->bookingResources as $sourceResource) {
                $resource = $copy->bookingResources()->create(
                    collect($sourceResource->getAttributes())
                        ->except(['id', 'inventory_id', 'created_at', 'updated_at'])->all()
                );
                foreach ($sourceResource->availabilities as $sourceAvailability) {
                    $availability = $resource->availabilities()->create(
                        collect($sourceAvailability->getAttributes())
                            ->except(['id', 'booking_resource_id', 'created_at', 'updated_at'])->all()
                    );
                    foreach ($sourceAvailability->breaks as $sourceBreak) {
                        $availability->breaks()->create(
                            collect($sourceBreak->getAttributes())
                                ->except(['id', 'availability_id', 'created_at', 'updated_at'])->all()
                        );
                    }
                }
            }

            foreach ($inventory->bookingExceptions as $exception) {
                $copy->bookingExceptions()->create(
                    collect($exception->getAttributes())
                        ->except(['id', 'inventory_id', 'created_at', 'updated_at'])->all()
                );
            }
            foreach ($inventory->bookingRules as $rule) {
                $copy->bookingRules()->create(
                    collect($rule->getAttributes())
                        ->except(['id', 'inventory_id', 'created_at', 'updated_at'])->all()
                );
            }

            return $copy;
        });

        return response()->json(
            $copy->load(['section', 'commissions', 'defaultAddons', 'addonDefinitions', 'bookingSetting', 'bookingResources.availabilities.breaks']),
            201,
        );
    }

    private function ensureItemsBelongToSubsections(array $items, array $sections): void
    {
        $sectionParents = [];
        foreach ($sections as $section) {
            $parentKey = (string) ($section['parent_id'] ?? $section['parentId'] ?? '');
            foreach (['id', 'client_id'] as $key) {
                if (! empty($section[$key])) {
                    $sectionParents[(string) $section[$key]] = $parentKey;
                }
            }
        }

        foreach ($items as $index => $item) {
            if (empty($item['name']) && empty($item['amount']) && empty($item['price']) && empty($item['stock'])) {
                continue;
            }

            $sectionKey = (string) ($item['section_id'] ?? $item['sectionId'] ?? '');
            if ($sectionKey === '' && ! empty($item['id'])) {
                $sectionKey = (string) Inventory::query()->whereKey($item['id'])->value('section_id');
            }
            $hasParent = array_key_exists($sectionKey, $sectionParents)
                ? $sectionParents[$sectionKey] !== ''
                : (bool) InventorySection::query()->whereKey($sectionKey)->value('parent_id');

            if (! $hasParent) {
                throw ValidationException::withMessages([
                    "items.$index.section_id" => 'خدمت را نمی‌توان در بخش اصلی تعریف کرد؛ باید یک زیر‌بخش انتخاب کنید.',
                ]);
            }
        }
    }

    public function adjustStock(Request $request)
    {
        $data = $request->validate([
            'inventory_id' => ['nullable', 'integer'],
            'name' => ['nullable', 'string'],
            'direction' => ['required', 'in:increase,decrease'],
            'quantity' => ['required', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        return DB::transaction(function () use ($data) {
            $item = ! empty($data['inventory_id'])
                ? Inventory::query()->whereKey($data['inventory_id'])->lockForUpdate()->first()
                : Inventory::query()->where('name', $data['name'] ?? '')->lockForUpdate()->first();

            if (! $item) {
                return response()->json(['message' => 'کالا در انبار یافت نشد'], 404);
            }
            $previousStock = (int) ($item->stock ?? 0);
            $quantity = (int) $data['quantity'];
            $change = $data['direction'] === 'increase' ? $quantity : -$quantity;

            if ($change < 0 && $previousStock + $change < 0) {
                return response()->json(['message' => 'موجودی فعلی برای این کاهش کافی نیست.'], 422);
            }

            $item->update(['stock' => $previousStock + $change]);
            if (! $item->track_stock) $item->update(['track_stock' => true]);
            $movement = InventoryMovement::create([
                'inventory_id' => $item->id,
                'inventory_name' => $item->name,
                'quantity' => $change,
                'type' => $data['direction'] === 'increase' ? 'manual_increase' : 'manual_decrease',
                'description' => $data['description'] ?: ($change > 0 ? 'افزایش دستی موجودی' : 'کاهش دستی موجودی'),
                'occurred_at' => now(),
            ]);

            return response()->json([
                'message' => 'گردش موجودی ثبت شد.',
                'stock' => (int) $item->stock,
                'item' => $item->fresh(),
                'movement' => $movement,
            ]);
        });
    }

    private function recordSetStockMovement(Inventory|InventoryAddonDefinition $item, int $previousStock): void
    {
        $change = (int) $item->stock - $previousStock;
        if ($change === 0 || ! Schema::hasTable('inventory_movements')) return;
        $addon = $item instanceof InventoryAddonDefinition;
        if ($addon && ! Schema::hasColumn('inventory_movements', 'inventory_addon_definition_id')) return;
        InventoryMovement::create([
            'inventory_id' => $addon ? null : $item->id,
            'inventory_addon_definition_id' => $addon ? $item->id : null,
            'inventory_name' => $item->name,
            'quantity' => $change,
            'type' => 'manual_adjustment',
            'description' => 'ثبت مستقیم موجودی در تنظیمات انبار',
            'occurred_at' => now(),
        ]);
    }

    public function movements(Request $request, Inventory $inventory)
    {
        $data = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $query = InventoryMovement::query()
            ->where(function ($query) use ($inventory) {
                $query->where('inventory_id', $inventory->id)
                    ->orWhere(fn ($legacy) => $legacy->whereNull('inventory_id')
                        ->whereNull('inventory_addon_definition_id')
                        ->where('inventory_name', $inventory->name));
            });
        if (! empty($data['date_from'])) $query->whereDate('occurred_at', '>=', $data['date_from']);
        if (! empty($data['date_to'])) $query->whereDate('occurred_at', '<=', $data['date_to']);

        return response()->json([
            'current_stock' => (float) ($inventory->stock ?? 0),
            'item' => $inventory,
            'movements' => $query
                ->latest('occurred_at')
                ->latest('id')
                ->limit($data['limit'] ?? 100)
                ->get(),
        ]);
    }
    private function resolveSectionId($sectionKey, array $sectionIdMap): ?int
    {
        if (! $sectionKey) {
            return null;
        }

        if (isset($sectionIdMap[(string) $sectionKey])) {
            return $sectionIdMap[(string) $sectionKey];
        }

        return is_numeric($sectionKey) ? (int) $sectionKey : null;
    }

    private function normalizeServiceTags($tags): array
    {
        if (is_string($tags)) {
            $tags = preg_split('/[,،\n]+/u', $tags) ?: [];
        }

        if (! is_array($tags)) {
            return [];
        }

        return collect($tags)
            ->map(fn ($tag) => trim((string) $tag))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
