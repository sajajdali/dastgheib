<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * مطب‌ها: تعریف نام‌دار اتاق/مطب کلینیک و اتصال اختیاری هر پزشک به یک مطب.
 * دادهٔ موجود پاک نمی‌شود؛ office_id پزشکان null می‌ماند تا کاربر وصل کند.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('offices')) {
            Schema::create('offices', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('doctors') && ! Schema::hasColumn('doctors', 'office_id')) {
            Schema::table('doctors', function (Blueprint $table) {
                $table->foreignId('office_id')
                    ->nullable()
                    ->after('user_id')
                    ->constrained('offices')
                    ->nullOnDelete();
            });
        }

        // اگر هنوز مطب تعریف نشده، یک مطب پیش‌فرض از نام مجموعه بساز (بدون دست‌زدن به پزشکان).
        if (Schema::hasTable('offices') && DB::table('offices')->count() === 0) {
            $companyName = null;
            if (Schema::hasTable('app_settings')) {
                $companyName = DB::table('app_settings')->where('key', 'company_name')->value('value');
                $companyName = is_string($companyName) ? trim($companyName) : null;
            }
            $label = $companyName !== null && $companyName !== '' ? $companyName : 'مطب اصلی';
            DB::table('offices')->insert([
                'name' => $label,
                'sort_order' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permission = Permission::findOrCreate('resources.offices', 'web');
        Role::query()
            ->whereHas('permissions', fn ($q) => $q->where('name', 'resources.channels'))
            ->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permission));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (Schema::hasTable('doctors') && Schema::hasColumn('doctors', 'office_id')) {
            Schema::table('doctors', function (Blueprint $table) {
                $table->dropConstrainedForeignId('office_id');
            });
        }

        Schema::dropIfExists('offices');
    }
};
