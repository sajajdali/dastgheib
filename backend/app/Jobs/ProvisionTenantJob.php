<?php

namespace App\Jobs;

use App\Services\TenantProvisioningService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProvisionTenantJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1200;

    public int $tries = 3;

    public bool $failOnTimeout = true;

    public function __construct(public int $provisionId)
    {
        $this->onConnection('database-central');
        $this->onQueue('provisioning');
    }

    public function handle(TenantProvisioningService $service): void
    {
        $service->run($this->provisionId);
    }

    public function failed(?Throwable $exception): void
    {
        app(TenantProvisioningService::class)->markFailed(
            $this->provisionId,
            $exception?->getMessage() ?: 'ساخت سایت در پس‌زمینه ناموفق بود.',
        );
    }
}
