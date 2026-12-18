<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\FormController;
use App\Http\Controllers\Api\LandingPageController;
use App\Http\Controllers\Api\PublicLandingController;
use App\Models\AppSetting;
use App\Models\LandingPage;
use App\Models\User;
use App\Support\PagePasswords;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** محافظت از صفحهٔ عمومی لندینگ/فرم با رمز عبور. */
class LandingPagePasswordTest extends TestCase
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
            'tenant/2026_12_20_100000_add_password_protection_to_landing_pages.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        // در محیط testing سقف ماژول لندینگ صفر است؛ سقف محلی تست را باز می‌کنیم.
        AppSetting::query()->updateOrCreate(['key' => 'landing_page_limit'], ['value' => '20']);
    }

    public function test_unprotected_page_is_open(): void
    {
        $owner = $this->admin();
        $page = $this->createLanding($owner, 'صفحهٔ باز');

        $shown = $this->publicShow($page)->getData(true);
        $this->assertFalse($shown['locked'] ?? false);
        $this->assertArrayHasKey('content', $shown['page']);
        $this->assertNotEmpty($shown['page']['content']['containers'] ?? null);
    }

    public function test_protected_page_gates_content_until_unlock(): void
    {
        $owner = $this->admin();
        $page = $this->createLanding($owner, 'کمپین اینستا');
        $this->updatePage($owner, $page, [
            'password_protected' => true,
            'password' => 'story-2026',
        ]);
        $page->refresh();

        $this->assertTrue($page->password_protected);
        $this->assertTrue(Hash::check('story-2026', $page->page_password));

        $admin = $this->callLanding('show', $owner, [], $page)->getData(true)['page'];
        $this->assertTrue($admin['password_protected']);
        $this->assertTrue($admin['has_password']);
        $this->assertArrayNotHasKey('page_password', $admin);
        $this->assertArrayNotHasKey('password', $admin);

        $locked = $this->publicShow($page)->getData(true);
        $this->assertTrue($locked['locked']);
        $this->assertArrayNotHasKey('content', $locked['page']);
        $this->assertSame('کمپین اینستا', $locked['page']['title']);

        try {
            $this->publicUnlock($page, 'wrong');
            $this->fail('رمز غلط باید رد شود.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('password', $e->errors());
        }

        $unlocked = $this->publicUnlock($page, 'story-2026');
        $payload = $unlocked->getData(true);
        $this->assertFalse($payload['locked'] ?? false);
        $this->assertArrayHasKey('content', $payload['page']);
        $cookies = $unlocked->headers->getCookies();
        $this->assertNotEmpty($cookies);

        $cookieReq = Request::create('/api/public/landing/'.$page->slug, 'GET', [], [
            PagePasswords::cookieName($page) => PagePasswords::unlockToken($page->fresh()),
        ]);
        $again = app(PublicLandingController::class)->show($cookieReq, $page->slug)->getData(true);
        $this->assertFalse($again['locked'] ?? false);
        $this->assertArrayHasKey('content', $again['page']);
    }

    public function test_disable_removes_gate_and_form_submit_respects_lock(): void
    {
        $owner = $this->admin(['forms.view', 'forms.manage', 'landing.view', 'landing.manage']);
        $page = $this->createForm($owner);
        $this->updatePage($owner, $page, [
            'password_protected' => true,
            'password' => 'form-secret',
        ]);

        $locked = $this->publicShow($page)->getData(true);
        $this->assertTrue($locked['locked']);
        $this->assertSame('form', $locked['page']['kind']);
        $this->assertArrayNotHasKey('content', $locked['page']);

        try {
            $this->submitPublic($page, ['name' => 'علی']);
            $this->fail('ارسال روی صفحهٔ قفل باید ۴۰۳ باشد.');
        } catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
            $this->assertSame(403, $e->getResponse()->getStatusCode());
            $this->assertSame('page_locked', $e->getResponse()->getData(true)['code']);
        }

        $this->updatePage($owner, $page, ['password_protected' => false]);
        $open = $this->publicShow($page)->getData(true);
        $this->assertFalse($open['locked'] ?? false);
        $this->assertArrayHasKey('pages', $open['page']['content']);

        $ok = $this->submitPublic($page, ['name' => 'علی'])->getData(true);
        $this->assertArrayHasKey('message', $ok);
    }

    // ------------------------------------------------------------------ helpers

    private function createLanding(User $owner, string $title): LandingPage
    {
        $data = $this->callLanding('store', $owner, [
            'title' => $title,
            'settings' => ['description' => ''],
        ])->getData(true);
        $this->assertArrayHasKey('page', $data, $data['message'] ?? 'store failed');

        $page = LandingPage::query()->findOrFail($data['page']['id']);
        $this->updatePage($owner, $page, [
            'content' => ['containers' => [[
                'id' => 'c1', 'layout' => 'full', 'columns' => [[
                    ['id' => 't1', 'type' => 'text', 'props' => ['text' => 'محتوای محرمانه', 'variant' => 'p']],
                ]],
            ]]],
        ]);

        return $page->fresh();
    }

    private function createForm(User $owner): LandingPage
    {
        $data = $this->callLanding('store', $owner, [
            'kind' => 'form',
            'title' => 'فرم رمزدار',
            'settings' => ['audience' => 'public'],
            'content' => ['pages' => [[
                'id' => 'p1', 'title' => '۱', 'nav' => [], 'elements' => [
                    ['id' => 'name', 'type' => 'short', 'props' => ['label' => 'نام', 'required' => true, 'isName' => true]],
                ],
            ]]],
        ])->getData(true);

        return LandingPage::query()->findOrFail($data['page']['id']);
    }

    private function updatePage(User $user, LandingPage $page, array $input)
    {
        return $this->callLanding('update', $user, $input, $page);
    }

    private function callLanding(string $method, User $user, array $input, ?LandingPage $page = null)
    {
        $request = Request::create('/api/landing-pages', $method === 'show' ? 'GET' : 'POST', $input);
        $request->setUserResolver(fn () => $user);
        $controller = app(LandingPageController::class);

        return $page ? $controller->{$method}($request, $page) : $controller->{$method}($request);
    }

    private function publicShow(LandingPage $page)
    {
        return app(PublicLandingController::class)->show(
            Request::create('/api/public/landing/'.$page->slug),
            $page->slug
        );
    }

    private function publicUnlock(LandingPage $page, string $password)
    {
        $request = Request::create('/api/public/landing/'.$page->slug.'/unlock', 'POST', ['password' => $password]);

        return app(PublicLandingController::class)->unlock($request, $page->slug);
    }

    private function submitPublic(LandingPage $page, array $answers)
    {
        $request = Request::create('/api/public/landing/x/submit', 'POST', ['answers' => json_encode($answers)]);

        return app(FormController::class)->submitPublic($request, $page->slug);
    }

    private function admin(array $permissions = ['landing.view', 'landing.manage']): User
    {
        $user = User::query()->firstOrCreate(
            ['email' => 'pw-admin@test.local'],
            ['name' => 'ادمین تست', 'password' => 'secret']
        );
        foreach ($permissions as $name) {
            $user->givePermissionTo(Permission::findOrCreate($name, 'web'));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }
}
