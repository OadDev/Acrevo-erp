<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Task;
use App\Models\TaskSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CalendarTaskAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\DepartmentSeeder::class);
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $this->admin = $this->userWithRole('Admin', 'Admin');
    }

    private function userWithRole(string $role, string $name): User
    {
        $user = User::create([
            'name' => $name, 'email' => 'u+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $user->syncRoles([$role]);

        return $user;
    }

    private function createSchedule(array $fields): TaskSchedule
    {
        $this->actingAs($this->admin)->post('/admin/task-schedules', $fields + [
            'frequency' => 'daily', 'verifier_user_id' => $this->admin->id, 'is_active' => '1',
        ])->assertRedirect();

        return TaskSchedule::latest('id')->firstOrFail();
    }

    public function test_employee_filter_includes_tasks_assigned_to_their_role(): void
    {
        $ravi = $this->userWithRole('Sales', 'Ravi Sales');
        $this->createSchedule(['title' => 'Ravi personal check', 'assignee_type' => 'user', 'assigned_to_user_id' => $ravi->id]);
        $this->createSchedule(['title' => 'All Sales weekly report', 'assignee_type' => 'role', 'assignee_role' => 'Sales']);
        $this->createSchedule(['title' => 'HR payroll check', 'assignee_type' => 'role', 'assignee_role' => 'HR']);

        $this->actingAs($this->admin)->get('/admin/task-schedules?user_id='.$ravi->id)->assertOk()
            ->assertSee('Ravi personal check')
            ->assertSee('All Sales weekly report')
            ->assertDontSee('HR payroll check');
    }

    public function test_role_filter_includes_tasks_assigned_to_people_in_that_role(): void
    {
        $ravi = $this->userWithRole('Sales', 'Ravi Sales');
        $hr = $this->userWithRole('HR', 'Hema HR');
        $this->createSchedule(['title' => 'Ravi personal check', 'assignee_type' => 'user', 'assigned_to_user_id' => $ravi->id]);
        $this->createSchedule(['title' => 'All Sales weekly report', 'assignee_type' => 'role', 'assignee_role' => 'Sales']);
        $this->createSchedule(['title' => 'Hema personal check', 'assignee_type' => 'user', 'assigned_to_user_id' => $hr->id]);

        $this->actingAs($this->admin)->get('/admin/task-schedules?role=Sales')->assertOk()
            ->assertSee('Ravi personal check')
            ->assertSee('All Sales weekly report')
            ->assertDontSee('Hema personal check');
    }

    public function test_editing_the_assignee_moves_this_periods_task_to_the_new_person(): void
    {
        $old = $this->userWithRole('Sales', 'Old Person');
        $new = $this->userWithRole('HR', 'New Person');
        $schedule = $this->createSchedule(['title' => 'Daily site call', 'assignee_type' => 'user', 'assigned_to_user_id' => $old->id]);

        // Created straight away for the assignee - no need for them to log in first.
        $this->assertSame(1, Task::where('task_schedule_id', $schedule->id)->where('assigned_to', $old->id)->count());

        $this->actingAs($this->admin)->put("/admin/task-schedules/{$schedule->id}", [
            'title' => 'Daily site call (updated)', 'assignee_type' => 'user', 'assigned_to_user_id' => $new->id,
            'frequency' => 'daily', 'verifier_user_id' => $this->admin->id, 'is_active' => '1',
        ])->assertRedirect();

        $schedule->refresh();
        $this->assertSame((string) $new->id, (string) $schedule->assigned_to_user_id);
        $this->assertSame(0, Task::where('task_schedule_id', $schedule->id)->where('assigned_to', $old->id)->count());
        $task = Task::where('task_schedule_id', $schedule->id)->where('assigned_to', $new->id)->firstOrFail();
        $this->assertSame('Daily site call (updated)', $task->title);

        // The list and both filters show the new assignment.
        $this->actingAs($this->admin)->get('/admin/task-schedules')
            ->assertSee('dark:text-gray-300">New Person</td>', false)
            ->assertDontSee('dark:text-gray-300">Old Person</td>', false);
        $this->actingAs($this->admin)->get('/admin/task-schedules?user_id='.$new->id)->assertSee('Daily site call (updated)');
        $this->actingAs($this->admin)->get('/admin/task-schedules?user_id='.$old->id)->assertDontSee('Daily site call (updated)');
        $this->actingAs($this->admin)->get('/tasks?type=calendar&user_id='.$new->id)->assertSee('Daily site call (updated)');
        $this->actingAs($this->admin)->get('/tasks?type=calendar&user_id='.$old->id)->assertDontSee('Daily site call');
    }

    public function test_switching_from_user_to_role_assigns_everyone_in_the_role(): void
    {
        $old = $this->userWithRole('HR', 'Old Person');
        $sales1 = $this->userWithRole('Sales', 'Sales One');
        $sales2 = $this->userWithRole('Sales', 'Sales Two');
        $schedule = $this->createSchedule(['title' => 'Daily report', 'assignee_type' => 'user', 'assigned_to_user_id' => $old->id]);

        $this->actingAs($this->admin)->put("/admin/task-schedules/{$schedule->id}", [
            'title' => 'Daily report', 'assignee_type' => 'role', 'assignee_role' => 'Sales',
            'frequency' => 'daily', 'verifier_user_id' => $this->admin->id, 'is_active' => '1',
        ])->assertRedirect();

        $schedule->refresh();
        $this->assertNull($schedule->assigned_to_user_id);
        $this->assertSame('Sales', $schedule->assignee_role);
        $assignees = Task::where('task_schedule_id', $schedule->id)->pluck('assigned_to')->map(fn ($id) => (string) $id)->sort()->values()->all();
        $expected = collect([$sales1->id, $sales2->id])->map(fn ($id) => (string) $id)->sort()->values()->all();
        $this->assertSame($expected, $assignees);
        $this->actingAs($this->admin)->get('/admin/task-schedules?role=HR')->assertDontSee('Daily report');
    }

    public function test_completed_work_and_earlier_overdue_tasks_are_kept_when_reassigning(): void
    {
        $old = $this->userWithRole('Sales', 'Old Person');
        $new = $this->userWithRole('HR', 'New Person');
        $schedule = $this->createSchedule(['title' => 'Daily site call', 'assignee_type' => 'user', 'assigned_to_user_id' => $old->id]);

        Task::where('task_schedule_id', $schedule->id)->update(['status' => 'submitted']);
        $overdue = Task::create([
            'task_schedule_id' => $schedule->id, 'assigned_by' => $this->admin->id, 'assigned_to' => $old->id,
            'verifier_id' => $this->admin->id, 'title' => 'Daily site call', 'due_date' => now()->subDays(3)->toDateString(),
            'status' => 'pending', 'period_key' => now()->subDays(3)->format('Y-m-d'),
        ]);

        $this->actingAs($this->admin)->put("/admin/task-schedules/{$schedule->id}", [
            'title' => 'Daily site call', 'assignee_type' => 'user', 'assigned_to_user_id' => $new->id,
            'frequency' => 'daily', 'verifier_user_id' => $this->admin->id, 'is_active' => '1',
        ])->assertRedirect();

        $this->assertSame(1, Task::where('task_schedule_id', $schedule->id)->where('assigned_to', $old->id)->where('status', 'submitted')->count());
        $this->assertNotNull(Task::find($overdue->id));
    }

    public function test_unticking_active_switches_the_calendar_task_off(): void
    {
        $person = $this->userWithRole('Sales', 'Person');
        $schedule = $this->createSchedule(['title' => 'Daily site call', 'assignee_type' => 'user', 'assigned_to_user_id' => $person->id]);

        $this->actingAs($this->admin)->put("/admin/task-schedules/{$schedule->id}", [
            'title' => 'Daily site call', 'assignee_type' => 'user', 'assigned_to_user_id' => $person->id,
            'frequency' => 'daily', 'verifier_user_id' => $this->admin->id,
        ])->assertRedirect();

        $this->assertFalse($schedule->fresh()->is_active);
        $this->assertSame(0, Task::where('task_schedule_id', $schedule->id)->where('status', 'pending')->count());
    }

    public function test_admin_filtering_my_tasks_by_a_user_shows_that_users_tasks(): void
    {
        $person = $this->userWithRole('Sales', 'Person');
        TaskSchedule::create([
            'title' => 'Role-based daily check', 'assignee_role' => 'Sales', 'frequency' => 'daily',
            'verifier_user_id' => $this->admin->id, 'is_active' => true, 'created_by' => $this->admin->id,
        ]);

        // Default scope is "My Tasks"; the person has never opened their Task list.
        $this->actingAs($this->admin)->get('/tasks?user_id='.$person->id)->assertOk()->assertSee('Role-based daily check');
    }
}
