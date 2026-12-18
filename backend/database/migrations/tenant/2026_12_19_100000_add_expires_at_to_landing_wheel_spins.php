<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('landing_wheel_spins') && ! Schema::hasColumn('landing_wheel_spins', 'expires_at')) {
            Schema::table('landing_wheel_spins', function (Blueprint $table) {
                // مهلت استفاده از جایزه (null = بدون انقضا)
                $table->timestamp('expires_at')->nullable()->after('code');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('landing_wheel_spins', 'expires_at')) {
            Schema::table('landing_wheel_spins', fn (Blueprint $table) => $table->dropColumn('expires_at'));
        }
    }
};
