<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * نسخهٔ برنامهٔ کاربران: حداقل نسخهٔ لازم (تنظیم پنل مرکزی) و آخرین نسخهٔ دیده‌شده از هر کاربر هر سایت.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('central_app_version_settings', function (Blueprint $table) {
            $table->id();
            $table->string('min_version', 20)->nullable();
            $table->boolean('enforce')->default(false);
            $table->string('message', 500)->nullable();
            $table->string('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('central_client_versions', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->index();
            $table->unsignedBigInteger('user_id')->default(0);
            $table->string('user_name')->nullable();
            $table->string('version', 20);
            $table->string('build_time', 40)->nullable();
            $table->unsignedInteger('reload_failures')->default(0);
            $table->timestamp('last_failure_at')->nullable();
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->timestamps();
            $table->unique(['tenant_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('central_client_versions');
        Schema::dropIfExists('central_app_version_settings');
    }
};
