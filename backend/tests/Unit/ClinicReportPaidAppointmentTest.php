<?php

namespace Tests\Unit;

use App\Services\ClinicReportService;
use Illuminate\Support\Collection;
use ReflectionClass;
use Tests\TestCase;

class ClinicReportPaidAppointmentTest extends TestCase
{
    private function invokeReport(string $method, mixed ...$arguments): mixed
    {
        $reflection = new ReflectionClass(ClinicReportService::class);

        return $reflection->getMethod($method)->invoke($reflection->newInstanceWithoutConstructor(), ...$arguments);
    }

    public function test_revenue_is_recognized_when_the_visit_is_done_even_with_debt(): void
    {
        $appointment = fn (string $done, int $amount, int $debt, array $details, int $wallet = 0) => (object) [
            'done' => $done,
            'amount' => $amount,
            'debt' => $debt,
            'payment_details' => $details,
            'wallet_applied' => $wallet,
        ];

        $this->assertTrue($this->invokeReport('isRevenueRecognized', $appointment('انجام شد', 100, 0, ['ledger_total'=>100])));
        $this->assertTrue($this->invokeReport('isRevenueRecognized', $appointment('انجام شد', 100, 20, ['ledger_total'=>80])));
        $this->assertTrue($this->invokeReport('isRevenueRecognized', $appointment('انجام شد', 100, 0, ['ledger_total'=>60])));
        $this->assertFalse($this->invokeReport('isRevenueRecognized', $appointment('', 100, 0, ['ledger_total'=>100])));
    }

    public function test_income_is_only_money_received_for_done_visits(): void
    {
        $appointment = fn (string $done, int $amount, array $details, int $wallet = 0) => (object) [
            'id' => 0, 'done' => $done, 'amount' => $amount, 'debt' => 0, 'discount' => 0,
            'services' => [], 'payment_details' => $details, 'wallet_applied' => $wallet,
        ];

        // انجام شد ولی پرداختی ثبت نشده: درآمد نیست (در بدهی بیماران می‌آید).
        $this->assertSame(0.0, $this->invokeReport('incomeValue', $appointment('انجام شد', 100, [])));
        // پرداخت کامل و پرداخت بخشی.
        $this->assertSame(100.0, $this->invokeReport('incomeValue', $appointment('انجام شد', 100, ['ledger_total'=>100])));
        $this->assertSame(60.0, $this->invokeReport('incomeValue', $appointment('انجام شد', 100, ['ledger_total'=>60])));
        // کیف پول پرداخت است؛ تسویهٔ بعدی بدهی هم به درآمد اضافه می‌شود.
        $this->assertSame(30.0, $this->invokeReport('incomeValue', $appointment('انجام شد', 70, [], 30)));
        $this->assertSame(100.0, $this->invokeReport('incomeValue', $appointment('انجام شد', 70, ['ledger_total'=>70], 30)));
        $this->assertSame(100.0, $this->invokeReport('incomeValue', $appointment('انجام شد', 100, ['ledger_total'=>40, 'debt_payments'=>[['amount'=>60]]])));
        // اضافه‌پرداخت درآمد نوبت را بیشتر از مبلغش نمی‌کند.
        $this->assertSame(100.0, $this->invokeReport('incomeValue', $appointment('انجام شد', 100, ['ledger_total'=>150])));
        // پرداخت شده ولی هنوز انجام نشده: هنوز درآمد نیست.
        $this->assertSame(0.0, $this->invokeReport('incomeValue', $appointment('', 100, ['ledger_total'=>100])));
    }

    public function test_legacy_payment_breakdown_is_counted_as_received_money(): void
    {
        $appointment = (object) [
            'done' => 'انجام شد',
            'amount' => 100,
            'debt' => 0,
            'wallet_applied' => 0,
            'payment_details' => ['cash'=>40, 'card'=>30, 'check'=>['amount'=>30]],
        ];

        $this->assertSame(100.0, $this->invokeReport('recordedPaymentAmount', $appointment));
    }

    public function test_appointment_value_is_after_discount_and_adds_back_wallet(): void
    {
        $appointment = (object) [
            'amount' => 4050000,
            'wallet_applied' => 500000,
            'discount' => 450000,
            'services' => [['name' => 'بوتاکس', 'price' => 4500000, 'quantity' => 1, 'cc' => 1, 'material_cost' => 1800000]],
        ];

        $this->assertSame(4550000.0, $this->invokeReport('appointmentValue', $appointment));
    }

    public function test_outstanding_receivable_uses_debt_or_unpaid_remainder(): void
    {
        $withDebt = (object) [
            'id' => 1,
            'amount' => 100,
            'debt' => 20,
            'wallet_applied' => 0,
            'payment_details' => ['ledger_total' => 80],
        ];
        $unpaidWithoutDebtField = (object) [
            'id' => 2,
            'amount' => 50000000,
            'debt' => 0,
            'wallet_applied' => 0,
            'payment_details' => ['ledger_total' => 0, 'cash' => 0, 'card' => 0],
        ];
        $ledger = collect([1 => 80.0, 2 => 0.0]);

        $this->assertSame(20.0, $this->invokeReport('outstandingReceivable', $withDebt, $ledger));
        $this->assertSame(50000000.0, $this->invokeReport('outstandingReceivable', $unpaidWithoutDebtField, $ledger));
    }

    public function test_material_cost_comes_from_inventory_including_addons(): void
    {
        $prices = [
            'inventory' => new Collection(['فیلر' => (object) ['amount' => 1000000, 'price' => 300000], 'ژل' => (object) ['amount' => 50000, 'price' => 20000]]),
            'addons' => new Collection([7 => (object) ['amount' => 100000, 'price' => 40000]]),
        ];
        $appointment = (object) ['services' => [
            ['name' => 'فیلر', 'cc' => 2, 'addons' => [['name' => 'ژل', 'cc' => 1], ['name' => 'سرنگ', 'addon_definition_id' => 7, 'cc' => 3]]],
            ['name' => 'خدمت حذف‌شده', 'cc' => 1, 'material_cost' => 90000],
        ]];

        $this->assertSame(830000.0, $this->invokeReport('appointmentMaterialCost', $appointment, $prices));
    }

    public function test_empty_quantity_counts_as_zero_like_the_appointment_amount(): void
    {
        $this->assertSame(0.0, $this->invokeReport('serviceQuantity', ['name' => 'پکیج', 'cc' => null]));
        $this->assertSame(0.0, $this->invokeReport('serviceQuantity', ['name' => 'پکیج', 'cc' => '']));
        $this->assertSame(2.0, $this->invokeReport('serviceQuantity', ['name' => 'پکیج', 'cc' => '2']));
        $this->assertSame(1.0, $this->invokeReport('serviceQuantity', ['name' => 'قدیمی']));
    }

    public function test_doctor_share_weight_uses_sale_price_after_discount_and_surcharge(): void
    {
        $prices = [
            'inventory' => new Collection(['فیلر' => (object) ['amount' => 1000000, 'price' => 300000]]),
            'addons' => new Collection(),
        ];

        $this->assertSame(1600000.0, $this->invokeReport('serviceNet', ['name' => 'فیلر', 'cc' => 2, 'discount' => 400000, 'adjustment_mode' => 'discount'], $prices));
        $this->assertSame(1250000.0, $this->invokeReport('serviceNet', ['name' => 'فیلر', 'cc' => 1, 'discount' => 250000, 'adjustment_mode' => 'surcharge'], $prices));
    }

    public function test_staff_report_uses_service_consultants_not_empty_slots(): void
    {
        $emptySlot = (object) [
            'lastname' => '',
            'phone' => '',
            'file_number' => '',
            'status' => '',
            'done' => '',
            'amount' => 0,
            'wallet_applied' => 0,
            'discount' => 0,
            'services' => [],
            'consultant' => 'زهره کاظمی',
        ];
        $booked = (object) [
            'lastname' => 'بیمار تست',
            'phone' => '09120000000',
            'file_number' => '100',
            'status' => 'وقت داده شد',
            'done' => 'انجام شد',
            'amount' => 12000000,
            'wallet_applied' => 0,
            'discount' => 0,
            'consultant' => 'زهره کاظمی',
            'services' => [
                ['name' => 'لیفت', 'consultant' => 'زهره کاظمی', 'cc' => 1],
                ['name' => 'بوتاکس', 'consultant' => 'پریا رحمانی', 'cc' => 1],
            ],
        ];

        $this->assertFalse($this->invokeReport('isMeaningfulAppointment', $emptySlot));
        $this->assertTrue($this->invokeReport('isMeaningfulAppointment', $booked));
        $this->assertSame(['زهره کاظمی', 'پریا رحمانی'], $this->invokeReport('appointmentConsultantNames', $booked));
    }

    public function test_consultant_revenue_shares_split_by_service_sale_weight(): void
    {
        $prices = [
            'inventory' => new Collection([
                'لیفت' => (object) ['amount' => 10000000, 'price' => 1000000],
                'بوتاکس' => (object) ['amount' => 5000000, 'price' => 500000],
            ]),
            'addons' => new Collection(),
        ];
        $appointment = (object) [
            'amount' => 15000000,
            'wallet_applied' => 0,
            'discount' => 0,
            'consultant' => 'زهره کاظمی',
            'services' => [
                ['name' => 'لیفت', 'consultant' => 'زهره کاظمی', 'cc' => 1],
                ['name' => 'بوتاکس', 'consultant' => 'پریا رحمانی', 'cc' => 1],
            ],
        ];

        $shares = $this->invokeReport('appointmentConsultantRevenueShares', $appointment, $prices);
        $this->assertEqualsWithDelta(10000000.0, $shares['زهره کاظمی'], 0.01);
        $this->assertEqualsWithDelta(5000000.0, $shares['پریا رحمانی'], 0.01);
    }

    public function test_top_customers_rank_by_paid_amount_highest_first(): void
    {
        // Without patient identifiers the enrichment path skips the patients table
        // and still ranks unmatched appointment aggregates by paid amount.
        $rows = $this->invokeReport('topCustomersByPaid', [
            'x:ali' => ['paid' => 1500000.0, 'name' => 'علی', 'file_number' => '', 'phone' => ''],
            'x:sara' => ['paid' => 4200000.5, 'name' => 'سارا', 'file_number' => '', 'phone' => ''],
            'x:mina' => ['paid' => 800000.0, 'name' => 'مینا', 'file_number' => '', 'phone' => ''],
            'x:zero' => ['paid' => 0.0, 'name' => 'صفر', 'file_number' => '', 'phone' => ''],
        ]);

        $this->assertSame(['سارا', 'علی', 'مینا'], array_column($rows, 'name'));
        $this->assertSame([4200001.0, 1500000.0, 800000.0], array_column($rows, 'paid'));
        $this->assertSame([1, 2, 3], array_column($rows, 'rank'));
        $this->assertSame('silver', $rows[0]['customer_level']);
        $this->assertNull($rows[0]['id']);
    }

    public function test_customer_overview_part_report_rejects_unknown_part(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->invokeReport('customerOverviewPartReport', ['from' => '1405/01/01', 'to' => '1405/01/31'], 'nope');
    }
}
