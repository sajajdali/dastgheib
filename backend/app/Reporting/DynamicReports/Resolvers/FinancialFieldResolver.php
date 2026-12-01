<?php

namespace App\Reporting\DynamicReports\Resolvers;

use App\Models\AppointmentFinancialTransaction;
use App\Models\Inventory;
use App\Models\InventoryAddonDefinition;
use App\Reporting\DynamicReports\ReportPatientContext;

class FinancialFieldResolver implements ReportFieldResolver
{
    private const FIELDS = ['amount', 'income', 'expense', 'discount', 'debt', 'deposit', 'payment', 'account'];

    private ?\App\Services\ClinicReportService $reports = null;

    private ?string $reportsTenant = null;

    public function supports(string $field): bool { return in_array($field, self::FIELDS, true); }

    public function resolve(string $field, ReportPatientContext $context): mixed
    {
        $appointment = $context->latestAppointment;
        return match ($field) {
            'amount' => $appointment ? $this->money($appointment->amount) : null,
            'income' => $appointment ? $this->money($this->incomeAmount($appointment)) : null,
            'expense' => $appointment ? $this->money($this->materialExpenseAmount($appointment)) : null,
            'discount' => $appointment ? $this->money($appointment->discount) : null,
            'debt' => $appointment ? $this->money($appointment->debt) : null,
            'deposit' => $appointment ? $this->money(AppointmentFinancialTransaction::query()
                ->where('appointment_id', $appointment->id)->where('type', 'deposit')->whereNull('voided_at')->sum('amount')) : null,
            'payment' => $appointment?->payment_method ?: $this->latestDepositValue($appointment, 'payment_method'),
            'account' => $appointment?->payment_account ?: $this->latestDepositValue($appointment, 'payment_account'),
        };
    }

    /**
     * همان تعریف درآمد گزارش کلینیک: فقط پولِ دریافت‌شده برای نوبتِ «انجام شد» (حداکثر تا مبلغ نوبت).
     * نوبت انجام‌شدهٔ پرداخت‌نشده درآمد ندارد. بیعانه درآمد خدمت نیست.
     */
    private function incomeAmount(mixed $appointment): float
    {
        // سرویس گزارش جمع پرداخت‌ها را کش می‌کند؛ برای هر کلینیک نمونهٔ جدا تا کش بین کلینیک‌ها قاطی نشود.
        $tenant = (string) (tenant('id') ?? '');
        if ($this->reports === null || $this->reportsTenant !== $tenant) {
            $this->reports = app(\App\Services\ClinicReportService::class);
            $this->reportsTenant = $tenant;
        }

        return $this->reports->incomeForAppointment($appointment);
    }

    /** حساب/روش آخرین بیعانهٔ دفتر مالی، وقتی پرداخت خدمت روی نوبت ثبت نشده باشد. */
    private function latestDepositValue(mixed $appointment, string $column): ?string
    {
        if (! $appointment?->id) return null;
        $value = AppointmentFinancialTransaction::query()
            ->where('appointment_id', $appointment->id)
            ->where('type', 'deposit')
            ->whereNull('voided_at')
            ->whereNotNull($column)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->value($column);

        return filled($value) ? (string) $value : null;
    }

    /**
     * هزینه در گزارش‌ساز = هزینهٔ مواد خدمات و جانبی‌های همان نوبت از انبار
     * (قیمت واحد انبار × تعداد/سی‌سی)، نه ردیف‌های جدول هزینه‌های کلینیک.
     */
    private function materialExpenseAmount(mixed $appointment): float
    {
        return (float) collect(is_array($appointment->services) ? $appointment->services : [])
            ->filter(fn ($service) => is_array($service))
            ->sum(fn (array $service) => $this->materialCost($service));
    }

    private function materialCost(array $service): float
    {
        static $inventory = null, $addons = null;
        $inventory ??= Inventory::query()->pluck('price', 'name');
        $addons ??= InventoryAddonDefinition::query()->pluck('price', 'id');
        $quantity = max(0, $this->number(array_key_exists('cc', $service) ? ($service['cc'] ?? 0) : ($service['quantity'] ?? 1)));
        $unit = ! empty($service['addon_definition_id'])
            ? (float) ($addons[(int) $service['addon_definition_id']] ?? 0)
            : (float) ($inventory[trim((string) ($service['name'] ?? ''))] ?? 0);

        return $unit * $quantity + collect($service['addons'] ?? [])->filter(fn ($addon) => is_array($addon))->sum(fn (array $addon) => $this->materialCost($addon));
    }

    private function number(mixed $value): float
    {
        return (float) str_replace([',', '٬', ' '], '', (string) $value);
    }

    private function money(mixed $value): ?string
    {
        $number = $this->number($value);
        return $number > 0 ? number_format($number, 0, '.', '٬') : '0';
    }
}
