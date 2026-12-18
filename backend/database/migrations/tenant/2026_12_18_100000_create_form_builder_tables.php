<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * فرم‌ساز: فرم‌ها روی همان جدول لندینگ‌ها با kind=form ساخته می‌شوند (لینک کوتاه، رسانه و آمار مشترک).
 * پاسخ‌ها و دسترسی هر حساب به هر فرم (مشاهده/ویرایش/فقط تکمیل) جدول جدا دارند.
 */
return new class extends Migration {
    private const PERMISSIONS = ['forms.view', 'forms.manage', 'forms.all'];

    public function up(): void
    {
        if (Schema::hasTable('landing_pages') && ! Schema::hasColumn('landing_pages', 'kind')) {
            Schema::table('landing_pages', function (Blueprint $table) {
                $table->string('kind', 16)->default('landing')->after('slug')->index();
            });
        }

        if (! Schema::hasTable('form_responses')) {
            Schema::create('form_responses', function (Blueprint $table) {
                $table->id();
                $table->foreignId('landing_page_id')->constrained('landing_pages')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('name')->nullable();
                $table->string('phone', 32)->nullable()->index();
                $table->longText('answers')->nullable();
                $table->decimal('score', 10, 2)->nullable();
                $table->decimal('max_score', 10, 2)->nullable();
                $table->string('visitor', 40)->nullable();
                $table->timestamps();
                $table->index(['landing_page_id', 'created_at']);
                $table->index(['landing_page_id', 'user_id']);
            });
        }

        if (! Schema::hasTable('landing_page_access')) {
            Schema::create('landing_page_access', function (Blueprint $table) {
                $table->id();
                $table->foreignId('landing_page_id')->constrained('landing_pages')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('level', 8); // view|edit|fill
                $table->timestamps();
                $table->unique(['landing_page_id', 'user_id']);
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
        Schema::dropIfExists('landing_page_access');
        Schema::dropIfExists('form_responses');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::query()->whereIn('name', self::PERMISSIONS)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
