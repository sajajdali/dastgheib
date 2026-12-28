<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** داشبورد وابسته به ماژول؛ بیرون از tenant (دستورها و تست‌ها) محدودیتی نیست. */
class EnsureReportModuleEnabled
{
    public function __construct(private readonly EnsureTenantModuleEnabled $gate)
    {
    }

    public function handle(Request $request, Closure $next, string $moduleKey): Response
    {
        return tenant() ? $this->gate->handle($request, $next, $moduleKey) : $next($request);
    }
}
