<?php

namespace App\Http\Controllers\WorkOrder;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\WorkOrder;
use App\Support\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class WorkOrderAttendanceController extends Controller
{
    public function store(Request $request, WorkOrder $workOrder): RedirectResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'exists:employees,id'],
            'date' => ['required', 'date'],
            'status' => ['required', 'in:present,absent,half_day,leave'],
            'check_in' => ['nullable', 'date_format:H:i'],
            'check_out' => ['nullable', 'date_format:H:i', 'after:check_in'],
            'break_minutes' => ['nullable', 'integer', 'min:0'],
            'salary' => ['nullable', 'numeric', 'min:0'],
            'advance' => ['nullable', 'numeric', 'min:0'],
            'remarks' => ['nullable', 'string'],
        ]);

        $hoursWorked = null;
        if (! empty($data['check_in']) && ! empty($data['check_out'])) {
            $hoursWorked = round(
                (strtotime($data['check_out']) - strtotime($data['check_in'])) / 3600
                - (($data['break_minutes'] ?? 0) / 60),
                2
            );
            $hoursWorked = max($hoursWorked, 0);
        }

        Attendance::updateOrCreate(
            ['employee_id' => $data['employee_id'], 'date' => $data['date']],
            [
                'work_order_id' => $workOrder->id,
                'status' => $data['status'],
                'check_in' => $data['check_in'] ?? null,
                'check_out' => $data['check_out'] ?? null,
                'break_minutes' => $data['break_minutes'] ?? null,
                'hours_worked' => $hoursWorked,
                'salary' => $data['salary'] ?? null,
                'advance' => $data['advance'] ?? null,
                'remarks' => $data['remarks'] ?? null,
                'marked_by' => $request->user()->id,
            ]
        );

        return back()->with('success', 'Attendance recorded.');
    }

    public function update(Request $request, WorkOrder $workOrder, Attendance $attendance): RedirectResponse
    {
        $this->authorizeAnyPermission('wo_attendance.edit');

        abort_unless($attendance->work_order_id === $workOrder->id, 404);

        $data = $request->validate([
            'date' => ['required', 'date'],
            'status' => ['required', 'in:present,absent,half_day,leave'],
            'check_in' => ['nullable', 'date_format:H:i'],
            'check_out' => ['nullable', 'date_format:H:i', 'after:check_in'],
            'break_minutes' => ['nullable', 'integer', 'min:0'],
            'salary' => ['nullable', 'numeric', 'min:0'],
            'advance' => ['nullable', 'numeric', 'min:0'],
            'remarks' => ['nullable', 'string'],
        ]);

        $hoursWorked = null;
        if (! empty($data['check_in']) && ! empty($data['check_out'])) {
            $hoursWorked = round(
                (strtotime($data['check_out']) - strtotime($data['check_in'])) / 3600
                - (($data['break_minutes'] ?? 0) / 60),
                2
            );
            $hoursWorked = max($hoursWorked, 0);
        }

        $attendance->update([
            'date' => $data['date'],
            'status' => $data['status'],
            'check_in' => $data['check_in'] ?? null,
            'check_out' => $data['check_out'] ?? null,
            'break_minutes' => $data['break_minutes'] ?? null,
            'hours_worked' => $hoursWorked,
            'salary' => $data['salary'] ?? null,
            'advance' => $data['advance'] ?? null,
            'remarks' => $data['remarks'] ?? null,
        ]);

        return back()->with('success', 'Attendance updated.');
    }

    public function destroy(WorkOrder $workOrder, Attendance $attendance): RedirectResponse
    {
        $this->authorizeAnyPermission('wo_attendance.delete');

        abort_unless($attendance->work_order_id === $workOrder->id, 404);

        $attendance->delete();

        return back()->with('success', 'Attendance entry removed.');
    }

    /**
     * With employee_id, the original single-worker attendance sheet. Without
     * it - the common case for weekly salary payout, where every worker's
     * attendance for the period is needed at once - every worker active in
     * the date range, grouped with their own subtotal, in one PDF that can
     * be printed and handed out alongside that week's pay.
     */
    public function pdf(Request $request, WorkOrder $workOrder)
    {
        $data = $request->validate([
            'employee_id' => ['nullable', 'exists:employees,id'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $from = $data['from'] ?? now()->startOfMonth()->toDateString();
        $to = $data['to'] ?? now()->toDateString();

        if (! empty($data['employee_id'])) {
            // withTrashed() so a relieved worker's historical attendance on
            // this work order can still be exported, not just active workers.
            $employee = Employee::withTrashed()->findOrFail($data['employee_id']);

            $records = Attendance::where('work_order_id', $workOrder->id)
                ->where('employee_id', $employee->id)
                ->whereDate('date', '>=', $from)
                ->whereDate('date', '<=', $to)
                ->orderBy('date')
                ->get();

            $pdf = Pdf::loadView('work-orders.attendance-pdf', compact('workOrder', 'employee', 'records', 'from', 'to'));

            return $pdf->download($employee->name.'-'.$workOrder->work_order_no.'-Attendance-'.$from.'-to-'.$to.'.pdf');
        }

        $records = Attendance::where('work_order_id', $workOrder->id)
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to)
            ->with('employee')
            ->orderBy('date')
            ->get()
            ->groupBy('employee_id')
            ->sortBy(fn ($entries) => $entries->first()->employee?->name ?? '');

        $pdf = Pdf::loadView('work-orders.attendance-pdf-all', compact('workOrder', 'records', 'from', 'to'));

        return $pdf->download($workOrder->work_order_no.'-Attendance-'.$from.'-to-'.$to.'.pdf');
    }
}
