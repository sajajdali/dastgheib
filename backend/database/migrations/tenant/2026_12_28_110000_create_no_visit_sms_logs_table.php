<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('no_visit_sms_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->string('recipient', 30);
            // تاریخ شمسی آخرین مراجعه (YYYY-MM-DD)؛ برای هر مراجعه فقط یک پیام فرستاده می‌شود.
            $table->string('last_visit_date', 10);
            $table->timestamp('sent_at');
            $table->timestamps();
            $table->unique(['patient_id', 'last_visit_date']);
            $table->unique(['recipient', 'last_visit_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('no_visit_sms_logs');
    }
};
