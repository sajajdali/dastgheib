<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * لندینگ‌ساز: صفحه‌ها، لیدهای فرم، آمار بازدید و برنده‌های گردونه.
 */
return new class extends Migration {
    private const PERMISSIONS = [
        'landing.view',
        'landing.manage',
        'landing.leads',
        'landing.report',
    ];

    public function up(): void
    {
        Schema::create('landing_pages', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug', 16)->unique();
            $table->longText('content')->nullable();
            $table->text('settings')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_suggested')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('landing_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('landing_page_id')->nullable()->constrained('landing_pages')->cascadeOnDelete();
            $table->string('kind', 12); // image|video|audio
            $table->string('path');
            $table->string('mime', 120)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamps();
        });

        Schema::create('landing_leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('landing_page_id')->constrained('landing_pages')->cascadeOnDelete();
            $table->string('source', 20)->default('form'); // form|booking|wheel
            $table->string('name')->nullable();
            $table->string('phone', 32)->nullable()->index();
            $table->string('photo_path')->nullable();
            $table->text('message')->nullable();
            $table->string('preferred_date', 40)->nullable();
            $table->string('consultant')->nullable();
            $table->string('status', 30)->default('new'); // new|contacted|booked|not_interested
            $table->text('note')->nullable();
            $table->date('follow_up_date')->nullable();
            $table->string('visitor', 40)->nullable();
            $table->timestamps();
            $table->index(['landing_page_id', 'created_at']);
        });

        Schema::create('landing_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('landing_page_id')->constrained('landing_pages')->cascadeOnDelete();
            $table->string('type', 24); // view|lead|video_play|audio_play|button_click|call_click|wheel_spin|social_click
            $table->string('visitor', 40)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['landing_page_id', 'type', 'created_at']);
        });

        Schema::create('landing_wheel_spins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('landing_page_id')->constrained('landing_pages')->cascadeOnDelete();
            $table->string('element_id', 40)->nullable();
            $table->string('name')->nullable();
            $table->string('phone', 32)->index();
            $table->string('prize');
            $table->string('code', 16)->unique();
            $table->timestamp('redeemed_at')->nullable();
            $table->timestamps();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permissions = collect(self::PERMISSIONS)->map(fn ($name) => Permission::findOrCreate($name, 'web'));
        Role::query()->whereIn('name', ['مدیر سیستم', 'مدیر کل', 'مدیر مجموعه', 'super admin', 'super-admin'])
            ->get()->each(fn (Role $role) => $role->givePermissionTo($permissions->all()));
        Role::query()->whereIn('name', ['مشاور'])
            ->get()->each(fn (Role $role) => $role->givePermissionTo($permissions->firstWhere('name', 'landing.leads')));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('landing_wheel_spins');
        Schema::dropIfExists('landing_events');
        Schema::dropIfExists('landing_leads');
        Schema::dropIfExists('landing_media');
        Schema::dropIfExists('landing_pages');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::query()->whereIn('name', self::PERMISSIONS)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
