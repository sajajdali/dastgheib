<?php

namespace App\Support;

use App\Models\CentralAdmin;
use Illuminate\Support\Str;

/** دسترسی‌های پنل مدیریت مرکزی و نگاشت مسیرهای central-api به آن‌ها. */
final class CentralPermissions
{
    public const LABELS = [
        'podcast' => 'پادکست: گذاشتن و ویرایش اپیزود، بنر و برچسب',
        'podcast_settings' => 'پادکست: دسترسی مراکز و انتشار عمومی',
        'dashboard' => 'داشبورد (خلاصهٔ همهٔ سایت‌ها، فقط دیدن)',
        'sites' => 'ثبت و مدیریت سایت‌ها و اشتراک‌ها',
        'packages' => 'بسته‌های زمانی و تعرفهٔ کاربران',
        'storage' => 'فضای ذخیره‌سازی',
        'discounts' => 'کدهای تخفیف',
        'storeTerms' => 'قوانین و مقررات فروشگاه',
        'modules' => 'ماژول‌های نوبت‌دهی و قیمت آن‌ها',
        'ai' => 'هوش مصنوعی: موجودی، شارژ و گزارش مصرف',
        'appVersion' => 'نسخهٔ نرم‌افزار و به‌روزرسانی اجباری',
        'serviceTickets' => 'پشتیبانی‌های سرویس',
        'lawyer' => 'وکیل‌یار',
        'calendar' => 'تعطیلات و مناسبت‌ها',
    ];

    /** [متد، الگوی مسیر، دسترسی‌هایی که یکی از آن‌ها کافی است]؛ اولین مورد منطبق ملاک است. */
    private const RULES = [
        ['*', 'podcast/settings', ['podcast_settings']],
        ['*', 'podcast', ['podcast']],
        ['*', 'podcast/*', ['podcast']],
        ['GET', 'billing', ['packages', 'discounts', 'sites', 'dashboard']],
        ['*', 'billing/plans*', ['packages']],
        ['*', 'billing/user-pricing', ['packages']],
        ['*', 'billing/discounts*', ['discounts']],
        ['*', 'store-terms', ['storeTerms']],
        ['GET', 'modules', ['modules', 'sites']],
        ['*', 'modules', ['modules']],
        ['GET', 'tenants', ['sites', 'dashboard']],
        ['GET', 'tenants/provisions', ['sites']],
        ['GET', 'tenants/provisions/*', ['sites']],
        ['*', 'tenants*', ['sites']],
        ['*', 'subscriptions/*', ['sites']],
        ['*', 'storage/tenants/*', ['sites', 'storage']],
        ['*', 'storage*', ['storage']],
        ['*', 'app-version', ['appVersion']],
        ['*', 'calendar/*', ['calendar']],
        ['GET', 'service-tickets', ['serviceTickets', 'dashboard']],
        ['*', 'service-tickets/*', ['serviceTickets']],
        ['*', 'lawyer-assistant*', ['lawyer']],
        ['*', 'ai', ['ai']],
        ['*', 'ai/*', ['ai']],
    ];

    /** مسیری که قانونی ندارد (مثل مدیریت کاربران پنل) فقط برای مدیر با دسترسی کامل باز است. */
    public static function allows(CentralAdmin $admin, string $method, string $routeUri): bool
    {
        $path = Str::after($routeUri, 'central-api/');
        if ($admin->is_super || in_array($path, ['me', 'logout'], true)) {
            return true;
        }

        $method = $method === 'HEAD' ? 'GET' : $method;
        foreach (self::RULES as [$ruleMethod, $pattern, $permissions]) {
            if (($ruleMethod === '*' || $ruleMethod === $method) && Str::is($pattern, $path)) {
                return array_intersect($permissions, $admin->permissions ?? []) !== [];
            }
        }

        return false;
    }
}
