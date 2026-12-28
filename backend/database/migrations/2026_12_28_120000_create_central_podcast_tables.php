<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** «پادکست پزشکی»: اپیزودها، تگ‌ها و بنرها یک بار در دیتابیس مرکزی ثبت و در همهٔ مراکز مجاز دیده می‌شوند. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('central_podcast_settings', function (Blueprint $table) {
            $table->id();
            $table->json('data');
            $table->timestamps();
        });

        Schema::create('central_podcast_episodes', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('number')->index();
            $table->string('title', 200);
            $table->string('summary', 300);
            $table->longText('description')->nullable();
            $table->string('audio_path')->nullable();
            $table->unsignedBigInteger('audio_size')->default(0);
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->string('cover_path')->nullable();
            $table->string('status', 12)->default('draft'); // draft|published
            $table->dateTime('published_at')->nullable();
            $table->string('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'published_at']);
        });

        Schema::create('central_podcast_tags', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->timestamps();
        });

        Schema::create('central_podcast_episode_tag', function (Blueprint $table) {
            $table->foreignId('episode_id')->constrained('central_podcast_episodes')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('central_podcast_tags')->cascadeOnDelete();
            $table->primary(['episode_id', 'tag_id']);
        });

        Schema::create('central_podcast_banners', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('image_path');
            $table->foreignId('episode_id')->nullable()->constrained('central_podcast_episodes')->nullOnDelete();
            $table->string('url', 1000)->nullable();
            $table->boolean('enabled')->default(true);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['enabled', 'starts_at', 'ends_at']);
        });

        $now = now();
        DB::table('central_podcast_tags')->insert(array_map(
            fn (string $name) => ['name' => $name, 'created_at' => $now, 'updated_at' => $now],
            ['پوست و زیبایی', 'دندان‌پزشکی', 'زنان و زایمان', 'قلب و عروق', 'تغذیه'],
        ));

        // فعلاً فقط مرکز دمو ماژول را می‌بیند و محتوا وارد می‌کند؛ باز شدن برای همه از پنل مرکزی است.
        $demo = DB::table('domains')->where('domain', 'like', 'demo.%')->pluck('tenant_id')
            ->merge(DB::table('tenants')->where('id', 'demo')->pluck('id'))->unique()->values()->all();
        DB::table('central_podcast_settings')->insert([
            'data' => json_encode(['audience' => 'selected', 'tenant_ids' => $demo, 'editor_tenant_ids' => $demo]),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('central_podcast_banners');
        Schema::dropIfExists('central_podcast_episode_tag');
        Schema::dropIfExists('central_podcast_tags');
        Schema::dropIfExists('central_podcast_episodes');
        Schema::dropIfExists('central_podcast_settings');
    }
};
