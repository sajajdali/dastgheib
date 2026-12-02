<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Support\CashPaymentPolicy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * پرداخت‌های نقدی قدیمی که حساب ندارند را به حساب صندوق همان مرکز می‌دهد تا در گزارش «به تفکیک حساب»
 * گم نشوند. فقط ردیف‌هایی که حسابشان خالی است عوض می‌شوند؛ مبلغ‌ها و حساب‌های ثبت‌شده دست نمی‌خورند و
 * اجرای دوباره کاری نمی‌کند. اول با --dry-run ببینید چه چیزی عوض می‌شود.
 */
class FillCashPaymentAccounts extends Command
{
    protected $signature = 'payments:fill-cash-account {--tenant= : فقط همین مرکز} {--dry-run : فقط گزارش؛ چیزی ذخیره نمی‌شود}';
    protected $description = 'Set the cash-box account on old cash payments that were saved without an account';

    /** جدول => نوع‌هایی که پول دریافتی‌اند (null یعنی همهٔ ردیف‌ها). */
    private const TABLES = [
        'appointment_financial_transactions' => ['payment', 'debt_settlement', 'deposit'],
        'wallet_transactions' => ['deposit'],
        'appointments' => null,
    ];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $tenants = Tenant::query()
            ->when($this->option('tenant'), fn ($query, $tenant) => $query->whereKey($tenant))
            ->get();
        $this->info($dryRun ? 'حالت آزمایشی: چیزی ذخیره نمی‌شود.' : 'در حال ذخیره…');

        foreach ($tenants as $tenant) {
            try {
                tenancy()->initialize($tenant);
                $account = CashPaymentPolicy::account();
                $configured = CashPaymentPolicy::configuredMethods();
                $parts = [];
                $changed = 0;
                foreach (self::TABLES as $table => $types) {
                    if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'payment_account')) continue;
                    [$rows, $amount] = $this->fill($table, $types, $configured, $account, $dryRun);
                    $changed += $rows;
                    if ($rows > 0) $parts[] = sprintf('%s=%d (%s)', $table, $rows, number_format($amount));
                }
                if (! $dryRun && $changed > 0 && Schema::hasTable('report_widget_snapshots')) {
                    // عددهای ذخیره‌شدهٔ ویجت‌های گزارش دوباره ساخته می‌شوند.
                    DB::table('report_widget_snapshots')->delete();
                }
                $this->line(sprintf('%s → «%s»: %s', $tenant->getTenantKey(), $account, $parts ? implode('، ', $parts) : 'موردی نیست'));
            } catch (Throwable $error) {
                report($error);
                $this->error($tenant->getTenantKey().': '.$error->getMessage());
            } finally {
                tenancy()->end();
            }
        }

        return self::SUCCESS;
    }

    private function fill(string $table, ?array $types, ?array $configured, string $account, bool $dryRun): array
    {
        $base = fn () => DB::table($table)
            ->where(fn ($query) => $query->whereNull('payment_account')->orWhere('payment_account', ''))
            ->whereNotNull('payment_method')
            ->when($types !== null && Schema::hasColumn($table, 'type'), fn ($query) => $query->whereIn('type', $types));
        $cashMethods = $base()->distinct()->pluck('payment_method')
            ->filter(fn ($method) => CashPaymentPolicy::isCash($method, $configured, false))
            ->values()->all();
        if ($cashMethods === []) return [0, 0];

        $query = $base()->whereIn('payment_method', $cashMethods);
        $rows = (clone $query)->count();
        $amount = Schema::hasColumn($table, 'amount') && $table !== 'appointments' ? (int) (clone $query)->sum('amount') : 0;
        if (! $dryRun && $rows > 0) $query->update(['payment_account' => $account]);

        return [$rows, $amount];
    }
}
