<?php

use App\Models\Tenant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** «وکیل‌یار»: گفت‌وگو و درخواست‌های مشاورهٔ همهٔ مراکز در دیتابیس مرکزی؛ وکیل از پنل مرکزی پاسخ می‌دهد. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('central_lawyer_settings', function (Blueprint $table) {
            $table->id();
            $table->json('data');
            $table->timestamps();
        });

        Schema::create('central_lawyer_messages', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id', 64)->index();
            $table->string('sender', 12); // clinic|lawyer
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->text('body')->nullable();
            $table->json('attachments')->nullable();
            // ماه شمسی «YYYY-MM»؛ فقط برای پیام‌هایی که از سهمیهٔ رایگان کم می‌کنند پر است.
            $table->string('quota_month', 7)->nullable();
            // وکیل توضیح بیشتری خواسته است؛ پاسخ بعدی مرکز از سهمیه کم نمی‌کند.
            $table->boolean('allows_reply')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'quota_month']);
            $table->index(['sender', 'read_at']);
        });

        Schema::create('central_lawyer_consultations', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id', 64)->index();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('phone', 20);
            $table->text('subject');
            $table->string('receipt_path');
            $table->unsignedBigInteger('price');
            $table->unsignedSmallInteger('duration_minutes');
            $table->string('status', 16)->default('pending')->index();
            $table->timestamp('payment_confirmed_at')->nullable();
            $table->string('payment_confirmed_by')->nullable();
            $table->dateTime('scheduled_at')->nullable();
            $table->text('admin_note')->nullable();
            $table->json('history')->nullable();
            // آخرین تغییر مجموعه را مرکز هنوز ندیده است.
            $table->boolean('clinic_unread')->default(false);
            $table->timestamps();
        });

        // ماژول پایه است؛ برای مرکزهای موجود هم در فهرست ماژول‌ها ثبت می‌شود.
        DB::table('tenants')->select(['id', 'data'])->orderBy('id')->each(function (object $tenant): void {
            $data = json_decode((string) $tenant->data, true);
            $data = is_array($data) ? $data : [];
            $data['module_ids'] = Tenant::withBaseModules(is_array($data['module_ids'] ?? null) ? $data['module_ids'] : []);
            DB::table('tenants')->where('id', $tenant->id)
                ->update(['data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('central_lawyer_consultations');
        Schema::dropIfExists('central_lawyer_messages');
        Schema::dropIfExists('central_lawyer_settings');
    }
};
