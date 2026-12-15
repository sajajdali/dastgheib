<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\CompletionSmsController;
use App\Http\Controllers\Api\PatientController;
use App\Http\Controllers\Api\PatientFileLandingController;
use App\Models\AppSetting;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\PatientFileInvitation;
use App\Services\PatientFileService;
use App\Services\ShsmsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PatientFileLandingTest extends TestCase
{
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
            $table->string('phone')->nullable()->unique();
            $table->string('second_phone')->nullable();
            $table->string('file_number')->nullable()->unique();
            $table->string('gender')->nullable();
            $table->date('birth_date')->nullable();
            $table->string('area')->nullable();
            $table->string('city')->nullable();
            $table->string('financial_status')->nullable();
            $table->string('customer_level')->nullable();
            $table->text('patient_history')->nullable();
            $table->text('medical_history')->nullable();
            $table->string('national_id')->nullable();
            $table->string('foreign_national_code')->nullable();
            $table->string('father_name')->nullable();
            $table->string('marital_status')->nullable();
            $table->string('marriage_date')->nullable();
            $table->string('education')->nullable();
            $table->decimal('weight', 5, 1)->nullable();
            $table->text('address')->nullable();
            $table->string('source')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->string('month')->default('1405-09');
            $table->unsignedInteger('day_num')->default(1);
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('file_number')->nullable();
            $table->string('lastname')->nullable();
            $table->string('gender')->nullable();
            $table->string('phone')->nullable();
            $table->string('status')->nullable();
            $table->string('source')->nullable();
            $table->string('time')->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();
        });

        Schema::create('patient_file_invitations', function (Blueprint $table) {
            $table->id();
            $table->string('token', 8)->unique();
            $table->foreignId('appointment_id')->unique()->constrained('appointments')->cascadeOnDelete();
            $table->foreignId('patient_id')->nullable()->constrained('patients')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('action')->nullable();
            $table->string('section')->nullable();
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_label')->nullable();
            $table->json('changes')->nullable();
            $table->json('meta')->nullable();
            $table->string('ip')->nullable();
            $table->timestamps();
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('patient_id');
            $table->string('type');
            $table->decimal('amount', 14, 2);
            $table->string('source_type')->nullable();
            $table->unsignedBigInteger('reversed_transaction_id')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        AppSetting::create(['key' => 'company_name', 'value' => 'کلینیک روشا']);
        AppSetting::create(['key' => 'company_logo', 'value' => 'https://demo.example.test/tenant-files/company/logo.png']);
    }

    public function test_send_sms_creates_dedicated_token_and_reuses_survey_template_plumbing(): void
    {
        AppSetting::create([
            'key' => 'sms_templates',
            'value' => json_encode([
                ['id' => 'patient-file-landing', 'category' => 'patient_file_landing', 'content' => 'patient_file_tpl', 'active' => true],
            ], JSON_UNESCAPED_UNICODE),
        ]);

        $appointment = Appointment::create([
            'lastname' => 'سارا محمدی',
            'phone' => '09123456789',
            'status' => 'آمد',
        ]);

        $captured = [];
        $fakeSms = new class($captured) extends ShsmsService
        {
            public array $sent = [];

            public function __construct(private array &$ref)
            {
            }

            public function hasCredentials(): bool
            {
                return true;
            }

            public function sendTemplate(string $recipient, string $template, array $params = []): void
            {
                $this->sent[] = ['recipient' => $recipient, 'templateName' => $template, 'params' => $params];
                $this->ref = $this->sent;
            }
        };

        $controller = new CompletionSmsController($fakeSms);
        $request = Request::create('http://demo.localhost:5175/api/sms/patient-file-landing', 'POST', [
            'appointment_id' => $appointment->id,
            'patient_phone' => '۰۹۱۲۳۴۵۶۷۸۹',
            'patient_name' => 'سارا محمدی',
        ]);

        $first = $controller->sendPatientFileLanding($request)->getData(true);
        $this->assertTrue($first['success']);
        $this->assertSame(8, strlen($first['token']));
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{8}$/', $first['token']);
        $this->assertStringEndsWith('/p/'.$first['token'], $first['link']);
        $this->assertCount(1, $fakeSms->sent);
        $this->assertSame('09123456789', $fakeSms->sent[0]['recipient']);
        $this->assertSame('patient_file_tpl', $fakeSms->sent[0]['templateName']);
        // Short Persian names are padded so URL-last SHSMS bodies do not split https across UCS-2 segments.
        $this->assertSame(['مراجعه‌کننده سارا محمدی', 'کلینیک روشا', $first['link']], $fakeSms->sent[0]['params']);

        // Second send for same appointment reuses the same token.
        $second = $controller->sendPatientFileLanding($request)->getData(true);
        $this->assertSame($first['token'], $second['token']);
        $this->assertSame(1, PatientFileInvitation::count());
    }

    public function test_patient_file_sms_strips_bidi_marks_and_pads_empty_name_for_linkify(): void
    {
        AppSetting::create([
            'key' => 'sms_templates',
            'value' => json_encode([
                ['id' => 'patient-file-landing', 'category' => 'patient_file_landing', 'content' => 'patient_file_tpl', 'active' => true],
            ], JSON_UNESCAPED_UNICODE),
        ]);

        $appointment = Appointment::create([
            'lastname' => '',
            'phone' => '09120001122',
            'status' => 'آمد',
        ]);

        $captured = [];
        $fakeSms = new class($captured) extends ShsmsService
        {
            public array $sent = [];

            public function __construct(private array &$ref)
            {
            }

            public function hasCredentials(): bool
            {
                return true;
            }

            public function sendTemplate(string $recipient, string $template, array $params = []): void
            {
                $this->sent[] = ['recipient' => $recipient, 'templateName' => $template, 'params' => $params];
                $this->ref = $this->sent;
            }
        };

        $controller = new CompletionSmsController($fakeSms);
        $request = Request::create('http://demo.localhost:5175/api/sms/patient-file-landing', 'POST', [
            'appointment_id' => $appointment->id,
            'patient_phone' => '09120001122',
            'patient_name' => '',
        ]);

        $result = $controller->sendPatientFileLanding($request)->getData(true);
        $this->assertTrue($result['success']);
        $this->assertSame('مراجعه‌کننده گرامی', $fakeSms->sent[0]['params'][0]);
        $this->assertSame($result['link'], $fakeSms->sent[0]['params'][2]);
        $this->assertDoesNotMatchRegularExpression('/[\x{2066}-\x{2069}]/u', $fakeSms->sent[0]['params'][2]);
    }

    public function test_link_endpoint_creates_reusable_8_char_invite_without_sending_sms(): void
    {
        $appointment = Appointment::create([
            'lastname' => 'نگار حسینی',
            'phone' => '09124445566',
            'status' => 'آمد',
        ]);

        $smsCalled = false;
        $fakeSms = new class($smsCalled) extends ShsmsService
        {
            public function __construct(private bool &$called)
            {
            }

            public function hasCredentials(): bool
            {
                return false;
            }

            public function sendTemplate(string $recipient, string $template, array $params = []): void
            {
                $this->called = true;
            }
        };

        $controller = new CompletionSmsController($fakeSms);
        $request = Request::create('http://demo.localhost:5175/api/patient-file-landing/link', 'POST', [
            'appointment_id' => $appointment->id,
        ]);

        $res1 = $controller->patientFileLandingLink($request)->getData(true);
        $this->assertFalse($smsCalled);
        $this->assertSame(8, strlen($res1['token']));
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{8}$/', $res1['token']);
        $this->assertStringEndsWith('/p/'.$res1['token'], $res1['link']);
        $this->assertNull(PatientFileInvitation::first()->sent_at);

        // Repeat call reuses the exact same token.
        $res2 = $controller->patientFileLandingLink($request)->getData(true);
        $this->assertSame($res1['token'], $res2['token']);
        $this->assertSame(1, PatientFileInvitation::count());
    }

    public function test_show_hides_fields_disabled_for_patient_landing(): void
    {
        AppSetting::create([
            'key' => 'patient_file_landing_fields',
            'value' => json_encode(['financial_status' => false, 'medical_history' => false]),
        ]);

        $appointment = Appointment::create([
            'lastname' => 'آرمین کاظمی',
            'phone' => '09123334455',
        ]);
        PatientFileInvitation::create([
            'token' => 'HIDEFLD1',
            'appointment_id' => $appointment->id,
            'expires_at' => now()->addDays(30),
        ]);

        $payload = app(PatientFileLandingController::class)
            ->show(Request::create('/api/public/patient-file/HIDEFLD1', 'GET'), 'HIDEFLD1')
            ->getData(true);
        $fieldsByKey = collect($payload['fields'])->keyBy('key');

        $this->assertFalse($fieldsByKey->has('financial_status'));
        $this->assertFalse($fieldsByKey->has('medical_history'));
        $this->assertTrue($fieldsByKey->has('first_name'));
        $this->assertTrue($fieldsByKey->has('phone'));
    }

    public function test_show_reflects_live_settings_and_branding(): void
    {
        AppSetting::create([
            'key' => 'profile_fields',
            'value' => json_encode(['national_id' => true, 'city' => true, 'address' => false]),
        ]);
        AppSetting::create([
            'key' => 'patient_required_fields',
            'value' => json_encode(['first_name' => true, 'last_name' => true, 'phone' => true, 'national_id' => true]),
        ]);

        $appointment = Appointment::create([
            'lastname' => 'نیما رضایی',
            'phone' => '09121112233',
            'gender' => 'مرد',
        ]);

        $invite = PatientFileInvitation::create([
            'token' => 'ABCD1234',
            'appointment_id' => $appointment->id,
            'expires_at' => now()->addDays(30),
        ]);

        $controller = app(PatientFileLandingController::class);
        $payload = $controller->show(Request::create('/api/public/patient-file/ABCD1234', 'GET'), 'ABCD1234')->getData(true);

        $this->assertSame('کلینیک روشا', $payload['clinic_name']);
        $this->assertSame('/tenant-files/company/logo.png', $payload['logo_url']);
        $this->assertFalse($payload['submitted']);
        $this->assertNotNull($invite->fresh()->opened_at);

        $fieldsByKey = collect($payload['fields'])->keyBy('key');
        $this->assertTrue($fieldsByKey->has('national_id'));
        $this->assertTrue($fieldsByKey->has('city'));
        $this->assertFalse($fieldsByKey->has('address'));
        $this->assertTrue($fieldsByKey->get('national_id')['required']);
        $this->assertFalse($fieldsByKey->get('city')['required']);
        $this->assertSame('نیما', $payload['values']['first_name']);
        $this->assertSame('رضایی', $payload['values']['last_name']);
        $this->assertSame('09121112233', $payload['values']['phone']);

        // Live toggle in clinic settings reflects immediately on next fetch.
        AppSetting::where('key', 'profile_fields')->update(['value' => json_encode(['national_id' => true, 'address' => true])]);
        AppSetting::where('key', 'patient_required_fields')->update(['value' => json_encode(['first_name' => true, 'address' => true])]);

        $refreshed = $controller->show(Request::create('/api/public/patient-file/ABCD1234', 'GET'), 'ABCD1234')->getData(true);
        $refreshedByKey = collect($refreshed['fields'])->keyBy('key');
        $this->assertTrue($refreshedByKey->has('address'));
        $this->assertTrue($refreshedByKey->get('address')['required']);
        $this->assertFalse($refreshedByKey->get('national_id')['required']);
    }

    public function test_submit_allocates_next_file_number_links_appointment_and_is_idempotent(): void
    {
        // Existing patient + soft-deleted higher number (matching PatientController allocator behavior).
        Patient::create(['first_name' => 'قدیمی', 'last_name' => 'یک', 'phone' => '09120000001', 'file_number' => '100']);
        $deleted = Patient::create(['first_name' => 'حذف‌شده', 'last_name' => 'دو', 'phone' => '09120000002', 'file_number' => '105']);
        $deleted->delete();

        $expectedNext = app(PatientController::class)->nextFileNumber()->getData(true)['file_number'];
        $this->assertSame('106', $expectedNext);

        AppSetting::create([
            'key' => 'profile_fields',
            'value' => json_encode(['national_id' => true, 'city' => true]),
        ]);
        AppSetting::create([
            'key' => 'patient_required_fields',
            'value' => json_encode(['first_name' => true, 'last_name' => true, 'phone' => true, 'gender' => true, 'national_id' => true]),
        ]);

        $appointment = Appointment::create([
            'lastname' => 'مراجع جدید',
            'phone' => '09129998877',
            'status' => 'آمد',
            'source' => 'اینستاگرام',
            'lock_version' => 2,
        ]);

        $invite = PatientFileInvitation::create([
            'token' => 'TOKEN123',
            'appointment_id' => $appointment->id,
            'expires_at' => now()->addDays(30),
        ]);

        $controller = app(PatientFileLandingController::class);

        // Missing required field (national_id) must block submit with 422.
        try {
            $controller->submit(Request::create('/api/public/patient-file/TOKEN123', 'POST', [
                'first_name' => 'مریم',
                'last_name' => 'کاظمی',
                'phone' => '09129998877',
                'gender' => 'زن',
            ]), 'TOKEN123');
            $this->fail('Missing required national_id should fail validation.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('national_id', $e->errors());
        }

        // Valid submit creates patient with file_number 106 and links appointment.
        $res1 = $controller->submit(Request::create('/api/public/patient-file/TOKEN123', 'POST', [
            'first_name' => 'مریم',
            'last_name' => 'کاظمی',
            'phone' => '۰۹۱۲۹۹۹۸۸۷۷',
            'gender' => 'زن',
            'birth_date' => '۱۳۷۰/۰۵/۱۲',
            'national_id' => '۰۰۱۲۳۴۵۶۷۸',
            'city' => 'تهران',
        ]), 'TOKEN123');

        $this->assertSame(201, $res1->getStatusCode());
        $data1 = $res1->getData(true);
        $this->assertSame('106', $data1['file_number']);
        $this->assertFalse($data1['already_submitted']);

        $patient = Patient::findOrFail($data1['patient_id']);
        $this->assertSame('106', $patient->file_number);
        $this->assertSame('09129998877', $patient->phone);
        $this->assertSame('0012345678', $patient->national_id);
        $this->assertSame('1991-08-03', $patient->birth_date);
        $this->assertSame('اینستاگرام', $patient->source);

        $appointment->refresh();
        $this->assertSame('106', $appointment->file_number);
        $this->assertSame('مریم کاظمی', $appointment->lastname);
        $this->assertSame('زن', $appointment->gender);
        $this->assertSame(3, (int) $appointment->lock_version);

        $invite->refresh();
        $this->assertSame($patient->id, (int) $invite->patient_id);
        $this->assertNotNull($invite->submitted_at);

        // Subsequent GET reports submitted=true with assigned file_number.
        $afterShow = $controller->show(Request::create('/api/public/patient-file/TOKEN123', 'GET'), 'TOKEN123')->getData(true);
        $this->assertTrue($afterShow['submitted']);
        $this->assertSame('106', $afterShow['file_number']);

        // Second POST (idempotent resubmit) updates the same patient with NO duplicate.
        $countBefore = Patient::withTrashed()->count();
        $res2 = $controller->submit(Request::create('/api/public/patient-file/TOKEN123', 'POST', [
            'first_name' => 'مریم',
            'last_name' => 'کاظمی‌فر',
            'phone' => '09129998877',
            'gender' => 'زن',
            'national_id' => '0012345678',
            'city' => 'شیراز',
        ]), 'TOKEN123');

        $this->assertSame(200, $res2->getStatusCode());
        $data2 = $res2->getData(true);
        $this->assertTrue($data2['already_submitted']);
        $this->assertSame($patient->id, $data2['patient_id']);
        $this->assertSame('106', $data2['file_number']);
        $this->assertSame($countBefore, Patient::withTrashed()->count());
        $this->assertSame('مریم کاظمی‌فر', $appointment->fresh()->lastname);
        $this->assertSame('شیراز', $patient->fresh()->city);
    }

    public function test_existing_patient_reconciles_instead_of_duplicating_and_expired_tokens_fail(): void
    {
        $existing = Patient::create([
            'first_name' => 'علی',
            'last_name' => 'اکبری',
            'phone' => '09125554433',
            'file_number' => '210',
            'gender' => 'مرد',
        ]);

        $appointment = Appointment::create([
            'lastname' => 'علی اکبری',
            'phone' => '09125554433',
            'status' => 'آمد',
        ]);

        PatientFileInvitation::create([
            'token' => 'RECON001',
            'appointment_id' => $appointment->id,
            'expires_at' => now()->addDays(10),
        ]);

        $controller = app(PatientFileLandingController::class);
        $res = $controller->submit(Request::create('/api/public/patient-file/RECON001', 'POST', [
            'first_name' => 'علی',
            'last_name' => 'اکبری',
            'phone' => '09125554433',
            'gender' => 'مرد',
            'area' => 'ونک',
        ]), 'RECON001');

        $this->assertSame(200, $res->getStatusCode());
        $this->assertSame($existing->id, $res->getData(true)['patient_id']);
        $this->assertSame('210', $res->getData(true)['file_number']);
        $this->assertSame(1, Patient::count());
        $this->assertSame('210', $appointment->fresh()->file_number);
        $this->assertSame('ونک', $existing->fresh()->area);

        // Expired token returns 410.
        $expiredAppt = Appointment::create(['lastname' => 'منقضی', 'phone' => '09127776655']);
        PatientFileInvitation::create([
            'token' => 'EXPIR001',
            'appointment_id' => $expiredAppt->id,
            'expires_at' => now()->subMinute(),
        ]);

        try {
            $controller->show(Request::create('/api/public/patient-file/EXPIR001', 'GET'), 'EXPIR001');
            $this->fail('Expired token must return 410.');
        } catch (HttpException $e) {
            $this->assertSame(410, $e->getStatusCode());
        }

        // Unknown 8-char token returns 404.
        try {
            $controller->show(Request::create('/api/public/patient-file/NOTFOUND', 'GET'), 'NOTFOUND');
            $this->fail('Unknown token must return 404.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }

        // Oversized (>8 char) token returns 404.
        try {
            $controller->show(Request::create('/api/public/patient-file/ABCD1234EFGH', 'GET'), 'ABCD1234EFGH');
            $this->fail('Oversized token must return 404.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }

        // Submitting a phone belonging to a different patient must fail with 422 without duplicating.
        $otherAppt = Appointment::create(['lastname' => 'شخص دیگر', 'phone' => '09128887766']);
        PatientFileInvitation::create([
            'token' => 'COLLD001',
            'appointment_id' => $otherAppt->id,
            'expires_at' => now()->addDays(10),
        ]);

        try {
            $controller->submit(Request::create('/api/public/patient-file/COLLD001', 'POST', [
                'first_name' => 'تست',
                'last_name' => 'تکراری',
                'phone' => '09125554433',
                'gender' => 'مرد',
            ]), 'COLLD001');
            $this->fail('Phone collision with another patient should fail validation.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('phone', $e->errors());
        }
        $this->assertSame(1, Patient::count());
    }

    public function test_patient_file_completeness_follows_live_clinic_settings_and_gates_arrived_prompt(): void
    {
        $service = app(PatientFileService::class);

        $completePatient = Patient::create([
            'first_name' => 'زهرا',
            'last_name' => 'کریمی',
            'phone' => '09121110001',
            'file_number' => '501',
            'gender' => 'زن',
            'national_id' => '0011223344',
        ]);

        $incompletePatient = Patient::create([
            'first_name' => 'پویا',
            'last_name' => 'حسینی',
            'phone' => '09121110002',
            'file_number' => '502',
            'gender' => 'مرد',
            'national_id' => null,
        ]);

        $noFileNumberPatient = Patient::create([
            'first_name' => 'بی‌شماره',
            'last_name' => 'تست',
            'phone' => '09121110003',
            'file_number' => null,
            'gender' => 'مرد',
            'national_id' => '0099887766',
        ]);

        $deletedPatient = Patient::create([
            'first_name' => 'حذف',
            'last_name' => 'شده',
            'phone' => '09121110004',
            'file_number' => '504',
            'national_id' => '0044556677',
        ]);
        $deletedPatient->delete();

        $apptCompleteByFile = Appointment::create(['file_number' => '501', 'phone' => '09121110001', 'lastname' => 'زهرا کریمی', 'status' => 'آمد']);
        $apptCompleteByPersianPhone = Appointment::create(['file_number' => null, 'phone' => '۰۹۱۲۱۱۱۰۰۰۱', 'lastname' => 'زهرا کریمی', 'status' => 'آمد']);
        $apptMissingRequired = Appointment::create(['file_number' => '502', 'phone' => '09121110002', 'lastname' => 'پویا حسینی', 'status' => 'آمد']);
        $apptNoFileNumber = Appointment::create(['file_number' => null, 'phone' => '09121110003', 'lastname' => 'بی‌شماره تست', 'status' => 'آمد']);
        $apptDeletedPatient = Appointment::create(['file_number' => '504', 'phone' => '09121110004', 'lastname' => 'حذف شده', 'status' => 'آمد']);
        $apptNoPatient = Appointment::create(['file_number' => null, 'phone' => '09129990099', 'lastname' => 'مراجع جدید', 'status' => 'آمد']);

        // 1) No required fields configured: any existing patient with file_number is complete; missing/deleted/no-file-number are incomplete.
        $all = [$apptCompleteByFile, $apptCompleteByPersianPhone, $apptMissingRequired, $apptNoFileNumber, $apptDeletedPatient, $apptNoPatient];
        $service->decorateAppointmentsCompleteness($all);

        $this->assertTrue($apptCompleteByFile->patient_file_complete);
        $this->assertTrue($apptCompleteByFile->has_patient_file);
        $this->assertSame($completePatient->id, (int) $apptCompleteByFile->patient_id);
        $this->assertSame('silver', $apptCompleteByFile->customer_level);
        $this->assertTrue($apptCompleteByPersianPhone->patient_file_complete);
        $this->assertTrue($apptMissingRequired->patient_file_complete);
        $this->assertFalse($apptNoFileNumber->patient_file_complete);
        $this->assertFalse($apptDeletedPatient->patient_file_complete);
        $this->assertFalse($apptNoPatient->patient_file_complete);
        $this->assertFalse($apptNoPatient->has_patient_file);
        $this->assertNull($apptNoPatient->patient_id);

        // 2) Enable national_id (toggleable) + mark national_id and disabled address as required:
        //    national_id is enforced, disabled toggleable address is ignored.
        AppSetting::updateOrCreate(['key' => 'profile_fields'], [
            'value' => json_encode(['national_id' => true, 'address' => false]),
        ]);
        AppSetting::updateOrCreate(['key' => 'patient_required_fields'], [
            'value' => json_encode(['first_name' => true, 'last_name' => true, 'phone' => true, 'national_id' => true, 'address' => true]),
        ]);

        $service->decorateAppointmentsCompleteness($all);

        $this->assertTrue($apptCompleteByFile->patient_file_complete);
        $this->assertTrue($apptCompleteByPersianPhone->patient_file_complete);
        $this->assertFalse($apptMissingRequired->patient_file_complete);
        $this->assertSame(['national_id'], $service->missingRequiredFields($incompletePatient));
        $this->assertSame([], $service->missingRequiredFields($completePatient));
        $this->assertFalse($apptNoPatient->patient_file_complete);

        // 3) Once patient completes the missing national_id via the landing form, completeness flips to true.
        PatientFileInvitation::create([
            'token' => 'FILL0502',
            'appointment_id' => $apptMissingRequired->id,
            'expires_at' => now()->addDays(10),
        ]);
        app(PatientFileLandingController::class)->submit(Request::create('/api/public/patient-file/FILL0502', 'POST', [
            'first_name' => 'پویا',
            'last_name' => 'حسینی',
            'phone' => '09121110002',
            'gender' => 'مرد',
            'national_id' => '0055667788',
        ]), 'FILL0502');

        $refreshed = $apptMissingRequired->fresh();
        $service->decorateAppointmentsCompleteness([$refreshed]);
        $this->assertTrue($refreshed->patient_file_complete);
        $this->assertTrue($refreshed->has_patient_file);
        $this->assertSame($incompletePatient->id, (int) $refreshed->patient_id);
        $this->assertSame('silver', $refreshed->customer_level);
    }
}
