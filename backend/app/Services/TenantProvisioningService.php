<?php

namespace App\Services;

use App\Jobs\InitializeInventoryTags;
use App\Jobs\ProvisionTenantJob;
use App\Models\AppSetting;
use App\Models\CentralTenantProvision;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantBrand;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Stancl\Tenancy\Database\Models\Domain;
use Stancl\Tenancy\Jobs\CreateDatabase;
use Stancl\Tenancy\Jobs\MigrateDatabase;
use Throwable;

class TenantProvisioningService
{
    public function __construct(
        private readonly TenantStorageService $storage,
        private readonly TenantSubscriptionService $tenantSubscriptions,
    ) {
    }

    public function queue(array $data): CentralTenantProvision
    {
        $tenantId = Str::lower($data['id']);
        $domain = Str::lower($data['domain']);

        $this->assertAvailable($tenantId, $domain);

        $provision = CentralTenantProvision::query()->create([
            'tenant_id' => $tenantId,
            'domain' => $domain,
            'status' => CentralTenantProvision::STATUS_QUEUED,
            'stage' => 'queued',
            'progress' => 1,
            'stage_label' => 'در صف ساخت سایت',
            'payload' => Crypt::encryptString(json_encode([
                'id' => $tenantId,
                'name' => $data['name'],
                'domain' => $domain,
                'owner_username' => trim((string) $data['owner_username']),
                'owner_password' => (string) $data['owner_password'],
                'owner_name' => trim((string) ($data['owner_name'] ?? '')),
                'seed' => (bool) ($data['seed'] ?? true),
                'status' => $data['status'] ?? 'active',
                'plan_id' => $data['plan_id'] ?? null,
                'user_count' => (int) ($data['user_count'] ?? 1),
                'storage_quota_gb' => (int) ($data['storage_quota_gb'] ?? TenantStorageService::DEFAULT_BASE_QUOTA_GB),
                'module_ids' => $data['module_ids'] ?? [],
                'default_brand' => TenantBrand::normalize($data['default_brand'] ?? null),
            ], JSON_UNESCAPED_UNICODE)),
        ]);

        ProvisionTenantJob::dispatch($provision->id);
        $this->kick($provision->id);

        return $provision->fresh();
    }

    public function retry(CentralTenantProvision $provision): CentralTenantProvision
    {
        if ($provision->status === CentralTenantProvision::STATUS_COMPLETED) {
            throw ValidationException::withMessages([
                'provision' => 'این سایت قبلاً ساخته شده است.',
            ]);
        }

        if ($provision->status === CentralTenantProvision::STATUS_RUNNING) {
            return $provision;
        }

        $provision->forceFill([
            'status' => CentralTenantProvision::STATUS_QUEUED,
            'stage' => 'queued',
            'progress' => 1,
            'stage_label' => 'در صف ساخت سایت',
            'error' => null,
            'finished_at' => null,
        ])->save();

        ProvisionTenantJob::dispatch($provision->id);
        $this->kick($provision->id);

        return $provision->fresh();
    }

    public function run(int $provisionId): void
    {
        if (! $this->claim($provisionId)) {
            return;
        }

        try {
            $provision = CentralTenantProvision::query()->find($provisionId);
            if (! $provision || $provision->status === CentralTenantProvision::STATUS_COMPLETED) {
                return;
            }

            $payload = $this->payload($provision);

            $this->advance($provision, 'tenant', 8, 'ثبت مشخصات سایت');
            $tenant = $this->ensureTenant($payload);

            $this->advance($provision, 'database', 18, 'ساخت دیتابیس سایت');
            $this->ensureDatabase($tenant);

            $this->advance($provision, 'migrating', 35, 'آماده‌سازی جدول‌های سایت');
            (new MigrateDatabase($tenant))->handle();
            (new InitializeInventoryTags($tenant))->handle();

            $this->advance($provision, 'storage', 70, 'تنظیم فضای ذخیره‌سازی');
            $this->storage->ensureRow($tenant->getTenantKey());
            DB::connection(config('tenancy.database.central_connection'))
                ->table('central_tenant_storage')
                ->where('tenant_id', $tenant->getTenantKey())
                ->update([
                    'base_quota_bytes' => (int) $payload['storage_quota_gb'] * TenantStorageService::GIB,
                ]);

            $seeded = (bool) $payload['seed'];
            if ($seeded) {
                $this->advance($provision, 'seeding', 78, 'ساخت نقش‌ها و دسترسی‌های اولیه');
                Artisan::call('tenants:seed', [
                    '--tenants' => [$tenant->getTenantKey()],
                    '--force' => true,
                ]);
            }

            $this->advance($provision, 'owner', 88, 'ساخت حساب مالک سایت');
            $this->provisionOwnerAccount(
                $tenant,
                (string) $payload['owner_username'],
                (string) $payload['owner_password'],
                (string) $payload['owner_name'],
                $seeded,
            );

            $this->advance($provision, 'subscription', 95, 'ثبت اشتراک سایت');
            $this->tenantSubscriptions->assignFromCentral(
                $tenant->fresh(),
                $payload['plan_id'] ?? null,
                (int) $payload['user_count'],
            );

            $provision->forceFill([
                'status' => CentralTenantProvision::STATUS_COMPLETED,
                'stage' => 'completed',
                'progress' => 100,
                'stage_label' => 'سایت آماده است',
                'error' => null,
                'payload' => null,
                'finished_at' => now(),
            ])->save();
        } catch (Throwable $exception) {
            $this->markFailed($provisionId, $exception->getMessage());
            throw $exception;
        }
    }

    private function claim(int $provisionId): bool
    {
        $staleBefore = now()->subMinutes(30);

        return CentralTenantProvision::query()
            ->whereKey($provisionId)
            ->where(function ($query) use ($staleBefore) {
                $query->whereIn('status', [
                    CentralTenantProvision::STATUS_QUEUED,
                    CentralTenantProvision::STATUS_FAILED,
                ])->orWhere(function ($query) use ($staleBefore) {
                    $query->where('status', CentralTenantProvision::STATUS_RUNNING)
                        ->where('updated_at', '<', $staleBefore);
                });
            })
            ->update([
                'status' => CentralTenantProvision::STATUS_RUNNING,
                'error' => null,
                'started_at' => now(),
                'finished_at' => null,
                'updated_at' => now(),
            ]) === 1;
    }

    public function markFailed(int $provisionId, string $message): void
    {
        $provision = CentralTenantProvision::query()->find($provisionId);
        if (! $provision || $provision->status === CentralTenantProvision::STATUS_COMPLETED) {
            return;
        }

        $provision->forceFill([
            'status' => CentralTenantProvision::STATUS_FAILED,
            'stage' => 'failed',
            'stage_label' => 'ساخت سایت ناموفق بود',
            'error' => Str::limit($message, 1000),
            'finished_at' => now(),
        ])->save();
    }

    public function kick(?int $provisionId = null): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        $php = $this->cliBinary();
        if (! $php || ! function_exists('exec')) {
            return;
        }

        $idArg = $provisionId ? ' --id='.(int) $provisionId : '';
        $log = storage_path('logs/tenant-provision.log');
        $command = sprintf(
            'nohup %s %s tenants:provision-pending%s >> %s 2>&1 &',
            escapeshellarg($php),
            escapeshellarg(base_path('artisan')),
            $idArg,
            escapeshellarg($log),
        );

        exec($command);
    }

    private function assertAvailable(string $tenantId, string $domain): void
    {
        $errors = [];
        if (Tenant::query()->whereKey($tenantId)->exists()) {
            $errors['id'] = 'این شناسه سیستم قبلاً ثبت شده است.';
        }
        if (Domain::query()->where('domain', $domain)->exists()) {
            $errors['domain'] = 'این دامنه قبلاً ثبت شده است.';
        }

        $active = CentralTenantProvision::query()
            ->whereIn('status', [
                CentralTenantProvision::STATUS_QUEUED,
                CentralTenantProvision::STATUS_RUNNING,
                CentralTenantProvision::STATUS_FAILED,
            ])
            ->where(function ($query) use ($tenantId, $domain) {
                $query->where('tenant_id', $tenantId)->orWhere('domain', $domain);
            })
            ->exists();
        if ($active) {
            $errors['id'] = 'ساخت این سایت قبلاً شروع شده است. وضعیت را از همین صفحه دنبال کنید یا دوباره تلاش کنید.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function payload(CentralTenantProvision $provision): array
    {
        if (! filled($provision->payload)) {
            throw new \RuntimeException('اطلاعات ساخت سایت برای ادامه کار موجود نیست.');
        }

        $payload = json_decode(Crypt::decryptString($provision->payload), true);
        if (! is_array($payload)) {
            throw new \RuntimeException('اطلاعات ساخت سایت قابل خواندن نیست.');
        }

        return $payload;
    }

    private function ensureTenant(array $payload): Tenant
    {
        $tenant = Tenant::query()->find($payload['id']);
        if (! $tenant) {
            $tenant = Tenant::withoutEvents(function () use ($payload) {
                return Tenant::create([
                    'id' => $payload['id'],
                    'name' => $payload['name'],
                    'status' => $payload['status'] ?? 'active',
                    'plan_id' => $payload['plan_id'] ?? null,
                    'user_count' => $payload['user_count'] ?? 1,
                    'module_ids' => Tenant::withBaseModules($payload['module_ids'] ?? []),
                    'ai_assistant_enabled' => in_array('ai_assistant', $payload['module_ids'] ?? [], true),
                    'default_brand' => TenantBrand::normalize($payload['default_brand'] ?? null),
                ]);
            });
        }

        if (! $tenant->domains()->where('domain', $payload['domain'])->exists()) {
            $tenant->domains()->create(['domain' => $payload['domain']]);
        }

        return $tenant->fresh('domains');
    }

    private function ensureDatabase(Tenant $tenant): void
    {
        $name = $tenant->database()->getName();
        if (! $tenant->database()->manager()->databaseExists($name)) {
            (new CreateDatabase($tenant))->handle(app(\Stancl\Tenancy\Database\DatabaseManager::class));
        }
    }

    private function provisionOwnerAccount(
        Tenant $tenant,
        string $username,
        string $password,
        string $displayName = '',
        bool $seeded = true,
    ): void {
        tenancy()->initialize($tenant);

        try {
            if (! $seeded) {
                app(RolePermissionSeeder::class)->run();
            }

            $username = $this->normalizeOwnerDigits($username);
            $password = $this->normalizeOwnerDigits($password);
            $isEmail = filter_var($username, FILTER_VALIDATE_EMAIL) !== false;
            $isMobile = preg_match('/^09\d{9}$/', $username) === 1;
            $name = $displayName !== '' ? $displayName : ($isMobile || $isEmail ? 'مدیر کل' : $username);

            $ownerId = (int) AppSetting::getByKey('project_owner_user_id', 0);
            $user = $ownerId > 0 ? User::query()->find($ownerId) : null;
            $user ??= User::query()
                ->where(function ($query) {
                    $query->where('email', 'manager@clinic.local')
                        ->orWhere('mobile', '09121236686');
                })
                ->first();
            if (! $user) {
                $user = User::query()
                    ->when($isMobile, fn ($query) => $query->where('mobile', $username))
                    ->when($isEmail, fn ($query) => $query->where('email', $username))
                    ->when(! $isMobile && ! $isEmail, fn ($query) => $query->where('name', $username))
                    ->first();
            }
            $user ??= new User();

            $payload = [
                'name' => $name,
                'password' => Hash::make($password),
            ];
            if ($isMobile) {
                $payload['mobile'] = $username;
                $payload['email'] = filled($user->email) ? $user->email : ($username.'@clinic.local');
            } elseif ($isEmail) {
                $payload['email'] = $username;
            } else {
                $payload['name'] = $name !== '' ? $name : $username;
                $payload['email'] = filled($user->email) ? $user->email : (Str::slug($username, '_').'@clinic.local');
            }

            $user->fill($payload)->save();
            $user->syncRoles(['مدیر سیستم']);
            AppSetting::updateOrCreate(
                ['key' => 'project_owner_user_id'],
                ['value' => (string) $user->id],
            );
        } finally {
            tenancy()->end();
        }
    }

    private function normalizeOwnerDigits(string $value): string
    {
        return strtr($value, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
    }

    private function advance(CentralTenantProvision $provision, string $stage, int $progress, string $label): void
    {
        $provision->forceFill([
            'status' => CentralTenantProvision::STATUS_RUNNING,
            'stage' => $stage,
            'progress' => $progress,
            'stage_label' => $label,
        ])->save();
    }

    private function cliBinary(): ?string
    {
        $candidates = [
            env('TENANT_PROVISION_PHP'),
            PHP_SAPI === 'cli' ? PHP_BINARY : null,
            PHP_BINDIR.DIRECTORY_SEPARATOR.'php',
            '/usr/bin/php',
            '/www/server/php/83/bin/php',
            '/www/server/php/85/bin/php',
            '/Applications/XAMPP/xamppfiles/bin/php',
        ];

        foreach ($candidates as $binary) {
            if (! is_string($binary) || $binary === '' || str_contains($binary, 'php-fpm')) {
                continue;
            }
            if (is_executable($binary)) {
                return $binary;
            }
        }

        return null;
    }
}
