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

    public function test_untouched_default_form_follows_the_new_template_but_edited_or_answered_ones_stay(): void
    {
        $this->migrateDefaultForm();
        $form = LandingPage::query()->sole();
        $path = DefaultForms::syncedPath(DefaultForms::EMPLOYMENT);
        $backup = is_file($path) ? file_get_contents($path) : null;
        try {
            $old = DefaultForms::bundled(DefaultForms::EMPLOYMENT);
            $new = [...$old, 'title' => 'استخدام و ارسال رزومه', 'content' => ['pages' => [$old['content']['pages'][0]]]];
            \Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($path));
            file_put_contents($path, json_encode($new));

            $form->update(['settings' => [...$form->settings, 'accent' => '#ff0000']]);
            $this->assertFalse(DefaultForms::refresh(DefaultForms::EMPLOYMENT, [$old]));

            $form->update(['settings' => $old['settings']]);
            $response = \App\Models\FormResponse::create(['landing_page_id' => $form->id, 'answers' => []]);
            $this->assertFalse(DefaultForms::refresh(DefaultForms::EMPLOYMENT, [$old]));

            $response->delete();
            $this->assertTrue(DefaultForms::refresh(DefaultForms::EMPLOYMENT, [$old]));
            $this->assertSame('استخدام و ارسال رزومه', $form->fresh()->title);
            $this->assertCount(1, $form->fresh()->content['pages']);
        } finally {
            $backup === null ? @unlink($path) : file_put_contents($path, $backup);
        }
    }

    public function test_auto_advance_keeps_one_question_per_page_and_hidden_questions_are_not_asked(): void
    {
        $q = fn (string $id, array $props = []) => ['id' => $id, 'type' => 'short', 'props' => ['label' => $id, ...$props]];
        $title = ['id' => 't', 'type' => 'title', 'props' => ['text' => 'عنوان']];
        $content = ['pages' => [
            ['id' => 'p0', 'title' => 'شروع', 'nav' => [], 'elements' => [$title]],
            ['id' => 'p1', 'title' => 'یک', 'nav' => [], 'elements' => [$q('a'), $q('b', ['required' => true, 'hidden' => true]), $q('c')]],
        ]];
        $split = FormPages::splitPages($content);
        $this->assertSame([['t', 'a'], ['b'], ['c']], array_map(fn ($p) => array_column($p['elements'], 'id'), $split['pages']));
        $this->assertSame($split, FormPages::splitPages($split));
        $this->assertSame(['t', 'a', 'c'], array_column(FormPages::elements(FormPages::publicContent($content)), 'id'));

        $page = new LandingPage(['content' => $content, 'settings' => []]);
        $this->assertSame(['a', 'c'], array_keys(FormPages::evaluate($page, ['a' => 'x'], [])['answers']));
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
