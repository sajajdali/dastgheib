<?php

namespace Tests\Unit;

use App\Support\SmsLinkSafety;
use PHPUnit\Framework\TestCase;

class SmsLinkSafetyTest extends TestCase
{
    public function test_strips_bidi_from_bare_https_param(): void
    {
        $raw = "\u{2066}https://demo.s8n.ir/p/ABCDEFGH\u{2069}";
        $this->assertSame('https://demo.s8n.ir/p/ABCDEFGH', SmsLinkSafety::httpsLink($raw));
    }

    public function test_leaves_multiline_body_text(): void
    {
        $body = "عزیز،\nhttps://demo.s8n.ir/p/ABCDEFGH";
        $this->assertSame($body, SmsLinkSafety::sanitizeParam($body));
    }

    public function test_pads_short_rtl_names(): void
    {
        $this->assertSame('مراجعه‌کننده گرامی', SmsLinkSafety::rtlLinkSafeName(''));
        $this->assertSame('مراجعه‌کننده سارا محمدی', SmsLinkSafety::rtlLinkSafeName('سارا محمدی'));
        $long = 'فاطمه زهرا سیدمحمدی';
        $this->assertSame($long, SmsLinkSafety::rtlLinkSafeName($long));
    }

    public function test_preserves_persian_zwnj_in_names(): void
    {
        $name = "علی\u{200c}رضا مراجعه‌کننده";
        $this->assertStringContainsString("\u{200c}", SmsLinkSafety::rtlLinkSafeName($name));
    }

    public function test_sent_links_are_separated_from_template_text(): void
    {
        $params = SmsLinkSafety::sanitizeParams(['سارا', "\u{200F}https://demo.s8n.ir/l/xzm8 "]);
        $this->assertSame(['سارا', ' https://demo.s8n.ir/l/xzm8 '], $params);
    }

    public function test_links_without_scheme_and_instagram_handles_become_tappable(): void
    {
        $this->assertSame('https://pay.example.ir/a?b=1', SmsLinkSafety::httpsLink('pay.example.ir/a?b=1'));
        $this->assertSame('', SmsLinkSafety::httpsLink(''));
        $this->assertSame('تهران', SmsLinkSafety::httpsLink('تهران'));
        $this->assertSame('https://instagram.com/drmahsa.asadi', SmsLinkSafety::instagramLink('@drmahsa.asadi'));
        $this->assertSame('https://instagram.com/x', SmsLinkSafety::instagramLink('instagram.com/x'));
        $this->assertSame('https://www.instagram.com/x/', SmsLinkSafety::instagramLink('https://www.instagram.com/x/'));
        $this->assertSame('', SmsLinkSafety::instagramLink(''));
    }
}
