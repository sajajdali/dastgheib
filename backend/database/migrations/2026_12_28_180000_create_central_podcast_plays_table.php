<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // هر ردیف یک بار گوش دادن است؛ پخش‌کننده همان ردیف را تا پایان به‌روز می‌کند.
        Schema::create('central_podcast_plays', function (Blueprint $table) {
            $table->id();
            $table->uuid('session')->unique();
            $table->foreignId('episode_id')->constrained('central_podcast_episodes')->cascadeOnDelete();
            // خالی = شنوندهٔ صفحهٔ عمومی که ورود ندارد.
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->unsignedInteger('seconds')->default(0);
            // صد خانه، هر خانه یک درصد اپیزود؛ جلو زدن خانه‌ای را پر نمی‌کند.
            $table->char('heard', 100);
            $table->timestamps();
            $table->index(['episode_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('central_podcast_plays');
    }
};
