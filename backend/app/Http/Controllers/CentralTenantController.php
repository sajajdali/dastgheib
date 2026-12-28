<?php

namespace App\Http\Controllers;

use App\Models\CentralStoreTermAcceptance;
use App\Models\CentralTenantProvision;
use App\Models\CentralTenantSubscription;
use App\Models\Tenant;
use App\Services\ModuleSubscriptionService;
use App\Services\TenantProvisioningService;
use App\Services\TenantStorageService;
use App\Services\TenantSubscriptionService;
use App\Support\TenantBrand;
use Database\Seeders\CompleteDemoDataSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Stancl\Tenancy\Database\Models\Domain;
use Throwable;

class CentralTenantController extends Controller
{
    public function __construct(
        private readonly ModuleSubscriptionService $subscriptions,
        private readonly TenantStorageService $storage,
        private readonly TenantSubscriptionService $tenantSubscriptions,
        private readonly TenantProvisioningService $provisioning,
    )
    {
    }

    public function index(): JsonResponse
    {
        $provisions = CentralTenantProvision::query()
            ->unfinished()
            ->latest('id')
            ->get();
        $provisionByTenant = $provisions->keyBy('tenant_id');

        $tenants = Tenant::query()
            ->with('domains')
            ->orderByDesc('created_at')
            ->get()
            ->map(function (Tenant $tenant) use ($provisionByTenant) {
                try {
                    $data = $this->tenantData($tenant);
                } catch (Throwable $exception) {
                    report($exception);
                    $data = $this->pendingTenantData($tenant);
                }
                $provision = $provisionByTenant->get($tenant->getTenantKey());
                $data['provision'] = $provision?->toPublicArray();

                return $data;
            });

        return response()->json([
            'tenants' => $tenants,
            'provisions' => $provisions->map->toPublicArray()->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9][a-z0-9_-]*$/', Rule::unique('tenants', 'id')],
            'name' => ['required', 'string', 'max:255'],
            'domain' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9.-]+$/', Rule::unique('domains', 'domain')],
            'owner_username' => ['required', 'string', 'max:255'],
            'owner_password' => ['required', 'string', 'min:4', 'max:255'],
            'owner_name' => ['nullable', 'string', 'max:255'],
            'seed' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'string', Rule::in(['active', 'inactive'])],
            'plan_id' => ['nullable', 'integer', 'exists:central_billing_plans,id'],
            'user_count' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'storage_quota_gb' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'module_ids' => ['sometimes', 'array'],
            'module_ids.*' => ['string', 'max:120'],
            'ai_assistant_enabled' => ['sometimes', 'boolean'],
            'default_brand' => ['sometimes', 'string', Rule::in(TenantBrand::OPTIONS)],
        ], [
            'owner_username.required' => 'نام کاربری مالک سایت الزامی است.',
            'owner_password.required' => 'رمز عبور مالک سایت الزامی است.',
            'owner_password.min' => 'رمز عبور مالک باید حداقل ۴ کاراکتر باشد.',
        ]);

        $provision = $this->provisioning->queue($data);

        return response()->json([
            'message' => 'ساخت سایت شروع شد.',
            'provision' => $provision->toPublicArray(),
        ], 202);
    }

    public function provisions(): JsonResponse
    {
        return response()->json([
            'provisions' => CentralTenantProvision::query()
                ->unfinished()
                ->latest('id')
                ->get()
                ->map->toPublicArray()
                ->values(),
        ]);
    }

    public function showProvision(CentralTenantProvision $provision): JsonResponse
    {
        $payload = ['provision' => $provision->fresh()->toPublicArray()];
        if ($provision->status === CentralTenantProvision::STATUS_COMPLETED) {
            $tenant = Tenant::query()->with('domains')->find($provision->tenant_id);
            if ($tenant) {
                $payload['tenant'] = $this->tenantData($tenant);
                $payload['message'] = 'سیستم جدید ساخته شد.';
            }
        }

        return response()->json($payload);
    }

    public function retryProvision(CentralTenantProvision $provision): JsonResponse
    {
        $provision = $this->provisioning->retry($provision);

        return response()->json([
            'message' => 'ساخت سایت دوباره شروع شد.',
            'provision' => $provision->toPublicArray(),
        ], 202);
    }

    public function update(Request $request, Tenant $tenant): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'status' => ['sometimes', 'required', 'string', Rule::in(['active', 'inactive'])],
            'plan_id' => ['sometimes', 'nullable', 'integer', 'exists:central_billing_plans,id'],
            'user_count' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'storage_quota_gb' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'module_ids' => ['sometimes', 'array'],
            'module_ids.*' => ['string', 'max:120'],
            'ai_assistant_enabled' => ['sometimes', 'boolean'],
            'default_brand' => ['sometimes', 'string', Rule::in(TenantBrand::OPTIONS)],
        ]);

        if (array_key_exists('default_brand', $data)) {
            $data['default_brand'] = TenantBrand::normalize($data['default_brand']);
        }

        if (array_key_exists('module_ids', $data)) {
            $data['module_ids'] = Tenant::withBaseModules($data['module_ids']);
            $data['ai_assistant_enabled'] = in_array('ai_assistant', $data['module_ids'], true);
        } elseif (array_key_exists('ai_assistant_enabled', $data)) {
            $modules = $tenant->module_ids ?? [];
            $data['module_ids'] = Tenant::withBaseModules($data['ai_assistant_enabled']
                ? [...$modules, 'ai_assistant']
                : array_values(array_diff($modules, ['ai_assistant'])));
        }

        if (array_key_exists('user_count', $data)) {
            $actualUsers = $this->tenantSubscriptions->actualActiveUsers($tenant);
            if ((int) $data['user_count'] < $actualUsers) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'user_count' => "ظرفیت کاربران نمی‌تواند کمتر از {$actualUsers} کاربر فعال فعلی باشد.",
                ]);
            }
        }

        $quotaGb = $data['storage_quota_gb'] ?? null;
        unset($data['storage_quota_gb']);
        $tenant->update($data);
        if ($quotaGb !== null) {
            $this->storage->ensureRow($tenant->getTenantKey());
            DB::connection(config('tenancy.database.central_connection'))
                ->table('central_tenant_storage')->where('tenant_id', $tenant->getTenantKey())
                ->update(['base_quota_bytes' => (int) $quotaGb * TenantStorageService::GIB, 'updated_at' => now()]);
        }
        if (array_key_exists('plan_id', $data) || array_key_exists('user_count', $data)) {
            $this->tenantSubscriptions->assignFromCentral(
                $tenant->fresh(),
                $tenant->plan_id ?? null,
                (int) ($tenant->user_count ?? 1),
            );
        }

        return response()->json([
            'message' => 'سیستم به‌روزرسانی شد.',
            'tenant' => $this->tenantData($tenant->fresh('domains')),
        ]);
    }

    public function storeDomain(Request $request, Tenant $tenant): JsonResponse
    {
        $data = $request->validate([
            'domain' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9.-]+$/', Rule::unique('domains', 'domain')],
        ]);

        $tenant->domains()->create(['domain' => Str::lower($data['domain'])]);

        return response()->json([
            'message' => 'دامنه اضافه شد.',
            'tenant' => $this->tenantData($tenant->fresh('domains')),
        ], 201);
    }

    public function destroyDomain(Tenant $tenant, Domain $domain): JsonResponse
    {
        abort_unless($domain->tenant_id === $tenant->getTenantKey(), 404);

        $domain->delete();

        return response()->json([
            'message' => 'دامنه حذف شد.',
            'tenant' => $this->tenantData($tenant->fresh('domains')),
        ]);
    }

    public function destroy(Tenant $tenant): JsonResponse
    {
        $tenant->delete();

        return response()->json(['message' => 'سیستم و دیتابیس tenant حذف شد.']);
    }

    public function seedDemoData(Tenant $tenant): JsonResponse
    {
        tenancy()->initialize($tenant);

        try {
            app(CompleteDemoDataSeeder::class)->run();

            $summary = [
                'users' => DB::table('users')->count(),
                'patients' => DB::table('patients')->count(),
                'appointments' => DB::table('appointments')->where('source', 'دمو کامل')->count(),
                'doctors' => DB::table('doctors')->where('name', 'like', '%دمو%')->count(),
                'staff' => DB::table('staff')->where('name', 'like', '%دمو%')->count(),
                'payroll_lines' => DB::table('resource_earning_lines')->whereIn('month', ['1405-05', '1405-06'])->count(),
            ];
        } finally {
            tenancy()->end();
        }

        return response()->json([
            'message' => 'دیتای تستی کامل برای این سایت ساخته شد.',
            'summary' => $summary,
            'tenant' => $this->tenantData($tenant->fresh('domains')),
        ]);
    }

    public function approveSubscription(CentralTenantSubscription $subscription): JsonResponse
    {
        $subscription = $this->tenantSubscriptions->approvePending($subscription);
        $this->syncAcceptanceStatus($subscription, 'paid');
        $tenant = Tenant::query()->findOrFail($subscription->tenant_id);

        return response()->json([
            'message' => 'پرداخت تأیید و اشتراک فعال شد.',
            'tenant' => $this->tenantData($tenant->fresh('domains')),
        ]);
    }

    public function rejectSubscription(CentralTenantSubscription $subscription): JsonResponse
    {
        $subscription = $this->tenantSubscriptions->rejectPending($subscription);
        $this->syncAcceptanceStatus($subscription, 'rejected');
        $tenant = Tenant::query()->findOrFail($subscription->tenant_id);

        return response()->json([
            'message' => 'درخواست تمدید رد شد.',
            'tenant' => $this->tenantData($tenant->fresh('domains')),
        ]);
    }

    private function tenantData(Tenant $tenant): array
    {
        if (! $this->tenantDatabaseReady($tenant)) {
            return $this->pendingTenantData($tenant);
        }

        $storage = $this->storage->summary($tenant->getTenantKey());
        if (! $storage['scanned_at']) {
            $storage = $this->storage->reconcileTenant($tenant);
        }

        return [
            'id' => $tenant->getTenantKey(),
            'name' => $tenant->name ?? $tenant->getTenantKey(),
            'status' => $tenant->status ?? 'active',
            'database' => $tenant->database()->getName(),
            'plan_id' => $tenant->plan_id ?? null,
            'user_count' => $tenant->user_count ?? 1,
            'storage' => $storage,
            'module_ids' => $this->subscriptions->enabledModuleIds($tenant->getTenantKey()),
            'ai_assistant_enabled' => $tenant->assistantEnabled(),
            'default_brand' => TenantBrand::fromTenant($tenant),
            'brand_logo' => TenantBrand::assetPath(TenantBrand::fromTenant($tenant)),
            'module_subscriptions' => $this->moduleSubscriptions($tenant),
            'subscription' => $this->tenantSubscriptions->statusData($tenant),
            'domains' => $tenant->domains
                ->map(fn (Domain $domain) => [
                    'id' => $domain->id,
                    'domain' => $domain->domain,
                    'url' => $this->domainUrl($domain->domain),
                ])
                ->values(),
            'created_at' => optional($tenant->created_at)->toDateTimeString(),
        ];
    }

    private function pendingTenantData(Tenant $tenant): array
    {
        $storage = $this->storage->summary($tenant->getTenantKey());

        return [
            'id' => $tenant->getTenantKey(),
            'name' => $tenant->name ?? $tenant->getTenantKey(),
            'status' => $tenant->status ?? 'active',
            'database' => $tenant->database()->getName(),
            'plan_id' => $tenant->plan_id ?? null,
            'user_count' => $tenant->user_count ?? 1,
            'storage' => $storage,
            'module_ids' => Tenant::withBaseModules($tenant->module_ids ?? []),
            'ai_assistant_enabled' => $tenant->assistantEnabled(),
            'default_brand' => TenantBrand::fromTenant($tenant),
            'brand_logo' => TenantBrand::assetPath(TenantBrand::fromTenant($tenant)),
            'module_subscriptions' => [],
            'subscription' => null,
            'domains' => $tenant->domains
                ->map(fn (Domain $domain) => [
                    'id' => $domain->id,
                    'domain' => $domain->domain,
                    'url' => $this->domainUrl($domain->domain),
                ])
                ->values(),
            'created_at' => optional($tenant->created_at)->toDateTimeString(),
            'provisioning' => true,
        ];
    }

    private function tenantDatabaseReady(Tenant $tenant): bool
    {
        try {
            return $tenant->database()->manager()->databaseExists($tenant->database()->getName());
        } catch (Throwable) {
            return false;
        }
    }

    private function domainUrl(string $domain): string
    {
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';

        return $scheme.'://'.$domain.'/';
    }

    private function syncAcceptanceStatus(CentralTenantSubscription $subscription, string $status): void
    {
        $acceptance = CentralStoreTermAcceptance::query()
            ->where('tenant_id', $subscription->tenant_id)
            ->where('status', 'pending')
            ->latest('id')
            ->get()
            ->first(fn (CentralStoreTermAcceptance $item) => collect($item->items)
                ->contains(fn (array $line) => (int) ($line['subscription_id'] ?? 0) === (int) $subscription->id));
        if (! $acceptance) return;

        $acceptance->update([
            'status' => $status,
            'paid_at' => $status === 'paid' ? now() : null,
        ]);
    }

    private function moduleSubscriptions(Tenant $tenant): array
    {
        return \App\Models\CentralModuleSubscription::query()
            ->where('tenant_id', $tenant->getTenantKey())
            ->where('status', \App\Models\CentralModuleSubscription::STATUS_ACTIVE)
            ->orderByRaw('expires_at is null desc')
            ->orderBy('expires_at')
            ->get()
            ->map(fn ($subscription) => [
                'id' => $subscription->id,
                'module_key' => $subscription->module_key,
                'module_title' => $subscription->module_title,
                'billing_period' => $subscription->billing_period,
                'duration_days' => $subscription->duration_days,
                'price_paid' => $subscription->price_paid,
                'starts_at' => optional($subscription->starts_at)->toDateTimeString(),
                'expires_at' => optional($subscription->expires_at)->toDateTimeString(),
                'status' => $subscription->status,
            ])
            ->values()
            ->all();
    }
}
