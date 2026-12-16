<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * «مبلغ جانبی به مبلغ نوبت اضافه شود؟» — پیش‌فرض خیر: هزینهٔ سرنگ، گاز استریل و… داخل
     * مبلغ خود خدمت است و فقط وقتی این تیک روشن باشد جدا از بیمار گرفته می‌شود.
     */
    public function up(): void
    {
        if (! Schema::hasTable('inventory_addon_definitions')
            || Schema::hasColumn('inventory_addon_definitions', 'charge_patient')) return;

        Schema::table('inventory_addon_definitions', function (Blueprint $table) {
            $table->boolean('charge_patient')->default(false)->after('price');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('inventory_addon_definitions', 'charge_patient')) {
            Schema::table('inventory_addon_definitions', fn (Blueprint $table) => $table->dropColumn('charge_patient'));
        }
    }
};
