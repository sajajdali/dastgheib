<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\LandingPageController;
use App\Http\Controllers\Api\PublicLandingController;
use App\Models\LandingPage;
use App\Models\LandingWheelSpin;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** هر جایزهٔ گردونه مدت اعتبار جداگانه دارد؛ بعد از مهلت «منقضی» می‌شود و قابل استفاده نیست. */
class LandingWheelExpiryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach ([
            'tenant/0001_01_01_000000_create_users_table.php',
            'tenant/2026_06_29_094648_create_permission_tables.php',
            'tenant/2026_06_07_075551_create_app_settings_table.php',
            'tenant/2026_08_08_130000_create_activity_logs_table.php',
            'tenant/2026_12_07_120000_create_landing_pages_tables.php',
            'tenant/2026_12_18_100000_create_form_builder_tables.php',
            'tenant/2026_12_19_100000_add_expires_at_to_landing_wheel_spins.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_win_gets_expiry_from_segment_validity_and_expires(): void
    {
        Carbon::setTestNow('2026-12-19 10:00:00');
        $page = LandingPage::create([
            'title' => 'گردونه', 'slug' => 'whl1', 'is_active' => true,
            'content' => ['containers' => [['id' => 'c1', 'columns' => [[
                ['id' => 'w1', 'type' => 'wheel', 'props' => ['theme' => 'marquee', 'segments' => [
                    ['label' => '۲۰٪ تخفیف', 'weight' => 100, 'validDays' => 10],
                    ['label' => 'پوچ', 'weight' => 0, 'empty' => true],
                ]]],
            ]]]]],
        ]);

        $res = $this->spin($page, '09121112233')->getData(true);
        $this->assertTrue($res['win']);
        $spin = LandingWheelSpin::query()->firstOrFail();
        $this->assertSame('2026-12-29 23:59:59', $spin->expires_at->format('Y-m-d H:i:s'));
        $this->assertSame('valid', $spin->validity);
        $this->assertNotNull($res['expires_at']);

        Carbon::setTestNow('2026-12-30 00:00:01');
        $spin->refresh();
        $this->assertSame('expired', $spin->validity);
        $again = $this->spin($page, '09121112233')->getData(true);
        $this->assertTrue($again['already']);
        $this->assertTrue($again['expired']);

        try {
            $request = Request::create('/api/landing-pages/spins/1', 'PATCH', ['redeemed' => true]);
            app(LandingPageController::class)->redeemSpin($request, $spin);
            $this->fail('جایزهٔ منقضی نباید ثبت استفاده شود.');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
        $this->assertNull($spin->fresh()->redeemed_at);
    }

    public function test_zero_validity_never_expires(): void
    {
        $this->assertNull(LandingWheelSpin::expiryFor(LandingWheelSpin::validDays(['validDays' => 0])));
        $this->assertNull(LandingWheelSpin::expiryFor(LandingWheelSpin::validDays([])));
        $this->assertSame(3650, LandingWheelSpin::validDays(['validDays' => 999999]));
    }

    private function spin(LandingPage $page, string $phone)
    {
        $request = Request::create('/api/public/landing/x/spin', 'POST', ['element_id' => 'w1', 'name' => 'مشتری', 'phone' => $phone]);

        return app(PublicLandingController::class)->spin($request, $page->slug);
    }
}
