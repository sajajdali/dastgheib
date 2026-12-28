<?php

namespace Tests\Feature;

use App\Models\FormResponse;
use App\Models\LandingPage;
use App\Models\Patient;
use App\Support\FormPatientLinks;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** پاسخ فرم به پروندهٔ همان شخص وصل می‌شود و با شمارهٔ مشترک حدس زده نمی‌شود. */
class FormPatientLinkTest extends TestCase
{
    private LandingPage $form;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['tenant/0001_01_01_000000_create_users_table.php', 'tenant/2026_06_29_094648_create_permission_tables.php',
            'tenant/2026_12_07_120000_create_landing_pages_tables.php', 'tenant/2026_12_18_100000_create_form_builder_tables.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            foreach (['first_name', 'last_name', 'phone', 'second_phone', 'file_number'] as $column) $table->string($column)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        $this->form = LandingPage::create(['title' => 'فرم', 'slug' => 'frm1', 'kind' => 'form', 'content' => ['pages' => []], 'settings' => [], 'is_active' => true]);
    }

    private function patient(string $name, string $phone): Patient
    {
        $id = \DB::table('patients')->insertGetId(['first_name' => $name, 'last_name' => 'رضایی', 'phone' => $phone]);

        return Patient::query()->findOrFail($id);
    }

    public function test_old_and_new_responses_reach_the_right_file(): void
    {
        $sara = $this->patient('سارا', '09120000001');
        $mina = $this->patient('مینا', '09120000002');
        $omid = $this->patient('امید', '09120000002');
        $make = fn (array $row) => FormResponse::query()->create(['landing_page_id' => $this->form->id, 'answers' => [], ...$row]);
        $old = $make(['phone' => '09120000001']);
        $shared = $make(['phone' => '09120000002', 'name' => 'کسی دیگر']);
        $named = $make(['phone' => '09120000002', 'name' => 'مينا رضایی']);

        (require database_path('migrations/tenant/2026_12_28_170000_link_form_responses_to_patients.php'))->up();

        $this->assertSame($sara->id, $old->fresh()->patient_id);
        $this->assertNull($shared->fresh()->patient_id);
        $this->assertSame($mina->id, $named->fresh()->patient_id);
        $this->assertSame([$named->id, $shared->id], FormPatientLinks::responsesFor($mina)->pluck('id')->all());
        $this->assertSame([$shared->id], FormPatientLinks::responsesFor($omid)->pluck('id')->all());

        $token = FormPatientLinks::token($this->form, $omid);
        $resolve = fn (?string $phone, ?string $name, ?string $ref) => FormPatientLinks::resolve($this->form, $phone, $name, $ref);
        $this->assertSame($omid->id, $resolve(null, null, $token.'برای'), 'فرم بدون شماره با لینک پیامکی وصل می‌شود');
        $this->assertSame($omid->id, $resolve('+989120000002', null, $token), 'لینک، شمارهٔ مشترک را مشخص می‌کند');
        $this->assertSame($sara->id, $resolve('09120000001', null, $token), 'لینک فورواردشده به پروندهٔ گیرندهٔ اول نمی‌رود');
        $this->assertNull($resolve('09129999999', null, $token));
        $this->assertNull($resolve(null, null, base_convert((string) $sara->id, 10, 36).substr($token, strpos($token, 'x'))), 'امضای پروندهٔ دیگر پذیرفته نمی‌شود');
    }
}
