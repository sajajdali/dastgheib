<?php

use App\Support\DefaultForms;
use Illuminate\Database\Migrations\Migration;

/** فرم آمادهٔ «آنالیز مشتری» برای مراکز تازه؛ تا وقتی قالب از مرکز دمو گرفته نشده باشد کاری نمی‌کند. */
return new class extends Migration {
    public function up(): void
    {
        DefaultForms::install(DefaultForms::CUSTOMER_ANALYSIS);
    }

    public function down(): void
    {
        // فرم شاید ویرایش شده یا پاسخ گرفته باشد؛ عمداً حذف نمی‌شود.
    }
};
