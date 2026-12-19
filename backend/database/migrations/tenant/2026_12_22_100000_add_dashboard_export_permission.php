<?php

use App\Support\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** خروجی اکسل داشبوردهای گزارش مجوز جدا دارد؛ نقش‌هایی که تا امروز خروجی گزارش داشتند آن را می‌گیرند. */
return new class extends Migration
{
    private const NAME = 'reports.dashboard.export';

    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) return;
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate(self::NAME, 'web');
        Role::query()->with('permissions')->get()->each(function (Role $role): void {
            if (PermissionCatalog::isManagerRole($role->name) || $role->permissions->contains('name', 'reports.export')) {
                $role->givePermissionTo(self::NAME);
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) return;
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::query()->where('name', self::NAME)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
