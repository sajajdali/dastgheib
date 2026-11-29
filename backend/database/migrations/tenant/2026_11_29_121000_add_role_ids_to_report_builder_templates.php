<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * گزارش ذخیره‌شده را می‌توان فقط با نقش‌های مشخص به اشتراک گذاشت؛ null = همهٔ نقش‌های دارای
 * «استفاده از گزارش‌های ذخیره‌شده».
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('report_builder_templates') || Schema::hasColumn('report_builder_templates', 'role_ids')) return;
        Schema::table('report_builder_templates', function (Blueprint $table): void {
            $table->json('role_ids')->nullable()->after('columns');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('report_builder_templates', 'role_ids')) {
            Schema::table('report_builder_templates', fn (Blueprint $table) => $table->dropColumn('role_ids'));
        }
    }
};
