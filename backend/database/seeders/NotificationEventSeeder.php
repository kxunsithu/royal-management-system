<?php

namespace Database\Seeders;

use App\Models\NotificationEvent;
use Illuminate\Database\Seeder;

class NotificationEventSeeder extends Seeder
{
    public function run(): void
    {
        $events = [
            ['duty.start', 'duty', 'Duty started', 'duty.view_branch', true, false],
            ['duty.end', 'duty', 'Duty ended', 'duty.view_branch', true, false],
            ['duty.cancel', 'duty', 'Duty cancelled', 'duty.view_branch', true, false],
            ['deliveries.assign', 'deliveries', 'Delivery assigned', 'deliveries.view_branch', true, true],
            ['deliveries.unassign', 'deliveries', 'Delivery unassigned', 'deliveries.view_branch', true, true],
            ['deliveries.start', 'deliveries', 'Delivery started', 'deliveries.view_branch', true, true],
            ['deliveries.complete', 'deliveries', 'Delivery completed', 'deliveries.view_branch', true, true],
            ['deliveries.fail', 'deliveries', 'Delivery failed', 'deliveries.view_branch', true, true],
            ['deliveries.return', 'deliveries', 'Delivery returned', 'deliveries.view_branch', true, true],
            ['deliveries.cancel', 'deliveries', 'Delivery cancelled', 'deliveries.view_branch', true, true],
            ['attendance.check_in', 'attendance', 'Employee checked in', 'attendance.view_branch', true, true],
            ['attendance.check_out', 'attendance', 'Employee checked out', 'attendance.view_branch', true, true],
            ['payments.status', 'payments', 'Payment status changed', 'payments.view_branch', true, false],
            ['expenses.status', 'expenses', 'Expense status changed', 'expenses.view_branch', true, false],
            ['cash_closings.status', 'cash_closings', 'Cash closing status changed', 'cash_closings.view_branch', true, false],
        ];

        foreach ($events as [$key, $module, $label, $recipientPermission, $notifyActor, $notifyTarget]) {
            NotificationEvent::query()->updateOrCreate(
                ['key' => $key],
                [
                    'module' => $module,
                    'action' => str($key)->after('.'),
                    'label' => $label,
                    'recipient_permission' => $recipientPermission,
                    'notify_actor' => $notifyActor,
                    'notify_target' => $notifyTarget,
                ],
            );
        }
    }
}
