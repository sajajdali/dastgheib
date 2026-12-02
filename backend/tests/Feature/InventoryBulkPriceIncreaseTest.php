<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Inventory;
use App\Models\InventorySection;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class InventoryBulkPriceIncreaseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('password')->nullable();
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

        Schema::create('inventory_sections', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->unsignedTinyInteger('level')->default(1);
            $table->string('name');
            $table->string('color')->nullable();
            $table->boolean('photos_required')->default(true);
            $table->string('commission_type')->nullable();
            $table->decimal('commission_value', 15, 2)->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('inventories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('section_id')->nullable();
            $table->string('name')->nullable();
            $table->json('service_tags')->nullable();
            $table->string('amount')->nullable();
            $table->string('price')->nullable();
            $table->integer('count')->nullable()->default(0);
            $table->string('stock')->nullable();
            $table->boolean('track_stock')->default(false);
            $table->integer('min_stock')->default(5);
            $table->boolean('active')->default(true);
            $table->boolean('show_quantity')->default(true);
            $table->unsignedInteger('followup_days')->default(0);
            $table->integer('sort_order')->default(0);
            $table->string('default_commission_type')->default('percent');
            $table->decimal('default_commission_value', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->string('event', 40)->index();
            $table->string('section', 80)->index();
            $table->string('subject_type')->nullable()->index();
            $table->unsignedBigInteger('subject_id')->nullable()->index();
            $table->string('subject_label')->nullable();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('user_name')->nullable();
            $table->string('user_email')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['inventory.view', 'inventory.price.view', 'inventory.price.edit', 'inventory.cost', 'inventory.cost.edit', 'activity_logs.view'] as $perm) {
            Permission::create(['name' => $perm, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function createUserWithPermissions(array $permissions): User
    {
        $user = User::query()->create([
            'name' => 'مدیر تست',
            'email' => 'admin@example.test',
            'password' => bcrypt('secret'),
        ]);
        $user->givePermissionTo($permissions);

        return $user;
    }

    public function test_percent_increase_updates_both_columns_for_direct_active_services_only_and_writes_audit(): void
    {
        $user = $this->createUserWithPermissions([
            'inventory.view', 'inventory.price.view', 'inventory.price.edit',
            'inventory.cost', 'inventory.cost.edit', 'activity_logs.view',
        ]);

        $root = InventorySection::query()->create(['name' => 'پوست و زیبایی', 'level' => 1]);
        $sub = InventorySection::query()->create(['parent_id' => $root->id, 'level' => 2, 'name' => 'فیلر']);
        $nestedChild = InventorySection::query()->create(['parent_id' => $sub->id, 'level' => 3, 'name' => 'زیرشاخه تودرتو']);
        $otherSub = InventorySection::query()->create(['parent_id' => $root->id, 'level' => 2, 'name' => 'بوتاکس']);

        $svc1 = Inventory::query()->create(['section_id' => $sub->id, 'name' => 'آیدیا لب', 'amount' => '20000000', 'price' => '8167000', 'active' => true]);
        $svc2 = Inventory::query()->create(['section_id' => $sub->id, 'name' => 'سرویس گرد کردن', 'amount' => '15', 'price' => '1000', 'active' => true]);
        $inactive = Inventory::query()->create(['section_id' => $sub->id, 'name' => 'غیرفعال', 'amount' => '1000000', 'price' => '500000', 'active' => false]);
        $nestedSvc = Inventory::query()->create(['section_id' => $nestedChild->id, 'name' => 'خدمت تودرتو', 'amount' => '2000000', 'price' => '800000', 'active' => true]);
        $otherSvc = Inventory::query()->create(['section_id' => $otherSub->id, 'name' => 'لوسنترا', 'amount' => '5300000', 'price' => '200000', 'active' => true]);

        $response = $this->actingAs($user)->postJson("/api/inventory/sections/{$sub->id}/bulk-price-increase", [
            'method' => 'percent',
            'value' => 5,
            'apply_price' => true,
            'apply_cost' => true,
            'idempotency_key' => 'test-key-001',
        ]);

        $response->assertOk();
        $response->assertJsonPath('idempotent_replay', false);
        $response->assertJsonPath('summary.updated_count', 2);
        $response->assertJsonPath('summary.skipped_inactive_count', 1);

        // Exact half-up integer toman math: 20,000,000 * 1.05 = 21,000,000; 8,167,000 * 1.05 = 8,575,350
        $this->assertSame('21000000', $svc1->fresh()->amount);
        $this->assertSame('8575350', $svc1->fresh()->price);
        // 15 * 1.05 = 15.75 -> 16; 1000 * 1.05 = 1050
        $this->assertSame('16', $svc2->fresh()->amount);
        $this->assertSame('1050', $svc2->fresh()->price);

        // Inactive, nested child, and other subsection must stay untouched
        $this->assertSame('1000000', $inactive->fresh()->amount);
        $this->assertSame('500000', $inactive->fresh()->price);
        $this->assertSame('2000000', $nestedSvc->fresh()->amount);
        $this->assertSame('800000', $nestedSvc->fresh()->price);
        $this->assertSame('5300000', $otherSvc->fresh()->amount);
        $this->assertSame('200000', $otherSvc->fresh()->price);

        $auditId = $response->json('audit_id');
        $this->assertNotNull($auditId);
        $audit = ActivityLog::query()->findOrFail($auditId);
        $this->assertSame('bulk_price_increase', $audit->event);
        $this->assertSame('انبار', $audit->section);
        $this->assertSame($sub->id, (int) $audit->subject_id);
        $this->assertSame('پوست و زیبایی / فیلر', $audit->subject_label);
        $this->assertSame($user->id, (int) $audit->user_id);
        $this->assertSame('half_up_integer_toman', data_get($audit->metadata, 'rounding'));
        $this->assertCount(2, data_get($audit->metadata, 'items', []));
        $this->assertSame(20000000, data_get($audit->metadata, 'items.0.old_amount'));
        $this->assertSame(21000000, data_get($audit->metadata, 'items.0.new_amount'));
        $this->assertSame(8167000, data_get($audit->metadata, 'items.0.old_price'));
        $this->assertSame(8575350, data_get($audit->metadata, 'items.0.new_price'));

        // Idempotent replay with same key must NOT apply +5% a second time
        $replay = $this->actingAs($user)->postJson("/api/inventory/sections/{$sub->id}/bulk-price-increase", [
            'method' => 'percent',
            'value' => 5,
            'apply_price' => true,
            'apply_cost' => true,
            'idempotency_key' => 'test-key-001',
        ]);
        $replay->assertOk();
        $replay->assertJsonPath('idempotent_replay', true);
        $replay->assertJsonPath('audit_id', $auditId);
        $this->assertSame('21000000', $svc1->fresh()->amount);
        $this->assertSame('8575350', $svc1->fresh()->price);

        // History endpoint & ActivityLogs endpoint both expose it cleanly
        $this->actingAs($user)
            ->getJson("/api/inventory/sections/{$sub->id}/bulk-price-increases")
            ->assertOk()
            ->assertJsonPath('history.0.id', $auditId)
            ->assertJsonPath('history.0.method', 'percent')
            ->assertJsonPath('history.0.value', 5);

        $this->actingAs($user)
            ->getJson('/api/activity-logs?event=bulk_price_increase')
            ->assertOk()
            ->assertJsonPath('data.0.id', $auditId)
            ->assertJsonPath('data.0.event_label', 'افزایش گروهی قیمت');
    }

    public function test_fixed_amount_on_price_only_leaves_material_cost_unchanged(): void
    {
        $user = $this->createUserWithPermissions(['inventory.price.view', 'inventory.price.edit']);
        $root = InventorySection::query()->create(['name' => 'پوست', 'level' => 1]);
        $sub = InventorySection::query()->create(['parent_id' => $root->id, 'level' => 2, 'name' => 'بوتاکس']);

        $svc = Inventory::query()->create(['section_id' => $sub->id, 'name' => 'لوسنترا', 'amount' => '5300000', 'price' => '200000', 'active' => true]);

        $response = $this->actingAs($user)->postJson("/api/inventory/sections/{$sub->id}/bulk-price-increase", [
            'method' => 'fixed',
            'value' => 250000,
            'apply_price' => true,
            'apply_cost' => false,
        ]);

        $response->assertOk();
        $this->assertSame('5550000', $svc->fresh()->amount);
        $this->assertSame('200000', $svc->fresh()->price);
    }

    public function test_fixed_amount_on_cost_only_leaves_sale_price_unchanged(): void
    {
        $user = $this->createUserWithPermissions(['inventory.cost', 'inventory.cost.edit']);
        $root = InventorySection::query()->create(['name' => 'پوست', 'level' => 1]);
        $sub = InventorySection::query()->create(['parent_id' => $root->id, 'level' => 2, 'name' => 'بوتاکس']);

        $svc = Inventory::query()->create(['section_id' => $sub->id, 'name' => 'لوسنترا', 'amount' => '5300000', 'price' => '200000', 'active' => true]);

        $response = $this->actingAs($user)->postJson("/api/inventory/sections/{$sub->id}/bulk-price-increase", [
            'method' => 'fixed',
            'value' => 100000,
            'apply_price' => false,
            'apply_cost' => true,
        ]);

        $response->assertOk();
        $this->assertSame('5300000', $svc->fresh()->amount);
        $this->assertSame('300000', $svc->fresh()->price);
    }

    public function test_column_permissions_are_enforced_independently(): void
    {
        $priceOnlyUser = $this->createUserWithPermissions(['inventory.price.edit']);
        $costOnlyUser = $this->createUserWithPermissions(['inventory.cost.edit']);

        $root = InventorySection::query()->create(['name' => 'پوست', 'level' => 1]);
        $sub = InventorySection::query()->create(['parent_id' => $root->id, 'level' => 2, 'name' => 'فیلر']);
        Inventory::query()->create(['section_id' => $sub->id, 'name' => 'سرویس', 'amount' => '1000000', 'price' => '300000', 'active' => true]);

        $this->actingAs($priceOnlyUser)->postJson("/api/inventory/sections/{$sub->id}/bulk-price-increase", [
            'method' => 'percent',
            'value' => 5,
            'apply_price' => true,
            'apply_cost' => true,
        ])->assertForbidden();

        $this->actingAs($costOnlyUser)->postJson("/api/inventory/sections/{$sub->id}/bulk-price-increase", [
            'method' => 'percent',
            'value' => 5,
            'apply_price' => true,
            'apply_cost' => false,
        ])->assertForbidden();
    }

    public function test_validation_rejects_invalid_inputs_root_section_and_empty_subsection(): void
    {
        $user = $this->createUserWithPermissions(['inventory.price.edit', 'inventory.cost.edit']);
        $root = InventorySection::query()->create(['name' => 'بخش اصلی', 'level' => 1]);
        $emptySub = InventorySection::query()->create(['parent_id' => $root->id, 'level' => 2, 'name' => 'خالی']);
        $sub = InventorySection::query()->create(['parent_id' => $root->id, 'level' => 2, 'name' => 'دارای خدمت']);
        Inventory::query()->create(['section_id' => $sub->id, 'name' => 'سرویس', 'amount' => '1000000', 'price' => '300000', 'active' => true]);

        // Neither column selected
        $this->actingAs($user)->postJson("/api/inventory/sections/{$sub->id}/bulk-price-increase", [
            'method' => 'percent', 'value' => 5, 'apply_price' => false, 'apply_cost' => false,
        ])->assertStatus(422);

        // Zero / negative value
        $this->actingAs($user)->postJson("/api/inventory/sections/{$sub->id}/bulk-price-increase", [
            'method' => 'percent', 'value' => 0, 'apply_price' => true, 'apply_cost' => false,
        ])->assertStatus(422);

        // Non-integer fixed amount
        $this->actingAs($user)->postJson("/api/inventory/sections/{$sub->id}/bulk-price-increase", [
            'method' => 'fixed', 'value' => 100.5, 'apply_price' => true, 'apply_cost' => false,
        ])->assertStatus(422);

        // Root section rejected
        $this->actingAs($user)->postJson("/api/inventory/sections/{$root->id}/bulk-price-increase", [
            'method' => 'percent', 'value' => 5, 'apply_price' => true, 'apply_cost' => false,
        ])->assertStatus(422);

        // Empty subsection rejected
        $this->actingAs($user)->postJson("/api/inventory/sections/{$emptySub->id}/bulk-price-increase", [
            'method' => 'percent', 'value' => 5, 'apply_price' => true, 'apply_cost' => false,
        ])->assertStatus(422);
    }
}
