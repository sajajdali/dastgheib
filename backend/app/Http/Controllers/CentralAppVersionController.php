<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Support\AppVersionPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CentralAppVersionController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json($this->payload());
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'min_version' => ['nullable', 'string', 'max:20'],
            'enforce' => ['required', 'boolean'],
            'message' => ['nullable', 'string', 'max:500'],
        ]);
        $min = trim((string) ($data['min_version'] ?? '')) ?: null;
        if ($min !== null && ! AppVersionPolicy::isValid($min)) {
            return response()->json(['message' => 'نسخه را به شکل ۱.۰.۵ وارد کنید (سه عدد با نقطه).', 'errors' => ['min_version' => ['قالب نسخه نادرست است.']]], 422);
        }
        if ($data['enforce'] && $min === null) {
            return response()->json(['message' => 'برای اجباری کردن، حداقل نسخه را وارد کنید.', 'errors' => ['min_version' => ['حداقل نسخه لازم است.']]], 422);
        }
        $deployed = AppVersionPolicy::deployed();
        if ($data['enforce'] && ! $deployed) {
            return response()->json(['message' => 'نسخهٔ منتشرشده روی سرور معلوم نیست (version.json پیدا نشد)؛ اول فرانت را deploy کنید.'], 422);
        }
        if ($min !== null && $deployed && version_compare($min, $deployed['version'], '>')) {
            return response()->json([
                'message' => "حداقل نسخه نمی‌تواند از نسخهٔ منتشرشده ({$deployed['version']}) بالاتر باشد؛ وگرنه هیچ‌کس نمی‌تواند به آن برسد.",
                'errors' => ['min_version' => ['بالاتر از نسخهٔ منتشرشده است.']],
            ], 422);
        }

        AppVersionPolicy::save([
            'min_version' => $min,
            'enforce' => (bool) $data['enforce'],
            'message' => trim((string) ($data['message'] ?? '')) ?: null,
            'updated_by' => (string) ($request->user('central')?->name ?? $request->user()?->name ?? ''),
        ]);

        return response()->json(['message' => $data['enforce'] ? 'به‌روزرسانی اجباری فعال شد.' : 'تنظیمات نسخه ذخیره شد.', ...$this->payload()]);
    }

    private function payload(): array
    {
        $settings = AppVersionPolicy::settings();
        $deployed = AppVersionPolicy::deployed();
        $names = Tenant::query()->get()->mapWithKeys(fn (Tenant $tenant) => [$tenant->getTenantKey() => (string) ($tenant->name ?? $tenant->getTenantKey())]);
        $latest = $deployed['version'] ?? null;
        $clients = DB::connection(config('tenancy.database.central_connection'))->table('central_client_versions')
            ->where('last_seen_at', '>=', now()->subDays(30))
            ->orderByDesc('last_seen_at')->limit(500)->get()
            ->map(fn ($row) => [
                'tenant_id' => $row->tenant_id,
                'tenant_name' => $names[$row->tenant_id] ?? $row->tenant_id,
                'user_name' => $row->user_name,
                'version' => $row->version,
                'outdated' => $latest !== null && version_compare($row->version, $latest, '<'),
                'reload_failures' => (int) $row->reload_failures,
                'last_failure_at' => $row->last_failure_at,
                'last_seen_at' => $row->last_seen_at,
            ])->all();

        return [
            'settings' => [
                'min_version' => $settings->min_version,
                'enforce' => (bool) $settings->enforce,
                'message' => $settings->message,
                'updated_by' => $settings->updated_by,
                'updated_at' => $settings->updated_at,
            ],
            'deployed' => $deployed,
            'effective_min_version' => AppVersionPolicy::effectiveMinimum($settings),
            'clients' => $clients,
        ];
    }
}
