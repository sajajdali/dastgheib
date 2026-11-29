<?php

namespace App\Support;

use App\Models\Appointment;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * دسترسی ستونی جدول نوبت‌دهی (appointments.columns.{key}.view / .edit).
 * همین قواعد در نمای تایم‌لاین و فرم جزئیات نوبت هم رعایت می‌شود، چون هر دو از همین API ذخیره و خوانده می‌شوند.
 *
 * - خواندن: ستونی که «مشاهده» ندارد از پاسخ سرور حذف/خالی می‌شود.
 * - نوشتن: ستونی که «ویرایش» ندارد از درخواست کنار گذاشته و مقدار ذخیره‌شدهٔ قبلی حفظ می‌شود.
 */
class AppointmentColumnAccess
{
    /** ستون جدول ⇐ فیلدهای مدل Appointment که آن ستون نمایش/ویرایش می‌کند. */
    public const COLUMNS = [
        'name' => ['lastname'],
        'gender' => ['gender'],
        'phone' => ['phone', 'referrer_phone'],
        'file_number' => ['file_number'],
        'time' => ['time', 'duration_minutes'],
        'status' => ['status', 'arrived_at', 'wait_minutes'],
        'source' => ['source', 'campaign_id', 'referrer_type', 'referrer_id', 'referrer_name'],
        'description' => ['description'],
        'done' => ['done', 'completed_at'],
        'services' => ['services', 'service_types', 'doctor', 'consultant'],
        'payment_link' => ['payment_link', 'payment_link_sent_count', 'payment_link_last_sent_at'],
        'appointment_sms' => ['appointment_sms'],
        'info_sms' => ['info_sms', 'completion_sms_statuses'],
        'amount' => ['amount', 'original_amount', 'debt', 'discount', 'payment_method', 'payment_account',
            'payment_details', 'wallet_applied', 'referral_score', 'referral_commission_type',
            'referral_commission_value', 'wallet_balance', 'patient_outstanding_debt'],
        'photo_status' => ['before_photo_taken_at', 'before_photo_taken_by_id', 'before_photo_taken_by_name',
            'after_photo_taken_at', 'after_photo_taken_by_id', 'after_photo_taken_by_name'],
    ];

    /** کلیدهای مالی داخل هر خدمت که بدون دسترسی ستون «مبلغ» نباید به مرورگر برسند. */
    private const SERVICE_MONEY_KEYS = ['price', 'unit_price', 'amount', 'total', 'final_price', 'discount',
        'discount_amount', 'discount_value', 'net', 'net_amount', 'commission', 'doctor_commission',
        'staff_commission', 'cost', 'material_cost', 'surcharge', 'original_amount'];

    public static function canView(?User $user, string $column): bool
    {
        // شماره تماس در نمای تایم‌لاین مجوز مستقل دارد؛ هر کدام باشد شماره به مرورگر می‌رسد
        // و خود نماها تصمیم می‌گیرند کجا نشانش دهند.
        if ($column === 'phone' && $user?->can('appointments.timeline.phone')) return true;

        return (bool) $user?->can("appointments.columns.{$column}.view");
    }

    public static function canEdit(?User $user, string $column): bool
    {
        return (bool) $user?->can("appointments.columns.{$column}.edit");
    }

    /** ثبت نوبت جدید فقط با «افزودن نوبت» در یکی از دو نما؛ تغییر نوبت موجود با «ویرایش» یکی از دو نما. */
    public static function assertCanWrite(?User $user, ?Appointment $previous): void
    {
        $allowed = $previous
            ? $user?->canAny(['appointments.update', 'appointments.timeline.update'])
            : $user?->canAny(['appointments.create', 'appointments.timeline.create']);
        abort_unless((bool) $allowed, 403, $previous ? 'اجازهٔ ویرایش نوبت را ندارید.' : 'اجازهٔ افزودن نوبت را ندارید.');
    }

    /** فیلدهای ستون‌های غیرقابل‌ویرایش را با مقدار قبلی جایگزین (یا برای نوبت جدید حذف) می‌کند. */
    public static function enforceWrite(?User $user, array $incoming, ?Appointment $previous): array
    {
        // کاربری که خدمات را تغییر می‌دهد ولی به ستون مالی دسترسی ندارد، تخفیف خطوط را نمی‌تواند عوض کند.
        if (self::canEdit($user, 'services') && ! self::canEdit($user, 'amount') && is_array($incoming['services'] ?? null)) {
            $previousLines = collect(is_array($previous?->services) ? $previous->services : [])
                ->filter(fn ($line) => is_array($line) && ! empty($line['line_id']))->keyBy('line_id');
            $incoming['services'] = array_map(function ($line) use ($previousLines) {
                if (! is_array($line)) return $line;
                $stored = $previousLines->get($line['line_id'] ?? null);
                foreach (['discount', 'adjustment_mode', 'discount_source', 'surcharge_for_doctor_commission'] as $key) {
                    if ($stored && array_key_exists($key, $stored)) $line[$key] = $stored[$key];
                    elseif ($key === 'discount') $line[$key] = 0;
                    else unset($line[$key]);
                }

                return $line;
            }, $incoming['services']);
        }

        foreach (self::COLUMNS as $column => $fields) {
            if (self::canEdit($user, $column)) continue;
            foreach ($fields as $field) {
                if (! array_key_exists($field, $incoming)) continue;
                if ($previous) {
                    $incoming[$field] = $previous->getAttribute($field);
                } else {
                    unset($incoming[$field]);
                }
            }
        }

        return $incoming;
    }

    /** پنهان‌سازی ستون‌های بدون «مشاهده» روی یک نوبت یا مجموعه‌ای از نوبت‌ها. */
    public static function hide(mixed $appointments, ?User $user): mixed
    {
        $hidden = collect(self::COLUMNS)->keys()->reject(fn ($column) => self::canView($user, $column))->values();
        if ($hidden->isEmpty()) return $appointments;

        $apply = function ($appointment) use ($hidden) {
            if (! $appointment instanceof Appointment) return $appointment;
            foreach ($hidden as $column) {
                foreach (self::COLUMNS[$column] as $field) {
                    $value = $appointment->getAttribute($field);
                    $appointment->setAttribute($field, match (true) {
                        is_array($value) => [],
                        is_bool($value) => false,
                        is_int($value), is_float($value) => 0,
                        default => null,
                    });
                }
            }
            if ($hidden->contains('amount') && is_array($appointment->services)) {
                $appointment->setAttribute('services', array_map(
                    fn ($service) => is_array($service) ? self::stripMoney($service) : $service,
                    $appointment->services,
                ));
            }

            return $appointment;
        };

        if ($appointments instanceof Appointment) return $apply($appointments);
        foreach ($appointments as $appointment) $apply($appointment);

        return $appointments;
    }

    public static function hideForRequest(mixed $appointments, Request $request): mixed
    {
        return self::hide($appointments, $request->user());
    }

    private static function stripMoney(array $service): array
    {
        foreach (self::SERVICE_MONEY_KEYS as $key) unset($service[$key]);
        foreach (['addons', 'items'] as $nested) {
            if (is_array($service[$nested] ?? null)) {
                $service[$nested] = array_map(fn ($item) => is_array($item) ? self::stripMoney($item) : $item, $service[$nested]);
            }
        }

        return $service;
    }
}
