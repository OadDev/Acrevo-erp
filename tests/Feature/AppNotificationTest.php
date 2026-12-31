<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Conversation;
use App\Models\Department;
use App\Models\Enquiry;
use App\Models\ExecutiveTeam;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderExecutiveTeam;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AppNotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $sales;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DepartmentSeeder::class);
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $this->admin = $this->user('Admin', 'Asha Admin');
        $this->sales = $this->user('Sales', 'Sam Sales');
        $this->hr = $this->user('HR', 'Hari HR');
    }

    private function user(string $role, string $name): User
    {
        $user = User::create(['name' => $name, 'email' => uniqid().'@example.com', 'password' => bcrypt('x'), 'department_id' => Department::first()->id, 'is_active' => true]);
        $user->syncRoles([$role]);

        return $user;
    }

    private function messages(User $user): array
    {
        return $user->fresh()->notifications()->latest()->get()->pluck('data.message')->all();
    }

    public function test_task_assignment_reassignment_progress_and_verification_notify_the_right_people(): void
    {
        $this->actingAs($this->sales)->post('/tasks', ['assigned_to' => $this->hr->id, 'title' => 'Collect quotes', 'due_date' => now()->addDays(3)->toDateString()]);
        $task = Task::firstOrFail();

        $this->assertStringContainsString('Sam Sales assigned you a task: "Collect quotes"', $this->messages($this->hr)[0]);
        $this->assertSame([], $this->messages($this->sales), 'The person making the change is not notified.');

        // Clicking opens the task and marks it read.
        $notification = $this->hr->notifications()->first();
        $this->actingAs($this->hr)->get(route('notifications.read', $notification->id))->assertRedirect(route('tasks.show', $task));
        $this->assertNotNull($notification->fresh()->read_at);

        // Progress updates go to the assigner; repeated ones replace the unread one (no duplicates).
        $this->actingAs($this->hr)->post("/tasks/{$task->id}/progress", ['percent' => 20]);
        $this->actingAs($this->hr)->post("/tasks/{$task->id}/progress", ['percent' => 40]);
        $salesMessages = $this->messages($this->sales);
        $this->assertCount(1, $salesMessages);
        $this->assertStringContainsString('40% (In Progress)', $salesMessages[0]);

        $this->actingAs($this->hr)->post("/tasks/{$task->id}/progress", ['percent' => 100]);
        $this->assertStringContainsString('waiting for your verification', implode("\n", $this->messages($this->sales)));

        $this->actingAs($this->sales)->post("/tasks/{$task->id}/verify");
        $this->assertStringContainsString('verified your task', implode("\n", $this->messages($this->hr)));

        // Reassignment tells both the new and the old assignee.
        $this->actingAs($this->sales)->post('/tasks', ['assigned_to' => $this->hr->id, 'title' => 'Second task', 'due_date' => now()->addDay()->toDateString()]);
        $second = Task::where('title', 'Second task')->firstOrFail();
        $other = $this->user('Finance', 'Fiona Finance');
        $this->actingAs($this->sales)->put("/tasks/{$second->id}", ['assigned_to' => $other->id, 'title' => 'Second task', 'due_date' => now()->addDay()->toDateString()]);
        $this->assertStringContainsString('reassigned the task "Second task" to you', implode("\n", $this->messages($other)));
        $this->assertStringContainsString('was reassigned to Fiona Finance', implode("\n", $this->messages($this->hr)));
    }

    public function test_work_order_tickets_and_chat_reach_only_concerned_users(): void
    {
        $leader = $this->user('Executive Team Leader', 'Lata Leader');
        $client = Client::create(['name' => 'C', 'email' => uniqid().'@example.com', 'phone' => '1', 'is_active' => true, 'created_by' => $this->admin->id]);
        $enquiry = Enquiry::create(['client_id' => $client->id, 'service_type' => 'S', 'contact_name' => 'C', 'contact_phone' => '1', 'status' => 'new', 'source' => 'website', 'created_by' => $this->admin->id]);
        $this->actingAs($this->sales);
        $workOrder = WorkOrder::create(['client_id' => $client->id, 'enquiry_id' => $enquiry->id, 'title' => 'Painting', 'priority' => 'medium', 'type' => 'new', 'status' => 'pending_hr_assignment', 'created_by' => $this->sales->id]);

        // New WO: HR (team assignment) and Admin hear about it.
        $this->assertStringContainsString("New work order {$workOrder->work_order_no}", $this->messages($this->hr)[0] ?? '');
        $this->assertNotEmpty($this->messages($this->admin));

        $team = ExecutiveTeam::create(['team_number' => 'ET-1', 'name' => 'Team A', 'team_leader_id' => $leader->id, 'is_active' => true]);
        $this->actingAs($this->hr);
        WorkOrderExecutiveTeam::create(['work_order_id' => $workOrder->id, 'executive_team_id' => $team->id, 'assigned_by' => $this->hr->id, 'assigned_at' => now()]);
        $workOrder->transitionTo('team_assigned');
        $this->assertStringContainsString('Team A was assigned', implode("\n", $this->messages($leader)));
        $this->assertStringContainsString('is now Team Assigned', implode("\n", $this->messages($this->sales)));

        // Ticket raised on the WO -> creator + team leader.
        $this->actingAs($this->admin)->post('/tickets', ['work_order_id' => $workOrder->id, 'type' => 'quality', 'priority' => 'medium', 'title' => 'Leak in bathroom']);
        $ticket = Ticket::firstOrFail();
        $this->assertStringContainsString("raised ticket {$ticket->ticket_no}", implode("\n", $this->messages($leader)));
        $this->assertSame(route('tickets.show', $ticket), $leader->fresh()->notifications()->where('data->dedupe_key', "ticket-{$ticket->id}-created")->first()->data['url']);

        // Chat: one unread notification per conversation, latest message wins.
        $this->actingAs($this->sales)->post('/chat/direct', ['user_id' => $this->hr->id]);
        $conversation = Conversation::where('type', 'direct')->firstOrFail();
        $this->actingAs($this->sales)->post("/conversations/{$conversation->id}/messages", ['body' => 'Hello']);
        $this->actingAs($this->sales)->post("/conversations/{$conversation->id}/messages", ['body' => 'Are you there?']);
        $chat = $this->hr->fresh()->unreadNotifications()->where('data->category', 'chat')->get();
        $this->assertCount(1, $chat);
        $this->assertStringContainsString('Are you there?', $chat->first()->data['message']);

        // History page lists them with date/time and a category filter.
        $filtered = $this->actingAs($this->hr)->get('/notifications?category=chat')->assertOk()->assertSee('Are you there?')->viewData('notifications');
        $this->assertSame(['chat'], collect($filtered->items())->pluck('data.category')->unique()->values()->all());
        $this->actingAs($this->hr)->get('/notifications')->assertOk()->assertSee('New work order');
    }

    public function test_app_notification_permission_switches_notifications_off_per_role_and_per_user(): void
    {
        // Per user: revoke from HR's account only (role keeps it, user is denied via role removal + direct grant check).
        Role::findByName('HR')->revokePermissionTo('notifications.receive');
        $this->actingAs($this->sales)->post('/tasks', ['assigned_to' => $this->hr->id, 'title' => 'Muted task', 'due_date' => now()->addDay()->toDateString()]);
        $this->assertSame([], $this->messages($this->hr));
        $this->actingAs($this->hr)->get('/dashboard')->assertOk()->assertDontSee(route('notifications.index'), false);

        // Enabled for this one user directly, while the role stays off.
        $this->hr->givePermissionTo('notifications.receive');
        $this->actingAs($this->sales)->post('/tasks', ['assigned_to' => $this->hr->id, 'title' => 'Audible task', 'due_date' => now()->addDay()->toDateString()]);
        $this->assertCount(1, $this->messages($this->hr));
        $this->actingAs($this->hr->fresh())->get('/dashboard')->assertOk()->assertSee(route('notifications.index'), false);

        // It's an ordinary permission on the role/user screens.
        $this->actingAs($this->admin)->get('/admin/roles/'.Role::findByName('HR')->id.'/edit')->assertOk()->assertSee('notifications.receive');
    }
}
