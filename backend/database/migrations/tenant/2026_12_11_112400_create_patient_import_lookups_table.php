<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_import_lookups', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 40)->default('ashnayi');
            $table->string('code', 64);
            $table->string('label')->nullable();
            $table->string('channel_name')->nullable();
            $table->unsignedInteger('seen_count')->default(0);
            $table->timestamps();

            $table->unique(['kind', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_import_lookups');
    }
};
