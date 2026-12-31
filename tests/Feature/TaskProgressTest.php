<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Task;
use App\Models\TaskProgressUpdate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TaskProgressTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $sales;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(\Database\Seeders\DepartmentSeeder::class);
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $this->admin = $this->user('Admin', 'Admin');
        $this->sales = $this->user('Sales', 'Sales Person');
        $this->hr = $this->user('HR', 'Hari HR');
    }

    private function user(string $role, string $name): User
    {
        $user = User::create(['name' => $name, 'email' => uniqid().'@example.com', 'password' => bcrypt('x'), 'department_id' => Department::first()->id, 'is_active' => true]);
        $user->syncRoles([$role]);

        return $user;
    }

    private function task(): Task
    {
        $this->actingAs($this->sales)->post('/tasks', [
            'assigned_to' => $this->hr->id, 'title' => 'Prepare site report', 'due_date' => now()->addDays(5)->toDateString(),
        ])->assertRedirect();

        return Task::latest('id')->firstOrFail();
    }

    private function progress(Task $task, int $percent, array $extra = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->hr)->post("/tasks/{$task->id}/progress", ['percent' => $percent] + $extra);
    }

    public function test_daily_updates_build_a_history_and_only_100_percent_completes(): void
    {
        $task = $this->task();
        $this->assertSame('not_started', $task->progress_status);

        Carbon::setTestNow(now()->setTime(10, 0));
        $this->progress($task, 10, ['remarks' => 'Started collecting data', 'evidence' => [UploadedFile::fake()->image('day1.jpg')]])->assertSessionHasNoErrors();
        $task->refresh();
        $this->assertSame('initiated', $task->progress_status);
        $initiated = $task->initiated_at;
        $this->assertNotNull($initiated);
        $this->assertSame('pending', $task->status, 'An update is not a completion.');

        Carbon::setTestNow(now()->addDay());
        $this->progress($task, 25, ['remarks' => 'Drafted section 1'])->assertSessionHasNoErrors();
        Carbon::setTestNow(now()->addDay());
        $this->progress($task, 45, ['on_hold' => '1'])->assertSessionHasErrors('remarks');
        $this->progress($task, 45, ['on_hold' => '1', 'remarks' => 'Waiting for site photos'])->assertSessionHasNoErrors();
        $this->assertSame('on_hold', $task->fresh()->progress_status);

        // Progress can't go backwards for the assignee.
        $this->progress($task, 30, ['remarks' => 'oops'])->assertSessionHasErrors('percent');

        Carbon::setTestNow(now()->addDay());
        $this->progress($task, 70)->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $task->fresh()->progress_status);
        $this->assertSame('pending', $task->fresh()->status);

        Carbon::setTestNow(now()->addDay());
        $this->progress($task, 100, ['remarks' => 'Report done'])->assertSessionHasNoErrors();
        $task->refresh();
        $this->assertSame('completed', $task->progress_status);
        $this->assertSame('submitted', $task->status);
        $this->assertSame('Report done', $task->completion_notes);
        $this->assertEquals($initiated, $task->initiated_at, 'Initiation date stays the first update.');

        // Nothing earlier was overwritten: 5 dated entries.
        $this->assertSame([100, 70, 45, 25, 10], $task->progressUpdates()->pluck('percent')->all());
        $this->assertCount(1, TaskProgressUpdate::where('percent', 10)->first()->getMedia('evidence'));

        // Locked after submission.
        $this->progress($task, 100)->assertStatus(422);

        Carbon::setTestNow();
        $this->actingAs($this->sales)->get("/tasks/{$task->id}")->assertOk()
            ->assertSee('Date-wise Progress History')->assertSee('Waiting for site photos')->assertSee('On Hold &ndash; 45%', false);
    }

    public function test_only_the_assignee_updates_and_only_authorised_roles_correct_records(): void
    {
        $task = $this->task();
        $this->progress($task, 20, [], $this->sales)->assertForbidden();
        $this->progress($task, 20)->assertSessionHasNoErrors();
        $this->progress($task, 100)->assertSessionHasNoErrors();
        $update = $task->progressUpdates()->first();

        // Assigner without tasks.progress_manage can't correct records.
        $this->actingAs($this->sales)->put("/tasks/{$task->id}/progress/{$update->id}", ['percent' => 60])->assertForbidden();
        $this->actingAs($this->hr)->delete("/tasks/{$task->id}/progress/{$update->id}")->assertForbidden();

        // Admin corrects the 100% entry down: the task goes back to the assignee.
        $this->actingAs($this->admin)->put("/tasks/{$task->id}/progress/{$update->id}", ['percent' => 60, 'remarks' => 'Not finished yet'])->assertSessionHasNoErrors();
        $task->refresh();
        $this->assertSame(60, $task->progress_percent);
        $this->assertSame('pending', $task->status);
        $this->assertNotNull($update->fresh()->edited_at);

        $this->actingAs($this->admin)->delete("/tasks/{$task->id}/progress/{$update->id}")->assertRedirect();
        $this->assertSame(20, $task->fresh()->progress_percent);
        $this->assertSoftDeleted($update);
    }

    public function test_admin_list_shows_progress_and_filters_not_initiated_and_overdue(): void
    {
        $started = $this->task();
        $this->progress($started, 40, ['remarks' => 'half way']);
        $idle = $this->task();
        $idle->update(['title' => 'Untouched task', 'due_date' => now()->subDay()]);

        $page = $this->actingAs($this->admin)->get('/tasks?scope=all')->assertOk();
        $page->assertSee('data-progress-stats', false)->assertSee('data-task-progress="40"', false)->assertSee('Hari HR');

        $this->actingAs($this->admin)->get('/tasks?scope=all&status=progress_not_started')->assertOk()
            ->assertSee('Untouched task')->assertDontSee('data-task-progress="40"', false);
        $this->actingAs($this->admin)->get('/tasks?scope=all&status=overdue')->assertOk()->assertSee('Untouched task');

        $this->actingAs($this->admin)->get('/tasks/pdf?scope=all')->assertOk();
    }

    public function test_calendar_tasks_and_the_old_complete_action_use_the_same_progress(): void
    {
        $task = $this->task();
        $this->actingAs($this->hr)->post("/tasks/{$task->id}/complete", ['completion_notes' => 'All done'])->assertRedirect();
        $task->refresh();
        $this->assertSame('completed', $task->progress_status);
        $this->assertSame(100, $task->progress_percent);
        $this->assertSame(1, $task->progressUpdates()->count());
    }
}
