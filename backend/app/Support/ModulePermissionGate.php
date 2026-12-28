<?php

namespace App\Support;

use App\Models\AppSetting;
use App\Services\ModuleSubscriptionService;

/**
 * نگاشت هر مجوز به ماژول‌هایی که باید برای کلینیک فعال باشند (feature در config/roles.php).
 * بیرون از tenant (پنل مرکزی، دستورها و تست‌ها) محدودیتی نیست.
 */
class ModulePermissionGate
{
    /** تا پایان راه‌اندازی اولیه، تعریف بخش‌ها بدون ماژول «مدیریت خدمات» هم لازم است. */
    private const SETUP_PERMISSIONS = [
        'inventory.sections.create', 'inventory.subsections.create', 'inventory.create',
    ];

    /** @var array<string, bool> */
    private array $modules = [];

    private ?bool $setupRunning = null;

    public function __construct(private readonly ModuleSubscriptionService $subscriptions)
    {
    }

    public function allows(string $permission): bool
    {
        $tenant = tenant();
        if (! $tenant) return true;

        foreach (PermissionCatalog::requiredModules()[$permission] ?? [] as $module) {
            $key = $tenant->getTenantKey().':'.$module;
            $this->modules[$key] ??= $this->subscriptions->tenantHasModule($tenant, $module);
            if ($this->modules[$key]) continue;
            if ($module === 'inventory' && in_array($permission, self::SETUP_PERMISSIONS, true) && $this->setupRunning()) continue;

            return false;
        }

        return true;
    }

    private function setupRunning(): bool
    {
        return $this->setupRunning ??= (string) AppSetting::getByKey('clinic_setup_completed') === '0';
    }
}
