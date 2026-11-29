<?php

namespace Database\Seeders;

use App\Support\PermissionCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissionNames = PermissionCatalog::names();
        $permissionNames->each(fn (string $name) => Permission::findOrCreate($name, 'web'));

        $byPrefix = fn (array $prefixes) => $permissionNames->filter(fn (string $name) => collect($prefixes)
            ->contains(fn (string $prefix) => str_starts_with($name, $prefix.'.')));
        $employeePortal = ['personal_report.view', 'personal_report.details', 'employee_portal.leave_request',
            'employee_portal.advance_request', 'employee_portal.message'];
        $groupChat = ['group_chat.view', 'group_chat.send', 'group_chat.edit', 'group_chat.delete'];

        // نقش‌ها با مجوزهای «پایه» تعریف می‌شوند و expandLegacy آن‌ها را به مجوزهای جزئی
        // معادل گسترش می‌دهد؛ همان قاعده‌ای که مهاجرت روی کلینیک‌های موجود اعمال کرد.
        /** @var array<string, Collection<int, string>> $basePermissions */
        $basePermissions = [
            'مدیر سیستم' => $permissionNames,
            'مدیر مجموعه' => $permissionNames->reject(fn (string $name) => str_starts_with($name, 'settings.')
                || in_array($name, ['roles.manage', 'roles.view', 'roles.assign'], true)),
            'پرسنل مجموعه' => $permissionNames->filter(fn (string $name) => str_ends_with($name, '.view')
                && ! str_starts_with($name, 'settings.'))
                ->merge(['patients.view_phone', 'attendance.clock', ...$employeePortal]),
            'پذیرش' => $byPrefix(['patients', 'appointments'])
                ->reject(fn (string $name) => $name === 'appointments.finalized_services_update')
                ->merge(['services.view', 'followups.view', 'followups.create']),
            'پزشک' => collect(['patients.view', 'patients.update', 'appointments.view', 'appointments.update',
                'appointments.past_view', 'appointments.past_update', 'services.view', 'staff_tasks.view', ...$employeePortal]),
            'مشاور' => $byPrefix(['followups'])->merge(['patients.view', 'patients.view_phone', 'appointments.view',
                'appointments.update', 'appointments.past_view', 'appointments.past_update', 'services.view',
                'staff_tasks.view', ...$employeePortal]),
            'حسابدار' => $byPrefix(['reports', 'bills'])->merge(['appointments.daily_income', 'inventory.view', 'inventory.cost']),
            'انباردار' => $byPrefix(['inventory']),
        ];

        foreach ($basePermissions as $roleName => $permissions) {
            $role = Role::findOrCreate($roleName, 'web');
            $isManager = PermissionCatalog::isManagerRole($roleName);
            $expanded = $isManager
                ? $permissions->all()
                : PermissionCatalog::expandLegacy($permissions->merge($groupChat)->all(), false);
            $role->syncPermissions(PermissionCatalog::normalize($expanded));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
