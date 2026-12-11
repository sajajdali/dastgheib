<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\AttendanceMonthController;
use App\Models\AppSetting;
use App\Reporting\DynamicReports\JalaliMonthWindow;
use App\Models\Channel;
use App\Models\Doctor;
use App\Models\Staff;
use App\Models\User;
use App\Support\CashPaymentPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class HumanResourceController extends Controller
{
    private function paymentDefaults(): array
    {
        return [
            'methods' => [],
            'accounts' => [],
            'service_categories' => ['زیبایی', 'درمانی', 'لیزر', 'پوست و مو'],
            'service_types' => ['خدمت اصلی', 'خدمت جانبی', 'مشاوره'],
            'service_statuses' => ['فعال', 'غیرفعال', 'نیازمند بررسی'],
        ];
    }

    private function serviceTagDefaults(): array
    {
        return ['بوتاکس پیشانی', 'بوتاکس دور چشم', 'ژل لب', 'فرم‌دهی لب', 'لیزر صورت', 'لیزر فول فیس'];
    }

    private function paymentOptions(): array
    {
        $defaults = $this->paymentDefaults();
        $read = fn (string $key) => json_decode((string) AppSetting::getByKey($key, '[]'), true);
        $methods = $read('payment_methods');
        $accounts = $read('payment_accounts');
        $serviceCategories = $read('payment_service_categories');
        $serviceTypes = $read('payment_service_types');
        $serviceStatuses = $read('payment_service_statuses');

        return [
            'methods' => is_array($methods) && $methods !== [] ? array_values($methods) : $defaults['methods'],
            'accounts' => is_array($accounts) && $accounts !== [] ? array_values($accounts) : $defaults['accounts'],
            'service_categories' => is_array($serviceCategories) && $serviceCategories !== [] ? array_values($serviceCategories) : $defaults['service_categories'],
            'service_types' => is_array($serviceTypes) && $serviceTypes !== [] ? array_values($serviceTypes) : $defaults['service_types'],
            'service_statuses' => is_array($serviceStatuses) && $serviceStatuses !== [] ? array_values($serviceStatuses) : $defaults['service_statuses'],
            ...$this->cashPaymentOptions(
                is_array($methods) && $methods !== [] ? array_values($methods) : $defaults['methods'],
                is_array($accounts) && $accounts !== [] ? array_values($accounts) : $defaults['accounts'],
            ),
        ];
    }

    /** روش‌های نقدی بدون حساب ثبت می‌شوند و مبلغشان به حساب صندوق مرکز می‌رود. */
    private function cashPaymentOptions(array $methods, array $accounts): array
    {
        $configuredMethods = CashPaymentPolicy::configuredMethods();
        $configuredAccount = CashPaymentPolicy::configuredAccount();

        return [
            'cash_methods' => CashPaymentPolicy::cashMethods($methods, $configuredMethods),
            'cash_methods_configured' => $configuredMethods !== null,
            'cash_account' => $configuredAccount ?? CashPaymentPolicy::defaultAccount($accounts),
            'cash_account_configured' => $configuredAccount !== null,
        ];
    }

    private function normalizePaymentOptionList(Request $request, string $key): array
    {
        return collect($request->input($key, []))
            ->map(fn ($item) => trim((string) $item))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function getPaymentOptions()
    {
        return response()->json($this->paymentOptions());
    }

    public function savePaymentOptions(Request $request)
    {
        $methods = $this->normalizePaymentOptionList($request, 'methods');
        $accounts = $this->normalizePaymentOptionList($request, 'accounts');
        $serviceCategories = $this->normalizePaymentOptionList($request, 'service_categories');
        $serviceTypes = $this->normalizePaymentOptionList($request, 'service_types');
        $serviceStatuses = $this->normalizePaymentOptionList($request, 'service_statuses');

        $defaults = $this->paymentDefaults();
        $settings = [
            'payment_methods' => $methods !== [] ? $methods : $defaults['methods'],
            'payment_accounts' => $accounts !== [] ? $accounts : $defaults['accounts'],
            'payment_service_categories' => $serviceCategories !== [] ? $serviceCategories : $defaults['service_categories'],
            'payment_service_types' => $serviceTypes !== [] ? $serviceTypes : $defaults['service_types'],
            'payment_service_statuses' => $serviceStatuses !== [] ? $serviceStatuses : $defaults['service_statuses'],
        ];

        foreach ($settings as $key => $value) {
            AppSetting::updateOrCreate(
                ['key' => $key],
                ['value' => json_encode($value, JSON_UNESCAPED_UNICODE)]
            );
        }
        // صفحه‌های قدیمی و ویزارد راه‌اندازی این دو را نمی‌فرستند؛ پس فقط وقتی آمده‌اند ذخیره می‌شوند.
        if ($request->has('cash_methods')) {
            $cashMethods = array_values(array_intersect($this->normalizePaymentOptionList($request, 'cash_methods'), $settings['payment_methods']));
            AppSetting::updateOrCreate(['key' => CashPaymentPolicy::METHODS_KEY], ['value' => json_encode($cashMethods, JSON_UNESCAPED_UNICODE)]);
        }
        if ($request->has('cash_account')) {
            $cashAccount = mb_substr(trim((string) $request->input('cash_account', '')), 0, 100);
            AppSetting::updateOrCreate(['key' => CashPaymentPolicy::ACCOUNT_KEY], ['value' => $cashAccount]);
        }

        return response()->json($this->paymentOptions());
    }

    public function getServiceTags()
    {
        return response()->json([
            'tags' => $this->serviceTags(),
            'tag_definitions' => $this->serviceTagDefinitions(),
        ]);
    }

    public function saveServiceTags(Request $request)
    {
        $tags = collect($request->input('tags', []))
            ->map(function ($tag) {
                $name = trim((string) (is_array($tag) ? ($tag['name'] ?? '') : $tag));
                $smsTemplate = trim((string) (is_array($tag) ? ($tag['sms_template'] ?? '') : ''));
                return $name === '' ? null : ['name' => $name, 'sms_template' => $smsTemplate];
            })
            ->filter()
            ->unique('name')
            ->values()
            ->all();

        AppSetting::updateOrCreate(
            ['key' => 'service_tags'],
            ['value' => json_encode($tags, JSON_UNESCAPED_UNICODE)]
        );

        return response()->json([
            'tags' => $this->serviceTags(),
            'tag_definitions' => $this->serviceTagDefinitions(),
        ]);
    }

    public function serviceTags(): array
    {
        return collect($this->serviceTagDefinitions())->pluck('name')->all();
    }

    public function serviceTagDefinitions(): array
    {
        $value = AppSetting::getByKey('service_tags');
        $stored = json_decode((string) $value, true);

        $definitions = collect(is_array($stored) ? $stored : [])
            ->map(function ($tag) {
                $name = trim((string) (is_array($tag) ? ($tag['name'] ?? '') : $tag));
                $smsTemplate = trim((string) (is_array($tag) ? ($tag['sms_template'] ?? '') : ''));
                return $name === '' ? null : ['name' => $name, 'sms_template' => $smsTemplate];
            })
            ->filter()
            ->unique('name')
            ->values()
            ->all();

        return $value !== null && is_array($stored)
            ? $definitions
            : collect($this->serviceTagDefaults())->map(fn ($name) => ['name' => $name, 'sms_template' => ''])->all();
    }

    public function getDoctors()
    {
        return response()->json(
            Doctor::query()->with('office:id,name')->orderBy('name')->get()
        );
    }

    public function getChannels()
    {
        return response()->json(Channel::all());
    }

    public function getStaff()
    {
        return response()->json(Staff::query()->orderBy('name')->get());
    }

    public function saveDoctors(Request $request)
    {
        $items = collect($request->input('items', $request->all()))
            ->map(function ($doctor) {
                if (! is_array($doctor)) {
                    return $doctor;
                }
                if (array_key_exists('office_id', $doctor) && ($doctor['office_id'] === '' || $doctor['office_id'] === null)) {
                    $doctor['office_id'] = null;
                }

                return $doctor;
            })
            ->all();
        $validated = validator($items, [
            '*' => ['array'],
            '*.id' => ['nullable', 'integer', 'exists:doctors,id'],
            '*.updated_at' => ['nullable', 'string'],
            '*.save_version' => ['nullable', 'string'],
            '*.user_id' => ['nullable', 'integer', 'exists:users,id', 'distinct'],
            '*.office_id' => ['nullable', 'integer', 'exists:offices,id'],
            '*.name' => ['nullable', 'string', 'max:255'],
            '*.bonus' => ['nullable', 'numeric', 'min:0', 'max:100'],
            '*.commission_customer_scope' => ['nullable', 'in:new,existing,both,none'],
            '*.new_customer_bonus' => ['nullable', 'numeric', 'min:0', 'max:100'],
            '*.existing_customer_bonus' => ['nullable', 'numeric', 'min:0', 'max:100'],
            '*.commission_after_materials' => ['nullable', 'boolean'],
            '*.sales_bonus_enabled' => ['nullable', 'boolean'],
            '*.sales_bonus_tiers' => ['nullable', 'array'],
            '*.referral_commission_type' => ['nullable', 'in:percent,fixed'],
            '*.referral_commission_value' => ['nullable', 'numeric', 'min:0'],
            '*.salary' => ['nullable', 'numeric', 'min:0'],
            '*.hourly_rate' => ['nullable', 'numeric', 'min:0'],
            '*.overtime_hourly_rate' => ['nullable', 'numeric', 'min:0'],
            '*.shortage_hourly_deduction' => ['nullable', 'numeric', 'min:0'],
            '*.absence_deduction' => ['nullable', 'numeric', 'min:0'],
            '*.allowed_shortage_hours' => ['nullable', 'numeric', 'min:0'],
            '*.available_days' => ['nullable', 'array'],
            '*.service_section_ids' => ['nullable', 'array'],
        ])->validate();
        $deletedIds = $request->validate(['deleted_ids' => ['nullable', 'array'], 'deleted_ids.*' => ['integer', 'distinct']])['deleted_ids'] ?? [];

        DB::transaction(function () use ($validated, $deletedIds) {
        $commissionChanged = false;
        foreach ($validated as $doctor) {
            if (empty($doctor['id']) && empty($doctor['name']) && empty($doctor['user_id'])) {
                continue;
            }

            $user = ! empty($doctor['user_id']) ? User::find($doctor['user_id']) : null;
            $record = ! empty($doctor['id']) ? Doctor::find($doctor['id']) : null;
            if (! $record && $user) {
                $record = Doctor::firstWhere('user_id', $user->id);
            }
            if ($record && (empty($doctor['save_version']) || ! hash_equals($record->save_version, $doctor['save_version']))) {
                throw ValidationException::withMessages(['doctors' => 'این پزشک در صفحهٔ دیگری تغییر کرده است. صفحه را تازه‌سازی کنید.']);
            }
            $record ??= new Doctor();
            $values = [
                'user_id' => $user?->id,
                'office_id' => array_key_exists('office_id', $doctor)
                    ? ($doctor['office_id'] ?: null)
                    : $record->office_id,
                'name' => $user?->name ?? ($doctor['name'] ?? $record->name),
                'bonus' => $doctor['bonus'] ?? 0,
                'commission_customer_scope' => in_array($doctor['commission_customer_scope'] ?? 'both', ['new', 'existing', 'both'], true) ? ($doctor['commission_customer_scope'] ?? 'both') : 'both',
                'commission_after_materials' => (bool) ($doctor['commission_after_materials'] ?? false),
                'sales_bonus_enabled' => (bool) ($doctor['sales_bonus_enabled'] ?? false),
                'sales_bonus_tiers' => $this->normalizeSalesBonusTiers($doctor['sales_bonus_tiers'] ?? []),
                ...$this->referralCommissionValues($doctor),
                'salary' => $doctor['salary'] ?? 0,
                'hourly_rate' => max(0, (int) ($doctor['hourly_rate'] ?? 0)),
                'overtime_hourly_rate' => max(0, (int) ($doctor['overtime_hourly_rate'] ?? 0)),
                'shortage_hourly_deduction' => max(0, (int) ($doctor['shortage_hourly_deduction'] ?? 0)),
                'absence_deduction' => max(0, (int) ($doctor['absence_deduction'] ?? 0)),
                'allowed_shortage_hours' => max(0, (float) ($doctor['allowed_shortage_hours'] ?? 0)),
                'available_days' => $doctor['available_days'] ?? [],
                'service_section_ids' => collect($doctor['service_section_ids'] ?? [])
                    ->filter(fn ($id) => is_numeric($id))
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all(),
                'profile_photo_path' => $doctor['profile_photo_path'] ?? $record->profile_photo_path,
                'profile_thumbnail_path' => $doctor['profile_thumbnail_path'] ?? $record->profile_thumbnail_path,
            ];
            if ($record->exists) $values = array_filter($values,
                fn ($key) => array_key_exists($key, $doctor) || ($key === 'name' && array_key_exists('user_id', $doctor)),
                ARRAY_FILTER_USE_KEY);
            $values = [...$values, ...$this->customerCommissionValues($doctor)];
            $record->fill($values);
            if (! $record->exists || $record->isDirty()) $record->save();
            $this->resyncAttendanceIfRatesChanged('doctor', $record);
            $commissionChanged = $commissionChanged || $this->commissionSettingsChanged($record);
        }
        foreach ($deletedIds as $id) $this->deleteResourceIfUnused('doctor', (int) $id);
        if ($commissionChanged) $this->resyncCurrentMonthEarnings();
        });

        return response()->json([
            'message' => 'اطلاعات پزشکان با موفقیت به‌روزرسانی شد.',
            'doctors' => Doctor::query()->with('office:id,name')->orderBy('name')->get(),
        ]);
    }

public function saveStaff(Request $request)
    {
        $items = $request->input('items', $request->all());
        $validated = validator($items, [
            '*' => ['array'],
            '*.id' => ['nullable', 'integer', 'exists:staff,id'],
            '*.updated_at' => ['nullable', 'string'],
            '*.save_version' => ['nullable', 'string'],
            '*.user_id' => ['nullable', 'integer', 'exists:users,id', 'distinct'],
            '*.name' => ['nullable', 'string', 'max:255'],
            '*.bonus' => ['nullable', 'numeric', 'min:0', 'max:100'],
            '*.commission_customer_scope' => ['nullable', 'in:new,existing,both,none'],
            '*.new_customer_bonus' => ['nullable', 'numeric', 'min:0', 'max:100'],
            '*.existing_customer_bonus' => ['nullable', 'numeric', 'min:0', 'max:100'],
            '*.commission_after_materials' => ['nullable', 'boolean'],
            '*.sales_bonus_enabled' => ['nullable', 'boolean'],
            '*.sales_bonus_tiers' => ['nullable', 'array'],
            '*.referral_commission_type' => ['nullable', 'in:percent,fixed'],
            '*.referral_commission_value' => ['nullable', 'numeric', 'min:0'],
            '*.salary' => ['nullable', 'numeric', 'min:0'],
            '*.hourly_rate' => ['nullable', 'numeric', 'min:0'],
            '*.overtime_hourly_rate' => ['nullable', 'numeric', 'min:0'],
            '*.shortage_hourly_deduction' => ['nullable', 'numeric', 'min:0'],
            '*.absence_deduction' => ['nullable', 'numeric', 'min:0'],
            '*.allowed_shortage_hours' => ['nullable', 'numeric', 'min:0'],
        ])->validate();
        $deletedIds = $request->validate(['deleted_ids' => ['nullable', 'array'], 'deleted_ids.*' => ['integer', 'distinct']])['deleted_ids'] ?? [];

        DB::transaction(function () use ($validated, $deletedIds) {
            $commissionChanged = false;
            foreach ($validated as $staff) {
                if (empty($staff['id']) && empty($staff['name']) && empty($staff['user_id'])) {
                    continue;
                }

                $user = ! empty($staff['user_id']) ? User::find($staff['user_id']) : null;
                $record = ! empty($staff['id']) ? Staff::find($staff['id']) : null;
                if (! $record && $user) {
                    $record = Staff::firstWhere('user_id', $user->id);
                }
                if ($record && (empty($staff['save_version']) || ! hash_equals($record->save_version, $staff['save_version']))) {
                    throw ValidationException::withMessages(['staff' => 'این پرسنل در صفحهٔ دیگری تغییر کرده است. صفحه را تازه‌سازی کنید.']);
                }
                $record ??= new Staff();
                $values = [
                    'user_id' => $user?->id,
                    'name' => $user?->name ?? ($staff['name'] ?? $record->name),
                    'bonus' => $staff['bonus'] ?? 0,
                    'commission_customer_scope' => $staff['commission_customer_scope'] ?? 'both',
                    'commission_after_materials' => (bool) ($staff['commission_after_materials'] ?? false),
                    'sales_bonus_enabled' => (bool) ($staff['sales_bonus_enabled'] ?? false),
                    'sales_bonus_tiers' => $this->normalizeSalesBonusTiers($staff['sales_bonus_tiers'] ?? []),
                    ...$this->referralCommissionValues($staff),
                    'salary' => $staff['salary'] ?? 0,
                    'hourly_rate' => max(0, (int) ($staff['hourly_rate'] ?? 0)),
                    'overtime_hourly_rate' => max(0, (int) ($staff['overtime_hourly_rate'] ?? 0)),
                    'shortage_hourly_deduction' => max(0, (int) ($staff['shortage_hourly_deduction'] ?? 0)),
                    'absence_deduction' => max(0, (int) ($staff['absence_deduction'] ?? 0)),
                    'allowed_shortage_hours' => max(0, (float) ($staff['allowed_shortage_hours'] ?? 0)),
                    'profile_photo_path' => $staff['profile_photo_path'] ?? $record->profile_photo_path,
                    'profile_thumbnail_path' => $staff['profile_thumbnail_path'] ?? $record->profile_thumbnail_path,
                ];
                if ($record->exists) $values = array_filter($values,
                    fn ($key) => array_key_exists($key, $staff) || ($key === 'name' && array_key_exists('user_id', $staff)),
                    ARRAY_FILTER_USE_KEY);
                $values = [...$values, ...$this->customerCommissionValues($staff)];
                $record->fill($values);
                if (! $record->exists || $record->isDirty()) $record->save();
                $this->resyncAttendanceIfRatesChanged('staff', $record);
                $commissionChanged = $commissionChanged || $this->commissionSettingsChanged($record);
            }
            foreach ($deletedIds as $id) $this->deleteResourceIfUnused('staff', (int) $id);
            if ($commissionChanged) $this->resyncCurrentMonthEarnings();
        });

        return response()->json([
            'message' => 'اطلاعات پرسنل با موفقیت به‌روزرسانی شد.',
            'staff' => Staff::query()->orderBy('name')->get(),
        ]);
    }

    /**
     * پورسانت مشتری جدید و قدیمی (null یعنی برای آن نوع مشتری پورسانتی تعریف نشده).
     * درصد پایه و «پورسانت برای» قدیمی را خود مدل از همین دو مقدار می‌سازد؛ درخواستی
     * که این دو فیلد را ندارد (نسخهٔ قبلی صفحه) با همان فیلدهای قدیمی ذخیره می‌شود.
     */
    private function customerCommissionValues(array $item): array
    {
        return collect(['new_customer_bonus', 'existing_customer_bonus'])
            ->filter(fn ($field) => array_key_exists($field, $item))
            ->mapWithKeys(fn ($field) => [$field => $item[$field] === null || $item[$field] === '' ? null : (float) $item[$field]])
            ->all();
    }

    /** با تغییر نرخ اضافه‌کاری، کسری، غیبت یا کسرکاری مجاز، ردیف‌های حضور در حقوق هم به‌روز می‌شوند. */
    private function resyncAttendanceIfRatesChanged(string $type, Doctor|Staff $record): void
    {
        if ($record->wasChanged(['overtime_hourly_rate', 'shortage_hourly_deduction', 'absence_deduction', 'allowed_shortage_hours'])) {
            app(AttendanceMonthController::class)->resyncAttendanceEarnings($type, $record->id);
        }
    }

    private function commissionSettingsChanged(Doctor|Staff $record): bool
    {
        return $record->wasChanged(['bonus', 'commission_customer_scope', 'new_customer_bonus', 'existing_customer_bonus',
            'commission_after_materials', 'sales_bonus_enabled', 'sales_bonus_tiers',
            'referral_commission_type', 'referral_commission_value']);
    }

    /** پورسانت معرفی مشتری: درصدی (۰ تا ۱۰۰) یا مبلغ ثابت برای هر نوبت؛ خالی یعنی پورسانت معرفی ندارد. */
    private function referralCommissionValues(array $row): array
    {
        if (! array_key_exists('referral_commission_type', $row) && ! array_key_exists('referral_commission_value', $row)) return [];
        $type = ($row['referral_commission_type'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
        $value = $row['referral_commission_value'] ?? null;
        if ($value === null || $value === '') return ['referral_commission_type' => $type, 'referral_commission_value' => null];
        $value = max(0, (float) $value);

        return ['referral_commission_type' => $type, 'referral_commission_value' => $type === 'percent' ? min(100, $value) : round($value)];
    }

    /** ماه‌های گذشته ممکن است تسویه شده باشند؛ تغییر تنظیمات پورسانت فقط ماه جاری را دوباره حساب می‌کند. */
    private function resyncCurrentMonthEarnings(): void
    {
        $month = substr((new JalaliMonthWindow())->date(now('Asia/Tehran')), 0, 7);
        app(AppointmentController::class)->resyncMonthEarnings($month);
    }

    private function deleteResourceIfUnused(string $type, int $id): void
    {
        $model = $type === 'doctor' ? Doctor::query()->lockForUpdate()->find($id) : Staff::query()->lockForUpdate()->find($id);
        if (! $model) return;
        $column = $type === 'doctor' ? 'doctor_id' : 'staff_id';
        foreach (['appointment_service_bookings', 'inventory_booking_resources'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->where($column, $id)->exists()) {
                throw ValidationException::withMessages(['deleted_ids' => "«{$model->name}» در نوبت‌دهی استفاده شده است و قابل حذف نیست."]);
            }
        }
        foreach (['attendance_months', 'resource_earning_lines', 'resource_adjustments'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->where('resource_type', $type)->where('resource_id', $id)->exists()) {
                throw ValidationException::withMessages(['deleted_ids' => "«{$model->name}» سابقهٔ مالی یا حضور دارد و قابل حذف نیست."]);
            }
        }
        if (Schema::hasTable('inventory_commissions') && DB::table('inventory_commissions')->where('recipient_type', $type)->where('recipient_id', $id)->exists()) {
            throw ValidationException::withMessages(['deleted_ids' => "«{$model->name}» در پورسانت خدمات استفاده شده است و قابل حذف نیست."]);
        }
        $model->delete();
    }

    public function uploadDoctorPhoto(Request $request, Doctor $doctor)
    {
        return $this->uploadResourcePhoto($request, $doctor, "doctors/{$doctor->id}/profile");
    }

    public function uploadStaffPhoto(Request $request, Staff $staff)
    {
        return $this->uploadResourcePhoto($request, $staff, "staff/{$staff->id}/profile");
    }

    private function uploadResourcePhoto(Request $request, Model $model, string $directory)
    {
        $request->validate([
            'photo' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
            'thumbnail' => 'required|image|mimes:webp|max:30|dimensions:width=50,height=50',
        ]);

        Storage::disk('public')->delete(array_filter([
            $model->profile_photo_path,
            $model->profile_thumbnail_path,
        ]));

        $photoPath = $request->file('photo')->storeAs($directory, 'photo-'.Str::uuid().'.webp', 'public');
        $thumbnailPath = $request->file('thumbnail')->storeAs($directory, 'thumbnail-'.Str::uuid().'.webp', 'public');

        $model->update([
            'profile_photo_path' => $photoPath,
            'profile_thumbnail_path' => $thumbnailPath,
        ]);

        return response()->json([
            'message' => 'عکس با موفقیت ذخیره شد.',
            'resource' => $model->fresh(),
        ]);
    }

    private function normalizeSalesBonusTiers(array $tiers): array
    {
        return collect($tiers)->map(fn ($tier) => [
            'sales_from' => max(0, (int) ($tier['sales_from'] ?? 0)),
            'salary_addition' => max(0, (int) ($tier['salary_addition'] ?? 0)),
        ])->filter(fn ($tier) => $tier['sales_from'] > 0 && $tier['salary_addition'] > 0)
          ->sortBy('sales_from')->values()->all();
    }
}
