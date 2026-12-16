<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * ماژول «مراقبت‌ها»: صفحه‌های مراقبتی با همان موتور لندینگ‌ساز ساخته می‌شوند (landing_pages.kind = care)
 * و هر خدمت می‌تواند یک صفحهٔ مراقبتی داشته باشد که بعد از «انجام شد» پیامک می‌شود.
 */
return new class extends Migration {
    private const PERMISSIONS = ['care.view', 'care.manage'];

    public function up(): void
    {
        if (Schema::hasTable('landing_pages') && ! Schema::hasColumn('landing_pages', 'kind')) {
            Schema::table('landing_pages', function (Blueprint $table) {
                $table->string('kind', 16)->default('landing')->after('slug')->index();
            });
        }
        if (Schema::hasTable('inventories') && ! Schema::hasColumn('inventories', 'care_page_id')) {
            Schema::table('inventories', function (Blueprint $table) {
                $table->unsignedBigInteger('care_page_id')->nullable()->index();
            });
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permissions = collect(self::PERMISSIONS)->map(fn ($name) => Permission::findOrCreate($name, 'web'));
        Role::query()->whereIn('name', ['مدیر سیستم', 'مدیر کل', 'مدیر مجموعه', 'super admin', 'super-admin'])
            ->get()->each(fn (Role $role) => $role->givePermissionTo($permissions->all()));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (Schema::hasColumn('inventories', 'care_page_id')) {
            Schema::table('inventories', fn (Blueprint $table) => $table->dropColumn('care_page_id'));
        }
        if (Schema::hasColumn('landing_pages', 'kind')) {
            Schema::table('landing_pages', fn (Blueprint $table) => $table->dropColumn('kind'));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::query()->whereIn('name', self::PERMISSIONS)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
