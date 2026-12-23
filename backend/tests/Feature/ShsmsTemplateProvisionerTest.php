<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Services\ShsmsTemplateProvisioner;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ShsmsTemplateProvisionerTest extends TestCase
{
    /** @var array<string, array> templates "stored" in the fake SHSMS account, keyed by title */
    private array $remote = [];

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        config([
            'services.shsms.sandbox' => false,
            'shsms.sandbox' => false,
            'services.shsms.endpoint' => 'https://sms.example.test/api/v1/sendms',
            'services.shsms.api_base' => null,
        ]);
        AppSetting::updateOrCreate(['key' => 'shsms_api_token'], ['value' => Crypt::encryptString('test-token-value')]);

        Http::fake(function (Request $request) {
            if ($request->method() === 'POST' && str_ends_with($request->url(), '/api/v1/templates/sync')) {
                $created = 0;
                $data = [];
                foreach ($request['templates'] as $item) {
                    $result = isset($this->remote[$item['title']]) ? 'existing' : 'created';
                    if ($result === 'created') {
                        $created++;
                        $this->remote[$item['title']] = ['id' => count($this->remote) + 1, 'title' => $item['title'], 'type' => 1, 'status' => 'approved', 'review_note' => null, 'body' => $item['body']];
                    }
                    $data[] = [...$this->remote[$item['title']], 'result' => $result, 'body_matches' => $this->remote[$item['title']]['body'] === $item['body']];
                }

                return Http::response(['auto_approved' => true, 'created' => $created, 'existing' => count($data) - $created, 'data' => $data], $created ? 201 : 200);
            }

            if ($request->method() === 'POST' && str_ends_with($request->url(), '/api/v1/templates/resubmit')) {
                $title = $request['title'];
                if (($this->remote[$title]['status'] ?? null) !== 'rejected') {
                    return Http::response(['message' => 'Only rejected templates can be resubmitted.'], 422);
                }
                $this->remote[$title] = [...$this->remote[$title], 'body' => $request['body'], 'status' => 'pending', 'review_note' => null];

                return Http::response(['data' => $this->remote[$title]]);
            }

            if ($request->method() === 'GET' && str_contains($request->url(), '/api/v1/templates')) {
                return Http::response(['data' => array_values($this->remote)]);
            }

            return Http::response([], 404);
        });
    }

    public function test_status_finds_rejected_default_template_without_saved_name(): void
    {
        $this->remote['clinic_cancel'] = ['id' => 1, 'title' => 'clinic_cancel', 'type' => 1, 'status' => 'rejected', 'review_note' => 'متن اشتباه هست مجدد بفرستید', 'body' => 'x'];

        $row = collect(app(ShsmsTemplateProvisioner::class)->status())->firstWhere('key', 'sms.cancel');

        $this->assertSame('', $row['name']);
        $this->assertSame('clinic_cancel', $row['remote_name']);
        $this->assertSame('rejected', $row['status']);
        $this->assertSame('متن اشتباه هست مجدد بفرستید', $row['review_note']);
    }

    public function test_resubmits_rejected_template_with_new_body(): void
    {
        $this->remote['clinic_cancel'] = ['id' => 1, 'title' => 'clinic_cancel', 'type' => 1, 'status' => 'rejected', 'review_note' => 'متن اشتباه', 'body' => 'old'];
        $provisioner = app(ShsmsTemplateProvisioner::class);

        $row = collect($provisioner->status())->firstWhere('key', 'sms.cancel');
        $this->assertSame('old', $row['remote_body']);

        $templates = $provisioner->resubmit('sms.cancel', 'نوبت %param1% لغو شد.');

        $this->assertSame('نوبت %param1% لغو شد.', $this->remote['clinic_cancel']['body']);
        $this->assertSame('pending', collect($templates)->firstWhere('key', 'sms.cancel')['status']);

        $this->expectException(\RuntimeException::class);
        $provisioner->resubmit('sms.cancel', 'again');
    }

    public function test_body_errors_catch_bad_variables(): void
    {
        $provisioner = app(ShsmsTemplateProvisioner::class);
        $cancel = collect($provisioner->catalog())->firstWhere('key', 'sms.cancel');

        $this->assertSame([], $provisioner->bodyErrors($cancel, 'نوبت %param1% در %param2% ساعت %param3% لغو شد.'));
        $this->assertSame([], $provisioner->bodyErrors($cancel, 'نوبت %param1% لغو شد. تخفیف ۲۰ درصد'));
        $this->assertNotEmpty($provisioner->bodyErrors($cancel, 'نوبت %param4% لغو شد.'));
        $this->assertNotEmpty($provisioner->bodyErrors($cancel, 'نوبت %param1 لغو شد.'));
        $this->assertNotEmpty($provisioner->bodyErrors($cancel, 'نوبت param1% لغو شد.'));
        $this->assertNotEmpty($provisioner->bodyErrors($cancel, 'نوبت %param۱% لغو شد.'));
        $this->assertNotEmpty($provisioner->bodyErrors($cancel, 'نوبت %Param1% لغو شد.'));
        $this->assertNotEmpty($provisioner->bodyErrors($cancel, 'نوبت {name} لغو شد.'));
        $this->assertNotEmpty($provisioner->bodyErrors($cancel, '۲۰٪ یا 20% تخفیف'));
    }

    public function test_defines_single_template_and_rejects_bad_body(): void
    {
        $provisioner = app(ShsmsTemplateProvisioner::class);

        $templates = $provisioner->define('sms.cancel', 'نوبت %param1% لغو شد.');

        $this->assertSame('approved', collect($templates)->firstWhere('key', 'sms.cancel')['status']);
        $this->assertSame('نوبت %param1% لغو شد.', $this->remote['clinic_cancel']['body']);
        $this->assertSame('clinic_cancel', $provisioner->currentNames()['sms.cancel']);

        $this->expectException(\RuntimeException::class);
        $provisioner->define('sms.info', 'سلام %param9%');
    }

    public function test_provisions_only_selected_keys(): void
    {
        $provisioner = app(ShsmsTemplateProvisioner::class);

        $result = $provisioner->provision(['sms.appointment', 'birthday']);

        $this->assertSame(2, $result['created']);
        $this->assertSame(['clinic_appointment', 'clinic_birthday'], array_keys($this->remote));
        $names = $provisioner->currentNames();
        $this->assertSame('clinic_appointment', $names['sms.appointment']);
        $this->assertSame('clinic_birthday', $names['birthday']);
        $this->assertSame('', $names['referral_reward']);
    }

    public function test_provisions_all_defaults_saves_names_and_is_idempotent(): void
    {
        $provisioner = app(ShsmsTemplateProvisioner::class);
        $count = count($provisioner->catalog());

        $first = $provisioner->provision();

        $this->assertSame($count, $first['created']);
        $this->assertCount($count, $this->remote);
        $this->assertTrue(collect($first['templates'])->every(fn ($row) => $row['status'] === 'approved'));

        $names = $provisioner->currentNames();
        $this->assertSame('clinic_appointment', $names['sms.appointment']);
        $this->assertSame('clinic_birthday', $names['birthday']);
        $this->assertSame('clinic_lead_daily_financial', $names['lead_alerts.daily_financial']);
        $this->assertSame('clinic_referral_reward', $names['referral_reward']);
        $this->assertSame('clinic_appointment', AppSetting::getByKey('sms_appointment'));

        // Templates that default to inactive must not be switched on just because they now have a name.
        $fixed = collect(json_decode(AppSetting::getByKey('sms_templates'), true))->keyBy('category');
        $this->assertFalse($fixed['cancel']['active']);
        $this->assertTrue($fixed['appointment']['active']);
        $this->assertTrue($fixed['appointment_reminder']['active']);

        $second = $provisioner->provision();
        $this->assertSame(0, $second['created']);
        $this->assertCount($count, $this->remote);

        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer test-token-value'));
    }

    public function test_custom_names_are_kept_and_reported(): void
    {
        AppSetting::updateOrCreate(['key' => 'sms_templates'], ['value' => json_encode([
            ['category' => 'appointment', 'content' => 'my_own_booking', 'active' => true],
        ])]);

        $result = app(ShsmsTemplateProvisioner::class)->provision();

        $this->assertArrayNotHasKey('clinic_appointment', $this->remote);
        $row = collect($result['templates'])->firstWhere('key', 'sms.appointment');
        $this->assertSame('my_own_booking', $row['name']);
        $this->assertSame('missing', $row['status']);
    }

    public function test_requires_api_token(): void
    {
        AppSetting::query()->where('key', 'shsms_api_token')->delete();

        $this->expectException(\RuntimeException::class);
        app(ShsmsTemplateProvisioner::class)->provision();
    }
}
