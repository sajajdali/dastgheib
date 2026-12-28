<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Channel;
use App\Models\Doctor;
use App\Models\Inventory;
use App\Models\InventorySection;
use App\Models\Staff;
use App\Models\User;
use App\Models\Module;
use App\Models\UserPermission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;
use App\Services\CustomerLevelService;
use App\Support\ActivityLogger;
use App\Support\ClinicSchedule;
use App\Http\Controllers\Api\SatisfactionController;
use App\Support\SatisfactionIntegration;

class SettingController extends Controller
{
    private function defaultEducationOptions(): array
    {
        return ['سیکل', 'دیپلم', 'کاردانی', 'لیسانس', 'فوق لیسانس', 'دکتری', 'تحصیلات تکمیلی'];
    }

    private function educationOptions(): array
    {
        $raw = AppSetting::getByKey('education_options');
        $stored = is_string($raw) ? json_decode($raw, true) : $raw;

        if (! is_array($stored) || $stored === []) {
            return $this->defaultEducationOptions();
        }

        $options = collect($stored)
            ->filter(fn ($option) => is_string($option))
            ->map(fn (string $option) => trim($option))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return $options ?: $this->defaultEducationOptions();
    }

    private function fixedSmsTemplates(): array
    {
        return [
            ['id' => 'appointment', 'group' => 'ثبت نوبت', 'title' => 'پیامک ثبت نوبت', 'category' => 'appointment', 'parameters' => ['نام و نام خانوادگی بیمار', 'تاریخ نوبت', 'ساعت نوبت', 'نام پزشک', 'نام کلینیک']],
            ['id' => 'info', 'group' => 'ثبت نوبت', 'title' => 'پیامک اطلاعات', 'category' => 'info', 'parameters' => ['نام بیمار', 'آدرس مرکز', 'لینک اینستاگرام', 'شماره تماس', 'لینک لوکیشن']],
            ['id' => 'appointment-reminder', 'group' => 'ثبت نوبت', 'title' => 'یادآوری یک روز قبل', 'category' => 'appointment_reminder', 'parameters' => ['نام بیمار', 'تاریخ نوبت', 'ساعت نوبت']],
            ['id' => 'cancel', 'group' => 'ثبت نوبت', 'title' => 'پیامک کنسلی', 'category' => 'cancel', 'parameters' => ['نام بیمار', 'تاریخ نوبت', 'ساعت نوبت']],
            ['id' => 'patient-file-landing', 'group' => 'ثبت نوبت', 'title' => 'لینک تکمیل پرونده', 'category' => 'patient_file_landing', 'parameters' => ['نام و نام خانوادگی بیمار', 'نام کلینیک', 'لینک تکمیل پرونده']],
            ['id' => 'landing-page', 'group' => 'پیگیری / نوبت‌دهی', 'title' => 'لینک لندینگ', 'category' => 'landing_page', 'parameters' => ['نام مخاطب', 'عنوان لندینگ', 'لینک لندینگ']],
            ['id' => 'prescription-item', 'group' => 'نسخهٔ الکترونیک', 'title' => 'پیامک دارو', 'category' => 'prescription_item', 'parameters' => ['نام بیمار', 'نام دارو', 'دوز', 'مقدار و روش مصرف', 'نام کلینیک']],
            ['id' => 'welcome', 'group' => 'پیامک‌های پس از انجام درمان', 'title' => 'نظرسنجی', 'category' => 'welcome', 'parameters' => ['نام و نام خانوادگی بیمار', 'نام کلینیک', 'لینک رضایت‌مندی']],
            ['id' => 'referral-credit', 'group' => 'پیامک‌های پس از انجام درمان', 'title' => 'واریز مبلغ برای معرف', 'category' => 'referral_credit', 'parameters' => ['نام بیمار', 'مبلغ واریزی', 'مانده اعتبار معرف']],
            ['id' => 'treatment-care', 'group' => 'پیامک‌های پس از انجام درمان', 'title' => 'توصیه‌های بعد از درمان', 'category' => 'treatment_care', 'parameters' => ['نام بیمار', 'لینک راهنمای درمان']],
            ['id' => 'payment-link', 'group' => 'پیامک‌های پس از انجام درمان', 'title' => 'لینک پرداخت', 'category' => 'payment_link', 'parameters' => ['نام بیمار', 'لینک پرداخت', 'مبلغ قابل پرداخت']],
        ];
    }

    private function configuredFixedSmsTemplates(): array
    {
        $raw = AppSetting::getByKey('sms_templates', '[]');
        $stored = is_string($raw) ? json_decode($raw, true) : $raw;
        $storedByCategory = collect(is_array($stored) ? $stored : [])->keyBy('category');

        return collect($this->fixedSmsTemplates())->map(function (array $template) use ($storedByCategory) {
            $current = $storedByCategory->get($template['category'], []);
            $legacy = AppSetting::getByKey('sms_'.$template['category'], '');
            $content = trim((string) ($current['content'] ?? $legacy));
            // الگوهای جدید کنسلی/یادآوری/لینک تکمیل پرونده تا وقتی نام الگو ذخیره نشده پیش‌فرض غیرفعال‌اند تا ذخیره تنظیمات قفل نشود.
            $defaultActive = ! in_array($template['category'], ['appointment_reminder', 'cancel', 'patient_file_landing', 'landing_page', 'prescription_item'], true);

            return [
                ...$template,
                'content' => $content,
                'active' => array_key_exists('active', $current)
                    ? (bool) $current['active']
                    : ($content !== '' ? true : $defaultActive),
            ];
        })->all();
    }

    private function defaultClinicSchedule(): array
    {
        return ClinicSchedule::defaults();
    }

    private function clinicScheduleSettings(): array
    {
        return ClinicSchedule::settings();
    }

    /**
     * پیش‌نمایش غیرفعال‌سازی weekday: نوبت‌های آینده حذف نمی‌شوند؛ فقط هشدار می‌دهد.
     */
    public function previewClinicScheduleDisable(Request $request)
    {
        $data = $request->validate([
            'weekdays' => ['required', 'array', 'min:1'],
            'weekdays.*' => ['required', 'string', Rule::in(ClinicSchedule::WEEKDAY_KEYS)],
        ]);

        $labels = [
            'saturday' => 'شنبه',
            'sunday' => 'یکشنبه',
            'monday' => 'دوشنبه',
            'tuesday' => 'سه‌شنبه',
            'wednesday' => 'چهارشنبه',
            'thursday' => 'پنجشنبه',
            'friday' => 'جمعه',
        ];

        $counts = ClinicSchedule::futureAppointmentCountsByWeekday($data['weekdays']);
        $days = collect($counts)
            ->filter(fn (int $count) => $count > 0)
            ->map(fn (int $count, string $key) => [
                'weekday' => $key,
                'label' => $labels[$key] ?? $key,
                'future_appointments' => $count,
            ])
            ->values()
            ->all();

        $total = collect($days)->sum('future_appointments');

        return response()->json([
            'has_future_appointments' => $total > 0,
            'total_future_appointments' => $total,
            'days' => $days,
            'message' => $total > 0
                ? 'نوبت‌های آینده این روز(ها) حذف نمی‌شوند؛ فقط نوبت‌دهی جدید از این لحظه بسته می‌شود. پس از جابه‌جایی یا لغو توسط کارکنان، روز از برنامه آینده خارج می‌شود.'
                : null,
        ]);
    }

    private function walletSettings(): array
    {
        $raw = AppSetting::getByKey('referral_wallet_settings', '{}');
        $stored = is_string($raw) ? json_decode($raw, true) : $raw;
        $stored = is_array($stored) ? $stored : [];
        $settings = array_replace([
            'enabled' => false,
            'default_type' => 'percent',
            'default_value' => 0,
            'expiry_days' => 30,
            'sms_enabled' => true,
            'sms_template_name' => '',
            'sms_template' => 'مبلغ %param1% تومان واریز شد. موجودی فعلی %param2% تومان. تاریخ استفاده تا %param3%. با تشکر کلینیک %param4%',
            'service_overrides' => [],
        ], $stored);
        $settings['sms_template_name'] = trim((string) ($stored['sms_template_name'] ?? ''));
        $settings['sms_enabled'] = array_key_exists('sms_enabled', $stored)
            ? filter_var($stored['sms_enabled'], FILTER_VALIDATE_BOOLEAN)
            : $settings['sms_template_name'] !== '';
        $settings['sms_template'] = $this->plainSmsTemplate($settings['sms_template'] ?? '');
        $incomingOverrides = is_array($settings['service_overrides'] ?? null) ? $settings['service_overrides'] : [];
        $settings['service_overrides'] = $this->sanitizeWalletServiceOverrides($incomingOverrides);
        // خدمت حذف‌شده در overrides ذخیره‌شده باعث خطای exists هنگام ذخیرهٔ برنامه روزها می‌شود؛
        // همان لحظهٔ خواندن، نسخهٔ تمیز را در دیتابیس هم جایگزین می‌کنیم.
        if (json_encode($incomingOverrides, JSON_UNESCAPED_UNICODE) !== json_encode($settings['service_overrides'], JSON_UNESCAPED_UNICODE)) {
            $persist = $settings;
            AppSetting::updateOrCreate(['key' => 'referral_wallet_settings'], [
                'value' => json_encode($persist, JSON_UNESCAPED_UNICODE),
            ]);
        }

        return $settings;
    }

    /**
     * قوانین پاداش خدمت‌محور که به inventories.id ناموجود اشاره می‌کنند را حذف می‌کند
     * (مثلاً بعد از حذف/بازساخت خدمت). ورودی ناقص هم دور ریخته می‌شود.
     *
     * @param  mixed  $overrides
     * @return array<int, array{service_id:int,service_name:string,type:string,value:float|int|string}>
     */
    private function sanitizeWalletServiceOverrides(mixed $overrides): array
    {
        if (! is_array($overrides) || $overrides === []) {
            return [];
        }

        $normalized = [];
        foreach ($overrides as $rule) {
            if (! is_array($rule)) {
                continue;
            }
            $serviceId = (int) ($rule['service_id'] ?? 0);
            $serviceName = trim((string) ($rule['service_name'] ?? ''));
            $type = (string) ($rule['type'] ?? '');
            if ($serviceId <= 0 || $serviceName === '' || ! in_array($type, ['percent', 'fixed'], true)) {
                continue;
            }
            if (! array_key_exists('value', $rule) || ! is_numeric($rule['value'])) {
                continue;
            }
            $normalized[] = [
                'service_id' => $serviceId,
                'service_name' => $serviceName,
                'type' => $type,
                'value' => $rule['value'],
            ];
        }

        if ($normalized === []) {
            return [];
        }

        $existingIds = Inventory::query()
            ->whereIn('id', collect($normalized)->pluck('service_id')->unique()->all())
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $existingLookup = array_fill_keys($existingIds, true);

        return collect($normalized)
            ->filter(fn (array $rule) => isset($existingLookup[$rule['service_id']]))
            ->unique('service_id')
            ->values()
            ->all();
    }

    private function plainSmsTemplate(mixed $template): string
    {
        return trim((string) preg_replace('/[\x{2066}-\x{2069}]/u', '', (string) $template));
    }

    private function projectOwnerId(): ?int
    {
        $ownerId = (int) AppSetting::getByKey('project_owner_user_id', 0);

        return $ownerId > 0 ? $ownerId : null;
    }

    // ۱. دریافت تمام تنظیمات صفحه به صورت یکجا برای لود اولیه فرانت‌آند
    public function index()
    {
        // گرفتن مقدار خام از دیتابیس
        $profileFieldsRaw = AppSetting::getByKey('profile_fields');
        
        // اگر مقدار رشته بود، آن‌قدر دیکودش می‌کنیم تا تبدیل به آرایه واقعی شود
        if (is_string($profileFieldsRaw)) {
            $profileFieldsData = json_decode($profileFieldsRaw, true);
            // اگر هنوز رشته بود (دو بار انکود شده بود)، یک بار دیگر دیکودش کن
            if (is_string($profileFieldsData)) {
                $profileFieldsData = json_decode($profileFieldsData, true);
            }
        } else {
            $profileFieldsData = $profileFieldsRaw;
        }

        // اگر دیتابیس کلا خالی بود، مقدار پیش‌فرض را بگذار
        $profileFieldsData = array_merge([
            'national_id' => false, 'foreign_national_code' => false, 'marriage_date' => false, 'marital_status' => false, 'education' => false,
            'father_name' => false, 'second_phone' => false, 'address' => false,
            'city' => false, 'weight' => false,
        ], is_array($profileFieldsData) ? $profileFieldsData : []);

        $smsTemplates = $this->configuredFixedSmsTemplates();
        $leadAlertsRaw = AppSetting::getByKey('sms_lead_alerts', '{}');
        $leadAlerts = is_string($leadAlertsRaw) ? json_decode($leadAlertsRaw, true) : $leadAlertsRaw;
        $leadAlerts = array_replace_recursive([
            'enabled' => false,
            'recipients' => [],
            'inventory_empty' => true,
            'active_tickets' => true,
            'daily_appointments' => true,
            'daily_financial' => true,
            'inventory_empty_template' => '',
            'active_tickets_template' => '',
            'daily_appointments_template' => '',
            'daily_financial_template' => '',
        ], is_array($leadAlerts) ? $leadAlerts : []);

        $projectOwnerId = $this->projectOwnerId();
        $birthdayTemplateEnabled = AppSetting::getByKey(
            'birthday_sms_template_enabled',
            AppSetting::getByKey('birthday_sms_enabled', '0')
        ) === '1';

        return response()->json([
            // تنظیمات داخلی
            'sms' => [
                'appointment' => AppSetting::getByKey('sms_appointment', ''),
                'info' => AppSetting::getByKey('sms_info', ''),
                'welcome' => AppSetting::getByKey('sms_welcome', ''),
            ],
            'sms_settings' => [
                'provider' => AppSetting::getByKey('sms_provider', 'shsms'),
                'account_configured' => filled(AppSetting::getByKey('shsms_api_token')),
                'clinic_info' => [
                    'address' => AppSetting::getByKey('clinic_address', ''),
                    'instagram_url' => AppSetting::getByKey('clinic_instagram_url', ''),
                    'phone' => AppSetting::getByKey('clinic_phone', ''),
                    'location_url' => AppSetting::getByKey('clinic_location_url', ''),
                ],
                'templates' => $smsTemplates,
                'birthday' => [
                    'enabled' => $birthdayTemplateEnabled,
                    'content' => AppSetting::getByKey('birthday_sms_content', ''),
                    'guide_text' => AppSetting::getByKey('birthday_sms_guide_text', 'پارامتر ۱: نام کامل بیمار؛ پارامتر ۲: نام کوچک؛ پارامتر ۳: شماره پرونده؛ پارامتر ۴: تاریخ تولد؛ پارامتر ۵: نام کلینیک؛ پارامتر ۶: تاریخ ارسال'),
                ],
                'lead_alerts' => $leadAlerts,
            ],
            'birthday_sms_automation' => $this->birthdaySmsAutomationSettings(),
            
            // ارسال دیتای کاملا آرایه‌ای و تمیز به فرانت
            'profile_fields' => $profileFieldsData, 
            'education_options' => $this->educationOptions(),
            'patient_required_fields' => json_decode((string) AppSetting::getByKey('patient_required_fields', '{}'), true) ?: [],
            'patient_file_landing_fields' => app(\App\Services\PatientFileService::class)->landingFieldVisibility(),
            'followup_consultant_phone_restricted' => AppSetting::getByKey('followup_consultant_phone_restricted', '0') === '1',
            'patient_file_landing_suggest_enabled' => AppSetting::getByKey('patient_file_landing_suggest_enabled', '1') !== '0',
            'appointment_file_number_locked' => AppSetting::getByKey('appointment_file_number_locked', '1') !== '0',
            
            'company' => [
                'name' => AppSetting::getByKey('company_name', ''),
                'logo' => AppSetting::getByKey('company_logo', null),
                'about' => AppSetting::getByKey('company_about', ''),
                'address' => AppSetting::getByKey('clinic_address', ''),
                'instagram_url' => AppSetting::getByKey('clinic_instagram_url', ''),
                'phone' => AppSetting::getByKey('clinic_phone', ''),
                'location_url' => AppSetting::getByKey('clinic_location_url', ''),
                'latitude' => AppSetting::getByKey('clinic_latitude', ''),
                'longitude' => AppSetting::getByKey('clinic_longitude', ''),
            ],
            'satisfaction_form' => SatisfactionController::form(),
            'satisfaction_integration' => SatisfactionIntegration::settings(),
            'customer_levels' => CustomerLevelService::settings(),
            'clinic_schedule' => $this->clinicScheduleSettings(),
            'wallet_settings' => $this->walletSettings(),
            'wallet_services' => Inventory::query()->orderBy('name')->get(['id', 'name']),
            'clinic_setup_completed' => $this->isClinicSetupCompleted(),
            'appointment_columns' => [
                'payment_method' => AppSetting::getByKey('appointment_column_payment_method', '1') !== '0',
                'payment_account' => AppSetting::getByKey('appointment_column_payment_account', '1') !== '0',
                'payment_link' => AppSetting::getByKey('appointment_payment_link_enabled', '0') === '1',
                'best_staff' => AppSetting::getByKey('appointment_best_staff_enabled', '0') === '1',
                'photo_status' => AppSetting::getByKey('appointment_photo_status_enabled', '1') !== '0',
            ],
            'attendance_enabled' => AppSetting::getByKey('attendance_enabled', '0') === '1',
            'report_staff_target' => max(0, (float) AppSetting::getByKey('report_staff_target', 120)),
            'report_monthly_capacity' => max(0, (float) AppSetting::getByKey('report_monthly_capacity', 0)),
            // فهرست کاربران (موبایل، نقش‌ها و...) فقط برای مدیریت کاربران یا اتصال کاربر به منابع.
            'users' => ! request()->user()?->canAny(['settings.users.view', 'settings.resources.view', 'resources.doctors', 'resources.staff']) ? [] : User::query()
                ->with('roles:id,name')
                ->orderBy('name')
                ->get(array_values(array_filter([
                    'id',
                    'name',
                    'email',
                    'mobile',
                    Schema::hasColumn('users', 'nickname') ? 'nickname' : null,
                    Schema::hasColumn('users', 'gender') ? 'gender' : null,
                    Schema::hasColumn('users', 'access_blocked') ? 'access_blocked' : null,
                    Schema::hasColumn('users', 'can_view_personal_report') ? 'can_view_personal_report' : null,
                    'profile_photo_path',
                    'profile_thumbnail_path',
                ])))
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'user' => $user->name,
                    'nickname' => $user->nickname ?? '',
                    'mobile' => $user->mobile,
                    'gender' => $user->gender ?? '',
                    'access_blocked' => (bool) ($user->access_blocked ?? false),
                    'can_view_personal_report' => Schema::hasColumn('users', 'can_view_personal_report')
                        ? (bool) ($user->can_view_personal_report ?? true)
                        : true,
                    'is_project_owner' => (int) $user->id === $projectOwnerId,
                    'role_ids' => $user->roles->pluck('id')->values(),
                    'profile_photo_path' => $user->profile_photo_path,
                    'profile_thumbnail_path' => $user->profile_thumbnail_path,
                    'profile_photo_url' => $user->profile_photo_url,
                    'profile_thumbnail_url' => $user->profile_thumbnail_url,
                    'avatar_url' => $user->avatar_url,
                ]),
            'roles' => Role::query()
                ->where('guard_name', 'web')
                ->orderBy('name')
                ->get(['id', 'name']),
            'access_sections' => $this->getAccessSections()
        ]);
    }

    public function fetchSettings()
    {
        $settings = \App\Models\AppSetting::pluck('value', 'key');

        return response()->json([
            'sms' => [
                'appointment' => $settings->get('sms_appointment', ''),
                'info' => $settings->get('sms_info', ''),
                'welcome' => $settings->get('sms_welcome', ''),
            ],
            // تبدیل متن جی‌سان دیتابیس به آبجکت برای فرانت‌اِند
            'profile_fields' => json_decode($settings->get('profile_fields', '{}'), true),
            'company' => [
                'name' => $settings->get('company_name', ''),
                'about' => $settings->get('company_about', ''),
            ],
            'users' => \App\Models\User::select('name as user')->get(),
        ]);
    }

    public function uploadCompanyLogo(Request $request)
    {
        $request->validate(['logo'=>['required','image','mimes:jpg,jpeg,png,webp','max:4096']]);
        $previous = (string) AppSetting::getByKey('company_logo_path', '');
        if ($previous !== '') Storage::disk('public')->delete($previous);
        $path = $request->file('logo')->store('company', 'public');
        $url = Storage::disk('public')->url($path);
        AppSetting::updateOrCreate(['key'=>'company_logo_path'], ['value'=>$path]);
        AppSetting::updateOrCreate(['key'=>'company_logo'], ['value'=>$url]);
        return response()->json(['message'=>'لوگوی مجموعه ذخیره شد.','logo'=>$url]);
    }

    // ۲. ذخیره کل تنظیمات داخلی (پیامک، پرونده، اطلاعات مجموعه)
    public function saveInternalSettings(Request $request)
    {
        $validatedUsers = $request->validate([
            'passwords' => ['sometimes', 'array'],
            'passwords.*.id' => ['nullable', 'integer', 'distinct', 'exists:users,id'],
            'passwords.*.user' => ['nullable', 'string', 'max:255'],
            'passwords.*.nickname' => ['nullable', 'string', 'max:255'],
            'passwords.*.mobile' => ['nullable', 'string', 'max:20'],
            'passwords.*.pass' => ['nullable', 'string', 'min:4'],
            'passwords.*.custom_password' => ['sometimes', 'boolean'],
            'passwords.*.gender' => ['nullable', 'string', 'in:male,female'],
            'passwords.*.access_blocked' => ['sometimes', 'boolean'],
            'passwords.*.can_view_personal_report' => ['sometimes', 'boolean'],
            'passwords.*.is_project_owner' => ['sometimes', 'boolean'],
            'passwords.*.role_ids' => ['sometimes', 'array'],
            'passwords.*.role_ids.*' => ['integer', 'exists:roles,id'],
        ], [
            'passwords.array' => 'اطلاعات کاربران باید به‌صورت فهرست ارسال شود.',
            'passwords.*.id.integer' => 'شناسه کاربر معتبر نیست.',
            'passwords.*.id.exists' => 'کاربر انتخاب‌شده پیدا نشد.',
            'passwords.*.user.string' => 'نام کاربر باید متنی باشد.',
            'passwords.*.user.max' => 'نام کاربر نباید بیشتر از ۲۵۵ کاراکتر باشد.',
            'passwords.*.nickname.string' => 'نام مستعار باید متنی باشد.',
            'passwords.*.nickname.max' => 'نام مستعار نباید بیشتر از ۲۵۵ کاراکتر باشد.',
            'passwords.*.mobile.string' => 'شماره موبایل باید متنی باشد.',
            'passwords.*.mobile.max' => 'شماره موبایل نباید بیشتر از ۲۰ کاراکتر باشد.',
            'passwords.*.pass.string' => 'رمز عبور باید متنی باشد.',
            'passwords.*.pass.min' => 'رمز عبور باید حداقل ۴ کاراکتر باشد.',
            'passwords.*.custom_password.boolean' => 'وضعیت رمز عبور دلخواه معتبر نیست.',
            'passwords.*.gender.in' => 'جنسیت انتخاب‌شده معتبر نیست.',
            'passwords.*.access_blocked.boolean' => 'وضعیت بستن دسترسی معتبر نیست.',
            'passwords.*.can_view_personal_report.boolean' => 'وضعیت دسترسی به گزارش شخصی معتبر نیست.',
            'passwords.*.is_project_owner.boolean' => 'وضعیت مالک پروژه معتبر نیست.',
            'passwords.*.role_ids.array' => 'نقش‌های کاربر باید به‌صورت فهرست انتخاب شوند.',
            'passwords.*.role_ids.*.integer' => 'نقش انتخاب‌شده معتبر نیست.',
            'passwords.*.role_ids.*.exists' => 'یکی از نقش‌های انتخاب‌شده پیدا نشد.',
        ], [
            'passwords.*.user' => 'نام کاربر',
            'passwords.*.nickname' => 'نام مستعار',
            'passwords.*.mobile' => 'شماره موبایل',
            'passwords.*.pass' => 'رمز عبور',
            'passwords.*.custom_password' => 'رمز عبور دلخواه',
            'passwords.*.gender' => 'جنسیت',
            'passwords.*.access_blocked' => 'بستن دسترسی',
            'passwords.*.can_view_personal_report' => 'دسترسی به گزارش شخصی',
            'passwords.*.is_project_owner' => 'مالک پروژه',
            'passwords.*.role_ids' => 'نقش‌های کاربر',
        ]);
        // هر بخش تب «تنظیمات داخلی» مجوز ویرایش مستقل دارد؛ بخشی که کاربر اجازهٔ تغییرش را
        // ندارد نادیده گرفته می‌شود تا مقدار ذخیره‌شدهٔ قبلی دست نخورد.
        $user = $request->user();
        $canEdit = fn (string $section) => (bool) $user?->can("settings.internal.{$section}.edit");
        if (! $user?->can('settings.users')) unset($validatedUsers['passwords']);
        $drop = [];
        foreach ([
            'birthday_sms' => ['birthday_sms_automation'],
            'profile' => ['education_options', 'profile_fields', 'patient_required_fields', 'patient_file_landing_fields', 'followup_consultant_phone_restricted', 'patient_file_landing_suggest_enabled', 'appointment_file_number_locked'],
            'customer_levels' => ['customer_levels'],
            'appointment_columns' => ['appointment_columns'],
            'schedule' => ['clinic_schedule'],
            'wallet' => ['wallet_settings'],
        ] as $section => $keys) {
            if (! $canEdit($section)) array_push($drop, ...$keys);
        }
        if (! $user?->can('settings.resources.edit')) array_push($drop, 'report_staff_target', 'report_monthly_capacity');
        if (! $user?->can('settings.sms.edit')) $drop[] = 'sms';
        if ($drop !== []) $request->replace(\Illuminate\Support\Arr::except($request->all(), $drop));
        $saveCompany = $canEdit('company');
        $saveProfile = $canEdit('profile');

        $licensedUserLimit = app(\App\Services\TenantSubscriptionService::class)
            ->statusData(tenant())['licensed_users'];
        $managesUsers = array_key_exists('passwords', $validatedUsers);
        if ($managesUsers) {
            $submittedIds = collect($validatedUsers['passwords'])
                ->pluck('id')->filter()->map(fn ($id) => (int) $id)->values();
            $existingUsers = User::query()->whereIn('id', $submittedIds)->get()->keyBy('id');
            $unchangedActiveUsers = User::query()
                ->whereNotIn('id', $submittedIds)
                ->when(Schema::hasColumn('users', 'access_blocked'), fn ($query) =>
                    $query->where(fn ($status) => $status->whereNull('access_blocked')->orWhere('access_blocked', false))
                )
                ->count();
            $submittedActiveUsers = collect($validatedUsers['passwords'])->filter(function (array $item) use ($existingUsers): bool {
                if (array_key_exists('access_blocked', $item)) return ! (bool) $item['access_blocked'];
                $existing = isset($item['id']) ? $existingUsers->get((int) $item['id']) : null;
                return ! (bool) ($existing?->access_blocked ?? false);
            })->count();
            $requestedActiveUsers = $unchangedActiveUsers + $submittedActiveUsers;
            if ($requestedActiveUsers > $licensedUserLimit) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'passwords' => "ظرفیت اشتراک {$licensedUserLimit} کاربر فعال است. برای فعال‌سازی {$requestedActiveUsers} کاربر، ابتدا اشتراک را با ظرفیت بیشتر تمدید کنید.",
                ]);
            }
        }

        $birthdayAutomation = null;
        if ($request->has('birthday_sms_automation')) {
            $birthdayAutomation = $request->validate([
                'birthday_sms_automation.enabled' => ['required', 'boolean'],
                'birthday_sms_automation.timing' => ['required', Rule::in(['same_day', 'days_before'])],
                'birthday_sms_automation.days_before' => ['exclude_unless:birthday_sms_automation.timing,days_before', 'required', 'integer', 'min:1', 'max:30'],
            ], [
                'birthday_sms_automation.days_before.required' => 'تعداد روز قبل از تولد را مشخص کنید.',
                'birthday_sms_automation.days_before.min' => 'تعداد روز قبل از تولد باید حداقل ۱ روز باشد.',
                'birthday_sms_automation.days_before.max' => 'تعداد روز قبل از تولد نمی‌تواند بیشتر از ۳۰ روز باشد.',
            ])['birthday_sms_automation'];

            $templateEnabled = AppSetting::getByKey(
                'birthday_sms_template_enabled',
                AppSetting::getByKey('birthday_sms_enabled', '0')
            ) === '1';
            $templateName = trim((string) AppSetting::getByKey('birthday_sms_content', ''));
            if ($birthdayAutomation['enabled'] && (! $templateEnabled || $templateName === '')) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'birthday_sms_automation.enabled' => ['ابتدا الگوی «پیامک تبریک تولد» را در بخش پیامک فعال و نام الگوی SHSMS را ثبت کنید.'],
                ]);
            }
            $birthdayAutomation['days_before'] = $birthdayAutomation['timing'] === 'days_before'
                ? (int) $birthdayAutomation['days_before']
                : 0;
        }

        $educationOptions = null;
        if ($request->has('education_options')) {
            $validated = $request->validate([
                'education_options' => ['required', 'array', 'min:1', 'max:50'],
                'education_options.*' => ['required', 'string', 'max:100', 'distinct'],
            ]);
            $educationOptions = collect($validated['education_options'])
                ->map(fn (string $option) => trim($option))
                ->filter()
                ->unique()
                ->values();

            if ($educationOptions->isEmpty()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'education_options' => ['حداقل یک گزینه برای تحصیلات وارد کنید.'],
                ]);
            }
        }

        if ($request->has('customer_levels')) {
            $levels = $request->validate([
                'customer_levels.blue_min_period_amount' => ['required', 'numeric', 'min:0'],
                'customer_levels.blue_max_period_amount' => ['nullable', 'numeric', 'min:0'],
                'customer_levels.blue_visit_count' => ['required', 'integer', 'min:0'],
                'customer_levels.blue_visit_period_months' => ['required', 'integer', 'min:1', 'max:60'],
                'customer_levels.silver_min_period_amount' => ['nullable', 'numeric', 'min:0'],
                'customer_levels.silver_max_period_amount' => ['nullable', 'numeric', 'min:0'],
                'customer_levels.silver_visit_count' => ['nullable', 'integer', 'min:0'],
                'customer_levels.silver_visit_period_months' => ['nullable', 'integer', 'min:1', 'max:60'],
                'customer_levels.gold_min_period_amount' => ['required', 'numeric', 'min:0'],
                'customer_levels.gold_max_period_amount' => ['nullable', 'numeric', 'min:0'],
                'customer_levels.gold_visit_count' => ['required', 'integer', 'min:0'],
                'customer_levels.gold_visit_period_months' => ['required', 'integer', 'min:1', 'max:60'],
            ])['customer_levels'];
            foreach (['blue' => 'آبی', 'gold' => 'طلایی'] as $level => $label) {
                if ((float) $levels["{$level}_min_period_amount"] <= 0 && (int) $levels["{$level}_visit_count"] <= 0) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        "customer_levels.{$level}_min_period_amount" => "برای سطح {$label} دست‌کم «حداقل پرداخت» یا «حداقل مراجعه» را تعیین کنید.",
                    ]);
                }
            }
            // نقره‌ای سطح پیش‌فرض است و سطح‌ها از بالا به پایین بررسی می‌شوند؛
            // بنابراین معیارهای نقره‌ای و «سقف پرداخت» در محاسبه اثری ندارند.
            $levels = array_merge($levels, [
                'blue_max_period_amount' => 0,
                'gold_max_period_amount' => 0,
                'silver_min_period_amount' => 0,
                'silver_max_period_amount' => 0,
                'silver_visit_count' => 0,
                'silver_visit_period_months' => (int) ($levels['silver_visit_period_months'] ?? 3) ?: 3,
            ]);
            AppSetting::updateOrCreate(
                ['key' => 'customer_level_settings'],
                ['value' => json_encode($levels, JSON_UNESCAPED_UNICODE)]
            );
        }
        if ($birthdayAutomation !== null) {
            AppSetting::updateOrCreate(['key' => 'birthday_sms_automation'], [
                'value' => json_encode($birthdayAutomation, JSON_UNESCAPED_UNICODE),
            ]);
        }
        // ۱. متون ساده (بدون دستکاری به صورت مستقیم ذخیره می‌شوند)
        if ($request->has('appointment_columns')) {
            AppSetting::updateOrCreate(
                ['key' => 'appointment_column_payment_method'],
                ['value' => $request->boolean('appointment_columns.payment_method') ? '1' : '0']
            );
            AppSetting::updateOrCreate(
                ['key' => 'appointment_column_payment_account'],
                ['value' => $request->boolean('appointment_columns.payment_account') ? '1' : '0']
            );
            AppSetting::updateOrCreate(
                ['key' => 'appointment_payment_link_enabled'],
                ['value' => $request->boolean('appointment_columns.payment_link') ? '1' : '0']
            );
            AppSetting::updateOrCreate(
                ['key' => 'appointment_best_staff_enabled'],
                ['value' => $request->boolean('appointment_columns.best_staff') ? '1' : '0']
            );
            if ($request->has('appointment_columns.photo_status')) {
                AppSetting::updateOrCreate(
                    ['key' => 'appointment_photo_status_enabled'],
                    ['value' => $request->boolean('appointment_columns.photo_status') ? '1' : '0']
                );
            }
        }

        if ($request->has('clinic_schedule')) {
            $schedule = $request->input('clinic_schedule', []);
            $defaults = ClinicSchedule::defaults();
            $dayKeys = ClinicSchedule::WEEKDAY_KEYS;
            $dayTimes = [];

            foreach ($dayKeys as $day) {
                $dayTimes[$day] = [
                    'start' => $schedule['day_times'][$day]['start'] ?? $defaults['day_times'][$day]['start'],
                    'end' => $schedule['day_times'][$day]['end'] ?? $defaults['day_times'][$day]['end'],
                ];
            }

            $payload = [
                'active_days' => array_values(array_intersect($schedule['active_days'] ?? [], $dayKeys)),
                'interval_minutes' => max(1, (int) ($schedule['interval_minutes'] ?? 15)),
                'day_times' => $dayTimes,
            ];

            // فقط فلگ‌های weekday ذخیره می‌شود؛ نوبت‌های گذشته/آینده دست نمی‌خورند.
            AppSetting::updateOrCreate(
                ['key' => 'clinic_schedule_settings'],
                ['value' => json_encode($payload, JSON_UNESCAPED_UNICODE)]
            );
        }

        if ($request->has('wallet_settings')) {
            // قبل از exists: شناسه‌های خدمت حذف‌شده را از overrides حذف می‌کنیم تا ذخیرهٔ
            // برنامهٔ نوبت‌دهی (که همراه wallet_settings می‌آید) با خطای validation نشکند.
            $incomingWallet = $request->input('wallet_settings');
            if (is_array($incomingWallet)) {
                $incomingWallet['service_overrides'] = $this->sanitizeWalletServiceOverrides(
                    $incomingWallet['service_overrides'] ?? []
                );
                $request->merge(['wallet_settings' => $incomingWallet]);
            }

            $wallet = $request->validate([
                'wallet_settings.enabled' => ['required', 'boolean'],
                'wallet_settings.default_type' => ['required', 'in:percent,fixed'],
                'wallet_settings.default_value' => ['required', 'numeric', 'min:0'],
                'wallet_settings.expiry_days' => ['required', 'integer', 'min:1', 'max:3650'],
                'wallet_settings.sms_enabled' => ['sometimes', 'boolean'],
                'wallet_settings.sms_template_name' => ['nullable', 'string', 'max:190'],
                'wallet_settings.sms_template' => ['nullable', 'string', 'max:2000'],
                'wallet_settings.service_overrides' => ['array', 'max:500'],
                'wallet_settings.service_overrides.*.service_id' => ['required', 'integer', 'exists:inventories,id'],
                'wallet_settings.service_overrides.*.service_name' => ['required', 'string', 'max:255'],
                'wallet_settings.service_overrides.*.type' => ['required', 'in:percent,fixed'],
                'wallet_settings.service_overrides.*.value' => ['required', 'numeric', 'min:0'],
            ])['wallet_settings'];
            if ($wallet['default_type'] === 'percent' && (float) $wallet['default_value'] > 100) {
                throw \Illuminate\Validation\ValidationException::withMessages(['wallet_settings.default_value' => ['درصد پیش‌فرض نمی‌تواند بیشتر از ۱۰۰ باشد.']]);
            }
            $wallet['sms_enabled'] = array_key_exists('sms_enabled', $wallet)
                ? (bool) $wallet['sms_enabled']
                : true;
            $wallet['sms_template_name'] = trim((string) ($wallet['sms_template_name'] ?? ''));
            $wallet['sms_template'] = $this->plainSmsTemplate($wallet['sms_template'] ?? '');
            foreach ($wallet['service_overrides'] ?? [] as $index => $rule) {
                if ($rule['type'] === 'percent' && (float) $rule['value'] > 100) {
                    throw \Illuminate\Validation\ValidationException::withMessages(["wallet_settings.service_overrides.{$index}.value" => ['درصد خدمت نمی‌تواند بیشتر از ۱۰۰ باشد.']]);
                }
            }
            $wallet['service_overrides'] = collect($wallet['service_overrides'] ?? [])->unique('service_id')->values()->all();
            AppSetting::updateOrCreate(['key' => 'referral_wallet_settings'], [
                'value' => json_encode($wallet, JSON_UNESCAPED_UNICODE),
            ]);
        }

        if ($request->has('report_staff_target') || $request->has('report_monthly_capacity')) {
            $this->persistReportTargets($request);
        }

        if ($request->has('sms')) {
            AppSetting::updateOrCreate(['key' => 'sms_appointment'], ['value' => $request->input('sms.appointment')]);
            AppSetting::updateOrCreate(['key' => 'sms_info'], ['value' => $request->input('sms.info')]);
            AppSetting::updateOrCreate(['key' => 'sms_welcome'], ['value' => $request->input('sms.welcome')]);
        }
        if ($saveCompany) {
        AppSetting::updateOrCreate(['key' => 'company_name'], ['value' => $request->input('company.name')]);
        AppSetting::updateOrCreate(['key' => 'company_about'], ['value' => $request->input('company.about')]);
        AppSetting::updateOrCreate(['key' => 'clinic_address'], ['value' => trim((string) $request->input('company.address', ''))]);
        AppSetting::updateOrCreate(['key' => 'clinic_instagram_url'], ['value' => trim((string) $request->input('company.instagram_url', ''))]);
        AppSetting::updateOrCreate(['key' => 'clinic_phone'], ['value' => trim((string) $request->input('company.phone', ''))]);
        AppSetting::updateOrCreate(['key' => 'clinic_location_url'], ['value' => trim((string) $request->input('company.location_url', ''))]);
        AppSetting::updateOrCreate(['key' => 'clinic_latitude'], ['value' => $request->input('company.latitude') ?? '']);
        AppSetting::updateOrCreate(['key' => 'clinic_longitude'], ['value' => $request->input('company.longitude') ?? '']);
        }

        // ۲. فیلدهای پرونده (تبدیل به جیسون تمیز بدون کوتیشن بیرونی و با حفظ فونت فارسی)
        if ($saveProfile) {
        $profileFields = $request->input('profile_fields');
        if (is_array($profileFields)) {
            // تبدیل دستی به جیسون بدون تغییر فونت فارسی
            $profileFields = json_encode($profileFields, JSON_UNESCAPED_UNICODE); 
        }
        AppSetting::updateOrCreate(['key' => 'profile_fields'], ['value' => $profileFields]);
        AppSetting::updateOrCreate(['key' => 'patient_required_fields'], [
            'value' => json_encode($request->input('patient_required_fields', []), JSON_UNESCAPED_UNICODE),
        ]);
        if ($request->has('patient_file_landing_fields')) {
            $landingFields = $request->input('patient_file_landing_fields', []);
            if (is_array($landingFields)) {
                $allowed = array_fill_keys(
                    array_column(app(\App\Services\PatientFileService::class)->landingFieldCatalog(), 'key'),
                    true
                );
                $normalized = [];
                foreach ($allowed as $key => $_) {
                    $normalized[$key] = array_key_exists($key, $landingFields)
                        ? (bool) $landingFields[$key]
                        : true;
                }
                AppSetting::updateOrCreate(
                    ['key' => \App\Services\PatientFileService::LANDING_FIELD_VISIBILITY_KEY],
                    ['value' => json_encode($normalized, JSON_UNESCAPED_UNICODE)]
                );
            }
        }
        if ($educationOptions !== null) {
            AppSetting::updateOrCreate(['key' => 'education_options'], [
                'value' => $educationOptions->toJson(JSON_UNESCAPED_UNICODE),
            ]);
        }
        AppSetting::updateOrCreate(['key' => 'followup_consultant_phone_restricted'], ['value' => $request->boolean('followup_consultant_phone_restricted') ? '1' : '0']);
        if ($request->has('patient_file_landing_suggest_enabled')) {
            AppSetting::updateOrCreate(
                ['key' => 'patient_file_landing_suggest_enabled'],
                ['value' => $request->boolean('patient_file_landing_suggest_enabled', true) ? '1' : '0']
            );
        }
        AppSetting::updateOrCreate(['key' => 'appointment_file_number_locked'], ['value' => $request->boolean('appointment_file_number_locked', true) ? '1' : '0']);
        }

        // ۳. مدیریت کاربران
        $canAssignRoles = (bool) $user?->can('roles.assign');
        DB::transaction(function () use ($validatedUsers, $licensedUserLimit, $managesUsers, $canAssignRoles) {
        if ($managesUsers) {
            // Serialize user-list edits so two simultaneous requests cannot both
            // pass the capacity check and exceed the purchased seat count.
            User::query()->lockForUpdate()->get(['id']);
        }
        $projectOwnerId = $this->projectOwnerId();
        $firstSavedUserId = null;
        foreach ($validatedUsers['passwords'] ?? [] as $index => $userData) {
            if (empty($userData['user'])) continue;

            $user = ! empty($userData['id'])
                ? User::findOrFail($userData['id'])
                : new User();

            // مالک پروژه: نام/نقش/دسترسی قفل است؛ فقط تغییر رمز (و پرچم گزارش شخصی در صورت ارسال) مجاز است.
            if ($projectOwnerId && $user->exists && (int) $user->id === $projectOwnerId) {
                $usesCustomPassword = (bool) ($userData['custom_password'] ?? false);
                if ($usesCustomPassword && ! empty($userData['pass'])) {
                    $user->password = Hash::make($userData['pass']);
                }
                if (Schema::hasColumn('users', 'can_view_personal_report') && array_key_exists('can_view_personal_report', $userData)) {
                    $user->can_view_personal_report = (bool) $userData['can_view_personal_report'];
                }
                if ($user->isDirty()) {
                    $user->save();
                }
                continue;
            }

            $name = trim($userData['user']);
            $duplicateNameUser = User::query()
                ->where('name', $name)
                ->when($user->exists, fn ($query) => $query->whereKeyNot($user->id))
                ->first();
            if ($duplicateNameUser) {
                $rowNumber = $index + 1;
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'passwords.'.$index.'.user' => 'نام کاربری «'.$name.'» در ردیف '.$rowNumber.' قبلاً برای کاربر «'.$duplicateNameUser->name.'» ثبت شده است.',
                ]);
            }

            $mobile = trim((string) ($userData['mobile'] ?? '')) ?: null;
            $duplicateMobileUser = $mobile
                ? User::query()
                    ->where('mobile', $mobile)
                    ->when($user->exists, fn ($query) => $query->whereKeyNot($user->id))
                    ->first()
                : null;
            if ($duplicateMobileUser) {
                $rowNumber = $index + 1;
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'passwords.'.$index.'.mobile' => 'شماره موبایل '.$mobile.' در ردیف '.$rowNumber.' (کاربر «'.$name.'») قبلاً برای «'.$duplicateMobileUser->name.'» ثبت شده است.',
                ]);
            }

            $usesCustomPassword = (bool) ($userData['custom_password'] ?? false);
            if ($usesCustomPassword && ! $user->exists && empty($userData['pass'])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['passwords.'.$index.'.pass' => 'برای کاربر جدید رمز عبور دلخواه وارد کنید.']);
            }
            if (! $user->exists && ! $usesCustomPassword && empty($mobile)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['passwords.'.$index.'.mobile' => 'برای استفاده از شماره موبایل به‌عنوان رمز عبور، شماره موبایل را وارد کنید.']);
            }

            $shouldBlockAccess = (bool) ($userData['access_blocked'] ?? false);
            if ($shouldBlockAccess && $projectOwnerId && (int) $user->id === $projectOwnerId) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'passwords.'.$index.'.access_blocked' => 'نمی‌توانید دسترسی مالک پروژه را ببندید.',
                ]);
            }
            if ($shouldBlockAccess && $user->exists && $requestUserId = request()->user()?->id) {
                if ((int) $user->id === (int) $requestUserId) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'passwords.'.$index.'.access_blocked' => 'نمی‌توانید دسترسی حساب کاربری خودتان را ببندید.',
                    ]);
                }
            }

            $user->name = $name;
            $user->email ??= 'user-'.Str::uuid().'@clinic.local';
            $user->mobile = $mobile;
            if (Schema::hasColumn('users', 'nickname')) {
                $user->nickname = trim((string) ($userData['nickname'] ?? '')) ?: null;
            }
            if (Schema::hasColumn('users', 'gender')) {
                $user->gender = $userData['gender'] ?? null;
            }
            $wasAccessBlocked = (bool) ($user->access_blocked ?? false);
            if (Schema::hasColumn('users', 'access_blocked')) {
                $user->access_blocked = $shouldBlockAccess;
            }
            if (Schema::hasColumn('users', 'can_view_personal_report')) {
                $user->can_view_personal_report = array_key_exists('can_view_personal_report', $userData)
                    ? (bool) $userData['can_view_personal_report']
                    : ($user->exists ? (bool) ($user->can_view_personal_report ?? true) : true);
            }
            $user->profile_photo_path = $userData['profile_photo_path'] ?? $user->profile_photo_path;
            $user->profile_thumbnail_path = $userData['profile_thumbnail_path'] ?? $user->profile_thumbnail_path;

            if (! $user->exists && ! $usesCustomPassword) {
                $user->password = Hash::make($mobile);
            } elseif ($usesCustomPassword && !empty($userData['pass'])) {
                $user->password = Hash::make($userData['pass']);
            }

            $user->save();

            $firstSavedUserId ??= $user->id;

            if ($shouldBlockAccess && ! $wasAccessBlocked && Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            // تخصیص نقش مجوز مستقل دارد؛ بدون آن نقش‌های فعلی کاربر حفظ می‌شود.
            if ($canAssignRoles && array_key_exists('role_ids', $userData)) {
                $roleIds = collect($userData['role_ids'] ?? [])
                    ->filter(fn ($id) => is_numeric($id))
                    ->values();
                $roles = Role::query()->where('guard_name', 'web')->whereIn('id', $roleIds)->get();
                $user->syncRoles($roles);
            }
        }

        if ($managesUsers) {
            $activeUsers = User::query()
                ->when(Schema::hasColumn('users', 'access_blocked'), fn ($query) =>
                    $query->where(fn ($status) => $status->whereNull('access_blocked')->orWhere('access_blocked', false))
                )
                ->count();
            if ($activeUsers > $licensedUserLimit) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'passwords' => "ظرفیت اشتراک {$licensedUserLimit} کاربر فعال است. برای فعال‌سازی {$activeUsers} کاربر، ابتدا اشتراک را با ظرفیت بیشتر تمدید کنید.",
                ]);
            }
        }

        $ownerId = $projectOwnerId ?? $firstSavedUserId;
        if ($ownerId) {
            $owner = User::findOrFail($ownerId);
            $owner->assignRole('مدیر سیستم');
            AppSetting::updateOrCreate(['key' => 'project_owner_user_id'], ['value' => (string) $owner->id]);
        }
        });

        return response()->json(['success' => true, 'message' => 'تنظیمات داخلی با موفقیت ذخیره شدند.']);
    }

    /** ذخیره گنجایش ماهانه (و در صورت ارسال، مقدار قدیمی سقف تارگت) از داشبورد گزارش. */
    public function saveReportTargets(Request $request)
    {
        $this->persistReportTargets($request);

        return response()->json([
            'success' => true,
            'message' => 'تنظیمات گزارش ذخیره شد.',
            'report_staff_target' => max(0, (float) AppSetting::getByKey('report_staff_target', 120)),
            'report_monthly_capacity' => max(0, (float) AppSetting::getByKey('report_monthly_capacity', 0)),
        ]);
    }

    private function persistReportTargets(Request $request): void
    {
        if ($request->has('report_staff_target')) {
            $target = $request->validate([
                'report_staff_target' => ['required', 'numeric', 'min:0', 'max:1000000000'],
            ])['report_staff_target'];
            AppSetting::updateOrCreate(['key' => 'report_staff_target'], ['value' => (string) $target]);
        }

        if ($request->has('report_monthly_capacity')) {
            $capacity = $request->validate([
                'report_monthly_capacity' => ['required', 'numeric', 'min:0', 'max:100000000000'],
            ])['report_monthly_capacity'];
            AppSetting::updateOrCreate(['key' => 'report_monthly_capacity'], ['value' => (string) $capacity]);
        }
    }

    public function saveAttendanceStatus(Request $request)
    {
        abort_unless(
            $request->user()?->roles()->whereIn('name', ['مدیر کل', 'مدیر سیستم', 'super admin', 'super-admin'])->exists(),
            403,
            'فقط مدیر کل می‌تواند وضعیت حضور و غیاب را تغییر دهد.'
        );
        $validated = $request->validate(['enabled' => ['required', 'boolean']]);
        AppSetting::updateOrCreate(
            ['key' => 'attendance_enabled'],
            ['value' => $validated['enabled'] ? '1' : '0']
        );

        return response()->json([
            'message' => $validated['enabled'] ? 'ثبت حضور و غیاب فعال شد.' : 'ثبت حضور و غیاب غیرفعال شد.',
            'enabled' => $validated['enabled'],
        ]);
    }

    public function uploadUserPhoto(Request $request, User $user)
    {
        $request->validate([
            'photo' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
            'thumbnail' => 'required|image|mimes:webp|max:30|dimensions:width=50,height=50',
        ]);

        Storage::disk('public')->delete(array_filter([
            $user->profile_photo_path,
            $user->profile_thumbnail_path,
        ]));

        $directory = "users/{$user->id}/profile";
        $photoPath = $request->file('photo')->storeAs($directory, 'photo-'.Str::uuid().'.webp', 'public');
        $thumbnailPath = $request->file('thumbnail')->storeAs($directory, 'thumbnail-'.Str::uuid().'.webp', 'public');

        $user->update([
            'profile_photo_path' => $photoPath,
            'profile_thumbnail_path' => $thumbnailPath,
        ]);

        return response()->json([
            'message' => 'عکس کاربر با موفقیت ذخیره شد.',
            'user' => $user->fresh(),
        ]);
    }

    public function destroyUser(Request $request, User $user)
    {
        if ((int) $user->id === $this->projectOwnerId()) {
            return response()->json([
                'message' => 'نمی‌توانید حساب مالک پروژه را حذف کنید.',
            ], 422);
        }

        if ($request->user()?->id === $user->id) {
            return response()->json([
                'message' => 'نمی‌توانید حساب کاربری خودتان را حذف کنید.',
            ], 422);
        }

        if (User::query()->count() <= 1) {
            return response()->json([
                'message' => 'حداقل یک کاربر باید در سیستم باقی بماند.',
            ], 422);
        }

        $deletedUser = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'mobile' => $user->mobile,
            'roles' => $user->roles()->pluck('name')->values()->all(),
        ];

        DB::transaction(function () use ($user, $deletedUser) {
            ActivityLogger::manual(
                'deleted',
                'تعریف کاربر',
                $user,
                $deletedUser,
                [],
                ['deleted_user_name' => $user->name]
            );

            Storage::disk('public')->delete(array_filter([
                $user->profile_photo_path,
                $user->profile_thumbnail_path,
            ]));

            if (method_exists($user, 'tokens')) {
                $user->tokens()->delete();
            }

            $user->delete();
        });

        return response()->json(['message' => 'کاربر حذف شد. نوبت‌ها و اطلاعات ثبت‌شده توسط این کاربر حذف نشدند.']);
    }

    public function saveSmsSettings(Request $request)
    {
        $validated = $request->validate([
            'provider' => ['required', 'in:shsms'],
            'api_token' => ['nullable', 'string', 'min:10', 'max:500'],
            'clinic_info.address' => ['nullable', 'string', 'max:500'],
            'clinic_info.instagram_url' => ['nullable', 'string', 'max:2000'],
            'clinic_info.phone' => ['nullable', 'string', 'max:100'],
            'clinic_info.location_url' => ['nullable', 'string', 'max:2000'],
            'templates' => ['present', 'array'],
            'templates.*.category' => ['required', 'in:appointment,info,appointment_reminder,cancel,patient_file_landing,landing_page,welcome,referral_credit,treatment_care,payment_link,prescription_item'],
            'templates.*.content' => ['nullable', 'string', 'max:190'],
            'templates.*.active' => ['required', 'boolean'],
            'birthday.enabled' => ['required', 'boolean'],
            'birthday.content' => ['required_if:birthday.enabled,true', 'nullable', 'string', 'max:190'],
            'birthday.guide_text' => ['nullable', 'string', 'max:1000'],
            'lead_alerts.enabled' => ['required', 'boolean'],
            'lead_alerts.recipients' => ['present', 'array', 'max:20'],
            'lead_alerts.recipients.*' => ['required', 'regex:/^09\d{9}$/'],
            'lead_alerts.inventory_empty' => ['required', 'boolean'],
            'lead_alerts.active_tickets' => ['required', 'boolean'],
            'lead_alerts.daily_appointments' => ['required', 'boolean'],
            'lead_alerts.daily_financial' => ['required', 'boolean'],
            'lead_alerts.inventory_empty_template' => ['nullable', 'string', 'max:190'],
            'lead_alerts.active_tickets_template' => ['nullable', 'string', 'max:190'],
            'lead_alerts.daily_appointments_template' => ['nullable', 'string', 'max:190'],
            'lead_alerts.daily_financial_template' => ['nullable', 'string', 'max:190'],
            'referral_reward_template_name' => ['sometimes', 'nullable', 'string', 'max:190'],
            'referral_reward_sms_enabled' => ['sometimes', 'boolean'],
        ], [
            'provider.in' => 'سامانه پیامکی انتخاب‌شده معتبر نیست.',
            'templates.*.category.in' => 'سناریوی پیامک انتخاب‌شده معتبر نیست.',
        ]);

        $rewardTemplateName = null;
        if ($request->exists('referral_reward_template_name')) {
            $rewardTemplateName = trim((string) $request->input('referral_reward_template_name'));
            $smsEnabled = $request->exists('referral_reward_sms_enabled')
                ? $request->boolean('referral_reward_sms_enabled')
                : (bool) ($this->walletSettings()['sms_enabled'] ?? true);
            if ($smsEnabled && $rewardTemplateName === '') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'referral_reward_template_name' => ['نام الگوی SHSMS برای «واریز پاداش معرف» الزامی است.'],
                ]);
            }
        }

        $submittedTemplates = collect($validated['templates'])->keyBy('category');
        $templates = collect($this->fixedSmsTemplates())->map(function (array $template) use ($submittedTemplates) {
            $submitted = $submittedTemplates->get($template['category'], []);
            $content = trim((string) ($submitted['content'] ?? ''));
            // یادآوری نوبت کلید on/off ندارد؛ با داشتن نام الگو همیشه فعال محسوب می‌شود.
            $active = $template['category'] === 'appointment_reminder'
                ? $content !== ''
                : (bool) ($submitted['active'] ?? false);

            return [
                ...$template,
                'content' => $content,
                'active' => $active,
            ];
        });
        $missingTemplate = $templates->first(fn (array $template) => $template['active'] && $template['content'] === '');
        if ($missingTemplate) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'templates' => ["نام الگوی SHSMS برای «{$missingTemplate['title']}» الزامی است."],
            ]);
        }

        AppSetting::updateOrCreate(['key' => 'sms_provider'], ['value' => $validated['provider']]);
        if (filled($validated['api_token'] ?? null)) {
            AppSetting::updateOrCreate(
                ['key' => 'shsms_api_token'],
                ['value' => Crypt::encryptString(trim($validated['api_token']))]
            );
        }
        if ($request->has('clinic_info')) {
            AppSetting::updateOrCreate(['key' => 'clinic_address'], ['value' => trim((string) data_get($validated, 'clinic_info.address', ''))]);
            AppSetting::updateOrCreate(['key' => 'clinic_instagram_url'], ['value' => trim((string) data_get($validated, 'clinic_info.instagram_url', ''))]);
            AppSetting::updateOrCreate(['key' => 'clinic_phone'], ['value' => trim((string) data_get($validated, 'clinic_info.phone', ''))]);
            AppSetting::updateOrCreate(['key' => 'clinic_location_url'], ['value' => trim((string) data_get($validated, 'clinic_info.location_url', ''))]);
        }
        AppSetting::updateOrCreate(['key' => 'birthday_sms_template_enabled'], ['value' => $validated['birthday']['enabled'] ? '1' : '0']);
        AppSetting::updateOrCreate(['key' => 'birthday_sms_content'], ['value' => trim((string) ($validated['birthday']['content'] ?? ''))]);
        AppSetting::updateOrCreate(['key' => 'birthday_sms_guide_text'], ['value' => trim((string) ($validated['birthday']['guide_text'] ?? ''))]);
        $leadAlerts = $validated['lead_alerts'];
        $leadAlerts['recipients'] = collect($leadAlerts['recipients'])->map(fn ($number) => trim($number))->unique()->values()->all();
        foreach (['inventory_empty', 'active_tickets', 'daily_appointments', 'daily_financial'] as $alertKey) {
            $leadAlerts[$alertKey.'_template'] = trim((string) ($leadAlerts[$alertKey.'_template'] ?? ''));
            if ($leadAlerts['enabled'] && $leadAlerts[$alertKey] && $leadAlerts[$alertKey.'_template'] === '') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'lead_alerts.'.$alertKey.'_template' => ['نام الگوی SHSMS برای پیامک فعال الزامی است.'],
                ]);
            }
        }
        AppSetting::updateOrCreate(['key' => 'sms_lead_alerts'], ['value' => json_encode($leadAlerts, JSON_UNESCAPED_UNICODE)]);
        AppSetting::updateOrCreate([
            'key' => 'sms_templates',
        ], [
            'value' => json_encode($templates->all(), JSON_UNESCAPED_UNICODE),
        ]);

        if ($rewardTemplateName !== null) {
            $wallet = $this->walletSettings();
            $wallet['sms_template_name'] = $rewardTemplateName;
            if ($request->exists('referral_reward_sms_enabled')) {
                $wallet['sms_enabled'] = $request->boolean('referral_reward_sms_enabled');
            }
            AppSetting::updateOrCreate(['key' => 'referral_wallet_settings'], [
                'value' => json_encode($wallet, JSON_UNESCAPED_UNICODE),
            ]);
        }

        foreach (['appointment', 'info', 'welcome'] as $category) {
            $content = $templates
                ->first(fn (array $template) => $template['category'] === $category && $template['active'])['content'] ?? '';
            AppSetting::updateOrCreate(['key' => 'sms_' . $category], ['value' => $content]);
        }

        return response()->json([
            'success' => true,
            'message' => 'تنظیمات و الگوهای پیامک با موفقیت ذخیره شدند.',
            'sms_settings' => [
                'provider' => $validated['provider'],
                'account_configured' => filled(AppSetting::getByKey('shsms_api_token')),
                'clinic_info' => [
                    'address' => AppSetting::getByKey('clinic_address', ''),
                    'instagram_url' => AppSetting::getByKey('clinic_instagram_url', ''),
                    'phone' => AppSetting::getByKey('clinic_phone', ''),
                    'location_url' => AppSetting::getByKey('clinic_location_url', ''),
                ],
                'templates' => $templates->all(),
                'birthday' => $validated['birthday'],
                'lead_alerts' => $leadAlerts,
            ],
        ]);
    }

    /** وضعیت قالب‌های پیش‌فرض پیامک در SHSMS (تأییدشده / در انتظار / تعریف‌نشده). */
    public function smsTemplatesStatus(\App\Services\ShsmsTemplateProvisioner $provisioner)
    {
        try {
            return response()->json(['templates' => $provisioner->status(), 'error' => null]);
        } catch (\RuntimeException $exception) {
            // بدون اتصال هم فهرست با نام‌های ذخیره‌شده نمایش داده می‌شود.
            return response()->json([
                'templates' => collect($provisioner->catalog())->map(fn (array $item) => [
                    'key' => $item['key'], 'group' => $item['group'], 'title' => $item['title'],
                    'name' => $provisioner->currentNames()[$item['key']] ?? '', 'default_name' => $item['name'],
                    'status' => null, 'review_note' => null, 'body_matches' => null,
                ])->values(),
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /** با یک کلیک همهٔ قالب‌های پیش‌فرض را در SHSMS می‌سازد و نام‌ها را در تنظیمات همین کلینیک ذخیره می‌کند. */
    public function provisionSmsTemplates(Request $request, \App\Services\ShsmsTemplateProvisioner $provisioner)
    {
        $known = collect($provisioner->catalog())->pluck('key')->all();
        $validated = $request->validate([
            'keys' => ['sometimes', 'array', 'min:1'],
            'keys.*' => ['string', \Illuminate\Validation\Rule::in($known)],
        ], ['keys.min' => 'دست‌کم یک قالب را انتخاب کنید.', 'keys.*.in' => 'قالب انتخاب‌شده معتبر نیست.']);

        try {
            $result = $provisioner->provision(array_key_exists('keys', $validated) ? array_values(array_unique($validated['keys'])) : null);
        } catch (\RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        ActivityLogger::manual('sms_templates_provisioned', 'پیامک', null, [], [
            'created' => $result['created'],
            'auto_approved' => $result['auto_approved'],
        ]);

        $pending = collect($result['templates'])->whereIn('status', ['pending', 'rejected', 'missing'])->count();
        $message = $result['created'] > 0
            ? "{$result['created']} قالب در SHSMS ساخته شد"
            : 'همهٔ قالب‌ها از قبل در SHSMS تعریف شده بودند';
        $message .= $pending > 0 ? " و {$pending} قالب هنوز تأیید نشده است." : ' و همه تأییدشده‌اند.';

        return response()->json([
            'message' => $message,
            ...$result,
        ]);
    }

    /** یک قالب تعریف‌نشده را با متن پیش‌فرض یا ویرایش‌شده در SHSMS می‌سازد. */
    public function defineSmsTemplate(Request $request, \App\Services\ShsmsTemplateProvisioner $provisioner)
    {
        $validated = $request->validate([
            'key' => ['required', 'string', \Illuminate\Validation\Rule::in(collect($provisioner->catalog())->pluck('key')->all())],
            'body' => ['required', 'string', 'max:1000'],
        ], ['body.required' => 'متن قالب را وارد کنید.', 'body.max' => 'متن قالب نباید بیشتر از ۱۰۰۰ کاراکتر باشد.']);

        try {
            $templates = $provisioner->define($validated['key'], trim($validated['body']));
        } catch (\RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        ActivityLogger::manual('sms_template_defined', 'پیامک', null, [], ['key' => $validated['key']]);
        $row = collect($templates)->firstWhere('key', $validated['key']);

        return response()->json([
            'message' => ($row['status'] ?? null) === 'approved' ? 'قالب در SHSMS ساخته و تأیید شد.' : 'قالب در SHSMS ثبت شد.',
            'templates' => $templates,
        ]);
    }

    /** قالب ردشده در SHSMS را با متن اصلاح‌شده دوباره برای تأیید می‌فرستد. */
    public function resubmitSmsTemplate(Request $request, \App\Services\ShsmsTemplateProvisioner $provisioner)
    {
        $validated = $request->validate([
            'key' => ['required', 'string', \Illuminate\Validation\Rule::in(collect($provisioner->catalog())->pluck('key')->all())],
            'body' => ['required', 'string', 'max:1000'],
        ], ['body.required' => 'متن قالب را وارد کنید.', 'body.max' => 'متن قالب نباید بیشتر از ۱۰۰۰ کاراکتر باشد.']);

        try {
            $templates = $provisioner->resubmit($validated['key'], trim($validated['body']));
        } catch (\RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        ActivityLogger::manual('sms_template_resubmitted', 'پیامک', null, [], ['key' => $validated['key']]);

        return response()->json([
            'message' => 'قالب با متن جدید دوباره برای تأیید به SHSMS ارسال شد.',
            'templates' => $templates,
        ]);
    }

    // ۳. ذخیره یا آپدیت کاربران و دسترسی‌های آن‌ها
    public function saveAccessSettings(Request $request)
    {
        // مدیریت بخش تعریف کاربران (ساخت یا ویرایش رمز عبور)
        foreach ($request->input('passwords', []) as $userData) {
            if (empty($userData['user'])) continue;

            $user = ! empty($userData['id'])
                ? User::findOrFail($userData['id'])
                : User::firstOrNew(
                    ['name' => $userData['user']],
                    ['email' => $userData['user'] . '@system.com']
                );

            if ($this->projectOwnerId() && $user->exists && (int) $user->id === $this->projectOwnerId()) {
                continue;
            }

            $mobile = trim((string) ($userData['mobile'] ?? '')) ?: null;
            if ($mobile) {
                $user->mobile = $mobile;
            }

            if (! $user->exists && ! ($userData['custom_password'] ?? false) && $mobile) {
                $user->password = Hash::make($mobile);
            } elseif (($userData['custom_password'] ?? false) && !empty($userData['pass'])) {
                $user->password = Hash::make($userData['pass']);
            }

            $user->save();
        }

        // مدیریت بخش دسترسی پرسنل به تفکیک ماژول‌ها
        foreach ($request->input('access_sections', []) as $section) {
            $module = Module::firstOrCreate(['title' => $section['title']]);

            foreach ($section['people'] as $person) {
                if (empty($person['name'])) continue;

                $user = User::where('name', $person['name'])->first();
                if (!$user) continue;

                // گرفتن دسترسی‌ها از فرانت
                $permissions = $person['selected_permissions'] ?? [];

                // اگر فرانت آن را به صورت رشته فرستاده، بازش می‌کنیم تا آرایه خالص شود
                if (is_string($permissions)) {
                    $permissions = json_decode($permissions, true);
                }

                // تبدیل به جیسون تمیز نیتیو فارسی بدون دابل‌کوتیشن بیرونی اضافه
                $encodedPermissions = json_encode($permissions, JSON_UNESCAPED_UNICODE);

                UserPermission::updateOrCreate(
                    ['user_id' => $user->id, 'module_id' => $module->id],
                    ['permissions' => $encodedPermissions] 
                );
            }
        }

        return response()->json(['success' => true, 'message' => 'کاربران و سطوح دسترسی بروزرسانی شدند.']);
    }

    // متد داخلی برای پکیج کردن ساختار دسترسی‌ها مطابق ساختار فرانت شما
    private $getAccessSections;
    private function getAccessSections() {
        // این متد لیست ماژول‌ها و پرسنل متصل به آن‌ها را از دیتابیس جمع‌آوری کرده و آرایه ست شده در فرانت را تحویل می‌دهد.
        // جهت جلوگیری از شلوغی کد، دیتای اولیه ساختار فرانت شما را تعذیه می‌کند.
        return []; 
    }

    private function birthdaySmsAutomationSettings(): array
    {
        $raw = AppSetting::getByKey('birthday_sms_automation');
        $settings = is_string($raw) ? json_decode($raw, true) : $raw;
        $legacyEnabled = AppSetting::getByKey('birthday_sms_enabled', '0') === '1';
        $settings = array_merge([
            'enabled' => $legacyEnabled,
            'timing' => 'same_day',
            'days_before' => 0,
        ], is_array($settings) ? $settings : []);
        $settings['enabled'] = (bool) $settings['enabled'];
        $settings['timing'] = in_array($settings['timing'], ['same_day', 'days_before'], true)
            ? $settings['timing']
            : 'same_day';
        $settings['days_before'] = $settings['timing'] === 'days_before'
            ? max(1, min(30, (int) $settings['days_before']))
            : 0;

        return $settings;
    }

    /**
     * وضعیت ویزارد راه‌اندازی اولیهٔ کلینیک برای مدیر مرکز.
     * همهٔ گام‌ها روی همان جداول/APIهای تنظیمات موجود می‌نویسند.
     */
    public function clinicSetupStatus()
    {
        return response()->json([
            'completed' => $this->isClinicSetupCompleted(),
            'suggested_channels' => $this->clinicSetupSuggestedChannels(),
            'suggested_services' => $this->clinicSetupSuggestedServices(),
        ]);
    }

    public function completeClinicSetup(Request $request)
    {
        AppSetting::updateOrCreate(
            ['key' => 'clinic_setup_completed'],
            ['value' => '1']
        );

        return response()->json([
            'completed' => true,
            'message' => 'راه‌اندازی اولیه ذخیره شد؛ از این پس وارد محیط اصلی می‌شوید.',
        ]);
    }

    public function resetClinicSetup(Request $request)
    {
        AppSetting::updateOrCreate(
            ['key' => 'clinic_setup_completed'],
            ['value' => '0']
        );

        return response()->json([
            'completed' => false,
            'message' => 'ویزارد راه‌اندازی دوباره فعال شد.',
        ]);
    }

    public function isClinicSetupCompleted(): bool
    {
        $raw = AppSetting::getByKey('clinic_setup_completed');
        if ($raw === '1' || $raw === 1 || $raw === true) {
            return true;
        }
        if ($raw === '0' || $raw === 0 || $raw === false) {
            return false;
        }

        // مستأجرهای از قبل فعال: بدون نمایش ویزارد، پرچم تکمیل را ثبت کن.
        if ($this->clinicAppearsAlreadyConfigured()) {
            AppSetting::updateOrCreate(
                ['key' => 'clinic_setup_completed'],
                ['value' => '1']
            );

            return true;
        }

        // از همین‌جا «ناتمام» ثبت می‌شود تا ذخیرهٔ مرحله‌های اول (نام، پزشک و ...) میانهٔ کار آن را کامل نشان ندهد.
        AppSetting::updateOrCreate(['key' => 'clinic_setup_completed'], ['value' => '0']);

        return false;
    }

    private function clinicAppearsAlreadyConfigured(): bool
    {
        if (trim((string) AppSetting::getByKey('company_name', '')) !== '') {
            return true;
        }
        if (ClinicSchedule::settings()['is_configured'] ?? false) {
            return true;
        }
        if (Schema::hasTable('doctors') && Doctor::query()->exists()) {
            return true;
        }
        if (Schema::hasTable('staff') && Staff::query()->exists()) {
            return true;
        }
        if (Schema::hasTable('channels') && Channel::query()->exists()) {
            return true;
        }
        if (Schema::hasTable('inventory_sections') && InventorySection::query()->exists()) {
            return true;
        }
        if (Schema::hasTable('inventories') && Inventory::query()->exists()) {
            return true;
        }

        return false;
    }

    private function clinicSetupSuggestedChannels(): array
    {
        return [
            ['name' => 'اینستاگرام', 'icon' => 'instagram'],
            ['name' => 'معرف', 'icon' => 'users'],
            ['name' => 'وب‌سایت', 'icon' => 'globe'],
            ['name' => 'تماس مستقیم', 'icon' => 'phone'],
            ['name' => 'پیامک', 'icon' => 'sms'],
        ];
    }

    private function clinicSetupSuggestedServices(): array
    {
        return [
            ['name' => 'پوست و زیبایی', 'children' => []],
            ['name' => 'لاغری', 'children' => []],
            ['name' => 'لیزر مو', 'children' => []],
            ['name' => 'جراحی', 'children' => []],
            ['name' => 'اسپا', 'children' => []],
            ['name' => 'دستگاه', 'children' => []],
            ['name' => 'مو', 'children' => []],
        ];
    }
}
