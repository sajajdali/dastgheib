<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $view = Permission::findOrCreate('podcast.view', 'web');
        $manage = Permission::findOrCreate('podcast.manage', 'web');
        // شنیدن برای همهٔ نقش‌ها؛ ورود محتوا فقط برای مدیران، بقیه از صفحهٔ نقش‌ها.
        Role::query()->get()->each(fn (Role $role) => $role->givePermissionTo($view));
        Role::query()->whereIn('name', ['مدیر سیستم', 'مدیر کل', 'مدیر مجموعه', 'super admin', 'super-admin'])
            ->get()->each(fn (Role $role) => $role->givePermissionTo($manage));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::query()->whereIn('name', ['podcast.view', 'podcast.manage'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
