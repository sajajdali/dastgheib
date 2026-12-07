<?php

namespace App\Support;

use App\Models\Tenant;

/**
 * دو لوگوی پیش‌فرض محصول: سلاک طب و نئون.
 * لوگوی آپلودشدهٔ کلینیک همیشه بر هر دو اولویت دارد.
 */
class TenantBrand
{
    public const SALAK = 'salak';

    public const NEON = 'neon';

    public const DEFAULT = self::SALAK;

    public const OPTIONS = [self::SALAK, self::NEON];

    public static function normalize(?string $brand): string
    {
        $value = strtolower(trim((string) $brand));

        return in_array($value, self::OPTIONS, true) ? $value : self::DEFAULT;
    }

    public static function fromTenant(?Tenant $tenant): string
    {
        if (! $tenant) {
            return self::DEFAULT;
        }

        return self::normalize($tenant->default_brand ?? null);
    }

    public static function assetPath(string $brand, string $variant = 'emblem'): string
    {
        $brand = self::normalize($brand);

        if ($brand === self::NEON) {
            return '/assets/neon-logo.png';
        }

        return $variant === 'logo'
            ? '/assets/salak-teb-logo.png'
            : '/assets/salak-teb-emblem.png';
    }

    public static function label(string $brand): string
    {
        return self::normalize($brand) === self::NEON ? 'نئون' : 'سلاک طب';
    }
}
