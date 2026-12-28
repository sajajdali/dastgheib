<?php

namespace App\Http\Middleware;

use App\Services\PodcastSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** محتوای پادکست بین همهٔ مراکز مشترک است؛ مجوز نقش به‌تنهایی برای تغییر آن کافی نیست. */
class EnsurePodcastEditor
{
    public function __construct(private readonly PodcastSettings $settings)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->settings->canEdit((string) tenant('id')), 403, 'مدیریت محتوای پادکست برای این مرکز فعال نیست.');

        return $next($request);
    }
}
