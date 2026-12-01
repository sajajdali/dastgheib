<?php

namespace App\Http\Middleware;

use App\Support\AppVersionPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * وقتی در پنل مرکزی «به‌روزرسانی اجباری» روشن است، برنامهٔ قدیمی مرورگر نمی‌تواند چیزی ذخیره کند
 * (فقط درخواست‌های ثبت/ویرایش/حذف؛ دیدن اطلاعات آزاد است). وب‌هوک‌ها و API های بیرونی که از
 * مرورگرِ برنامه نمی‌آیند (بدون توکن XSRF و بدون هدر نسخه) محدود نمی‌شوند.
 */
class EnsureClientAppVersion
{
    private const EXEMPT_PATHS = ['api/app-version', 'api/app-version/*', 'api/connectivity', 'api/public/*', 'api/auth/*'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe() || $request->is(...self::EXEMPT_PATHS)) return $next($request);

        $fromApp = $request->headers->has(AppVersionPolicy::HEADER) || $request->headers->has('X-XSRF-TOKEN');
        if (! $fromApp) return $next($request);

        $minimum = AppVersionPolicy::effectiveMinimum();
        $client = $request->headers->get(AppVersionPolicy::HEADER);
        if (! AppVersionPolicy::isOutdated($client, $minimum)) return $next($request);

        return response()->json([
            'code' => 'app_version_outdated',
            'message' => 'نسخهٔ برنامهٔ شما قدیمی است و این تغییر ذخیره نشد. لطفاً برنامه را به‌روزرسانی کنید و دوباره ثبت کنید.',
            'min_version' => $minimum,
            'latest' => AppVersionPolicy::deployed()['version'] ?? null,
            'client_version' => AppVersionPolicy::isValid($client) ? $client : null,
        ], 426);
    }
}
