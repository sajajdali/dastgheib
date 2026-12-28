<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('central_admins', function (Blueprint $table) {
            $table->boolean('is_super')->default(false);
            $table->boolean('is_active')->default(true);
            $table->json('permissions')->nullable();
        });

        // مدیرهای پیش از این نسخه به همه‌چیز دسترسی داشتند و باید همان بمانند.
        DB::table('central_admins')->update(['is_super' => true]);
    }

    public function down(): void
    {
        Schema::table('central_admins', function (Blueprint $table) {
            $table->dropColumn(['is_super', 'is_active', 'permissions']);
        });
    }
};
