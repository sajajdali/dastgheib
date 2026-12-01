<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * تعریف درآمد عوض شد (فقط پولِ دریافت‌شده برای نوبت «انجام شد»). کش نتیجهٔ گزارش‌های امروز
 * پاک می‌شود تا عددهای قبلی نمایش داده نشوند؛ گزارش‌ها با بازکردن دوباره محاسبه می‌شوند.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('report_widget_snapshots')) {
            DB::table('report_widget_snapshots')->delete();
        }
    }

    public function down(): void
    {
        // کش است؛ چیزی برای برگرداندن نیست.
    }
};
