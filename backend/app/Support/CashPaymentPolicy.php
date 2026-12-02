<?php

namespace App\Support;

use App\Models\AppSetting;

/**
 * پرداخت نقدی به حساب بانکی نمی‌رود؛ پس کاربر حساب انتخاب نمی‌کند و مبلغ به «صندوق» هر مرکز ثبت می‌شود.
 *
 * هر مرکز می‌تواند در تنظیمات پرداخت مشخص کند کدام روش‌ها نقدی‌اند و حساب صندوقش چیست. تا وقتی
 * تنظیم نکرده، همان قاعدهٔ قبلی گزارش‌ها (روشی که «نقد» در نامش دارد) اعمال می‌شود و برای حساب،
 * حسابی که «صندوق» در نامش دارد یا «صندوق نقدی» استفاده می‌شود. این‌طور مراکز فعلی بدون هیچ
 * تنظیمی همان رفتار قبلی گزارش‌ها را دارند.
 */
class CashPaymentPolicy
{
    public const METHODS_KEY = 'payment_cash_methods';
    public const ACCOUNT_KEY = 'payment_cash_account';
    public const DEFAULT_ACCOUNT = 'صندوق نقدی';

    private const NEVER_CASH = ['بیعانه / کیف پول', 'کیف پول'];

    /** روش‌های تنظیم‌شده، یا null وقتی مرکز هنوز چیزی ذخیره نکرده (حالت خودکار). */
    public static function configuredMethods(): ?array
    {
        $raw = AppSetting::getByKey(self::METHODS_KEY);
        if ($raw === null || $raw === '') return null;
        $decoded = json_decode((string) $raw, true);

        return is_array($decoded) ? self::clean($decoded) : null;
    }

    public static function isCash(?string $method, ?array $configured = null, bool $useSettings = true): bool
    {
        $method = trim((string) $method);
        if ($method === '' || in_array($method, self::NEVER_CASH, true)) return false;
        if ($configured === null && $useSettings) $configured = self::configuredMethods();
        if ($configured !== null) return in_array($method, $configured, true);

        return str_contains($method, 'نقد');
    }

    /** روش‌های نقدیِ فهرست روش‌های پرداخت (تنظیم‌شده یا تشخیص خودکار). */
    public static function cashMethods(array $methods, ?array $configured): array
    {
        return array_values(array_filter(
            self::clean($methods),
            fn ($method) => self::isCash($method, $configured, false),
        ));
    }

    public static function defaultAccount(array $accounts): string
    {
        foreach (self::clean($accounts) as $account) {
            if (str_contains($account, 'صندوق')) return $account;
        }

        return self::DEFAULT_ACCOUNT;
    }

    public static function configuredAccount(): ?string
    {
        $account = trim((string) AppSetting::getByKey(self::ACCOUNT_KEY, ''));

        return $account !== '' ? mb_substr($account, 0, 100) : null;
    }

    public static function account(?array $accounts = null): string
    {
        if ($configured = self::configuredAccount()) return $configured;
        if ($accounts === null) {
            $decoded = json_decode((string) AppSetting::getByKey('payment_accounts', '[]'), true);
            $accounts = is_array($decoded) ? $decoded : [];
        }

        return self::defaultAccount($accounts);
    }

    /**
     * حسابی که باید ذخیره شود: اگر کاربر حسابی انتخاب کرده همان می‌ماند (نسخه‌های قدیمی صفحه
     * همچنان حساب می‌فرستند)، و اگر روش نقدی است و حساب خالی است، حساب صندوق مرکز.
     */
    public static function resolveAccount(?string $method, ?string $account): ?string
    {
        $account = trim((string) $account);
        if ($account !== '') return $account;

        return self::isCash($method) ? self::account() : null;
    }

    private static function clean(array $values): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn ($value) => is_scalar($value) ? trim((string) $value) : '',
            $values,
        ), fn ($value) => $value !== '')));
    }
}
