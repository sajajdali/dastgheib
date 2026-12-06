<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\PatientFileService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Rebuilds patient_file_number_next from the normal-band max so a huge manual
 * file_number no longer jumps the auto allocator.
 */
class RepairPatientFileNumberSequence extends Command
{
    protected $signature = 'patients:repair-file-number-sequence {--tenant= : فقط همین مرکز} {--dry-run : فقط گزارش}';

    protected $description = 'Repair the dedicated patient file_number sequence from the normal band';

    public function handle(PatientFileService $patientFiles): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $tenants = Tenant::query()
            ->when($this->option('tenant'), fn ($query, $tenant) => $query->whereKey($tenant))
            ->get();

        if ($tenants->isEmpty()) {
            $this->warn('هیچ مرکزی پیدا نشد.');

            return self::SUCCESS;
        }

        foreach ($tenants as $tenant) {
            try {
                tenancy()->initialize($tenant);
                $normalMax = $patientFiles->normalBandMaxFileNumber();
                $current = (int) \App\Models\AppSetting::getByKey(PatientFileService::FILE_NUMBER_SEQUENCE_KEY, '0');
                $repaired = $dryRun
                    ? max(1, $normalMax + 1)
                    : $patientFiles->repairFileNumberSequence();
                while ($dryRun && $patientFiles->fileNumberTaken((string) $repaired)) {
                    $repaired++;
                }
                $this->line(sprintf(
                    '%s → normal_max=%d current_next=%d %s=%d',
                    $tenant->getTenantKey(),
                    $normalMax,
                    $current,
                    $dryRun ? 'would_set' : 'sequence_next',
                    $repaired
                ));
            } catch (Throwable $error) {
                report($error);
                $this->error($tenant->getTenantKey().': '.$error->getMessage());
            } finally {
                tenancy()->end();
            }
        }

        return self::SUCCESS;
    }
}
