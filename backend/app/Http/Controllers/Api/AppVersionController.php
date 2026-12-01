<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\AppVersionPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AppVersionController extends Controller
{
    /** وضعیت نسخه برای مرورگر (بدون ورود هم در دسترس است؛ اطلاعات محرمانه ندارد). */
    public function show(): JsonResponse
    {
        return response()->json(AppVersionPolicy::publicPayload())
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    /**
     * نسخهٔ برنامهٔ هر کاربر در پنل مرکزی دیده می‌شود تا معلوم باشد کدام سایت/کاربر قدیمی مانده
     * یا به‌روزرسانی‌اش بارها ناموفق بوده است.
     */
    public function report(Request $request): JsonResponse
    {
        $data = $request->validate([
            'version' => ['required', 'string', 'max:20'],
            'build_time' => ['nullable', 'string', 'max:40'],
            'reload_failed' => ['nullable', 'boolean'],
        ]);
        if (! AppVersionPolicy::isValid($data['version'])) {
            return response()->json(['message' => 'نسخه نامعتبر است.'], 422);
        }

        $tenantId = (string) tenant('id');
        $user = $request->user();
        $table = DB::connection(config('tenancy.database.central_connection'))->table('central_client_versions');
        $key = ['tenant_id' => $tenantId, 'user_id' => (int) ($user?->id ?? 0)];
        $existing = $table->where($key)->first();
        $failed = (bool) ($data['reload_failed'] ?? false);
        $values = [
            'user_name' => mb_substr((string) ($user?->name ?? ''), 0, 190) ?: null,
            'version' => $data['version'],
            'build_time' => $data['build_time'] ?? null,
            'last_seen_at' => now(),
            'updated_at' => now(),
        ];
        if ($failed) {
            $values['reload_failures'] = (int) ($existing->reload_failures ?? 0) + 1;
            $values['last_failure_at'] = now();
        } elseif ($existing && $existing->version !== $data['version']) {
            // به نسخهٔ دیگری رسید؛ خطاهای به‌روزرسانی قبلی دیگر معنی ندارد.
            $values['reload_failures'] = 0;
        }

        $existing
            ? $table->where('id', $existing->id)->update($values)
            : $table->insert([...$key, ...$values, 'created_at' => now()]);

        return response()->json(['ok' => true]);
    }
}
