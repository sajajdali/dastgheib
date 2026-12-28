<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Jobs\SendAppointmentReminderSms;
use App\Jobs\SendBirthdaySms;
use App\Jobs\SendLeadAlertSms;
use App\Services\NoVisitSmsService;
use App\Services\ShsmsService;
use App\Models\Tenant;

// خطای یک کلینیک نباید ارسال بقیهٔ کلینیک‌ها را متوقف کند.
$forEachTenant = function (Closure $callback): void {
    Tenant::query()->get()->each(function (Tenant $tenant) use ($callback) {
        try {
            tenancy()->initialize($tenant);
            $callback();
        } catch (Throwable $exception) {
            report($exception);
        } finally {
            tenancy()->end();
        }
    });
};
// ارسال اصلی ساعت ۹ است؛ اجراهای بعدی فقط موارد ناموفق (قطعی سرور یا SHSMS) را جبران می‌کنند و لاگ، تکرار را می‌گیرد.
Schedule::call(fn () => $forEachTenant(fn () => (new SendBirthdaySms)->handle(app(ShsmsService::class))))
    ->name('birthday-sms-all-tenants')->cron('0 9-13 * * *')->timezone('Asia/Tehran')->withoutOverlapping();
// مشتریانی که مدتی مراجعه نکرده‌اند؛ هر ساعت یک دسته تا فهرست بزرگ یک‌باره ارسال نشود.
Schedule::call(fn () => $forEachTenant(fn () => app(NoVisitSmsService::class)->sendDue()))
    ->name('no-visit-sms-all-tenants')->cron('30 10-18 * * *')->timezone('Asia/Tehran')->withoutOverlapping();
// پیامک سرنخ باید با تنظیمات و دادهٔ هر کلینیک اجرا شود، نه دیتابیس مرکزی.
$leadAlertsForAllTenants = function (string $report): void {
    Tenant::query()->get()->each(function (Tenant $tenant) use ($report) {
        try {
            tenancy()->initialize($tenant);
            (new SendLeadAlertSms($report))->handle(app(ShsmsService::class));
        } catch (Throwable $exception) {
            report($exception);
        } finally {
            tenancy()->end();
        }
    });
};
Schedule::call(fn () => $leadAlertsForAllTenants('morning'))->name('lead-alert-sms-morning')->dailyAt('09:00')->timezone('Asia/Tehran')->withoutOverlapping();
Schedule::call(fn () => $leadAlertsForAllTenants('night'))->name('lead-alert-sms-night')->dailyAt('23:00')->timezone('Asia/Tehran')->withoutOverlapping();
Schedule::command('modules:expire-subscriptions')->hourly()->timezone('Asia/Tehran')->withoutOverlapping();
Schedule::command('subscriptions:expire')->hourly()->timezone('Asia/Tehran')->withoutOverlapping();
Schedule::command('storage:reconcile')->dailyAt('03:00')->timezone('Asia/Tehran')->withoutOverlapping();
Schedule::command('automatic-sms:send-due')->everyMinute()->timezone('Asia/Tehran')->withoutOverlapping();
// ساخت سایت از درخواست HTTP جدا شده تا تایم‌اوت PHP-FPM آن را قطع نکند.
// اگر worker صف provisioning در حال اجرا نباشد، همین زمان‌بند هر دقیقه کار را برمی‌دارد.
Schedule::command('tenants:provision-pending')->everyMinute()->timezone('Asia/Tehran')->withoutOverlapping(90)->runInBackground();
// یادآوری نوبت یک روز قبل، ساعت ثابت ۱۰ صبح برای همه کلینیک‌ها — بدون کلید فعال‌سازی per-tenant.
Schedule::call(function () {
    Tenant::query()->get()->each(function (Tenant $tenant) {
        try {
            tenancy()->initialize($tenant);
            (new SendAppointmentReminderSms)->handle(app(ShsmsService::class));
        } catch (Throwable $exception) {
            report($exception);
        } finally {
            tenancy()->end();
        }
    });
})->name('appointment-reminder-sms-all-tenants')->dailyAt(SendAppointmentReminderSms::SEND_AT)->timezone('Asia/Tehran')->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
