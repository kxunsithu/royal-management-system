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
            'users' => ['view', 'view_all', 'create', 'update', 'delete'],
            'roles' => ['view', 'create', 'update', 'delete'],
            'permissions' => ['view', 'assign'],
            'business_settings' => ['view', 'update'],
            'branches' => ['view', 'view_all', 'create', 'update', 'delete'],
            'customers' => ['view', 'view_all', 'create', 'update', 'delete'],
            'parcels' => ['view', 'view_all', 'create', 'update', 'delete'],
            'shipments' => ['view', 'view_all', 'create', 'update', 'delete'],
            'deliveries' => ['view', 'view_all', 'view_branch', 'create', 'update', 'delete', 'assign', 'start', 'complete', 'fail'],
            'duty' => ['view', 'view_all', 'view_branch', 'start', 'end'],
            'delivery_tracking' => ['view', 'view_all', 'view_branch', 'start', 'end'],
            'staff_locations' => ['view', 'view_all', 'view_branch', 'view_history', 'create', 'export'],
            'tracking_settings' => ['view', 'update'],
            'broadcasting' => ['view_all'],
            'payments' => ['view', 'view_all', 'view_branch', 'create', 'update', 'delete', 'approve'],
            'expenses' => ['view', 'view_all', 'view_branch', 'create', 'update', 'delete', 'approve'],
            'cash_closings' => ['view', 'view_all', 'view_branch', 'create', 'update', 'delete', 'approve'],
            'finance' => ['view', 'create', 'update', 'approve'],
            'reports' => ['view', 'view_all', 'export'],
            'activity_logs' => ['view', 'view_all'],
            'dashboard' => ['view', 'view_all'],
            'auth_tokens' => ['view', 'revoke'],
            'attendance' => ['view', 'view_all', 'view_branch', 'check_in', 'check_out', 'manage'],
            'notifications' => ['view', 'view_all', 'read', 'manage'],
            'notification_settings' => ['view', 'update'],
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
                'deliveries.view', 'deliveries.view_branch', 'deliveries.create', 'deliveries.update', 'deliveries.assign', 'deliveries.start', 'deliveries.complete', 'deliveries.fail',
                'duty.view', 'duty.view_branch', 'duty.start', 'duty.end',
                'delivery_tracking.view', 'delivery_tracking.view_branch',
                'staff_locations.view', 'staff_locations.view_branch', 'staff_locations.view_history',
                'tracking_settings.view',
                'reports.view',
                'activity_logs.view',
                'dashboard.view',
                'auth_tokens.view', 'auth_tokens.revoke',
                'attendance.view', 'attendance.view_branch', 'attendance.check_in', 'attendance.check_out', 'attendance.manage',
                'notifications.view', 'notifications.read', 'notifications.manage',
                'notification_settings.view',
            ]],
            'accountant' => ['display_name' => 'Accountant', 'is_system_default' => true, 'permissions' => [
                'finance.view', 'finance.create', 'finance.update', 'finance.approve',
                'payments.view', 'payments.view_all', 'payments.create', 'payments.update', 'payments.approve',
                'expenses.view', 'expenses.view_all', 'expenses.create', 'expenses.update', 'expenses.approve',
                'cash_closings.view', 'cash_closings.view_all', 'cash_closings.create', 'cash_closings.update', 'cash_closings.approve',
                'reports.view', 'reports.view_all', 'reports.export', 'parcels.view', 'deliveries.view', 'customers.view',
                'activity_logs.view', 'activity_logs.view_all',
                'dashboard.view', 'dashboard.view_all',
                'auth_tokens.view', 'auth_tokens.revoke',
                'attendance.view', 'attendance.view_all',
                'notifications.view', 'notifications.view_all', 'notifications.read', 'notifications.manage',
                'notification_settings.view', 'notification_settings.update',
            ]],
            'delivery_staff' => ['display_name' => 'Delivery Staff', 'is_system_default' => true, 'permissions' => [
                'deliveries.view', 'deliveries.start', 'deliveries.complete', 'deliveries.fail',
                'duty.view', 'duty.start', 'duty.end', 'parcels.view',
                'delivery_tracking.view', 'delivery_tracking.start', 'delivery_tracking.end',
                'staff_locations.view', 'staff_locations.create',
                'auth_tokens.view', 'auth_tokens.revoke',
                'attendance.view', 'attendance.check_in', 'attendance.check_out',
                'notifications.view', 'notifications.read',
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

        $this->call(NotificationEventSeeder::class);
    }
}
