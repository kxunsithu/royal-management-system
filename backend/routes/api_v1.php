<?php

use App\Http\Controllers\Api\V1\ActivityLogController;
use App\Http\Controllers\Api\V1\AttendanceController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BranchController;
use App\Http\Controllers\Api\V1\BusinessSettingController;
use App\Http\Controllers\Api\V1\CashClosingController;
use App\Http\Controllers\Api\V1\CustomerAddressController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\ExpenseController;
use App\Http\Controllers\Api\V1\DeliveryController;
use App\Http\Controllers\Api\V1\DeliveryTrackingController;
use App\Http\Controllers\Api\V1\DutySessionController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\NotificationSettingController;
use App\Http\Controllers\Api\V1\ParcelController;
use App\Http\Controllers\Api\V1\StaffLocationController;
use App\Http\Controllers\Api\V1\TrackingSettingController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PermissionController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\SetupController;
use App\Http\Controllers\Api\V1\ShipmentController;
use App\Http\Controllers\Api\V1\TokenController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\UserPermissionController;
use App\Http\Controllers\Api\V1\UserRoleController;
use Illuminate\Support\Facades\Route;

Route::get('/health', [HealthController::class, 'index']);

Route::prefix('setup')->group(function () {
    Route::get('/status', [SetupController::class, 'status']);
    Route::post('/initial', [SetupController::class, 'store']);
});

Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/change-password', [UserController::class, 'changePassword']);
        Route::get('/tokens', [TokenController::class, 'index'])->middleware('permission:auth_tokens.view');
        Route::delete('/tokens/{token}', [TokenController::class, 'destroy'])->middleware('permission:auth_tokens.revoke');
    });
});

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('permission:dashboard.view');

    // Attendance
    Route::get('/attendances', [AttendanceController::class, 'index'])->middleware('permission:attendance.view');
    Route::post('/attendances/check-in', [AttendanceController::class, 'checkIn'])->middleware('permission:attendance.check_in');
    Route::post('/attendances', [AttendanceController::class, 'store'])->middleware('permission:attendance.manage');
    Route::get('/attendances/{attendance}', [AttendanceController::class, 'show'])->middleware('permission:attendance.view');
    Route::post('/attendances/{attendance}/check-out', [AttendanceController::class, 'checkOut'])->middleware('permission:attendance.check_out');
    Route::put('/attendances/{attendance}', [AttendanceController::class, 'update'])->middleware('permission:attendance.manage');
    Route::patch('/attendances/{attendance}', [AttendanceController::class, 'update'])->middleware('permission:attendance.manage');
    Route::delete('/attendances/{attendance}', [AttendanceController::class, 'destroy'])->middleware('permission:attendance.manage');

    // Business settings
    Route::get('/business-settings', [BusinessSettingController::class, 'show'])->middleware('permission:business_settings.view');
    Route::put('/business-settings', [BusinessSettingController::class, 'update'])->middleware('permission:business_settings.update');

    // Branches
    Route::get('/branches', [BranchController::class, 'index'])->middleware('permission:branches.view');
    Route::post('/branches', [BranchController::class, 'store'])->middleware('permission:branches.create');
    Route::get('/branches/{branch}', [BranchController::class, 'show'])->middleware('permission:branches.view');
    Route::put('/branches/{branch}', [BranchController::class, 'update'])->middleware('permission:branches.update');
    Route::patch('/branches/{branch}', [BranchController::class, 'update'])->middleware('permission:branches.update');
    Route::delete('/branches/{branch}', [BranchController::class, 'destroy'])->middleware('permission:branches.delete');
    Route::post('/branches/{branch}/activate', [BranchController::class, 'activate'])->middleware('permission:branches.update');

    // Users
    Route::get('/users', [UserController::class, 'index'])->middleware('permission:users.view');
    Route::post('/users', [UserController::class, 'store'])->middleware('permission:users.create');
    Route::get('/users/{user}', [UserController::class, 'show'])->middleware('permission:users.view');
    Route::put('/users/{user}', [UserController::class, 'update'])->middleware('permission:users.update');
    Route::patch('/users/{user}', [UserController::class, 'update'])->middleware('permission:users.update');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->middleware('permission:users.delete');
    Route::post('/users/{user}/activate', [UserController::class, 'activate'])->middleware('permission:users.update');
    Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->middleware('permission:users.update');
    Route::put('/users/{user}/roles', [UserRoleController::class, 'sync'])->middleware('permission:users.update');
    Route::get('/users/{user}/permissions', [UserPermissionController::class, 'show'])->middleware('permission:permissions.view');
    Route::put('/users/{user}/permissions', [UserPermissionController::class, 'sync'])->middleware('permission:permissions.assign');

    // Roles
    Route::get('/roles', [RoleController::class, 'index'])->middleware('permission:roles.view');
    Route::post('/roles', [RoleController::class, 'store'])->middleware('permission:roles.create');
    Route::get('/roles/{role}', [RoleController::class, 'show'])->middleware('permission:roles.view');
    Route::put('/roles/{role}', [RoleController::class, 'update'])->middleware('permission:roles.update');
    Route::patch('/roles/{role}', [RoleController::class, 'update'])->middleware('permission:roles.update');
    Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->middleware('permission:roles.delete');
    Route::put('/roles/{role}/permissions', [RoleController::class, 'syncPermissions'])->middleware('permission:permissions.assign');

    // Customers & addresses
    Route::get('/customers', [CustomerController::class, 'index'])->middleware('permission:customers.view');
    Route::post('/customers', [CustomerController::class, 'store'])->middleware('permission:customers.create');
    Route::get('/customers/{customer}', [CustomerController::class, 'show'])->middleware('permission:customers.view');
    Route::put('/customers/{customer}', [CustomerController::class, 'update'])->middleware('permission:customers.update');
    Route::patch('/customers/{customer}', [CustomerController::class, 'update'])->middleware('permission:customers.update');
    Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->middleware('permission:customers.delete');
    Route::post('/customers/{customer}/activate', [CustomerController::class, 'activate'])->middleware('permission:customers.update');
    Route::get('/customers/{customer}/addresses', [CustomerAddressController::class, 'index'])->middleware('permission:customers.view');
    Route::post('/customers/{customer}/addresses', [CustomerAddressController::class, 'store'])->middleware('permission:customers.create');
    Route::put('/customers/{customer}/addresses/{address}', [CustomerAddressController::class, 'update'])->middleware('permission:customers.update');
    Route::patch('/customers/{customer}/addresses/{address}', [CustomerAddressController::class, 'update'])->middleware('permission:customers.update');
    Route::delete('/customers/{customer}/addresses/{address}', [CustomerAddressController::class, 'destroy'])->middleware('permission:customers.delete');

    // Parcels
    Route::get('/parcels', [ParcelController::class, 'index'])->middleware('permission:parcels.view');
    Route::post('/parcels', [ParcelController::class, 'store'])->middleware('permission:parcels.create');
    Route::get('/parcels/{parcel}', [ParcelController::class, 'show'])->middleware('permission:parcels.view');
    Route::put('/parcels/{parcel}', [ParcelController::class, 'update'])->middleware('permission:parcels.update');
    Route::patch('/parcels/{parcel}', [ParcelController::class, 'update'])->middleware('permission:parcels.update');
    Route::delete('/parcels/{parcel}', [ParcelController::class, 'destroy'])->middleware('permission:parcels.delete');
    Route::post('/parcels/{parcel}/status', [ParcelController::class, 'changeStatus'])->middleware('permission:parcels.update');
    Route::get('/parcels/{parcel}/status-histories', [ParcelController::class, 'statusHistories'])->middleware('permission:parcels.view');

    // Shipments & transfers
    Route::get('/shipments', [ShipmentController::class, 'index'])->middleware('permission:shipments.view');
    Route::post('/shipments', [ShipmentController::class, 'store'])->middleware('permission:shipments.create');
    Route::get('/shipments/{shipment}', [ShipmentController::class, 'show'])->middleware('permission:shipments.view');
    Route::put('/shipments/{shipment}', [ShipmentController::class, 'update'])->middleware('permission:shipments.update');
    Route::patch('/shipments/{shipment}', [ShipmentController::class, 'update'])->middleware('permission:shipments.update');
    Route::delete('/shipments/{shipment}', [ShipmentController::class, 'destroy'])->middleware('permission:shipments.delete');
    Route::get('/shipments/{shipment}/parcels', [ShipmentController::class, 'parcels'])->middleware('permission:shipments.view');
    Route::post('/shipments/{shipment}/parcels', [ShipmentController::class, 'addParcels'])->middleware('permission:shipments.update');
    Route::delete('/shipments/{shipment}/parcels/{parcel}', [ShipmentController::class, 'removeParcel'])->middleware('permission:shipments.update');
    Route::post('/shipments/{shipment}/depart', [ShipmentController::class, 'depart'])->middleware('permission:shipments.update');
    Route::post('/shipments/{shipment}/arrive', [ShipmentController::class, 'arrive'])->middleware('permission:shipments.update');
    Route::post('/shipments/{shipment}/receive', [ShipmentController::class, 'receive'])->middleware('permission:shipments.update');
    Route::post('/shipments/{shipment}/cancel', [ShipmentController::class, 'cancel'])->middleware('permission:shipments.update');

    // Deliveries & assignments
    Route::get('/deliveries', [DeliveryController::class, 'index'])->middleware('permission:deliveries.view');
    Route::post('/deliveries', [DeliveryController::class, 'store'])->middleware('permission:deliveries.create');
    Route::get('/deliveries/{delivery}', [DeliveryController::class, 'show'])->middleware('permission:deliveries.view');
    Route::put('/deliveries/{delivery}', [DeliveryController::class, 'update'])->middleware('permission:deliveries.update');
    Route::patch('/deliveries/{delivery}', [DeliveryController::class, 'update'])->middleware('permission:deliveries.update');
    Route::delete('/deliveries/{delivery}', [DeliveryController::class, 'destroy'])->middleware('permission:deliveries.delete');
    Route::get('/deliveries/{delivery}/assignments', [DeliveryController::class, 'assignments'])->middleware('permission:deliveries.view');
    Route::post('/deliveries/{delivery}/assign', [DeliveryController::class, 'assign'])->middleware('permission:deliveries.assign');
    Route::post('/deliveries/{delivery}/unassign', [DeliveryController::class, 'unassign'])->middleware('permission:deliveries.assign');
    Route::post('/deliveries/{delivery}/start', [DeliveryController::class, 'start'])->middleware('permission:deliveries.start');
    Route::post('/deliveries/{delivery}/complete', [DeliveryController::class, 'complete'])->middleware('permission:deliveries.complete');
    Route::post('/deliveries/{delivery}/fail', [DeliveryController::class, 'fail'])->middleware('permission:deliveries.fail');
    Route::post('/deliveries/{delivery}/return', [DeliveryController::class, 'returnToBranch'])->middleware('permission:deliveries.fail');
    Route::post('/deliveries/{delivery}/cancel', [DeliveryController::class, 'cancel'])->middleware('permission:deliveries.update');

    // Duty sessions
    Route::get('/duty-sessions', [DutySessionController::class, 'index'])->middleware('permission:duty.view');
    Route::post('/duty-sessions/start', [DutySessionController::class, 'start'])->middleware('permission:duty.start');
    Route::get('/duty-sessions/{dutySession}', [DutySessionController::class, 'show'])->middleware('permission:duty.view');
    Route::post('/duty-sessions/{dutySession}/end', [DutySessionController::class, 'end'])->middleware('permission:duty.end');
    Route::post('/duty-sessions/{dutySession}/cancel', [DutySessionController::class, 'cancel'])->middleware('permission:duty.end');

    // Delivery tracking sessions
    Route::get('/delivery-tracking-sessions', [DeliveryTrackingController::class, 'index'])->middleware('permission:delivery_tracking.view');
    Route::post('/delivery-tracking-sessions/start', [DeliveryTrackingController::class, 'start'])->middleware('permission:delivery_tracking.start');
    Route::get('/delivery-tracking-sessions/{deliveryTrackingSession}', [DeliveryTrackingController::class, 'show'])->middleware('permission:delivery_tracking.view');
    Route::post('/delivery-tracking-sessions/{deliveryTrackingSession}/end', [DeliveryTrackingController::class, 'end'])->middleware('permission:delivery_tracking.end');

    // Staff locations
    Route::get('/staff-locations', [StaffLocationController::class, 'index'])->middleware('permission:staff_locations.view');
    Route::post('/staff-locations', [StaffLocationController::class, 'store'])->middleware('permission:staff_locations.create');
    Route::get('/staff-locations/live', [StaffLocationController::class, 'live'])->middleware('permission:staff_locations.view');
    Route::get('/staff-locations/history', [StaffLocationController::class, 'history'])->middleware('permission:staff_locations.view_history');

    // Tracking settings
    Route::get('/tracking-settings', [TrackingSettingController::class, 'index'])->middleware('permission:tracking_settings.view');
    Route::get('/tracking-settings/effective', [TrackingSettingController::class, 'effective'])->middleware('permission:tracking_settings.view');
    Route::put('/tracking-settings', [TrackingSettingController::class, 'upsert'])->middleware('permission:tracking_settings.update');

    // Payments
    Route::get('/payments', [PaymentController::class, 'index'])->middleware('permission:payments.view');
    Route::post('/payments', [PaymentController::class, 'store'])->middleware('permission:payments.create');
    Route::get('/payments/{payment}', [PaymentController::class, 'show'])->middleware('permission:payments.view');
    Route::put('/payments/{payment}', [PaymentController::class, 'update'])->middleware('permission:payments.update');
    Route::patch('/payments/{payment}', [PaymentController::class, 'update'])->middleware('permission:payments.update');
    Route::post('/payments/{payment}/status', [PaymentController::class, 'updateStatus'])->middleware('permission:payments.approve');
    Route::delete('/payments/{payment}', [PaymentController::class, 'destroy'])->middleware('permission:payments.delete');

    // Expenses
    Route::get('/expenses', [ExpenseController::class, 'index'])->middleware('permission:expenses.view');
    Route::post('/expenses', [ExpenseController::class, 'store'])->middleware('permission:expenses.create');
    Route::get('/expenses/{expense}', [ExpenseController::class, 'show'])->middleware('permission:expenses.view');
    Route::put('/expenses/{expense}', [ExpenseController::class, 'update'])->middleware('permission:expenses.update');
    Route::patch('/expenses/{expense}', [ExpenseController::class, 'update'])->middleware('permission:expenses.update');
    Route::post('/expenses/{expense}/status', [ExpenseController::class, 'updateStatus'])->middleware('permission:expenses.approve');
    Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->middleware('permission:expenses.delete');

    // Cash closings
    Route::get('/cash-closings', [CashClosingController::class, 'index'])->middleware('permission:cash_closings.view');
    Route::post('/cash-closings', [CashClosingController::class, 'store'])->middleware('permission:cash_closings.create');
    Route::get('/cash-closings/{cashClosing}', [CashClosingController::class, 'show'])->middleware('permission:cash_closings.view');
    Route::put('/cash-closings/{cashClosing}', [CashClosingController::class, 'update'])->middleware('permission:cash_closings.update');
    Route::patch('/cash-closings/{cashClosing}', [CashClosingController::class, 'update'])->middleware('permission:cash_closings.update');
    Route::post('/cash-closings/{cashClosing}/status', [CashClosingController::class, 'updateStatus'])->middleware('permission:cash_closings.approve');
    Route::delete('/cash-closings/{cashClosing}', [CashClosingController::class, 'destroy'])->middleware('permission:cash_closings.delete');

    // Reports
    Route::get('/reports/overview', [ReportController::class, 'overview'])->middleware('permission:reports.view');
    Route::get('/reports/branches', [ReportController::class, 'branches'])->middleware('permission:reports.view');
    Route::get('/reports/finance', [ReportController::class, 'finance'])->middleware('permission:reports.view');
    Route::get('/reports/employees', [ReportController::class, 'employees'])->middleware('permission:reports.view');
    Route::get('/reports/attendance', [ReportController::class, 'attendance'])->middleware('permission:reports.view');
    Route::get('/reports/location-activity', [ReportController::class, 'locationActivity'])->middleware('permission:reports.view');
    Route::get('/reports/export/{report}', [ReportController::class, 'export'])->middleware('permission:reports.export');

    // Audit / activity logs
    Route::get('/activity-logs', [ActivityLogController::class, 'index'])->middleware('permission:activity_logs.view');
    Route::get('/activity-logs/{activityLog}', [ActivityLogController::class, 'show'])->middleware('permission:activity_logs.view');

    // Notifications & alerts
    Route::get('/notifications/events', [NotificationSettingController::class, 'events'])->middleware('permission:notification_settings.view');
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])->middleware('permission:notifications.view');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->middleware('permission:notifications.read');
    Route::get('/notifications', [NotificationController::class, 'index'])->middleware('permission:notifications.view');
    Route::get('/notifications/{notification}', [NotificationController::class, 'show'])->middleware('permission:notifications.view');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->middleware('permission:notifications.read');
    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy'])->middleware('permission:notifications.manage');

    // Notification settings
    Route::get('/notification-settings', [NotificationSettingController::class, 'index'])->middleware('permission:notification_settings.view');
    Route::get('/notification-settings/effective', [NotificationSettingController::class, 'effective'])->middleware('permission:notification_settings.view');
    Route::put('/notification-settings', [NotificationSettingController::class, 'upsert'])->middleware('permission:notification_settings.update');

    // Permissions
    Route::get('/permissions', [PermissionController::class, 'index'])->middleware('permission:permissions.view');
    Route::post('/permissions', [PermissionController::class, 'store'])->middleware('permission:permissions.assign');
    Route::get('/permissions/{permission}', [PermissionController::class, 'show'])->middleware('permission:permissions.view');
});
