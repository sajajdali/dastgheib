<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\CompletionSmsController;
use App\Models\AppSetting;
use App\Services\ShsmsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** دکمهٔ پیامک هر دارو در نسخهٔ الکترونیک. */
class PrescriptionItemSmsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['0001_01_01_000000_create_users_table.php', '2026_06_29_094648_create_permission_tables.php', '2026_06_07_075551_create_app_settings_table.php', '2026_08_08_130000_create_activity_logs_table.php'] as $file) {
            (require database_path('migrations/tenant/'.$file))->up();
        }
        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('phone')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        AppSetting::create(['key' => 'clinic_name', 'value' => 'نمونه']);
    }

    public function test_drug_is_sent_to_the_phone_on_the_patient_file(): void
    {
        $this->template();
        $sms = $this->sms();
        $response = $this->send($sms, ['drug_name' => 'آموکسی‌سیلین', 'dose' => '۵۰۰', 'quantity' => '۲۰ عدد', 'usage_method' => 'هر ۸ ساعت']);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame([['09123456789', 'drug_tpl', ['سارا احمدی', 'آموکسی‌سیلین', '۵۰۰', '۲۰ عدد، هر ۸ ساعت', 'نمونه']]], $sms->sent);
        $this->assertSame(1, DB::table('activity_logs')->where('event', 'sms_sent')->count());
    }

    public function test_empty_fields_keep_the_template_parameter_positions(): void
    {
        $this->template();
        $sms = $this->sms();
        $this->send($sms, ['drug_name' => 'سرم', 'usage_method' => 'روزی یک بار']);

        $this->assertSame(['سارا احمدی', 'سرم', '-', 'روزی یک بار', 'نمونه'], $sms->sent[0][2]);
    }

    public function test_nothing_is_sent_without_an_active_template_or_a_valid_phone(): void
    {
        $sms = $this->sms();
        $this->assertSame(422, $this->send($sms, ['drug_name' => 'سرم'])->getStatusCode());
        $this->template();
        $this->assertSame(422, $this->send($sms, ['drug_name' => 'سرم'], '021123')->getStatusCode());
        $this->assertSame([], $sms->sent);
    }

    public function test_route_requires_permission_and_is_not_limited_to_a_module(): void
    {
        $route = collect(Route::getRoutes())->first(fn ($r) => str_ends_with($r->uri(), 'patient-prescriptions/item-sms'));
        $this->assertContains('permission:patients.profile.prescriptions.edit|appointments.sms', $route->gatherMiddleware());
    }

    private function template(): void
    {
        AppSetting::create(['key' => 'sms_templates', 'value' => json_encode([['category' => 'prescription_item', 'content' => 'drug_tpl', 'active' => true]])]);
    }

    private function send(ShsmsService $sms, array $item, string $phone = '+98 912 345 6789')
    {
        $id = DB::table('patients')->insertGetId(['first_name' => 'سارا', 'last_name' => 'احمدی', 'phone' => $phone]);

        return (new CompletionSmsController($sms))->sendPrescriptionItem(Request::create('/', 'POST', ['patient_id' => $id] + $item));
    }

    private function sms(): ShsmsService
    {
        return new class extends ShsmsService
        {
            public array $sent = [];

            public function hasCredentials(): bool
            {
                return true;
            }

            public function sendTemplate(string $recipient, string $template, array $params = []): void
            {
                $this->sent[] = [$recipient, $template, $params];
            }
        };
    }
}
