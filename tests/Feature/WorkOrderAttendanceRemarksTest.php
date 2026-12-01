<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Client;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Enquiry;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sir asked for a separate Remarks field on WO > Worker Attendance,
 * saved and shown in the attendance records and included in the
 * downloaded attendance PDF reports (no Excel export exists for Worker
 * Attendance to extend - only the PDF does).
 */
class WorkOrderAttendanceRemarksTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seed(\Database\Seeders\DepartmentSeeder::class);
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);

        $admin = User::create([
            'name' => 'Admin', 'email' => 'admin+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $admin->syncRoles(['Admin']);

        return $admin;
    }

    private function workOrder(User $admin): WorkOrder
    {
        $client = Client::create(['name' => 'C', 'email' => 'c@example.com', 'phone' => '1', 'is_active' => true, 'created_by' => $admin->id]);
        $enquiry = Enquiry::create(['client_id' => $client->id, 'service_type' => 'S', 'contact_name' => 'C', 'contact_phone' => '1', 'status' => 'new', 'source' => 'website', 'created_by' => $admin->id]);

        return WorkOrder::create([
            'client_id' => $client->id, 'title' => 'WO', 'priority' => 'medium',
            'enquiry_id' => $enquiry->id, 'type' => 'new', 'status' => 'in_progress', 'created_by' => $admin->id,
        ]);
    }

    public function test_remarks_can_be_saved_when_recording_attendance_and_is_displayed(): void
    {
        $admin = $this->admin();
        $workOrder = $this->workOrder($admin);
        $worker = Employee::create(['name' => 'Mason Kumar', 'employee_code' => 'W1', 'department_id' => Department::first()->id, 'status' => 'active']);

        $this->actingAs($admin)->post(route('work-orders.attendance.store', $workOrder), [
            'employee_id' => $worker->id, 'date' => '2026-08-05', 'status' => 'half_day',
            'remarks' => 'Left early for a medical appointment',
        ])->assertRedirect();

        $attendance = Attendance::where('work_order_id', $workOrder->id)->where('employee_id', $worker->id)->first();
        $this->assertSame('Left early for a medical appointment', $attendance->remarks);

        $this->actingAs($admin)->get(route('work-orders.show', $workOrder).'?tab=mb')
            ->assertOk()
            ->assertSee('Left early for a medical appointment');
    }

    public function test_remarks_can_be_edited_on_an_existing_attendance_entry(): void
    {
        $admin = $this->admin();
        $workOrder = $this->workOrder($admin);
        $worker = Employee::create(['name' => 'Mason Kumar', 'employee_code' => 'W1', 'department_id' => Department::first()->id, 'status' => 'active']);
        $attendance = $workOrder->attendances()->create([
            'employee_id' => $worker->id, 'date' => '2026-08-05', 'status' => 'present',
            'remarks' => 'Initial note', 'marked_by' => $admin->id,
        ]);

        $this->actingAs($admin)->put(route('work-orders.attendance.update', [$workOrder, $attendance]), [
            'date' => '2026-08-05', 'status' => 'present', 'remarks' => 'Updated note',
        ])->assertRedirect();

        $this->assertSame('Updated note', $attendance->fresh()->remarks);
    }

    public function test_remarks_appear_in_the_single_worker_attendance_pdf(): void
    {
        $admin = $this->admin();
        $workOrder = $this->workOrder($admin);
        $worker = Employee::create(['name' => 'Mason Kumar', 'employee_code' => 'W1', 'department_id' => Department::first()->id, 'status' => 'active']);
        $workOrder->attendances()->create([
            'employee_id' => $worker->id, 'date' => '2026-08-05', 'status' => 'present',
            'remarks' => 'Worked overtime', 'marked_by' => $admin->id,
        ]);

        $records = Attendance::where('work_order_id', $workOrder->id)->where('employee_id', $worker->id)->get();
        $html = view('work-orders.attendance-pdf', compact('workOrder', 'worker', 'records') + ['employee' => $worker, 'from' => '2026-08-01', 'to' => '2026-08-31'])->render();

        $this->assertStringContainsString('Worked overtime', $html);
    }

    public function test_remarks_appear_in_the_all_workers_attendance_pdf(): void
    {
        $admin = $this->admin();
        $workOrder = $this->workOrder($admin);
        $worker = Employee::create(['name' => 'Mason Kumar', 'employee_code' => 'W1', 'department_id' => Department::first()->id, 'status' => 'active']);
        $workOrder->attendances()->create([
            'employee_id' => $worker->id, 'date' => '2026-08-05', 'status' => 'present',
            'remarks' => 'Site inspection delay', 'marked_by' => $admin->id,
        ]);

        $records = Attendance::where('work_order_id', $workOrder->id)
            ->with('employee')->orderBy('date')->get()
            ->groupBy('employee_id')->sortBy(fn ($entries) => $entries->first()->employee?->name ?? '');
        $html = view('work-orders.attendance-pdf-all', compact('workOrder', 'records') + ['from' => '2026-08-01', 'to' => '2026-08-31'])->render();

        $this->assertStringContainsString('Site inspection delay', $html);
    }
}
