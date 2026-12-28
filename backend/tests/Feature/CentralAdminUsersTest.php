<?php

namespace Tests\Feature;

use App\Models\CentralAdmin;
use App\Support\CentralPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class CentralAdminUsersTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'http://localhost/central-api';

    private function admin(array $attributes = []): CentralAdmin
    {
        $admin = new CentralAdmin;
        $admin->forceFill($attributes + [
            'name' => 'مدیر', 'email' => uniqid().'@example.test', 'password' => 'secret-pass',
            'is_super' => true, 'is_active' => true, 'permissions' => [],
        ])->save();

        return $admin;
    }

    private function payload(array $changes = []): array
    {
        return $changes + [
            'name' => 'مسئول پادکست', 'email' => 'Podcast@Example.test', 'password' => 'podcast-pass',
            'is_super' => false, 'is_active' => true, 'permissions' => ['podcast'],
        ];
    }

    public function test_super_admin_creates_a_user_who_can_only_publish_podcasts(): void
    {
        $this->actingAs($this->admin(), 'central')
            ->postJson(self::API.'/admins', $this->payload())
            ->assertCreated()->assertJsonPath('user.permissions', ['podcast'])->assertJsonMissingPath('user.password');

        Auth::guard('central')->logout();
        $this->postJson(self::API.'/login', ['email' => 'podcast@example.test', 'password' => 'podcast-pass'])
            ->assertOk()->assertJsonPath('admin.is_super', false)->assertJsonPath('admin.permissions', ['podcast']);

        $this->getJson(self::API.'/me')->assertOk();
        $this->getJson(self::API.'/podcast')->assertOk();
        $this->postJson(self::API.'/podcast/tags', ['name' => 'پوست'])->assertSuccessful();

        foreach (['podcast/settings', 'admins', 'tenants', 'billing', 'modules', 'storage', 'ai', 'app-version', 'service-tickets', 'lawyer-assistant', 'calendar/events', 'store-terms'] as $path) {
            $this->getJson(self::API.'/'.$path)->assertForbidden();
        }
        $this->putJson(self::API.'/podcast/settings', [])->assertForbidden();
        $this->postJson(self::API.'/admins', $this->payload(['email' => 'x@example.test', 'is_super' => true]))->assertForbidden();
    }

    public function test_every_central_route_is_closed_without_permission_and_covered_by_one(): void
    {
        $none = $this->admin(['is_super' => false]);
        $all = $this->admin(['is_super' => false, 'permissions' => array_keys(CentralPermissions::LABELS)]);
        $checked = 0;
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'central-api/') || ! in_array('central.admin', $route->gatherMiddleware(), true)) {
                continue;
            }
            $path = substr($route->uri(), strlen('central-api/'));
            foreach ($route->methods() as $method) {
                $open = in_array($path, ['me', 'logout'], true);
                $this->assertSame($open, CentralPermissions::allows($none, $method, $route->uri()), "$method $path");
                $this->assertSame(! str_starts_with($path, 'admins'), CentralPermissions::allows($all, $method, $route->uri()), "$method $path");
                $checked++;
            }
        }
        $this->assertGreaterThan(50, $checked);
    }

    public function test_reading_shared_data_does_not_allow_changing_it(): void
    {
        $viewer = $this->admin(['is_super' => false, 'permissions' => ['dashboard']]);
        $this->assertTrue(CentralPermissions::allows($viewer, 'GET', 'central-api/tenants'));
        $this->assertFalse(CentralPermissions::allows($viewer, 'POST', 'central-api/tenants'));
        $this->assertFalse(CentralPermissions::allows($viewer, 'DELETE', 'central-api/tenants/{tenant}'));
        $this->assertFalse(CentralPermissions::allows($viewer, 'POST', 'central-api/billing/plans'));
    }

    public function test_deactivated_user_is_signed_out_and_cannot_sign_in_again(): void
    {
        $user = $this->admin(['email' => 'off@example.test', 'is_super' => false, 'permissions' => ['podcast']]);
        $this->actingAs($user, 'central')->getJson(self::API.'/me')->assertOk();

        $user->forceFill(['is_active' => false])->save();
        $this->getJson(self::API.'/podcast')->assertUnauthorized();
        $this->postJson(self::API.'/login', ['email' => 'off@example.test', 'password' => 'secret-pass'])->assertUnprocessable();
    }

    public function test_admin_cannot_lock_themselves_out_and_blank_password_keeps_the_old_one(): void
    {
        $admin = $this->admin(['email' => 'boss@example.test']);
        $this->actingAs($admin, 'central');
        $own = ['name' => 'مدیر', 'email' => 'boss@example.test', 'password' => null];

        $this->patchJson(self::API."/admins/{$admin->id}", $this->payload($own))->assertUnprocessable();
        $this->patchJson(self::API."/admins/{$admin->id}", $this->payload($own + ['is_super' => true, 'is_active' => false]))->assertUnprocessable();

        $hash = $admin->fresh()->password;
        $this->patchJson(self::API."/admins/{$admin->id}", $this->payload($own + ['is_super' => true]))->assertOk();
        $this->assertSame($hash, $admin->fresh()->password);
        $this->postJson(self::API.'/admins', $this->payload(['permissions' => []]))->assertUnprocessable();
        $this->postJson(self::API.'/admins', $this->payload(['permissions' => ['unknown']]))->assertUnprocessable();
        $this->postJson(self::API.'/admins', $this->payload(['email' => 'BOSS@example.test']))->assertUnprocessable();
    }
}
