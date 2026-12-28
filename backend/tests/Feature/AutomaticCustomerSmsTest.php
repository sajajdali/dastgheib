<?php

namespace Tests\Feature;

use App\Jobs\SendBirthdaySms;
use App\Models\AppSetting;
use App\Services\NoVisitSmsService;
use App\Services\ShsmsService;
use App\Support\JalaliBirthday;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class AutomaticCustomerSmsTest extends TestCase
{
    /** @var list<array{receptor: string, template: string, param: array}> */
    private array $sent = [];
    private array $templates = [];
    private ?string $failure = null;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });
        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('phone')->nullable();
            $table->string('file_number')->nullable();
            $table->date('birth_date')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            foreach (['month', 'file_number', 'phone', 'status', 'done'] as $column) $table->string($column)->nullable();
            $table->unsignedInteger('day_num')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
        foreach (['2026_07_11_150000_create_birthday_sms_logs_table.php', '2026_12_28_110000_create_no_visit_sms_logs_table.php'] as $file) {
            (require database_path('migrations/tenant/'.$file))->up();
        }

        config([
            'services.shsms.sandbox' => false, 'shsms.sandbox' => false,
            'services.shsms.endpoint' => 'https://sms.example.test/api/v1/sendms', 'services.shsms.api_base' => null,
        ]);
        AppSetting::updateOrCreate(['key' => 'shsms_api_token'], ['value' => Crypt::encryptString('test')]);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/templates/sync')) {
                foreach ($request['templates'] as $item) $this->templates[$item['title']] = $item['body'];

                return Http::response(['data' => array_map(fn ($item) => ['title' => $item['title'], 'status' => 'approved'], $request['templates'])], 201);
            }
            if ($this->failure === 'timeout') throw new ConnectionException('cURL error 28: Operation timed out after 30000 milliseconds');
            if ($this->failure === 'credit') return Http::response(['error_code' => 2], 409);
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $this->sent[] = $query;

            return Http::response(['status' => true]);
        });
        // ۷ دی ۱۴۰۵
        Carbon::setTestNow(Carbon::parse('2026-12-28 11:00:00', 'Asia/Tehran'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_message_goes_only_to_customers_past_the_limit_and_only_once(): void
    {
        $this->patient('سارا', '09120000001', visit: '1405-07-06'); // ۹۱ روز
        $this->patient('مینا', '09120000002', visit: '1405-07-08'); // ۸۹ روز
        $this->patient('بدون مراجعه', '09120000003');
        $this->patient('فقط کنسلی', '09120000004', visit: '1405-01-01', status: 'کنسل شد');
        $booked = $this->patient('نوبت‌دار', '09120000005', visit: '1405-01-01');
        $this->appointment($booked, '1405-10-20', 'وقت داده شد');
        $back = $this->patient('برگشته', '09120000006', visit: '1405-01-01');
        $this->appointment($back, '1405-10-01', 'آمد');
        $this->patient('شماره ناقص', '02188', visit: '1405-01-01');

        $this->enable("{نام} عزیز\nدلمان برایتان تنگ شده؛ {کلینیک}");
        $this->assertSame(1, $this->service()->dueCount(90));
        $this->assertSame(['sent' => 1, 'failed' => 0], $this->service()->sendDue());
        $this->assertSame('09120000001', $this->sent[0]['receptor']);
        $this->assertSame('سارا تست', $this->sent[0]['param'][0]);
        $this->assertSame("%param1% عزیز\nدلمان برایتان تنگ شده؛ %param2%", $this->templates[$this->sent[0]['template']]);

        // روزهای بعد دوباره پیام نمی‌گیرد؛ فقط مشتری بعدی که به ۹۰ روز رسیده.
        Carbon::setTestNow(now()->addDays(2));
        $this->service()->sendDue();
        $this->service()->sendDue();
        $this->assertSame(['09120000001', '09120000002'], array_column($this->sent, 'receptor'));
    }

    public function test_new_visit_restarts_the_count(): void
    {
        $id = $this->patient('سارا', '09120000001', visit: '1405-01-01');
        $this->enable('سلام');
        $this->service()->sendDue();
        $this->appointment($id, '1405-10-08', 'آمد');
        Carbon::setTestNow(now()->addDays(60));
        $this->assertSame(0, $this->service()->sendDue()['sent']);
        Carbon::setTestNow(now()->addDays(40));
        $this->assertSame(1, $this->service()->sendDue()['sent']);
        $this->assertCount(2, $this->sent);
    }

    public function test_only_from_now_on_skips_the_old_backlog(): void
    {
        $this->patient('قدیمی', '09120000001', visit: '1404-01-01');
        $this->patient('در راه', '09120000002', visit: '1405-07-10');
        $this->enable('سلام', NoVisitSmsService::AUDIENCE_NEW);
        $this->assertSame(0, $this->service()->sendDue()['sent']);
        Carbon::setTestNow(now()->addDays(5));
        $this->service()->sendDue();
        $this->assertSame(['09120000002'], array_column($this->sent, 'receptor'));
    }

    public function test_shared_family_phone_gets_one_message(): void
    {
        $this->patient('مادر', '09120000001', visit: '1405-01-01');
        $this->patient('دختر', '+989120000001', visit: '1405-02-01');
        $this->enable('سلام');
        $this->service()->sendDue();
        $this->service()->sendDue();
        $this->assertCount(1, $this->sent);
    }

    public function test_batch_limit_continues_on_the_next_run(): void
    {
        foreach (range(1, 3) as $i) $this->patient('م'.$i, '0912000000'.$i, visit: '1405-01-01');
        $this->enable('سلام');
        $this->assertSame(2, $this->service()->sendDue(2)['sent']);
        $this->assertSame(1, $this->service()->sendDue(2)['sent']);
    }

    public function test_failed_send_is_retried_but_a_timeout_is_not(): void
    {
        foreach (range(1, 5) as $i) $this->patient('م'.$i, '0912000000'.$i, visit: '1405-01-01');
        $this->enable('سلام');
        $this->failure = 'credit';
        $this->assertSame(['sent' => 0, 'failed' => 3], $this->service()->sendDue());
        $this->assertSame(0, DB::table('no_visit_sms_logs')->count());
        $this->failure = 'timeout';
        $this->service()->sendDue();
        $this->failure = null;
        $this->assertSame(2, $this->service()->sendDue()['sent']);
    }

    public function test_message_is_validated_and_nothing_is_sent_while_disabled(): void
    {
        $this->patient('سارا', '09120000001', visit: '1405-01-01');
        $this->service()->save(['enabled' => false, 'days' => 120, 'message' => 'پیش‌نویس', 'audience' => 'all']);
        $this->assertSame(0, $this->service()->sendDue()['sent']);
        $this->assertSame(120, $this->service()->settings()['days']);
        foreach (['', '۲۰% تخفیف', 'سلام {phone}'] as $message) {
            try {
                $this->enable($message);
                $this->fail('باید رد می‌شد: '.$message);
            } catch (ValidationException) {
                $this->assertFalse($this->service()->settings()['enabled']);
            }
        }
    }

    public function test_birthday_uses_the_jalali_anniversary(): void
    {
        $today = Carbon::parse('2026-12-28', 'Asia/Tehran');
        $this->assertTrue(JalaliBirthday::fallsOn('1992-12-28', $today)); // ۷ دی ۱۳۷۱
        $this->assertTrue(JalaliBirthday::fallsOn('1371-10-07', $today));
        $this->assertFalse(JalaliBirthday::fallsOn('1992-10-07', $today)); // ۱۵ مهر
        // ۳۰ اسفند ۱۳۷۵ در سال غیرکبیسهٔ ۱۴۰۵ (۲۹ اسفند = ۲۰ مارس ۲۰۲۷)
        $this->assertTrue(JalaliBirthday::fallsOn('1997-03-20', Carbon::parse('2027-03-20', 'Asia/Tehran')));
        $this->assertFalse(JalaliBirthday::fallsOn('1997-03-20', Carbon::parse('2027-03-21', 'Asia/Tehran')));
    }

    /** پیش‌فیلتر کوئری نباید هیچ سالگردی را جا بیندازد. */
    public function test_birthday_prefilter_never_misses_an_anniversary(): void
    {
        for ($birth = Carbon::parse('1960-01-01'); $birth->year < 1964; $birth->addDay()) {
            $hits = 0;
            for ($day = Carbon::parse($birth->format('2027-m-d'))->subDays(3), $i = 0; $i < 7; $i++, $day->addDay()) {
                if (! JalaliBirthday::fallsOn($birth->toDateString(), $day)) continue;
                $hits++;
                $this->assertContains([$birth->month, $birth->day], JalaliBirthday::candidateMonthDays($day), $birth->toDateString());
            }
            $this->assertSame(1, $hits, $birth->toDateString());
        }
    }

    public function test_birthday_sms_is_sent_once_with_jalali_dates(): void
    {
        $this->patient('سارا', '۰۹۱۲۰۰۰۰۰۰۱', birth: '1992-12-28');
        $this->patient('اشتباهی', '09120000002', birth: '1992-10-07');
        $this->birthdaySettings(['enabled' => true, 'timing' => 'same_day', 'days_before' => 0]);
        $this->failure = 'credit';
        $this->runBirthday();
        $this->failure = null;
        $this->runBirthday();
        $this->runBirthday();
        $this->assertSame(['09120000001'], array_column($this->sent, 'receptor'));
        $this->assertSame('1371/10/07', $this->sent[0]['param'][3]);
        $this->assertSame('1405/10/07', $this->sent[0]['param'][5]);

        // سال شمسی بعد دوباره تبریک می‌گیرد.
        Carbon::setTestNow(Carbon::parse('2027-12-28 09:00', 'Asia/Tehran'));
        $this->runBirthday();
        $this->assertCount(2, $this->sent);
    }

    public function test_birthday_sms_respects_settings(): void
    {
        $this->patient('سارا', '09120000001', birth: '1992-12-31');
        $this->birthdaySettings(['enabled' => false, 'timing' => 'days_before', 'days_before' => 3]);
        $this->runBirthday();
        $this->assertSame([], $this->sent);
        $this->birthdaySettings(['enabled' => true, 'timing' => 'days_before', 'days_before' => 3]);
        $this->runBirthday();
        $this->assertCount(1, $this->sent);
    }

    private function service(): NoVisitSmsService
    {
        return app(NoVisitSmsService::class);
    }

    private function enable(string $message, string $audience = NoVisitSmsService::AUDIENCE_ALL): void
    {
        $this->service()->save(['enabled' => true, 'days' => 90, 'message' => $message, 'audience' => $audience]);
    }

    private function birthdaySettings(array $automation): void
    {
        AppSetting::updateOrCreate(['key' => 'birthday_sms_template_enabled'], ['value' => '1']);
        AppSetting::updateOrCreate(['key' => 'birthday_sms_content'], ['value' => 'clinic_birthday']);
        AppSetting::updateOrCreate(['key' => 'birthday_sms_automation'], ['value' => json_encode($automation)]);
    }

    private function runBirthday(): void
    {
        (new SendBirthdaySms)->handle(app(ShsmsService::class));
    }

    private function patient(string $name, string $phone, ?string $visit = null, string $status = 'آمد', ?string $birth = null): int
    {
        $id = DB::table('patients')->insertGetId(['first_name' => $name, 'last_name' => 'تست', 'phone' => $phone, 'birth_date' => $birth, 'created_at' => now()]);
        DB::table('patients')->where('id', $id)->update(['file_number' => (string) (100 + $id)]);
        if ($visit) $this->appointment($id, $visit, $status);

        return $id;
    }

    private function appointment(int $patientId, string $date, string $status): void
    {
        $patient = DB::table('patients')->find($patientId);
        DB::table('appointments')->insert([
            'month' => substr($date, 0, 7), 'day_num' => (int) substr($date, 8), 'status' => $status,
            'file_number' => $patient->file_number, 'phone' => $patient->phone,
        ]);
    }
}
