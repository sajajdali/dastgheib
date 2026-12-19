<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** نمایش هر ماژول در فروشگاه مراکز؛ ماژول‌های فعلی مثل قبل نمایش داده می‌شوند. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('central_module_catalog', 'store_visible')) {
            Schema::table('central_module_catalog', function (Blueprint $table) {
                $table->boolean('store_visible')->default(true)->after('enabled');
            });
        }
    }

    public function down(): void
    {
        Schema::table('central_module_catalog', fn (Blueprint $table) => $table->dropColumn('store_visible'));
    }
};
