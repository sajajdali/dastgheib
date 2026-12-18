<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\FormController;
use App\Http\Controllers\Api\LandingPageController;
use App\Http\Controllers\Api\PublicLandingController;
use App\Models\FormResponse;
use App\Models\LandingPage;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** فرم‌ساز روی موتور لندینگ: دسترسی هر حساب، پاسخ عمومی/داخلی، الزامی‌ها و امتیاز آزمون. */
class FormBuilderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach ([
            'tenant/0001_01_01_000000_create_users_table.php',
            'tenant/2026_06_29_094648_create_permission_tables.php',
            'tenant/2026_06_07_075551_create_app_settings_table.php',
            'tenant/2026_08_08_130000_create_activity_logs_table.php',
            'tenant/2026_12_07_120000_create_landing_pages_tables.php',
            'tenant/2026_12_18_100000_create_form_builder_tables.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
    }

    private function quizContent(): array
    {
        return ['pages' => [
            ['id' => 'p1', 'title' => 'صفحهٔ ۱', 'nav' => [], 'elements' => [
                ['id' => 'name', 'type' => 'short', 'props' => ['label' => 'نام', 'required' => true, 'isName' => true]],
                ['id' => 'mob', 'type' => 'phone', 'props' => ['label' => 'موبایل']],
                ['id' => 'bad', 'type' => 'script', 'props' => []],
            ]],
            ['id' => 'p2', 'title' => 'صفحهٔ ۲', 'nav' => [], 'elements' => [
                ['id' => 'q1', 'type' => 'choice', 'props' => ['label' => 'سؤال ۱', 'mode' => 'radio', 'options' => [['id' => 'a', 'label' => 'الف'], ['id' => 'b', 'label' => 'ب']], 'correct' => ['a'], 'points' => 2, 'penalty' => 1]],
                ['id' => 'q2', 'type' => 'choice', 'props' => ['label' => 'سؤال ۲', 'mode' => 'checkbox', 'options' => [['id' => 'x', 'label' => 'ایکس'], ['id' => 'y', 'label' => 'وای']], 'correct' => ['x', 'y'], 'points' => 3, 'penalty' => 1]],
                ['id' => 'q3', 'type' => 'choice', 'props' => ['label' => 'سؤال ۳', 'mode' => 'radio', 'options' => [['id' => 'm', 'label' => 'م']], 'correct' => ['m'], 'points' => 1, 'penalty' => 5]],
            ]],
        ]];
    }

    public function test_form_access_levels_control_list_and_editing(): void
    {
        $owner = $this->userWith(['forms.view', 'forms.manage', 'landing.view'], 'owner@test.local');
        $other = $this->userWith(['forms.view'], 'other@test.local');

        $page = $this->createForm($owner, ['audience' => 'public']);
        $this->assertSame('form', $page->kind);
        $this->assertSame(['name', 'mob'], collect($page->content['pages'][0]['elements'])->pluck('id')->all(), 'نوع ناشناخته باید حذف شود');

        $ownerList = $this->callLanding('index', $owner, ['kind' => 'form'])->getData(true)['pages'];
        $this->assertSame('owner', $ownerList[0]['my_level']);
        $this->assertSame([], $this->callLanding('index', $other, ['kind' => 'form'])->getData(true)['pages']);
        $this->assertSame([], $this->callLanding('index', $owner, [])->getData(true)['pages'], 'فرم در فهرست لندینگ نیاید');

        $this->assertForbidden(fn () => $this->form('updateAccess', $other, ['access' => [$other->id => 'edit']], $page));
        $this->form('updateAccess', $owner, ['access' => [$other->id => 'view']], $page);
        $this->assertSame('view', $this->callLanding('index', $other, ['kind' => 'form'])->getData(true)['pages'][0]['my_level']);
        $this->assertForbidden(fn () => $this->callLanding('update', $other, ['title' => 'x'], $page));
        $this->form('responses', $other, [], $page); // مشاهده مجاز است

        $this->form('updateAccess', $owner, ['access' => [$other->id => 'edit']], $page);
        $this->callLanding('update', $other, ['title' => 'ویرایش‌شده'], $page);
        $this->assertSame('ویرایش‌شده', $page->fresh()->title);
        $this->assertForbidden(fn () => $this->callLanding('destroy', $other, [], $page));
    }

    public function test_public_submit_checks_required_and_scores_the_quiz(): void
    {
        $owner = $this->userWith(['forms.view', 'forms.manage']);
        $page = $this->createForm($owner, ['audience' => 'public', 'quiz' => true, 'quizReveal' => true]);

        $public = app(PublicLandingController::class)->show(Request::create('/api/public/landing/'.$page->slug), $page->slug)->getData(true);
        $this->assertArrayNotHasKey('correct', $public['page']['content']['pages'][1]['elements'][0]['props']);

        try {
            $this->submitPublic($page, ['mob' => '09121234567']);
            $this->fail('سؤال الزامی باید خطا بدهد.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('نام', $e->errors()['answers'][0]);
        }

        // q1 درست (+۲)، q2 ناقص (−۱)، q3 بی‌پاسخ (۰) → ۱ از ۶
        $res = $this->submitPublic($page, ['name' => 'سارا', 'mob' => '۰۹۱۲۱۲۳۴۵۶۷', 'q1' => ['a'], 'q2' => ['x']])->getData(true);
        $this->assertEquals(1, $res['score']);
        $this->assertEquals(6, $res['max_score']);
        $this->assertTrue($res['review']['q1']['is_correct']);
        $this->assertFalse($res['review']['q2']['is_correct']);

        $row = FormResponse::query()->firstOrFail();
        $this->assertSame('سارا', $row->name);
        $this->assertSame('09121234567', $row->phone);
        $this->assertNull($row->answers['q3']['is_correct']);
    }

    public function test_internal_form_only_for_selected_accounts_and_once(): void
    {
        $owner = $this->userWith(['forms.view', 'forms.manage'], 'owner@test.local');
        $staff = $this->userWith([], 'staff@test.local');
        $stranger = $this->userWith([], 'stranger@test.local');
        $page = $this->createForm($owner, ['audience' => 'internal', 'quiz' => true]);

        $this->assertSame([], app(PublicLandingController::class)->show(Request::create('/api/public/landing/'.$page->slug), $page->slug)->getData(true)['page']['content']['pages']);
        $this->expectHttp(403, fn () => $this->submitPublic($page, ['name' => 'x']));
        $this->expectHttp(403, fn () => $this->fill('showInternal', $stranger, $page));

        $this->form('updateAccess', $owner, ['access' => [$staff->id => 'fill']], $page);
        $shown = $this->fill('showInternal', $staff, $page)->getData(true);
        $this->assertFalse($shown['already_submitted']);

        $this->fill('submitInternal', $staff, $page, ['name' => 'کارمند', 'q1' => ['b']]);
        $row = FormResponse::query()->firstOrFail();
        $this->assertSame($staff->id, $row->user_id);
        $this->assertEquals(-1, $row->score);

        $this->expectException(ValidationException::class);
        $this->fill('submitInternal', $staff, $page, ['name' => 'دوباره']);
    }

    public function test_offer_places_and_quiz_score_value_for_payroll(): void
    {
        $owner = $this->userWith(['forms.view', 'forms.manage'], 'owner@test.local');
        $staff = $this->userWith([], 'staff@test.local');
        $page = $this->createForm($owner, ['audience' => 'public', 'quiz' => true]);
        $page->update(['is_active' => true]);

        $this->assertSame([], \App\Support\PageOffers::active(), 'بدون محل ارسال پیشنهاد نمی‌شود');
        $saved = $this->callLanding('updateOffer', $owner, [
            'offer' => ['status' => ['آمد', 'نامعتبر'], 'done' => ['انجام شد'], 'followup' => true],
            'score_value' => 50000,
        ], $page)->getData(true);
        $this->assertSame(['status' => ['آمد'], 'done' => ['انجام شد'], 'followup' => true], $saved['offer']);
        $this->assertSame([$page->id], array_column(\App\Support\PageOffers::active(), 'id'));

        // فرم داخلی پیامک نمی‌شود.
        $page->update(['settings' => [...$page->fresh()->settings, 'audience' => 'internal']]);
        $this->assertSame([], \App\Support\PageOffers::active());

        // امتیاز −۱ (جواب غلط) × ۵۰٬۰۰۰ = −۵۰٬۰۰۰ در حقوق ماه جاری.
        $this->form('updateAccess', $owner, ['access' => [$staff->id => 'fill']], $page);
        $this->fill('submitInternal', $staff, $page, ['name' => 'کارمند', 'q1' => ['b']]);
        $month = (new \App\Reporting\DynamicReports\JalaliMonthWindow)->date(now());
        $scores = \App\Support\FormPages::payrollScores($staff->id, substr($month, 0, 7));
        $this->assertEquals(-50000, $scores['total']);
        $this->assertCount(1, $scores['items']);

        $page->update(['settings' => [...$page->fresh()->settings, 'scoreValue' => 0]]);
        $this->assertEquals(0, \App\Support\FormPages::payrollScores($staff->id, substr($month, 0, 7))['total'], 'ارزش ۰ یعنی بی‌اثر');
    }

    // ------------------------------------------------------------------ helpers

    private function createForm(User $owner, array $settings): LandingPage
    {
        $data = $this->callLanding('store', $owner, ['kind' => 'form', 'title' => 'فرم آزمون', 'settings' => $settings, 'content' => $this->quizContent()])->getData(true);

        return LandingPage::query()->findOrFail($data['page']['id']);
    }

    private function callLanding(string $method, User $user, array $input, ?LandingPage $page = null)
    {
        $request = Request::create('/api/landing-pages', $method === 'index' ? 'GET' : 'POST', $input);
        $request->setUserResolver(fn () => $user);
        $controller = app(LandingPageController::class);

        return $page ? $controller->{$method}($request, $page) : $controller->{$method}($request);
    }

    private function form(string $method, User $user, array $input, LandingPage $page)
    {
        $request = Request::create('/api/landing-pages/x', 'POST', $input);
        $request->setUserResolver(fn () => $user);

        return app(FormController::class)->{$method}($request, $page);
    }

    private function submitPublic(LandingPage $page, array $answers)
    {
        $request = Request::create('/api/public/landing/x/submit', 'POST', ['answers' => json_encode($answers)]);

        return app(FormController::class)->submitPublic($request, $page->slug);
    }

    private function fill(string $method, User $user, LandingPage $page, array $answers = [])
    {
        $request = Request::create('/api/forms/fill/x', 'POST', ['answers' => json_encode($answers)]);
        $request->setUserResolver(fn () => $user);

        return app(FormController::class)->{$method}($request, $page->slug);
    }

    private function expectHttp(int $status, callable $fn): void
    {
        try {
            $fn();
            $this->fail("باید {$status} برمی‌گشت.");
        } catch (HttpResponseException $e) {
            $this->assertSame($status, $e->getResponse()->getStatusCode());
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
    }

    private function assertForbidden(callable $fn): void
    {
        $this->expectHttp(403, $fn);
    }

    private function userWith(array $permissions, string $email = 'admin@test.local'): User
    {
        $user = User::query()->firstOrCreate(['email' => $email], ['name' => 'کاربر '.$email, 'password' => 'secret']);
        foreach ($permissions as $name) {
            $user->givePermissionTo(Permission::findOrCreate($name, 'web'));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }
}
