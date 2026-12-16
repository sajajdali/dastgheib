<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** روزهایی که بیرون از weekdayهای فعال، دستی با «+» کنار روز قبل به نوبت‌دهی اضافه شده‌اند. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('extra_appointment_days')) return;

        Schema::create('extra_appointment_days', function (Blueprint $table) {
            $table->id();
            $table->string('month', 7);
            $table->unsignedTinyInteger('day_num');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['month', 'day_num']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extra_appointment_days');
    }
};
