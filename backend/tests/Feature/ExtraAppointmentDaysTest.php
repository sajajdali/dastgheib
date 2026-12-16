<?php

namespace Tests\Feature;

use App\Http\Controllers\AppointmentController;
use App\Models\AppSetting;
use App\Support\ClinicSchedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** «+» کنار روز در نوبت‌دهی جدولی: روز بعد خارج از weekdayهای فعال اضافه و قابل نوبت‌دهی می‌شود. */
class ExtraAppointmentDaysTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        (require database_path('migrations/tenant/2026_06_07_075551_create_app_settings_table.php'))->up();
        (require database_path('migrations/tenant/2026_08_26_180000_create_hidden_appointment_days_table.php'))->up();
        (require database_path('migrations/tenant/2026_12_16_140000_create_extra_appointment_days_table.php'))->up();
        AppSetting::create(['key' => 'clinic_schedule_settings', 'value' => json_encode([
            'active_days' => ['saturday'],
            'interval_minutes' => 30,
            'day_times' => ['saturday' => ['start' => '09:00', 'end' => '12:00']],
        ])]);
    }

    public function test_added_day_becomes_bookable_and_is_listed(): void
    {
        [$month, $day] = $this->futureNonSaturday();
        $this->assertFalse(ClinicSchedule::isActiveWeekday($month, $day));

        $payload = $this->controller()->addExtraDay($this->request(['month' => $month, 'day_num' => $day]))->getData(true);

        $this->assertSame([$day], $payload['extra_days']);
        $this->assertTrue(ClinicSchedule::isActiveWeekday($month, $day));
        $listed = $this->controller()->extraDays(Request::create('/', 'GET', ['month' => $month]))->getData(true);
        $this->assertSame([$day], $listed);

        // دوباره زدن تکراری ثبت نمی‌کند.
        $this->controller()->addExtraDay($this->request(['month' => $month, 'day_num' => $day]));
        $this->assertSame([$day], ClinicSchedule::extraDays($month));
    }

    public function test_past_day_can_be_added(): void
    {
        $payload = $this->controller()->addExtraDay($this->request(['month' => '1400-01', 'day_num' => 10]))->getData(true);

        $this->assertSame([10], $payload['extra_days']);
    }

    public function test_impossible_days_are_rejected(): void
    {

        // مهر ۳۰ روز است.
        $invalid = $this->controller()->addExtraDay($this->request(['month' => '1499-07', 'day_num' => 31]));
        $this->assertSame(422, $invalid->getStatusCode());
        $this->assertSame([], ClinicSchedule::extraDays('1499-07'));
    }

    private function futureNonSaturday(): array
    {
        $month = '1499-02';
        foreach (range(1, 7) as $day) {
            if (ClinicSchedule::weekdayKeyFromJalali($month, $day) !== 'saturday') return [$month, $day];
        }
        $this->fail('روز غیرشنبه پیدا نشد.');
    }

    private function controller(): AppointmentController
    {
        return app(AppointmentController::class);
    }

    private function request(array $data): Request
    {
        return Request::create('/api/appointments/extra-days', 'POST', $data);
    }
}
