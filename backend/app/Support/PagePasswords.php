<?php

namespace App\Support;

use App\Models\LandingPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

/**
 * رمز عبور صفحهٔ عمومی لندینگ/فرم: هش در ستون page_password، باز کردن با کوکی کوتاه‌عمر
 * مخصوص همان صفحه (نه ورود ادمین).
 */
class PagePasswords
{
    /** عمر کوکی باز بودن صفحه (دقیقه). */
    public const UNLOCK_MINUTES = 720;

    public static function supported(): bool
    {
        return Schema::hasTable('landing_pages')
            && Schema::hasColumn('landing_pages', 'password_protected')
            && Schema::hasColumn('landing_pages', 'page_password');
    }

    public static function isProtected(LandingPage $page): bool
    {
        return self::supported()
            && (bool) $page->password_protected
            && filled($page->page_password);
    }

    public static function hasPassword(LandingPage $page): bool
    {
        return self::supported() && filled($page->page_password);
    }

    /** پرچم‌های امن برای پاسخ ادمین (بدون هش یا متن رمز). */
    public static function adminFlags(LandingPage $page): array
    {
        if (! self::supported()) {
            return ['password_protected' => false, 'has_password' => false];
        }

        return [
            'password_protected' => (bool) $page->password_protected,
            'has_password' => filled($page->page_password),
        ];
    }

    /**
     * اعمال تنظیمات رمز از درخواست ذخیرهٔ صفحه.
     * password فقط وقتی پر باشد هش می‌شود؛ clear_password هش را پاک می‌کند.
     */
    public static function applyFromRequest(LandingPage $page, array $data): void
    {
        if (! self::supported()) {
            return;
        }

        if (array_key_exists('password_protected', $data)) {
            $page->password_protected = (bool) $data['password_protected'];
        }

        if (! empty($data['clear_password'])) {
            $page->page_password = null;
        } elseif (array_key_exists('password', $data) && is_string($data['password']) && $data['password'] !== '') {
            $page->page_password = Hash::make($data['password']);
        }

        // بدون رمز ذخیره‌شده، محافظت عملاً خاموش است.
        if ($page->password_protected && ! filled($page->page_password)) {
            $page->password_protected = false;
        }
        if (! $page->password_protected) {
            // خاموش کردن گیت؛ هش را نگه می‌داریم تا با روشن کردن دوباره همان رمز بماند، مگر clear_password.
        }
    }

    public static function checkPassword(LandingPage $page, string $plain): bool
    {
        if (! filled($page->page_password)) {
            return false;
        }

        return Hash::check($plain, $page->page_password);
    }

    public static function isUnlocked(Request $request, LandingPage $page): bool
    {
        if (! self::isProtected($page)) {
            return true;
        }
        $token = (string) $request->cookie(self::cookieName($page));

        return $token !== '' && hash_equals(self::unlockToken($page), $token);
    }

    public static function unlockCookie(LandingPage $page): SymfonyCookie
    {
        return Cookie::make(
            self::cookieName($page),
            self::unlockToken($page),
            self::UNLOCK_MINUTES,
            '/',
            null,
            null,
            true,
            false,
            'lax'
        );
    }

    public static function forgetCookie(LandingPage $page): SymfonyCookie
    {
        return Cookie::forget(self::cookieName($page));
    }

    public static function cookieName(LandingPage $page): string
    {
        return 'lp_unlock_'.$page->id;
    }

    /** توکن وابسته به هش فعلی؛ با تغییر رمز، کوکی‌های قبلی باطل می‌شوند. */
    public static function unlockToken(LandingPage $page): string
    {
        return hash_hmac('sha256', $page->id.'|'.(string) $page->page_password, (string) config('app.key'));
    }
}
