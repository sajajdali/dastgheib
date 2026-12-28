<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * خواندن کاتالوگ سلسله‌مراتبی config/roles.php و قواعد سازگاری مجوزها.
 *
 * - names(): همهٔ مجوزهای کاتالوگ (برای ساخت در دیتابیس و اعتبارسنجی).
 * - normalize(): «ویرایش» بدون «مشاهده» و اجزای ماژولی که مجوز اصلی‌اش خاموش است حذف/اصلاح می‌شوند.
 * - expandLegacy(): مجوزهای قدیمی یک نقش را به مجوزهای جزئی معادل ترجمه می‌کند تا
 *   پس از استقرار، رفتار فعلی نقش‌ها تغییر نکند (مدیر بعداً محدود می‌کند).
 */
class PermissionCatalog
{
    public const MANAGER_ROLES = ['مدیر سیستم', 'مدیر کل', 'super admin', 'super-admin'];

    public static function modules(): array
    {
        return config('roles.modules', []);
    }

    /** @return Collection<int, string> */
    public static function names(): Collection
    {
        return collect(self::modules())
            ->flatMap(fn (array $module) => array_merge(
                $module['permission'] ? [$module['permission']] : [],
                self::itemNames($module['items'] ?? []),
            ))
            ->filter()
            ->unique()
            ->values();
    }

    /**
     * ماژول‌های لازم برای هر مجوز، از feature خود ماژول، بخش و آیتم.
     *
     * @return array<string, array<int, string>>
     */
    public static function requiredModules(): array
    {
        static $cache = [];
        $modules = self::modules();
        $cacheKey = md5(serialize($modules));
        if (isset($cache[$cacheKey])) return $cache[$cacheKey];

        $map = [];
        $require = function (array $names, array $features) use (&$map): void {
            foreach ($names as $name) $map[$name] = array_values(array_unique([...($map[$name] ?? []), ...$features]));
        };
        $walk = function (array $items, array $features) use (&$walk, $require): void {
            foreach ($items as $item) {
                $own = [...$features, ...(empty($item['feature']) ? [] : [$item['feature']])];
                if (($item['type'] ?? 'toggle') === 'section') $walk($item['items'] ?? [], $own);
                else $require(self::itemNames([$item]), $own);
            }
        };
        foreach ($modules as $module) {
            $features = empty($module['feature']) ? [] : [$module['feature']];
            if (! empty($module['permission'])) $require([$module['permission']], $features);
            $walk($module['items'] ?? [], $features);
        }

        return $cache[$cacheKey] = array_filter($map);
    }

    /** نام فارسی هر مجوز به‌شکل «ماژول ← آیتم». */
    public static function labels(): array
    {
        $labels = [];
        $walk = function (array $items, string $prefix) use (&$walk, &$labels): void {
            foreach ($items as $item) {
                $label = $prefix.' ← '.($item['label'] ?? '');
                match ($item['type'] ?? 'toggle') {
                    'toggle' => $labels[$item['name']] = $label,
                    'level' => [$labels[$item['view']] = $label.' (مشاهده)', $labels[$item['edit']] = $label.' (ویرایش)'],
                    'section' => $walk($item['items'] ?? [], $label),
                    'choice' => collect($item['options'] ?? [])->each(function ($option) use (&$labels, $label): void {
                        foreach ($option['permissions'] ?? [] as $name) $labels[$name] ??= $label.': '.$option['label'];
                    }),
                    default => null,
                };
            }
        };
        foreach (self::modules() as $module) {
            if (! empty($module['permission'])) $labels[$module['permission']] = $module['label'].' ← دسترسی به ماژول';
            $walk($module['items'] ?? [], $module['label']);
        }

        return $labels;
    }

    public static function legacyNames(): array
    {
        return config('roles.legacy', []);
    }

    private static function itemNames(array $items): array
    {
        $names = [];
        foreach ($items as $item) {
            switch ($item['type'] ?? 'toggle') {
                case 'toggle':
                    $names[] = $item['name'];
                    break;
                case 'level':
                    $names[] = $item['view'];
                    $names[] = $item['edit'];
                    break;
                case 'choice':
                    foreach ($item['options'] ?? [] as $option) {
                        array_push($names, ...($option['permissions'] ?? []));
                    }
                    break;
                case 'section':
                    if (! empty($item['requires'])) $names[] = $item['requires'];
                    array_push($names, ...self::itemNames($item['items'] ?? []));
                    break;
            }
        }

        return $names;
    }

    /** جفت‌های [view, edit] همهٔ آیتم‌های سطح‌دار. */
    public static function levels(): array
    {
        $levels = [];
        $walk = function (array $items) use (&$walk, &$levels): void {
            foreach ($items as $item) {
                if (($item['type'] ?? null) === 'level') $levels[] = [$item['view'], $item['edit']];
                if (($item['type'] ?? null) === 'section') $walk($item['items'] ?? []);
            }
        };
        foreach (self::modules() as $module) $walk($module['items'] ?? []);

        return $levels;
    }

    /**
     * اصلاح فهرست مجوز یک نقش: ویرایش ⇒ مشاهده، و اجزای ماژول/بخش خاموش حذف می‌شوند.
     *
     * @param  iterable<string>  $permissions
     * @return array<int, string>
     */
    public static function normalize(iterable $permissions): array
    {
        $set = collect($permissions)->filter()->unique()->flip();

        foreach (self::levels() as [$view, $edit]) {
            if ($set->has($edit)) $set->put($view, true);
        }

        foreach (self::modules() as $module) {
            $master = $module['permission'] ?? null;
            if ($master && ! $set->has($master)) {
                foreach (self::itemNames($module['items'] ?? []) as $name) $set->forget($name);
                continue;
            }
            self::dropDisabledSections($module['items'] ?? [], $set);
        }

        return $set->keys()->values()->all();
    }

    private static function dropDisabledSections(array $items, Collection $set): void
    {
        foreach ($items as $item) {
            if (($item['type'] ?? null) !== 'section') continue;
            $requires = $item['requires'] ?? null;
            if ($requires && ! $set->has($requires)) {
                foreach (self::itemNames($item['items'] ?? []) as $name) {
                    if ($name !== $requires) $set->forget($name);
                }
                continue;
            }
            self::dropDisabledSections($item['items'] ?? [], $set);
        }
    }

    public static function isManagerRole(string $roleName): bool
    {
        return in_array(mb_strtolower(trim($roleName)), array_map('mb_strtolower', self::MANAGER_ROLES), true);
    }

    /**
     * ترجمهٔ مجوزهای قدیمی به مجوزهای جزئی جدید با حفظ رفتار فعلی.
     *
     * @param  iterable<string>  $current
     * @return array<int, string>
     */
    public static function expandLegacy(iterable $current, bool $isManager): array
    {
        $all = self::names();
        if ($isManager) {
            return $all->all();
        }

        $has = collect($current)->flip();
        $give = collect($current);
        $prefixed = fn (string $prefix) => $all->filter(fn ($name) => str_starts_with($name, $prefix));
        $add = function (iterable $names) use ($give): void {
            foreach ($names as $name) $give->push($name);
        };

        // شمارهٔ تماس: نقش‌هایی که «عدم مشاهدهٔ شماره» داشتند دیگر مجوز مشاهده ندارند.
        if ($has->has('patients.hide_phone')) {
            $give = $give->reject(fn ($name) => $name === 'patients.view_phone');
            $has->forget('patients.view_phone');
        }
        $phone = $has->has('patients.view_phone');

        if ($has->has('patients.view')) {
            $add(['patients.search', 'patients.open', 'patients.wallet.view',
                'patients.profile.photos.view', 'patients.profile.photos.edit',
                'patients.profile.prescriptions.view', 'patients.profile.prescriptions.edit',
                'patients.profile.summary', 'patients.profile.auto_reports',
                'patients.profile.services', 'patients.profile.satisfaction',
                'voip.incoming.view', 'voip.incoming.all']);
            if ($has->has('beauty.view')) $add(['patients.profile.beauty']);
            if ($has->has('followups.view')) $add(['patients.profile.followups.view', 'patients.profile.followups.edit']);
        }

        if ($has->has('appointments.notes.view')) {
            $add(['patients.profile.prescriptions.view']);
        }
        if ($has->has('appointments.notes.write')) {
            $add(['patients.profile.prescriptions.view', 'patients.profile.prescriptions.edit']);
        }

        if ($has->has('appointments.view')) {
            $add(['appointments.table.view', 'appointments.timeline.view', 'appointments.day_report',
                'appointments.notes.view', 'appointments.notes.write', 'appointments.sms']);
            $add($prefixed('appointments.columns.')->filter(fn ($name) => str_ends_with($name, '.view')));
            if ($has->has('appointments.update')) {
                $add($prefixed('appointments.columns.')->filter(fn ($name) => str_ends_with($name, '.edit')));
                $add(['appointments.timeline.update']);
            }
            if ($has->has('appointments.create')) $add(['appointments.timeline.create']);
            if ($phone) $add(['appointments.timeline.phone']);
            if ($has->has('appointments.income')) $add(['appointments.daily_income', 'appointments.monthly_summary']);
            if ($has->has('reports.financial')) $add(['appointments.daily_profit', 'appointments.monthly_summary']);
        }

        // مسیرهای پیگیری تا امروز فقط followups.view را می‌سنجیدند؛ پس همهٔ عملیات حفظ می‌شود.
        if ($has->has('followups.view')) {
            $add(['followups.filters', 'followups.campaigns', 'followups.archive.view',
                'followups.campaigns.stats', 'followups.campaigns.edit', 'followups.campaigns.archive',
                'followups.campaigns.delete', 'followups.table.view', 'followups.update', 'followups.create',
                'followups.rows.delete', 'followups.sms', 'followups.auto_assign', 'followups.export',
                'followups.photo_preview']);
            $add($prefixed('followups.columns.'));
            $add(array_filter(FollowupCenters::permissionNames(),
                fn ($name) => $name !== FollowupCenters::permission('landing') || $has->has('landing.leads')));
        }

        if ($has->has('beauty.view')) {
            $add(['beauty.create', 'beauty.records.view', 'beauty.manage']);
            if ($phone) $add(['beauty.phone']);
        }

        if ($has->has('photos.view')) $add(['photos.unconsented', 'photos.all_types', 'photos.download']);

        if ($has->has('reports.view')) {
            $add(['reports.dashboard.view', 'reports.builder.view', 'reports.builder.saved',
                'reports.builder.create', 'reports.export', 'reports.dashboard.export']);
        }

        if ($has->has('inventory.view')) {
            $add(['inventory.section_commission.view', 'inventory.item_commission.view', 'inventory.price.view',
                'inventory.stock.view', 'inventory.min_stock.view', 'inventory.booking.view']);
            if ($has->has('inventory.update')) {
                $add(['inventory.section_commission.edit', 'inventory.item_commission.edit', 'inventory.price.edit',
                    'inventory.stock.edit', 'inventory.min_stock.edit', 'inventory.booking.edit',
                    'inventory.sections.create', 'inventory.subsections.create']);
                if ($has->has('inventory.cost')) $add(['inventory.cost.edit']);
            }
        }

        if ($has->has('assistant.use')) $add(['assistant.usage_report']);

        // صفحهٔ اول (سرنخ‌ها)، فهرست آنلاین و ویرایش پروفایل تا امروز برای همه بود.
        $add(['leads.view', 'leads.view_all', 'presence.view', 'profile.edit']);

        // تنظیمات تا امروز فقط برای نقش‌های مدیر کل باز می‌شد.
        $give = $give->reject(fn ($name) => in_array($name, ['settings.view', 'settings.manage', 'patients.hide_phone', 'appointments.income'], true)
            || str_starts_with($name, 'settings.'));

        return $give->filter(fn ($name) => $all->contains($name))->unique()->values()->all();
    }
}
