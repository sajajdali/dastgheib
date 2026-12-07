<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * یادداشت/صورت‌جلسهٔ هر روز در گزارش روز نوبت‌دهی جدولی.
 * یک ردیف به‌ازای هر ماه شمسی + شماره روز؛ در DB مستأجر و بدون اشتراک بین کلینیک‌ها.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_day_notes', function (Blueprint $table) {
            $table->id();
            $table->string('month', 7);
            $table->unsignedTinyInteger('day_num');
            $table->text('body')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['month', 'day_num']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_day_notes');
    }
};
