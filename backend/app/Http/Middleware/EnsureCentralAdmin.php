<?php

namespace App\Http\Middleware;

use App\Support\CentralPermissions;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureCentralAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('central');
        // حساب غیرفعال همان لحظه بیرون می‌رود، حتی اگر از قبل وارد شده باشد.
        if ($guard->check() && ! $guard->user()->is_active) {
            $guard->logout();
        }
        abort_unless($guard->check(), 401, 'ورود به پنل مدیریت لازم است.');
        abort_unless(
            CentralPermissions::allows($guard->user(), $request->method(), $request->route()->uri()),
            403,
            'به این بخش دسترسی ندارید.',
        );

        return $next($request);
    }
}
