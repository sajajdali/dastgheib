<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('central_tenant_provisions')) {
            return;
        }

        Schema::create('central_tenant_provisions', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id', 64)->index();
            $table->string('domain')->index();
            $table->string('status', 20)->index();
            $table->string('stage', 40)->default('queued');
            $table->unsignedTinyInteger('progress')->default(0);
            $table->string('stage_label')->nullable();
            $table->text('error')->nullable();
            $table->text('payload')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('central_tenant_provisions');
    }
};
