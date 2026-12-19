<?php

use App\Support\DefaultForms;
use Illuminate\Database\Migrations\Migration;

/**
 * فرم آمادهٔ «رزومه استخدام» برای همهٔ مراکز؛ فرم‌ساز برای همه فعال است.
 * مهاجرت روی مراکز فعلی یک‌بار و روی هر مرکز تازه هنگام ساخت اجرا می‌شود؛ پس فرمی که مرکز حذف کند برنمی‌گردد.
 */
return new class extends Migration {
    public function up(): void
    {
        DefaultForms::install();
    }

    public function down(): void
    {
        // فرم شاید ویرایش شده یا پاسخ گرفته باشد؛ عمداً حذف نمی‌شود.
    }
};
