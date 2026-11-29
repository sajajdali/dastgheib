<?php

use App\Support\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * سطوح دسترسی جزئی: ساخت همهٔ مجوزهای کاتالوگ جدید و ترجمهٔ مجوزهای فعلی هر نقش
 * به معادل جزئی آن، تا بعد از استقرار رفتار نقش‌ها همان رفتار قبلی بماند.
 * نقش‌های مدیر کل همهٔ مجوزها را می‌گیرند. مجوز منفی «عدم مشاهدهٔ شماره» و
 * «مشاهدهٔ درآمد» قدیمی با معادل‌های مثبت جایگزین و حذف می‌شوند.
 */
return new class extends Migration {
    public function up(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        PermissionCatalog::names()->each(fn (string $name) => Permission::findOrCreate($name, 'web'));
        $registrar->forgetCachedPermissions();

        Role::query()->where('guard_name', 'web')->with('permissions:id,name')->get()
            ->each(function (Role $role): void {
                $current = $role->permissions->pluck('name')->all();
                $next = PermissionCatalog::expandLegacy($current, PermissionCatalog::isManagerRole($role->name));
                $role->syncPermissions(PermissionCatalog::normalize($next));
            });

        Permission::query()->whereIn('name', PermissionCatalog::legacyNames())->where('guard_name', 'web')->get()
            ->each(fn (Permission $permission) => $permission->delete());

        $registrar->forgetCachedPermissions();
    }

    public function down(): void
    {
        // بازگشت خودکار ممکن نیست؛ نقش‌ها با مجوزهای جزئی معادل باقی می‌مانند.
    }
};
