<?php

namespace App\Console\Commands;

use App\Models\CentralTenantProvision;
use App\Services\TenantProvisioningService;
use Illuminate\Console\Command;
use Throwable;

class ProvisionPendingTenantsCommand extends Command
{
    protected $signature = 'tenants:provision-pending {--id= : شناسهٔ یک درخواست ساخت سایت}';

    protected $description = 'Run queued tenant provisioning outside the HTTP request';

    public function handle(TenantProvisioningService $service): int
    {
        $id = $this->option('id');
        $query = CentralTenantProvision::query()->orderBy('id');

        if ($id !== null && $id !== '') {
            $query->whereKey((int) $id);
        } else {
            $query->whereIn('status', [
                CentralTenantProvision::STATUS_QUEUED,
                CentralTenantProvision::STATUS_RUNNING,
            ]);
        }

        $failed = false;
        foreach ($query->get() as $provision) {
            try {
                $service->run((int) $provision->id);
            } catch (Throwable $exception) {
                $failed = true;
                report($exception);
                $this->error($provision->tenant_id.': '.$exception->getMessage());
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
