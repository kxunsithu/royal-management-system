<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RbacSeeder extends Seeder
{
    public function run(): void
    {
        $modules = [
            'users' => ['view', 'create', 'update', 'delete'],
            'roles' => ['view', 'create', 'update', 'delete'],
            'permissions' => ['view', 'assign'],
            'business_settings' => ['view', 'update'],
            'branches' => ['view', 'create', 'update', 'delete'],
            'customers' => ['view', 'create', 'update', 'delete'],
            'parcels' => ['view', 'create', 'update', 'delete'],
            'shipments' => ['view', 'create', 'update', 'delete'],
            'deliveries' => ['view', 'create', 'update', 'delete', 'assign', 'start', 'complete', 'fail'],
            'duty' => ['view', 'start', 'end'],
            'staff_locations' => ['view', 'view_all', 'view_history', 'export'],
            'finance' => ['view', 'create', 'update', 'approve'],
            'reports' => ['view', 'export'],
            'activity_logs' => ['view'],
        ];

        $permissionIds = [];
        foreach ($modules as $module => $actions) {
            foreach ($actions as $action) {
                $name = $module . '.' . $action;
                $permission = Permission::query()->updateOrCreate(
                    ['name' => $name],
                    [
                        'module' => $module,
                        'action' => $action,
                        'display_name' => str($module)->replace('_', ' ')->title() . ' ' . str($action)->replace('_', ' ')->title(),
                        'description' => null,
                    ]
                );
                $permissionIds[$name] = $permission->id;
            }
        }

        $roles = [
            'admin' => ['display_name' => 'Admin', 'is_system_default' => true, 'permissions' => array_keys($permissionIds)],
            'manager' => ['display_name' => 'Manager', 'is_system_default' => true, 'permissions' => [
                'users.view', 'branches.view', 'customers.view', 'customers.create', 'customers.update',
                'parcels.view', 'parcels.create', 'parcels.update', 'shipments.view', 'shipments.create', 'shipments.update',
                'deliveries.view', 'deliveries.create', 'deliveries.update', 'deliveries.assign', 'deliveries.start', 'deliveries.complete', 'deliveries.fail',
                'duty.view', 'duty.start', 'duty.end',
                'staff_locations.view', 'staff_locations.view_all', 'staff_locations.view_history',
                'reports.view',
            ]],
            'accountant' => ['display_name' => 'Accountant', 'is_system_default' => true, 'permissions' => [
                'finance.view', 'finance.create', 'finance.update', 'finance.approve',
                'reports.view', 'reports.export', 'parcels.view', 'deliveries.view', 'customers.view',
            ]],
            'delivery_staff' => ['display_name' => 'Delivery Staff', 'is_system_default' => true, 'permissions' => [
                'deliveries.view', 'deliveries.start', 'deliveries.complete', 'deliveries.fail',
                'duty.view', 'duty.start', 'duty.end', 'parcels.view',
            ]],
        ];

        foreach ($roles as $name => $config) {
            $role = Role::query()->updateOrCreate(
                ['name' => $name],
                [
                    'display_name' => $config['display_name'],
                    'description' => $config['display_name'] . ' default system role',
                    'is_system_default' => $config['is_system_default'],
                ]
            );
            $ids = collect($config['permissions'])->map(fn ($p) => $permissionIds[$p] ?? null)->filter()->values();
            $role->permissions()->sync($ids);
        }
    }
}
