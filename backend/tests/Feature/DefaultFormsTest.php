<?php

namespace Tests\Feature;

use App\Models\LandingPage;
use App\Support\DefaultForms;
use App\Support\FormPages;
use Tests\TestCase;

/** فرم آمادهٔ «رزومه استخدام» برای هر مرکز و لینک‌های پیامکی که متن به آن‌ها چسبیده است. */
class DefaultFormsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach ([
            'tenant/0001_01_01_000000_create_users_table.php',
            'tenant/2026_06_29_094648_create_permission_tables.php',
            'tenant/2026_12_07_120000_create_landing_pages_tables.php',
            'tenant/2026_12_18_100000_create_form_builder_tables.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
    }

    private function migrateDefaultForm(): void
    {
        (require database_path('migrations/tenant/2026_12_23_100000_add_default_employment_form.php'))->up();
    }

    public function test_every_center_gets_the_full_employment_form_once(): void
    {
        $this->migrateDefaultForm();
        $this->migrateDefaultForm();

        $form = LandingPage::query()->where('kind', FormPages::KIND)->sole();
        $this->assertSame('رزومه استخدام', $form->title);
        $this->assertTrue($form->is_active);
        $this->assertNull($form->created_by);
        $this->assertCount(7, $form->content['pages']);
        // هیچ المانی با بررسی‌های خود فرم‌ساز حذف نمی‌شود (یعنی قالب کامل و قابل ویرایش است).
        $this->assertEquals($form->content, FormPages::sanitizeContent($form->content));
        $this->assertCount(39, FormPages::questions($form->content));
    }

    public function test_existing_forms_are_left_untouched(): void
    {
        $own = LandingPage::create(['title' => 'رزومه استخدام', 'slug' => 'mine', 'kind' => 'form', 'content' => ['pages' => []], 'settings' => ['topic' => 'خودم'], 'is_active' => false]);
        $before = $own->fresh()->getAttributes();

        $this->assertNull(DefaultForms::install());
        $this->assertSame(1, LandingPage::count());
        $this->assertSame($before, $own->fresh()->getAttributes());
    }

    public function test_sms_links_with_glued_text_redirect_to_the_clean_address(): void
    {
        $route = fn (string $path) => app('router')->getRoutes()->match(\Illuminate\Http\Request::create('http://demo.localhost'.$path));
        foreach (['/l/xzm8برای' => '/l/xzm8', '/l/xzm8.' => '/l/xzm8', "/r/ABC123\u{200C}" => '/r/ABC123', '/p/ABCDEFGHلطفا/x' => '/p/ABCDEFGH'] as $path => $clean) {
            $encoded = implode('/', array_map('rawurlencode', explode('/', $path)));
            $this->assertStringEndsWith($clean, $route($encoded)->run()->getTargetUrl());
        }
        $this->assertSame('l/{slug}', $route('/l/xzm8')->uri());
    }
}
