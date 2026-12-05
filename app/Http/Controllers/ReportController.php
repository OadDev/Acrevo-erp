<?php

namespace App\Http\Controllers;

use App\Exports\PayrollExport;
use App\Exports\TicketsExport;
use App\Exports\WorkOrdersExport;
use App\Models\Employee;
use App\Models\Ticket;
use App\Models\WorkOrder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    public function index(): View
    {
        $summary = [
            'work_orders_by_status' => WorkOrder::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'tickets_by_type' => Ticket::selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type'),
            'active_employees' => Employee::where('status', 'active')->count(),
        ];

        return view('reports.index', compact('summary'));
    }

    public function exportWorkOrders(Request $request): BinaryFileResponse
    {
        $includeClient = $request->user()->can('work_orders.client_details_view');

        return Excel::download(new WorkOrdersExport($includeClient), 'work-orders.xlsx');
    }

    public function exportPayroll(Request $request): BinaryFileResponse
    {
        $month = (int) $request->get('month', now()->month);
        $year = (int) $request->get('year', now()->year);

        // Only the payroll section(s) this user may see - Worker Payroll
        // access alone must never export employee salaries.
        $sections = array_values(array_filter([
            $request->user()->can('worker_payroll.view') ? 'worker' : null,
            $request->user()->can('employee_payroll.view') ? 'employee' : null,
        ]));
        abort_if($sections === [], 403, 'You do not have access to any payroll section.');

        return Excel::download(new PayrollExport($month, $year, $sections), "payroll-{$year}-{$month}.xlsx");
    }

    public function exportTickets(): BinaryFileResponse
    {
        return Excel::download(new TicketsExport, 'tickets.xlsx');
    }
}
