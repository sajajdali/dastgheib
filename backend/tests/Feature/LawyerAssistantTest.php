<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Services\LawyerAssistantService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class LawyerAssistantTest extends TestCase
{
    use RefreshDatabase;

    private LawyerAssistantService $lawyer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(LawyerAssistantService::DISK);
        foreach (['clinic-a', 'clinic-b'] as $id) {
            DB::table('tenants')->insert(['id' => $id, 'data' => json_encode(['name' => $id]), 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->lawyer = app(LawyerAssistantService::class);
        // ۷ دی ۱۴۰۵
        Carbon::setTestNow(Carbon::parse('2026-12-28 12:00:00', 'Asia/Tehran'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_module_is_active_for_every_clinic(): void
    {
        $this->assertContains('lawyer_assistant', Tenant::withBaseModules([]));
    }

    public function test_each_clinic_has_two_questions_per_jalali_month(): void
    {
        $this->ask('clinic-a');
        $this->ask('clinic-a');
        $this->assertFalse($this->lawyer->quota('clinic-a')['can_send']);
        $this->assertAskRefused('clinic-a');

        // مرکز دیگر سهمیهٔ خودش را دارد.
        $this->assertSame(2, $this->lawyer->quota('clinic-b')['remaining']);

        // ۲۰ ژانویه هنوز ۳۰ دی است، ولی ۲۱ ژانویه ماه شمسی عوض می‌شود.
        Carbon::setTestNow(Carbon::parse('2027-01-20 12:00:00', 'Asia/Tehran'));
        $this->assertAskRefused('clinic-a');
        Carbon::setTestNow(Carbon::parse('2027-01-21 00:10:00', 'Asia/Tehran'));
        $this->assertSame(2, $this->lawyer->quota('clinic-a')['remaining']);
    }

    public function test_refused_question_leaves_no_file_behind(): void
    {
        $this->ask('clinic-a');
        $this->ask('clinic-a');
        try {
            $this->lawyer->ask('clinic-a', 1, 'مدیر', '', [UploadedFile::fake()->image('doc.jpg')]);
            $this->fail('باید رد می‌شد.');
        } catch (ValidationException) {
            $this->assertSame([], Storage::disk(LawyerAssistantService::DISK)->allFiles());
        }
    }

    public function test_lawyer_can_ask_for_details_without_using_quota(): void
    {
        $this->ask('clinic-a');
        $this->ask('clinic-a');
        $this->lawyer->answer('clinic-a', 1, 'وکیل', 'تصویر قرارداد را بفرستید', [], true);
        $this->ask('clinic-a');
        $this->assertSame(2, $this->lawyer->quota('clinic-a')['used']);
        $this->assertAskRefused('clinic-a');
    }

    public function test_consultation_goes_through_payment_schedule_and_expiry(): void
    {
        $id = $this->consultation();
        $this->assertDecisionRefused($id, 'schedule', '2026-12-29 10:00');

        $row = $this->lawyer->decide($id, 'confirm_payment', 'مسئول', null, null);
        $this->assertSame('confirmed', $row->status);
        $this->assertSame('مسئول', $row->payment_confirmed_by);

        $this->assertDecisionRefused($id, 'schedule', '2026-12-27 10:00');
        $row = $this->lawyer->decide($id, 'schedule', 'مسئول', '2026-12-29 10:00', null);
        $this->assertSame('scheduled', $row->status);

        // تا پایان روز مقرر معتبر است و از روز بعد منقضی می‌شود.
        Carbon::setTestNow(Carbon::parse('2026-12-29 23:50:00', 'Asia/Tehran'));
        $this->assertSame('scheduled', $this->lawyer->consultation($id)->status);
        Carbon::setTestNow(Carbon::parse('2026-12-30 00:05:00', 'Asia/Tehran'));
        $this->assertSame('expired', $this->lawyer->consultation($id)->status);

        $row = $this->lawyer->decide($id, 'schedule', 'مسئول', '2027-01-02 09:30', 'با هماهنگی');
        $this->assertSame('scheduled', $row->status);
        $data = $this->lawyer->consultationData($row, '/files');
        $this->assertSame(['submitted', 'confirm_payment', 'scheduled', 'expired', 'reactivated'], array_column($data['history'], 'event'));
        $this->assertStringStartsWith('2027-01-02T09:30:00', $data['scheduled_at']);
    }

    public function test_price_and_duration_are_kept_as_submitted(): void
    {
        $id = $this->consultation();
        $this->lawyer->saveSettings(['price' => 9000000, 'duration_minutes' => 60]);
        $row = $this->lawyer->consultation($id);
        $this->assertSame(1400000, (int) $row->price);
        $this->assertSame(30, (int) $row->duration_minutes);
    }

    private function ask(string $tenant): object
    {
        return $this->lawyer->ask($tenant, 1, 'مدیر', 'پرسش حقوقی', []);
    }

    private function assertAskRefused(string $tenant): void
    {
        try {
            $this->ask($tenant);
        } catch (ValidationException $exception) {
            $this->assertSame('اعتبار پرسش‌های رایگان شما در این ماه به پایان رسیده است', $exception->getMessage());

            return;
        }
        $this->fail('پرسش باید رد می‌شد.');
    }

    private function assertDecisionRefused(int $id, string $action, ?string $at): void
    {
        try {
            $this->lawyer->decide($id, $action, 'مسئول', $at, null);
        } catch (ValidationException $exception) {
            $this->assertNotEmpty($exception->errors());

            return;
        }
        $this->fail('تغییر باید رد می‌شد.');
    }

    private function consultation(): int
    {
        return (int) $this->lawyer->createConsultation('clinic-a', 1, 'مدیر', [
            'first_name' => 'نام', 'last_name' => 'آزمایشی', 'phone' => '09120000000', 'subject' => 'قرارداد',
        ], UploadedFile::fake()->image('receipt.jpg'))->id;
    }
}
