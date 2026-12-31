<?php

namespace App\Listeners;

use App\Events\WorkOrderStatusChanged;
use App\Services\AppNotifier;
use Illuminate\Support\Str;

class NotifyWorkOrderStakeholders
{
    public function __construct(private readonly AppNotifier $notifier) {}

    /**
     * Every status change goes to the people concerned with the work order
     * (creator, assigned team leaders and sub-contractors). A newer status
     * replaces an older unread one for the same work order.
     */
    public function handle(WorkOrderStatusChanged $event): void
    {
        $workOrder = $event->workOrder;

        $this->notifier->send(
            $this->notifier->workOrderStakeholders($workOrder),
            'work_order',
            "Work order {$workOrder->work_order_no} is now ".Str::title(str_replace('_', ' ', $workOrder->status)).(auth()->user() ? ' (by '.auth()->user()->name.')' : ''),
            route('work-orders.show', $workOrder),
            "wo-{$workOrder->id}-status"
        );
    }
}
