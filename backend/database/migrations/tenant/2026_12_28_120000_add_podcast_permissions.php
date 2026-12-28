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
        // شنیدن برای همهٔ نقش‌ها؛ محتوا فقط در پنل مرکزی مدیریت می‌شود.
        Role::query()->get()->each(fn (Role $role) => $role->givePermissionTo($view));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::query()->where('name', 'podcast.view')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
