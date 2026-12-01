<?php

namespace App\Exports;

use App\Models\WorkOrder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class WorkOrdersExport implements FromCollection, WithHeadings
{
    public function __construct(private readonly bool $includeClient = true)
    {
    }

    public function collection(): Collection
    {
        return WorkOrder::with('client')->latest()->get()->map(function (WorkOrder $workOrder) {
            $row = [$workOrder->work_order_no, $workOrder->title];

            if ($this->includeClient) {
                $row[] = $workOrder->client->name;
            }

            return array_merge($row, [
                $workOrder->priority,
                $workOrder->status,
                optional($workOrder->start_date)->format('Y-m-d'),
                optional($workOrder->deadline)->format('Y-m-d'),
                $workOrder->budget_amount,
            ]);
        });
    }

    public function headings(): array
    {
        $headings = ['Work Order No', 'Title'];

        if ($this->includeClient) {
            $headings[] = 'Client';
        }

        return array_merge($headings, ['Priority', 'Status', 'Start Date', 'Deadline', 'Budget']);
    }
}
