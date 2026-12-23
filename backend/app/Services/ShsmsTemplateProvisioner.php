<?php

namespace App\Services;

use App\Models\AppSetting;

/**
 * قالب‌های پیش‌فرض پیامک کلینیک را در حساب SHSMS همین کلینیک می‌سازد و نام هر قالب را
 * در تنظیمات مربوطه ذخیره می‌کند. ترتیب %paramN% دقیقاً همان ترتیب پارامترهایی است که کد ارسال می‌فرستد.
 * متن‌ها همان smsTemplateTextSamples در Frontend/src/components/Setting.vue هستند؛ با هم هماهنگ نگه دارید.
 */
class ShsmsTemplateProvisioner
{
    public const STATUS_APPROVED = 'approved';
    public const STATUS_PENDING = 'pending';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_MISSING = 'missing';
    public const STATUS_UNSET = 'unset';

    /** همان فهرست defaultActive در SettingController::configuredFixedSmsTemplates. */
    private const DEFAULT_INACTIVE = ['appointment_reminder', 'cancel', 'patient_file_landing', 'landing_page', 'prescription_item'];

    public function __construct(private ShsmsService $sms)
    {
    }

    /** @return array<int, array{key: string, group: string, title: string, name: string, body: string}> */
    public function catalog(): array
    {
        $fixed = [
            'appointment' => ['ثبت نوبت', 'پیامک ثبت نوبت', "سلام %param1%\nنوبت شما در تاریخ %param2% ساعت %param3% با پزشک %param4% در کلینیک %param5% ثبت شد."],
            'info' => ['ثبت نوبت', 'پیامک اطلاعات', "%param3%\n%param5%\nسلام %param1%\nآدرس مرکز: %param2%\nشماره تماس: %param4%\nبا تشکر"],
            'appointment_reminder' => ['ثبت نوبت', 'یادآوری یک روز قبل', "خانم/آقای %param1%، جهت یادآوری، فردا در تاریخ %param2% ساعت %param3% در خدمت شما هستیم."],
            'cancel' => ['ثبت نوبت', 'پیامک کنسلی', "خانم/آقای %param1%، نوبت شما در تاریخ %param2% ساعت %param3% لغو شده است."],
            'patient_file_landing' => ['ثبت نوبت', 'لینک تکمیل پرونده', "%param3%\n%param1% عزیز، جهت تکمیل پرونده در %param2% از لینک بالا استفاده کنید."],
            'landing_page' => ['پیگیری / نوبت‌دهی', 'لینک لندینگ', "%param3%\n%param1% عزیز، برای مشاهده «%param2%» از لینک بالا استفاده کنید."],
            'prescription_item' => ['نسخهٔ الکترونیک', 'پیامک دارو', "%param1% عزیز\nدارو: %param2%\nدوز: %param3%\nمصرف: %param4%\nکلینیک %param5%"],
            'welcome' => ['پیامک‌های پس از انجام درمان', 'نظرسنجی', "%param3%\n%param1% عزیز، نظر شما برای %param2% ارزشمند است."],
            'referral_credit' => ['پیامک‌های پس از انجام درمان', 'واریز مبلغ برای معرف', "%param1% عزیز\nمبلغ %param2% تومان به اعتبار شما واریز شد.\nمانده اعتبار: %param3% تومان"],
            'treatment_care' => ['پیامک‌های پس از انجام درمان', 'توصیه‌های بعد از درمان', "%param2%\n%param1% عزیز، راهنمای مراقبت پس از درمان."],
            'payment_link' => ['پیامک‌های پس از انجام درمان', 'لینک پرداخت', "%param2%\n%param1% عزیز، برای پرداخت مبلغ %param3% تومان از لینک بالا استفاده کنید."],
        ];

        $items = [];
        foreach ($fixed as $category => [$group, $title, $body]) {
            $items[] = ['key' => 'sms.'.$category, 'group' => $group, 'title' => $title, 'name' => 'clinic_'.$category, 'body' => $body];
        }

        $items[] = ['key' => 'birthday', 'group' => 'سایر پیامک‌ها', 'title' => 'پیامک تبریک تولد', 'name' => 'clinic_birthday', 'body' => "%param1% عزیز، روز تولدتان مبارک.\n%param2% جان، کلینیک %param5% این روز زیبا را به شما تبریک می‌گوید."];
        $items[] = ['key' => 'referral_reward', 'group' => 'سایر پیامک‌ها', 'title' => 'واریز پاداش معرف', 'name' => 'clinic_referral_reward', 'body' => "مبلغ %param1% تومان واریز شد.\nموجودی فعلی %param2% تومان\nتاریخ استفاده تا %param3%\nبا تشکر کلینیک %param4%"];

        $leadAlerts = [
            'inventory_empty' => ['هشدار اتمام موجودی', "موجودی %param1% تمام شده است\nتعداد کالاهای تمام‌شده: %param2%\nکلینیک %param3%"],
            'active_tickets' => ['تیکت‌های فعال', "تعداد تیکت‌های فعال: %param1%\nکلینیک %param2%"],
            'daily_appointments' => ['گزارش نوبت‌های روز', "امروز شما %param1% نوبت در تاریخ %param2% در کلینیک %param3% دارید."],
            'daily_financial' => ['گزارش مالی روز', "گزارش مالی %param3%\nدرآمد: %param1% تومان\nسود تقریبی: %param2% تومان\nکلینیک %param4%"],
        ];
        foreach ($leadAlerts as $alert => [$title, $body]) {
            $items[] = ['key' => 'lead_alerts.'.$alert, 'group' => 'پیامک‌های مدیریتی', 'title' => $title, 'name' => 'clinic_lead_'.$alert, 'body' => $body];
        }

        return $items;
    }

    /** نام قالبی که الان در تنظیمات کلینیک برای هر مورد ثبت شده است. */
    public function currentNames(): array
    {
        $fixed = collect($this->jsonSetting('sms_templates'))->keyBy('category');
        $leadAlerts = $this->jsonSetting('sms_lead_alerts');
        $wallet = $this->jsonSetting('referral_wallet_settings');

        $names = [];
        foreach ($this->catalog() as $item) {
            [$scope, $sub] = array_pad(explode('.', $item['key'], 2), 2, null);
            $names[$item['key']] = trim((string) match ($scope) {
                'sms' => $fixed->get($sub)['content'] ?? AppSetting::getByKey('sms_'.$sub, ''),
                'birthday' => AppSetting::getByKey('birthday_sms_content', ''),
                'referral_reward' => $wallet['sms_template_name'] ?? '',
                'lead_alerts' => $leadAlerts[$sub.'_template'] ?? '',
            });
        }

        return $names;
    }

    /**
     * قالب‌های بدون نام (یا با همان نام پیش‌فرض) را در SHSMS می‌سازد؛ نام‌های سفارشی‌ای که کاربر خودش
     * وارد کرده دست نمی‌خورند. اجرای دوباره چیزی تکراری نمی‌سازد چون SHSMS بر اساس عنوان idempotent است.
     */
    /** @param  array<int,string>|null  $keys  فقط همین کلیدها تعریف می‌شوند؛ null یعنی همه. */
    public function provision(?array $keys = null): array
    {
        $current = $this->currentNames();
        $toSync = collect($this->catalog())
            ->filter(fn (array $item) => $keys === null || in_array($item['key'], $keys, true))
            ->filter(fn (array $item) => in_array($current[$item['key']], ['', $item['name']], true))
            ->values();

        $response = $toSync->isEmpty()
            ? ['auto_approved' => null, 'created' => 0, 'data' => []]
            : $this->sms->syncTemplates($toSync->map(fn (array $item) => ['title' => $item['name'], 'body' => $item['body'], 'type' => 1])->all());

        $synced = collect($response['data'] ?? [])->keyBy('title');
        $this->saveNames($toSync->filter(fn (array $item) => $synced->has($item['name']))
            ->mapWithKeys(fn (array $item) => [$item['key'] => $item['name']])
            ->all());

        return [
            'auto_approved' => $response['auto_approved'] ?? null,
            'created' => (int) ($response['created'] ?? 0),
            'templates' => $this->status($synced->all()),
        ];
    }

    /** وضعیت هر قالب: approved / pending / rejected / missing (در SHSMS نیست) / unset (نامی ثبت نشده). */
    public function status(?array $known = null): array
    {
        $current = $this->currentNames();
        // برای موردی که در کلینیک نامی ندارد، نام پیش‌فرضش هم در SHSMS جست‌وجو می‌شود تا قالبی که
        // آنجا ساخته (و مثلاً رد) شده به‌اشتباه «تعریف‌نشده» نشان داده نشود.
        $names = collect($this->catalog())
            ->map(fn (array $item) => $current[$item['key']] !== '' ? $current[$item['key']] : $item['name'])
            ->unique()->values();

        $remote = collect($known ?? []);
        $unknown = $names->reject(fn ($name) => $remote->has($name));
        if ($unknown->isNotEmpty()) {
            $remote = $remote->merge(collect($this->sms->listTemplates($unknown->all()))
                ->filter(fn ($row) => (int) ($row['type'] ?? 1) === 1)
                ->keyBy('title'));
        }

        return collect($this->catalog())->map(function (array $item) use ($current, $remote) {
            $name = $current[$item['key']];
            $row = $remote->get($name !== '' ? $name : $item['name']);

            return [
                'key' => $item['key'],
                'group' => $item['group'],
                'title' => $item['title'],
                'name' => $name,
                'default_name' => $item['name'],
                // remote_name: عنوانی که در SHSMS پیدا شد (حتی اگر در کلینیک ذخیره نشده باشد).
                'remote_name' => $row['title'] ?? null,
                'status' => $row['status'] ?? ($name === '' ? self::STATUS_UNSET : self::STATUS_MISSING),
                'review_note' => $row['review_note'] ?? null,
                // متن فعلی قالب در SHSMS (برای ویرایش قالب ردشده) و متن پیش‌فرض کلینیک.
                'remote_body' => $row['body'] ?? null,
                'default_body' => $item['body'],
                'body_matches' => $row['body_matches'] ?? null,
            ];
        })->values()->all();
    }

    /**
     * قالب ردشدهٔ یک مورد را با متن اصلاح‌شده دوباره برای بررسی در SHSMS می‌فرستد.
     * فقط وقتی کار می‌کند که آن قالب الان در SHSMS «ردشده» باشد.
     */
    public function resubmit(string $key, string $body): array
    {
        $row = collect($this->status())->firstWhere('key', $key);
        if (! $row) {
            throw new \RuntimeException('قالب انتخاب‌شده معتبر نیست.');
        }
        if ($row['status'] !== self::STATUS_REJECTED || ! $row['remote_name']) {
            throw new \RuntimeException('فقط قالب ردشده را می‌توان دوباره ارسال کرد.');
        }

        $this->sms->resubmitTemplate($row['remote_name'], $body);

        return $this->status();
    }

    private function saveNames(array $names): void
    {
        if ($names === []) {
            return;
        }

        $fixed = collect($this->jsonSetting('sms_templates'))->keyBy('category');
        $leadAlerts = $this->jsonSetting('sms_lead_alerts');
        $wallet = $this->jsonSetting('referral_wallet_settings');
        $touchedFixed = $touchedLead = $touchedWallet = false;

        foreach ($names as $key => $name) {
            [$scope, $sub] = array_pad(explode('.', $key, 2), 2, null);
            if ($scope === 'sms') {
                // فیلد active ذخیره‌شده دست نمی‌خورد؛ برای ردیف تازه همان پیش‌فرض SettingController اعمال می‌شود
                // تا مثلاً پیامک کنسلی فقط با تعریف قالب، خودبه‌خود فعال نشود. یادآوری با داشتن نام همیشه فعال است.
                $existing = $fixed->get($sub);
                $row = $existing ?? [
                    'category' => $sub,
                    'active' => $sub === 'appointment_reminder' || ! in_array($sub, self::DEFAULT_INACTIVE, true),
                ];
                $fixed->put($sub, [...$row, 'content' => $name]);
                $touchedFixed = true;
            } elseif ($scope === 'birthday') {
                AppSetting::updateOrCreate(['key' => 'birthday_sms_content'], ['value' => $name]);
            } elseif ($scope === 'referral_reward') {
                $wallet['sms_template_name'] = $name;
                $touchedWallet = true;
            } elseif ($scope === 'lead_alerts') {
                $leadAlerts[$sub.'_template'] = $name;
                $touchedLead = true;
            }
        }

        if ($touchedFixed) {
            AppSetting::updateOrCreate(['key' => 'sms_templates'], ['value' => json_encode($fixed->values()->all(), JSON_UNESCAPED_UNICODE)]);
            foreach (['appointment', 'info', 'welcome'] as $category) {
                $row = $fixed->get($category);
                if ($row && ($row['active'] ?? true) && filled($row['content'] ?? null)) {
                    AppSetting::updateOrCreate(['key' => 'sms_'.$category], ['value' => $row['content']]);
                }
            }
        }
        if ($touchedLead) {
            AppSetting::updateOrCreate(['key' => 'sms_lead_alerts'], ['value' => json_encode($leadAlerts, JSON_UNESCAPED_UNICODE)]);
        }
        if ($touchedWallet) {
            AppSetting::updateOrCreate(['key' => 'referral_wallet_settings'], ['value' => json_encode($wallet, JSON_UNESCAPED_UNICODE)]);
        }
    }

    private function jsonSetting(string $key): array
    {
        $raw = AppSetting::getByKey($key, '[]');
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;

        return is_array($decoded) ? $decoded : [];
    }
}
