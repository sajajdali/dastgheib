<?php

namespace App\Services\Assistant;

use App\Models\User;

final class AssistantNavigationCatalog
{
    private const PAGES = [
        'appointments' => ['نوبت‌دهی', 'appointments.view'],
        'followups' => ['پیگیری‌ها', 'followups.view'],
        'service_followups' => ['پیگیری‌های خدمت', 'followups.view'],
        'reports' => ['گزارش‌ها', 'reports.dashboard.view'],
        'report_builder' => ['گزارش‌ساز', 'reports.builder.view'],
        'activity_logs' => ['گزارش فعالیت‌ها', 'activity_logs.view'],
        'patients' => ['پرونده‌ها', 'patients.view'],
        'inventory' => ['انبار', 'inventory.view'],
        'expenses' => ['هزینه‌ها', 'bills.view'],
        'photos' => ['گالری عکس‌ها', 'photos.view'],
        'beauty' => ['زیبایار', 'beauty.view'],
        'services' => ['خدمت‌یاب', 'services.view'],
        'tickets' => ['تیکت‌ها', 'tickets.view'],
        'attendance' => ['حضور و غیاب', 'attendance.view'],
        'payroll' => ['حقوق و تسویه', 'payroll.view'],
        'settings' => ['تنظیمات ← تنظیمات داخلی', 'settings.internal.view'],
        'satisfaction' => ['تنظیمات ← رضایت‌مندی', 'settings.satisfaction.view'],
        'automation' => ['اتوماسیون', 'settings.view'],
        'automatic_sms' => ['سناریوهای پیامک خودکار', 'automatic_sms.view'],
        'store' => ['فروشگاه و اشتراک', 'store.view'],
        'ai_usage' => ['مصرف هوش مصنوعی', 'assistant.usage_report'],
        'settings_profile' => ['تنظیمات ← تنظیمات داخلی ← پرونده', 'settings.internal.profile.view'],
        'settings_company' => ['تنظیمات ← تنظیمات داخلی ← اطلاعات مجموعه', 'settings.internal.company.view'],
        'settings_appointment_columns' => ['تنظیمات ← تنظیمات داخلی ← ستون‌های نوبت‌دهی', 'settings.internal.appointment_columns.view'],
        'settings_birthday_sms' => ['تنظیمات ← تنظیمات داخلی ← پیامک تولد', 'settings.internal.birthday_sms.view'],
        'settings_no_visit_sms' => ['تنظیمات ← تنظیمات داخلی ← پیامک عدم مراجعه', 'settings.internal.birthday_sms.view'],
        'settings_wallet' => ['تنظیمات ← تنظیمات داخلی ← کیف پول مشتری و پاداش معرف', 'settings.internal.wallet.view'],
        'settings_report_target' => ['گزارش ← داشبورد ← تارگت پرسنل و گنجایش مجموعه', 'reports.dashboard.view'],
        'settings_clinic_schedule' => ['تنظیمات ← تنظیمات داخلی ← ساعت کاری کلینیک', 'settings.internal.schedule.view'],
        'settings_password' => ['تنظیمات ← تنظیمات داخلی ← تعریف کاربر (کاربران، موبایل و رمز عبور)', 'settings.users.view'],
        'settings_customer_levels' => ['تنظیمات ← تنظیمات داخلی ← دسته‌بندی مشتری‌ها', 'settings.internal.customer_levels.view'],
        'settings_sms' => ['تنظیمات ← پیامک', 'settings.sms.view'],
        'settings_payments' => ['تنظیمات ← پرداخت', 'settings.payment.view'],
        'settings_voip' => ['تنظیمات ← ارتباط با VoIP', 'settings.voip.view'],
        'settings_roles' => ['تنظیمات ← نقش‌ها', 'roles.view'],
        'settings_storage' => ['تنظیمات ← فضای ذخیره‌سازی', 'settings.storage.view'],
        'settings_resources' => ['تنظیمات ← منابع ← پزشک', 'settings.resources.view'],
        'settings_doctors' => ['تنظیمات ← منابع ← پزشک؛ افزودن و مدیریت پزشکان', 'settings.resources.view'],
        'settings_staff' => ['تنظیمات ← منابع ← پرسنل؛ افزودن و مدیریت پرسنل', 'settings.resources.view'],
        'settings_offices' => ['تنظیمات ← منابع ← مطب‌ها؛ تعریف و نام‌گذاری مطب‌ها', 'settings.resources.view'],
        'settings_channels' => ['تنظیمات ← منابع ← کانال‌ها؛ افزودن و مدیریت کانال‌ها', 'settings.resources.view'],
    ];

    public function allowed(User $user): array
    {
        return array_filter(self::PAGES, fn (array $item, string $page) => $user->can($item[1])
            && (! str_starts_with($page, 'settings') || $user->can('settings.view')), ARRAY_FILTER_USE_BOTH);
    }

    public function destination(User $user, string $page): ?array
    {
        return $this->allowed($user)[$page] ?? null;
    }

    public function description(User $user): string
    {
        return collect($this->allowed($user))->map(fn ($item, $key) => $key.' = '.$item[0])->implode('؛ ');
    }
}
