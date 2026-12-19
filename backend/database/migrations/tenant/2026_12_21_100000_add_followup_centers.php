<?php

use App\Support\FollowupCenters;
use App\Support\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * «مراکز» و «عدم پیگیری»: پیگیری‌های نوبت، خدمات، لندینگ و انتظار وقت هم ردیف‌هایی در campaign_leads می‌شوند
 * تا همهٔ امکانات جدول کمپین (ویرایش، فیلتر، تقسیم، پیامک و …) برایشان یکسان باشد.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaign_leads', function (Blueprint $table) {
            // null = ردیف معمولی کمپین یا پیگیری کلی؛ وگرنه waiting / period / booking / landing
            $table->string('center_type', 20)->nullable()->after('local_id');
            $table->string('source_date', 16)->nullable()->after('follow_up_date');
            $table->timestamp('closed_at')->nullable();
            $table->string('closed_reason', 20)->nullable();
            $table->index(['center_type', 'follow_up_date']);
            $table->index('follow_up_date');
        });

        Schema::create('voip_call_recordings', function (Blueprint $table) {
            $table->id();
            $table->string('call_id', 100)->unique();
            $table->string('phone', 30)->nullable()->index();
            $table->string('direction', 10)->default('inbound');
            $table->string('agent')->nullable();
            $table->string('extension', 30)->nullable();
            $table->dateTime('started_at', 3)->nullable();
            $table->unsignedInteger('duration')->default(0);
            $table->string('audio_url', 1000)->nullable();
            $table->timestamps();
        });

        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) return;
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $names = FollowupCenters::permissionNames();
        collect($names)->each(fn (string $name) => Permission::findOrCreate($name, 'web'));
        // هر نقشی که تا امروز پیگیری را می‌دید همان بخش‌ها را می‌بیند؛ لندینگ فقط با مجوز لیدهای لندینگ.
        Role::query()->with('permissions')->get()->each(function (Role $role) use ($names): void {
            $has = $role->permissions->pluck('name');
            if (! $has->contains('followups.view') && ! PermissionCatalog::isManagerRole($role->name)) return;
            $role->givePermissionTo(collect($names)
                ->reject(fn (string $name) => $name === FollowupCenters::permission('landing')
                    && ! $has->contains('landing.leads') && ! PermissionCatalog::isManagerRole($role->name))
                ->all());
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('voip_call_recordings');
        \Illuminate\Support\Facades\DB::table('campaign_leads')->whereNotNull('center_type')->delete();
        Schema::table('campaign_leads', function (Blueprint $table) {
            $table->dropIndex(['center_type', 'follow_up_date']);
            $table->dropIndex(['follow_up_date']);
            $table->dropColumn(['center_type', 'source_date', 'closed_at', 'closed_reason']);
        });
        if (Schema::hasTable('permissions')) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            Permission::query()->whereIn('name', FollowupCenters::permissionNames())->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }
};
