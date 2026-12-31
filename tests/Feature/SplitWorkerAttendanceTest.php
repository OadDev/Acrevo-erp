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

class SplitWorkerAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private WorkOrder $woOne;

    private WorkOrder $woTwo;

    private Employee $worker;

    private string $date;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DepartmentSeeder::class);
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $this->admin = User::create(['name' => 'Admin', 'email' => uniqid().'@example.com', 'password' => bcrypt('x'), 'department_id' => Department::first()->id, 'is_active' => true]);
        $this->admin->syncRoles(['Admin']);
        $this->woOne = $this->workOrder('Site One');
        $this->woTwo = $this->workOrder('Site Two');
        $this->worker = Employee::create(['employee_code' => 'EMP-'.uniqid(), 'name' => 'Ravi Worker', 'status' => 'active', 'department_id' => Department::first()->id, 'employment_type' => 'daily_wage']);
        $this->date = now()->startOfMonth()->addDays(3)->toDateString();
    }

    private function workOrder(string $title): WorkOrder
    {
        $client = Client::create(['name' => 'C', 'email' => uniqid().'@example.com', 'phone' => '1', 'is_active' => true, 'created_by' => $this->admin->id]);
        $enquiry = Enquiry::create(['client_id' => $client->id, 'service_type' => 'S', 'contact_name' => 'C', 'contact_phone' => '1', 'status' => 'new', 'source' => 'website', 'created_by' => $this->admin->id]);

        return WorkOrder::create(['client_id' => $client->id, 'enquiry_id' => $enquiry->id, 'title' => $title, 'priority' => 'medium', 'type' => 'new', 'status' => 'in_progress', 'created_by' => $this->admin->id]);
    }

    private function mark(WorkOrder $wo, string $status, ?float $salary = null, ?string $date = null)
    {
        return $this->actingAs($this->admin)->post("/work-orders/{$wo->id}/attendance", [
            'employee_id' => $this->worker->id, 'date' => $date ?? $this->date, 'status' => $status, 'salary' => $salary,
        ]);
    }

    public function test_half_day_on_two_work_orders_keeps_separate_entries_and_costs(): void
    {
        $this->mark($this->woOne, 'half_day', 400)->assertSessionHasNoErrors();
        $this->mark($this->woTwo, 'half_day', 450)->assertSessionHasNoErrors();

        $this->assertSame(2, Attendance::where('employee_id', $this->worker->id)->count());
        $this->assertEquals(400, Attendance::where('work_order_id', $this->woOne->id)->sum('salary'));
        $this->assertEquals(450, Attendance::where('work_order_id', $this->woTwo->id)->sum('salary'));

        // Each WO's tab shows the other half of the day.
        $this->actingAs($this->admin)->get("/work-orders/{$this->woOne->id}?tab=attendance")->assertOk()
            ->assertSee('+ Half Day on '.$this->woTwo->work_order_no);

        // Consolidated: one day worked in total, salary from both WOs.
        $this->assertSame(1.0, Attendance::daysWorked(Attendance::where('employee_id', $this->worker->id)->get()));
        $this->actingAs($this->admin)->get('/payroll?scope=worker')->assertOk()->assertSee('Ravi Worker')->assertSee('850.00');
    }

    public function test_a_day_can_never_total_more_than_one_full_day(): void
    {
        $this->mark($this->woOne, 'present', 800)->assertSessionHasNoErrors();
        $this->mark($this->woTwo, 'half_day', 400)->assertSessionHasErrors('status');
        $this->assertSame(1, Attendance::count());

        // Absent / leave on another WO doesn't count towards the day.
        $this->mark($this->woTwo, 'absent')->assertSessionHasNoErrors();

        // Re-marking the same WO updates its entry instead of adding one.
        $this->mark($this->woOne, 'half_day', 400)->assertSessionHasNoErrors();
        $this->assertSame(1, Attendance::where('work_order_id', $this->woOne->id)->count());
        $this->mark($this->woTwo, 'half_day', 400)->assertSessionHasNoErrors();
        $this->assertSame(2, Attendance::where('employee_id', $this->worker->id)->count());

        // Editing one half back to Present would exceed the day.
        $entry = Attendance::where('work_order_id', $this->woTwo->id)->firstOrFail();
        $this->actingAs($this->admin)->put("/work-orders/{$this->woTwo->id}/attendance/{$entry->id}", ['date' => $this->date, 'status' => 'present'])
            ->assertSessionHasErrors('status');
        $this->assertSame('half_day', $entry->fresh()->status);
    }

    public function test_an_hr_entry_without_a_work_order_is_claimed_not_duplicated(): void
    {
        Attendance::create(['employee_id' => $this->worker->id, 'date' => $this->date, 'status' => 'present', 'marked_by' => $this->admin->id]);

        $this->mark($this->woOne, 'present', 800)->assertSessionHasNoErrors();

        $this->assertSame(1, Attendance::where('employee_id', $this->worker->id)->count());
        $this->assertSame($this->woOne->id, Attendance::first()->work_order_id);
    }
}
