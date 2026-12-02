<?php

namespace Tests\Unit;

use App\Support\CashPaymentPolicy;
use PHPUnit\Framework\TestCase;

class CashPaymentPolicyTest extends TestCase
{
    public function test_unconfigured_clinics_keep_the_old_name_rule(): void
    {
        $this->assertTrue(CashPaymentPolicy::isCash('نقدی', null, false));
        $this->assertTrue(CashPaymentPolicy::isCash('نقد', null, false));
        $this->assertFalse(CashPaymentPolicy::isCash('کارتخوان', null, false));
        $this->assertFalse(CashPaymentPolicy::isCash('', null, false));
        $this->assertFalse(CashPaymentPolicy::isCash('بیعانه / کیف پول', null, false));
    }

    public function test_configured_methods_replace_the_name_rule(): void
    {
        $configured = ['صندوق'];
        $this->assertTrue(CashPaymentPolicy::isCash('صندوق', $configured, false));
        $this->assertFalse(CashPaymentPolicy::isCash('نقدی', $configured, false));
        $this->assertFalse(CashPaymentPolicy::isCash('کیف پول', ['کیف پول'], false));
        $this->assertSame(['صندوق'], CashPaymentPolicy::cashMethods(['کارتخوان', 'صندوق', 'نقدی'], $configured));
        $this->assertSame(['نقدی'], CashPaymentPolicy::cashMethods(['کارتخوان', 'نقدی', ''], null));
    }

    public function test_default_account_reuses_an_existing_cash_box(): void
    {
        $this->assertSame('صندوق پذیرش', CashPaymentPolicy::defaultAccount(['بانک ملت', 'صندوق پذیرش']));
        $this->assertSame(CashPaymentPolicy::DEFAULT_ACCOUNT, CashPaymentPolicy::defaultAccount(['بانک ملت']));
        $this->assertSame(CashPaymentPolicy::DEFAULT_ACCOUNT, CashPaymentPolicy::defaultAccount([]));
    }
}
