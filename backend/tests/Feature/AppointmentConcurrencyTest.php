<?php

namespace Tests\Feature;

use App\Events\AppointmentChanged;
use App\Models\Appointment;
use App\Models\AppointmentFinancialTransaction;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AppointmentConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([AppointmentChanged::class]);

        $this->withoutMiddleware([
            \Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains::class,
            \Stancl\Tenancy\Middleware\InitializeTenancyByDomain::class,
            \App\Http\Middleware\EnsureTenantIsActive::class,
            \App\Http\Middleware\EnsureTenantSubscriptionActive::class,
            \App\Http\Middleware\EnforceTenantStorageQuota::class,
            \App\Http\Middleware\EnsureClientAppVersion::class,
        ]);

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_id', 'model_type']);
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['role_id', 'model_id', 'model_type']);
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });

        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->string('month');
            $table->unsignedInteger('day_num');
            $table->unsignedInteger('sort_order')->default(0);
            $table->unsignedInteger('lock_version')->default(1);
            $table->string('lastname')->nullable();
            $table->string('gender')->nullable();
            $table->string('phone')->nullable();
            $table->string('file_number')->nullable();
            $table->string('time')->nullable();
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->string('status')->nullable();
            $table->string('arrived_at')->nullable();
            $table->integer('wait_minutes')->nullable();
            $table->string('doctor')->nullable();
            $table->string('consultant')->nullable();
            $table->string('source')->nullable();
            $table->unsignedBigInteger('campaign_id')->nullable();
            $table->text('description')->nullable();
            $table->text('doctor_note')->nullable();
            $table->string('done')->nullable();
            $table->string('completed_at')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->decimal('original_amount', 15, 2)->default(0);
            $table->decimal('debt', 15, 2)->default(0);
            $table->string('payment_method')->nullable();
            $table->string('payment_account')->nullable();
            $table->json('payment_details')->nullable();
            $table->string('payment_link')->nullable();
            $table->unsignedInteger('payment_link_sent_count')->default(0);
            $table->string('payment_link_last_sent_at')->nullable();
            $table->string('referrer_phone')->nullable();
            $table->string('referrer_type')->nullable();
            $table->unsignedBigInteger('referrer_id')->nullable();
            $table->string('referrer_name')->nullable();
            $table->decimal('referral_score', 15, 2)->default(0);
            $table->decimal('wallet_applied', 15, 2)->default(0);
            $table->string('referral_commission_type')->nullable();
            $table->decimal('referral_commission_value', 15, 2)->default(0);
            $table->json('referral_commission_snapshot')->nullable();
            $table->decimal('discount', 15, 2)->default(0);
            $table->boolean('new_customer')->default(false);
            $table->boolean('doctor_commission_enabled')->default(true);
            $table->boolean('staff_commission_enabled')->default(true);
            $table->boolean('referral_reward_enabled')->default(true);
            $table->string('appointment_sms')->nullable();
            $table->string('info_sms')->nullable();
            $table->json('completion_sms_statuses')->nullable();
            $table->json('services')->nullable();
            $table->json('service_types')->nullable();
            $table->timestamps();
        });

        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('phone')->nullable();
            $table->string('file_number')->nullable();
            $table->decimal('wallet_balance', 15, 2)->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('patient_id')->nullable();
            $table->unsignedBigInteger('appointment_id')->nullable();
            $table->string('type')->nullable();
            $table->string('source_type')->nullable();
            $table->string('source_key')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('appointment_financial_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('appointment_id');
            $table->unsignedBigInteger('patient_id')->nullable();
            $table->string('type');
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('payment_method')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->unsignedBigInteger('voided_by')->nullable();
            $table->timestamps();
        });

        Schema::create('appointment_balance_audits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('appointment_id')->nullable();
            $table->string('month')->nullable();
            $table->unsignedInteger('day_num')->nullable();
            $table->unsignedInteger('sort_order')->nullable();
            $table->string('lastname')->nullable();
            $table->string('phone')->nullable();
            $table->decimal('previous_amount', 15, 2)->default(0);
            $table->decimal('current_amount', 15, 2)->default(0);
            $table->decimal('previous_debt', 15, 2)->default(0);
            $table->decimal('current_debt', 15, 2)->default(0);
            $table->string('action')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->timestamps();
        });

        Schema::create('appointment_note_messages', function (Blueprint $table) {
            $table->id();
            $table->string('appointment_key');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->text('body')->nullable();
            $table->timestamps();
        });

        Schema::create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('inventories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->decimal('amount', 15, 2)->default(0);
            $table->integer('stock')->nullable();
            $table->boolean('track_stock')->default(false);
            $table->timestamps();
        });

        Schema::create('inventory_addon_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('amount')->nullable();
            $table->boolean('charge_patient')->default(false);
            $table->boolean('active')->default(true);
            $table->integer('stock')->nullable();
            $table->boolean('track_stock')->default(false);
            $table->timestamps();
        });

        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('inventory_id')->nullable();
            $table->unsignedBigInteger('inventory_addon_definition_id')->nullable();
            $table->string('inventory_name');
            $table->decimal('quantity', 14, 3);
            $table->string('type');
            $table->string('source_key')->nullable();
            $table->unsignedBigInteger('appointment_id')->nullable();
            $table->string('description')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();
        });

        Schema::create('doctors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('resource_earning_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('appointment_id')->nullable();
            $table->string('month')->nullable();
            $table->unsignedInteger('day_num')->nullable();
            $table->string('resource_type')->nullable();
            $table->unsignedBigInteger('resource_id')->nullable();
            $table->string('resource_name')->nullable();
            $table->string('earning_type')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->string('event')->nullable();
            $table->string('section')->nullable();
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_label')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('user_email')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->json('meta')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_empty_or_stale_scheduler_payload_cannot_remove_existing_appointments(): void
    {
        $this->actingAs($this->user());
        $appointment = Appointment::create(['month' => '1405-06', 'day_num' => 1, 'lastname' => 'ثبت‌شده', 'time' => '09:00', 'lock_version' => 2]);

        $this->postJson('/api/appointments', ['month' => '1405-06', 'appointments' => []])->assertUnprocessable();
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id]);

        $this->postJson('/api/appointments', ['month' => '1405-06', 'appointments' => [[
            'appointment_id' => $appointment->id, 'lock_version' => 1, 'day_num' => 1, 'lastname' => 'نسخه قدیمی', 'time' => '09:00', 'services' => [],
        ]]])->assertStatus(409);
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'lastname' => 'ثبت‌شده']);
    }

    public function test_named_appointment_is_saved_without_time_or_services(): void
    {
        $this->actingAs($this->user());

        $response = $this->postJson('/api/appointments/row', [
            'month' => '1405-06',
            'day_num' => 20,
            'sort_order' => 0,
            'lastname' => 'مراجعه‌کننده بدون ساعت',
            'time' => '',
            'services' => [],
        ]);

        $response->assertOk()->assertJsonPath('appointment.lastname', 'مراجعه‌کننده بدون ساعت');
        $this->assertDatabaseHas('appointments', [
            'month' => '1405-06',
            'day_num' => 20,
            'lastname' => 'مراجعه‌کننده بدون ساعت',
            'time' => null,
        ]);
    }

    public function test_saving_deleted_appointment_id_returns_missing_code(): void
    {
        $this->actingAs($this->user());

        $response = $this->postJson('/api/appointments/row', [
            'appointment_id' => 987654,
            'lock_version' => 1,
            'month' => '1405-06',
            'day_num' => 12,
            'sort_order' => 0,
            'lastname' => 'حذف‌شده',
            'time' => '11:00',
            'services' => [],
        ]);

        $response->assertStatus(409)
            ->assertJsonPath('code', 'appointment_missing')
            ->assertJsonPath('appointment_id', 987654);
        $this->assertDatabaseMissing('appointments', ['lastname' => 'حذف‌شده']);
    }

    public function test_clearing_meaningful_appointment_without_explicit_flag_is_refused_even_on_matching_version(): void
    {
        $this->actingAs($this->user());
        $appointment = Appointment::create([
            'month' => '1405-06',
            'day_num' => 22,
            'sort_order' => 0,
            'lastname' => 'پاک‌نشدنی',
            'phone' => '09120001122',
            'status' => 'وقت داده شد',
            'time' => '10:00',
            'lock_version' => 1,
        ]);

        // Even with matching lock_version and default structural flags (the stub-wipe shape),
        // POST /api/appointments/row must refuse wiping a meaningful appointment.
        $this->postJson('/api/appointments/row', [
            'appointment_id' => $appointment->id,
            'lock_version' => 1,
            'month' => '1405-06',
            'day_num' => 22,
            'sort_order' => 0,
            'lastname' => '',
            'phone' => '',
            'status' => '',
            'time' => '10:00',
            'new_customer' => true,
            'services' => [['name' => '', 'discount_source' => 'shared', 'line_id' => 'old-line-1']],
        ])->assertUnprocessable();

        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'lastname' => 'پاک‌نشدنی',
            'phone' => '09120001122',
            'status' => 'وقت داده شد',
            'lock_version' => 1,
        ]);
    }

    public function test_clearing_unpaid_appointment_succeeds_only_with_explicit_allow_clear_and_matching_version(): void
    {
        $this->actingAs($this->user());
        $appointment = Appointment::create([
            'month' => '1405-06',
            'day_num' => 22,
            'sort_order' => 0,
            'lastname' => 'پاک‌شدنی',
            'time' => '10:00',
            'lock_version' => 2,
        ]);

        // Stale version with allow_clear must conflict (409), not wipe.
        $this->postJson('/api/appointments/row', [
            'appointment_id' => $appointment->id,
            'lock_version' => 1,
            'allow_clear' => true,
            'month' => '1405-06',
            'day_num' => 22,
            'sort_order' => 0,
            'lastname' => '',
            'time' => '10:00',
            'services' => [],
        ])->assertStatus(409);

        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'lastname' => 'پاک‌شدنی', 'lock_version' => 2]);

        // Matching version + explicit allow_clear is allowed on an unpaid, non-finalized row.
        $this->postJson('/api/appointments/row', [
            'appointment_id' => $appointment->id,
            'lock_version' => 2,
            'allow_clear' => true,
            'month' => '1405-06',
            'day_num' => 22,
            'sort_order' => 0,
            'lastname' => '',
            'time' => '10:00',
            'services' => [],
        ])->assertOk()->assertJsonPath('appointment.lock_version', 3);

        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'lastname' => null, 'lock_version' => 3]);
        $this->getJson('/api/appointments?month=1405-06')->assertOk()->assertJsonMissing(['id' => $appointment->id]);
    }

    public function test_paid_or_finalized_appointment_cannot_be_wiped_even_with_matching_version_and_allow_clear(): void
    {
        $user = $this->user();
        $user->givePermissionTo(Permission::findOrCreate('appointments.finalized_services.edit', 'web'));
        $this->actingAs($user);

        $paid = Appointment::create([
            'month' => '1405-06',
            'day_num' => 24,
            'sort_order' => 0,
            'lastname' => 'بیمار پرداخت‌شده',
            'phone' => '09123334455',
            'status' => 'آمد',
            'time' => '11:00',
            'amount' => 1995000,
            'payment_details' => ['card' => 1995000, 'cash' => 0],
            'services' => [[
                'line_id' => 'line-finalized-1',
                'name' => 'فیلر',
                'cc' => '1',
                'finalized' => true,
            ]],
            'lock_version' => 5,
        ]);

        foreach ([false, true] as $allowClear) {
            $this->postJson('/api/appointments/row', [
                'appointment_id' => $paid->id,
                'lock_version' => 5,
                'allow_clear' => $allowClear,
                'month' => '1405-06',
                'day_num' => 24,
                'sort_order' => 0,
                'lastname' => '',
                'phone' => '',
                'status' => '',
                'time' => '11:00',
                'amount' => 0,
                'services' => [],
            ])->assertUnprocessable();
        }

        $fresh = $paid->fresh();
        $this->assertSame('بیمار پرداخت‌شده', $fresh->lastname);
        $this->assertSame('09123334455', $fresh->phone);
        $this->assertSame(1995000, (int) $fresh->amount);
        $this->assertSame(5, (int) $fresh->lock_version);
        $this->assertTrue((bool) ($fresh->services[0]['finalized'] ?? false));

        // Finalized-only (amount=0) appointment is also protected from row clear.
        $finalizedOnly = Appointment::create([
            'month' => '1405-06',
            'day_num' => 25,
            'sort_order' => 0,
            'lastname' => 'بیمار نهایی‌شده',
            'time' => '12:00',
            'amount' => 0,
            'services' => [[
                'line_id' => 'line-finalized-2',
                'name' => 'مشاوره',
                'cc' => '1',
                'finalized' => true,
            ]],
            'lock_version' => 2,
        ]);

        $this->postJson('/api/appointments/row', [
            'appointment_id' => $finalizedOnly->id,
            'lock_version' => 2,
            'allow_clear' => true,
            'month' => '1405-06',
            'day_num' => 25,
            'sort_order' => 0,
            'lastname' => '',
            'time' => '12:00',
            'services' => [],
        ])->assertUnprocessable();

        $this->assertDatabaseHas('appointments', [
            'id' => $finalizedOnly->id,
            'lastname' => 'بیمار نهایی‌شده',
            'lock_version' => 2,
        ]);

        // Ledger-paid appointment (even with amount=0 on row) is also protected from row clear.
        $ledgerPaid = Appointment::create([
            'month' => '1405-06',
            'day_num' => 25,
            'sort_order' => 1,
            'lastname' => 'بیمار دفتر مالی',
            'time' => '12:30',
            'amount' => 0,
            'lock_version' => 1,
        ]);
        AppointmentFinancialTransaction::query()->create([
            'appointment_id' => $ledgerPaid->id,
            'type' => 'payment',
            'amount' => 300000,
            'payment_method' => 'کارت',
        ]);

        $this->postJson('/api/appointments/row', [
            'appointment_id' => $ledgerPaid->id,
            'lock_version' => 1,
            'allow_clear' => true,
            'month' => '1405-06',
            'day_num' => 25,
            'sort_order' => 1,
            'lastname' => '',
            'time' => '12:30',
            'services' => [],
        ])->assertUnprocessable();

        $this->assertDatabaseHas('appointments', [
            'id' => $ledgerPaid->id,
            'lastname' => 'بیمار دفتر مالی',
            'lock_version' => 1,
        ]);
    }

    public function test_normal_partial_edit_on_meaningful_appointment_still_succeeds(): void
    {
        $this->actingAs($this->user());
        $appointment = Appointment::create([
            'month' => '1405-06',
            'day_num' => 26,
            'sort_order' => 0,
            'lastname' => 'بیمار اول',
            'phone' => '09129998877',
            'status' => 'وقت داده شد',
            'time' => '13:00',
            'lock_version' => 1,
        ]);

        // Clearing lastname while phone/status remain is a normal edit, not a full wipe.
        $this->postJson('/api/appointments/row', [
            'appointment_id' => $appointment->id,
            'lock_version' => 1,
            'month' => '1405-06',
            'day_num' => 26,
            'sort_order' => 0,
            'lastname' => '',
            'phone' => '09129998877',
            'status' => 'وقت داده شد',
            'time' => '13:00',
            'services' => [],
        ])->assertOk()->assertJsonPath('appointment.lock_version', 2);

        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'lastname' => null,
            'phone' => '09129998877',
            'lock_version' => 2,
        ]);
    }

    public function test_phone_only_or_status_only_appointment_cannot_be_wiped_without_allow_clear(): void
    {
        $this->actingAs($this->user());
        $appointment = Appointment::create([
            'month' => '1405-06',
            'day_num' => 27,
            'sort_order' => 0,
            'lastname' => '',
            'phone' => '09127776655',
            'time' => '14:00',
            'lock_version' => 1,
        ]);

        $this->postJson('/api/appointments/row', [
            'appointment_id' => $appointment->id,
            'lock_version' => 1,
            'month' => '1405-06',
            'day_num' => 27,
            'sort_order' => 0,
            'lastname' => '',
            'phone' => '',
            'time' => '14:00',
            'services' => [],
        ])->assertUnprocessable();

        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'phone' => '09127776655',
            'lock_version' => 1,
        ]);
    }

    public function test_zero_lock_version_on_existing_appointment_is_rejected(): void
    {
        $this->actingAs($this->user());
        $appointment = Appointment::create([
            'month' => '1405-06',
            'day_num' => 28,
            'sort_order' => 0,
            'lastname' => 'بیمار تستی',
            'time' => '15:00',
            'lock_version' => 2,
        ]);

        $this->postJson('/api/appointments/row', [
            'appointment_id' => $appointment->id,
            'lock_version' => 0,
            'month' => '1405-06',
            'day_num' => 28,
            'sort_order' => 0,
            'lastname' => 'تغییر',
            'time' => '15:00',
            'services' => [],
        ])->assertUnprocessable()->assertJsonValidationErrors(['lock_version']);

        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'lastname' => 'بیمار تستی',
            'lock_version' => 2,
        ]);
    }

    public function test_stale_empty_row_does_not_clear_the_patient_name(): void
    {
        $this->actingAs($this->user());
        $appointment = Appointment::create(['month' => '1405-06', 'day_num' => 23, 'sort_order' => 0, 'lastname' => 'ثبت‌شده', 'time' => '10:00', 'lock_version' => 3]);

        $this->postJson('/api/appointments/row', [
            'appointment_id' => $appointment->id, 'lock_version' => 2,
            'month' => '1405-06', 'day_num' => 23, 'sort_order' => 0,
            'lastname' => '', 'time' => '10:00', 'services' => [],
        ])->assertOk();

        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'lastname' => 'ثبت‌شده', 'lock_version' => 3]);
    }

    public function test_legacy_empty_slot_does_not_block_a_real_appointment(): void
    {
        $this->actingAs($this->user());
        Appointment::create([
            'month' => '1405-06',
            'day_num' => 21,
            'sort_order' => 0,
            'time' => '09:00',
            'lock_version' => 1,
        ]);

        $response = $this->postJson('/api/appointments/row', [
            'month' => '1405-06',
            'day_num' => 21,
            'sort_order' => 0,
            'lastname' => 'کریم زالی',
            'file_number' => '7',
            'time' => '09:00',
            'services' => [],
        ]);

        $response->assertOk()->assertJsonPath('appointment.file_number', '7');
        $this->assertDatabaseHas('appointments', [
            'month' => '1405-06',
            'day_num' => 21,
            'file_number' => '7',
            'time' => '09:00',
        ]);
    }

    public function test_save_row_returns_live_patient_file_complete_flag_on_arrival(): void
    {
        $this->actingAs($this->user());

        DB::table('app_settings')->insert([
            ['key' => 'patient_required_fields', 'value' => json_encode(['first_name' => true, 'last_name' => true, 'phone' => true]), 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('patients')->insert([
            [
                'first_name' => 'نیلوفر',
                'last_name' => 'مرادی',
                'phone' => '09123331111',
                'file_number' => '801',
                'wallet_balance' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'first_name' => 'آرش',
                'last_name' => '',
                'phone' => '09123332222',
                'file_number' => '802',
                'wallet_balance' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // 1) Existing complete patient -> patient_file_complete = true
        $complete = $this->postJson('/api/appointments/row', [
            'month' => '1405-06',
            'day_num' => 22,
            'sort_order' => 0,
            'lastname' => 'نیلوفر مرادی',
            'phone' => '09123331111',
            'file_number' => '801',
            'status' => 'آمد',
            'time' => '10:00',
            'services' => [],
        ]);
        $complete->assertOk()->assertJsonPath('appointment.patient_file_complete', true);

        // 2) Existing patient missing required last_name -> patient_file_complete = false
        $incomplete = $this->postJson('/api/appointments/row', [
            'month' => '1405-06',
            'day_num' => 22,
            'sort_order' => 1,
            'lastname' => 'آرش',
            'phone' => '09123332222',
            'file_number' => '802',
            'status' => 'آمد',
            'time' => '10:30',
            'services' => [],
        ]);
        $incomplete->assertOk()->assertJsonPath('appointment.patient_file_complete', false);

        // 3) Walk-in without any patient file -> patient_file_complete = false
        $missingFile = $this->postJson('/api/appointments/row', [
            'month' => '1405-06',
            'day_num' => 22,
            'sort_order' => 2,
            'lastname' => 'مراجع تازه',
            'phone' => '09123339999',
            'status' => 'آمد',
            'time' => '11:00',
            'services' => [],
        ]);
        $missingFile->assertOk()->assertJsonPath('appointment.patient_file_complete', false);
    }

    /**
     * «جلوگیری از تداخل»: فیشیال ۱۰:۰۰ تا ۱۱:۰۰ برای مینو ثبت است؛ نوبت دیگری برای همان
     * اپراتور داخل این بازه (حتی با تأیید «ساعت پر است») نباید ثبت شود.
     */
    private function facialBookedForMino(bool $conflictCheck = true): int
    {
        Schema::create('inventory_booking_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('inventory_id')->unique();
            $table->boolean('booking_enabled')->default(false);
            $table->unsignedSmallInteger('slot_interval_minutes')->nullable();
            $table->boolean('conflict_check_enabled')->default(true);
            $table->timestamps();
        });
        $facialId = DB::table('inventories')->insertGetId(['name' => 'فیشیال', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('inventory_booking_settings')->insert([
            'inventory_id' => $facialId, 'booking_enabled' => true, 'slot_interval_minutes' => 60,
            'conflict_check_enabled' => $conflictCheck, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Appointment::create([
            'month' => '1405-06', 'day_num' => 22, 'sort_order' => 0, 'lastname' => 'مراجع اول',
            'time' => '10:00', 'consultant' => 'مینو', 'lock_version' => 1,
            'services' => [['name' => 'فیشیال', 'inventory_id' => $facialId, 'consultant' => 'مینو']],
        ]);

        return $facialId;
    }

    private function rowFor(string $time, ?string $consultant, array $services = [], array $extra = []): array
    {
        return array_merge([
            'month' => '1405-06', 'day_num' => 22, 'sort_order' => 1,
            'lastname' => 'مراجع دوم', 'time' => $time, 'consultant' => $consultant, 'services' => $services,
        ], $extra);
    }

    public function test_same_operator_cannot_be_booked_inside_a_conflict_checked_service(): void
    {
        $this->actingAs($this->user());
        $this->facialBookedForMino();

        $this->postJson('/api/appointments/row', $this->rowFor('10:30', 'مینو'))
            ->assertStatus(422)->assertJsonPath('code', 'booking_resource_conflict');
        // «ساعت پر است، مطمئنید؟» تأیید شود هم تداخل همان اپراتور مجاز نیست.
        $this->postJson('/api/appointments/row', $this->rowFor('10:00', 'مینو', [], ['confirm_occupied_slot' => true]))
            ->assertStatus(422)->assertJsonPath('code', 'booking_resource_conflict');
        $this->assertSame(1, Appointment::query()->count());
    }

    public function test_conflict_check_allows_other_operator_later_time_or_disabled_setting(): void
    {
        $this->actingAs($this->user());
        $this->facialBookedForMino();

        $this->postJson('/api/appointments/row', $this->rowFor('10:30', 'سارا'))->assertOk();
        $this->postJson('/api/appointments/row', $this->rowFor('11:00', 'مینو', [], ['sort_order' => 2]))->assertOk();
    }

    public function test_conflict_check_disabled_keeps_previous_behaviour(): void
    {
        $this->actingAs($this->user());
        $this->facialBookedForMino(false);

        $this->postJson('/api/appointments/row', $this->rowFor('10:30', 'مینو'))->assertOk();
    }

    public function test_assigning_operator_later_on_the_same_row_is_checked(): void
    {
        $this->actingAs($this->user());
        $facialId = $this->facialBookedForMino();

        // ثبت از جدول کلی: اول نام و ساعت، بعد اپراتور و خدمت روی همان ردیف.
        $created = $this->postJson('/api/appointments/row', $this->rowFor('10:30', null))->assertOk()->json('appointment');

        $this->postJson('/api/appointments/row', $this->rowFor('10:30', 'مینو', [
            ['name' => 'فیشیال', 'inventory_id' => $facialId, 'consultant' => 'مینو'],
        ], ['appointment_id' => $created['id'], 'lock_version' => $created['lock_version']]))
            ->assertStatus(422)->assertJsonPath('code', 'booking_resource_conflict');
        $this->assertDatabaseHas('appointments', ['id' => $created['id'], 'consultant' => null]);
    }

    public function test_addon_amount_is_added_only_when_charge_is_enabled(): void
    {
        $this->actingAs($this->user());
        $botoxId = DB::table('inventories')->insertGetId(['name' => 'بوتاکس', 'amount' => 10000000, 'created_at' => now(), 'updated_at' => now()]);
        $syringe = DB::table('inventory_addon_definitions')->insertGetId(['name' => 'سرنگ', 'amount' => '100000', 'charge_patient' => false, 'created_at' => now(), 'updated_at' => now()]);
        $gel = DB::table('inventory_addon_definitions')->insertGetId(['name' => 'ژل', 'amount' => '50000', 'charge_patient' => true, 'created_at' => now(), 'updated_at' => now()]);

        $save = fn (int $sort, array $addons) => $this->postJson('/api/appointments/row', [
            'month' => '1405-06', 'day_num' => 3, 'sort_order' => $sort, 'lastname' => 'مراجع '.$sort, 'time' => '10:0'.$sort,
            'services' => [['name' => 'بوتاکس', 'inventory_id' => $botoxId, 'cc' => 1, 'addons' => $addons]],
        ])->assertOk()->json('appointment');

        // سرنگ داخل مبلغ خدمت است؛ ژل تیک «اضافه به مبلغ» دارد.
        $row = $save(1, [
            ['name' => 'سرنگ', 'addon_definition_id' => $syringe, 'cc' => 1, 'charge_amount' => false],
            ['name' => 'ژل', 'addon_definition_id' => $gel, 'cc' => 1, 'charge_amount' => true],
        ]);
        $this->assertEquals(10050000, (float) $row['original_amount']);
        $this->assertFalse($row['services'][0]['addons'][0]['charge_amount']);

        // نوبت‌های قدیمیِ بدون این کلید مبلغشان تغییر نمی‌کند.
        $legacy = $save(2, [['name' => 'سرنگ', 'addon_definition_id' => $syringe, 'cc' => 1]]);
        $this->assertEquals(10100000, (float) $legacy['original_amount']);
    }

    private function user(): User
    {
        $user = User::factory()->create();
        $permissions = [
            'appointments.view',
            'appointments.create',
            'appointments.update',
            'appointments.past_view',
            'appointments.past_update',
            'patients.phone.view',
        ];
        foreach (array_keys(\App\Support\AppointmentColumnAccess::COLUMNS) as $column) {
            $permissions[] = "appointments.columns.{$column}.view";
            $permissions[] = "appointments.columns.{$column}.edit";
        }
        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        return $user;
    }
}
