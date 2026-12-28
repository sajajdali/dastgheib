<?php

namespace Tests\Feature;

use App\Jobs\ProvisionTenantJob;
use App\Models\CentralAdmin;
use App\Models\CentralTenantProvision;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class CentralTenantProvisionTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'http://localhost/central-api';

    private function admin(): CentralAdmin
    {
        $admin = new CentralAdmin;
        $admin->forceFill([
            'name' => 'مدیر',
            'email' => uniqid().'@example.test',
            'password' => 'secret-pass',
            'is_super' => true,
            'is_active' => true,
            'permissions' => [],
        ])->save();

        return $admin;
    }

    private function payload(array $changes = []): array
    {
        return $changes + [
            'id' => 'clinicqueue',
            'name' => 'کلینیک صف',
            'domain' => 'clinicqueue.localhost',
            'owner_username' => '09120000000',
            'owner_password' => 'secret',
            'owner_name' => 'مدیر کل',
            'seed' => true,
            'storage_quota_gb' => 2,
        ];
    }

    public function test_creating_a_site_returns_immediately_and_queues_provisioning(): void
    {
        Queue::fake();

        $started = microtime(true);
        $response = $this->actingAs($this->admin(), 'central')
            ->postJson(self::API.'/tenants', $this->payload());
        $elapsed = microtime(true) - $started;

        $response->assertStatus(202)
            ->assertJsonPath('provision.tenant_id', 'clinicqueue')
            ->assertJsonPath('provision.status', 'queued')
            ->assertJsonMissingPath('provision.payload');

        $this->assertLessThan(5, $elapsed);
        $this->assertNull(Tenant::query()->find('clinicqueue'));
        Queue::assertPushed(ProvisionTenantJob::class, function (ProvisionTenantJob $job) use ($response) {
            return $job->provisionId === $response->json('provision.id')
                && $job->queue === 'provisioning'
                && $job->connection === 'database-central';
        });

        $provision = CentralTenantProvision::query()->first();
        $this->assertNotNull($provision?->payload);
        $this->assertStringNotContainsString('secret', (string) $provision->payload);

        $this->actingAs($this->admin(), 'central')
            ->getJson(self::API.'/tenants/provisions/'.$provision->id)
            ->assertOk()
            ->assertJsonPath('provision.status', 'queued')
            ->assertJsonMissingPath('provision.payload');
    }

    public function test_duplicate_site_request_is_rejected_while_provisioning_is_open(): void
    {
        Queue::fake();
        $admin = $this->admin();

        $this->actingAs($admin, 'central')
            ->postJson(self::API.'/tenants', $this->payload())
            ->assertStatus(202);

        $this->actingAs($admin, 'central')
            ->postJson(self::API.'/tenants', $this->payload())
            ->assertStatus(422);
    }

    public function test_failed_provision_can_be_retried_without_creating_the_tenant_in_the_request(): void
    {
        Queue::fake();
        $admin = $this->admin();
        $created = $this->actingAs($admin, 'central')
            ->postJson(self::API.'/tenants', $this->payload())
            ->assertStatus(202);

        $provision = CentralTenantProvision::query()->findOrFail($created->json('provision.id'));
        $provision->forceFill([
            'status' => CentralTenantProvision::STATUS_FAILED,
            'stage' => 'failed',
            'error' => 'migrate interrupted',
        ])->save();

        $this->actingAs($admin, 'central')
            ->postJson(self::API.'/tenants/provisions/'.$provision->id.'/retry')
            ->assertStatus(202)
            ->assertJsonPath('provision.status', 'queued');

        $this->assertNull(Tenant::query()->find('clinicqueue'));
        Queue::assertPushed(ProvisionTenantJob::class, 2);
    }
}
