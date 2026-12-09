<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\ChatClear;
use App\Models\Client;
use App\Models\ClientLogin;
use App\Models\Conversation;
use App\Models\Department;
use App\Models\Enquiry;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\ConversationService;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Clear Chat across every chat module: separate permission per module,
 * a confirmation popup, thread-level access control, and - most
 * importantly - nothing is ever deleted: Admin can review and restore.
 */
class ClearChatTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seed(DepartmentSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        return $this->userWithRole('Admin', 'Admin');
    }

    private function userWithRole(string $role, string $name = 'User'): User
    {
        $user = User::create([
            'name' => $name, 'email' => strtolower(str_replace(' ', '', $name)).'+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $user->syncRoles([$role]);

        return $user;
    }

    private function workOrder(User $admin): WorkOrder
    {
        $client = Client::create(['name' => 'C', 'email' => 'c+'.uniqid().'@example.com', 'phone' => '1', 'is_active' => true, 'created_by' => $admin->id]);
        $enquiry = Enquiry::create(['client_id' => $client->id, 'service_type' => 'S', 'contact_name' => 'C', 'contact_phone' => '1', 'status' => 'new', 'source' => 'website', 'created_by' => $admin->id]);

        return WorkOrder::create([
            'client_id' => $client->id, 'title' => 'WO', 'priority' => 'medium',
            'enquiry_id' => $enquiry->id, 'type' => 'new', 'status' => 'in_progress', 'created_by' => $admin->id,
        ]);
    }

    private function directChat(User $a, User $b): Conversation
    {
        $this->actingAs($a)->post('/chat/direct', ['user_id' => $b->id]);

        return Conversation::where('type', 'direct')->latest('id')->firstOrFail();
    }

    public function test_clearing_hides_messages_but_keeps_them_and_their_attachments_in_the_database(): void
    {
        $admin = $this->admin();
        $sales = $this->userWithRole('Sales', 'Sales Person');
        $sales->givePermissionTo('chat_clear.direct_chat');
        $hr = $this->userWithRole('HR', 'HR Person');

        $conversation = $this->directChat($sales, $hr);
        $this->actingAs($sales)->post("/conversations/{$conversation->id}/messages", [
            'body' => 'Secret pricing note',
            'files' => [UploadedFile::fake()->create('pricing.pdf', 20, 'application/pdf')],
        ]);

        $this->actingAs($sales)->get('/chat?conversation='.$conversation->id)
            ->assertOk()->assertSee('Clear Chat')->assertSee('Clear this chat?');

        $this->actingAs($sales)->post(route('chat-clear.store', ['conversation', $conversation->id]))
            ->assertRedirect()->assertSessionHas('success');

        // Hidden for everyone in the chat...
        $this->actingAs($hr)->get('/chat?conversation='.$conversation->id)->assertOk()->assertDontSee('Secret pricing note');
        $this->assertSame(0, Message::count());
        $this->assertSame(0, $hr->fresh()->unreadConversationCount());

        // ...but never deleted - message and attachment are both still there.
        $message = Message::withCleared()->firstOrFail();
        $this->assertNotNull($message->cleared_at);
        $this->assertSame(1, $message->media()->count());

        $clear = ChatClear::firstOrFail();
        $this->assertSame('direct_chat', $clear->chat_type);
        $this->assertSame($sales->id, $clear->cleared_by);
        $this->assertSame(1, $clear->message_count);

        // New messages after the clear show up as normal.
        $this->actingAs($hr)->post("/conversations/{$conversation->id}/messages", ['body' => 'Fresh start']);
        $this->actingAs($sales)->get('/chat?conversation='.$conversation->id)->assertSee('Fresh start')->assertDontSee('Secret pricing note');
    }

    public function test_each_chat_module_has_its_own_clear_permission(): void
    {
        $admin = $this->admin();
        $sales = $this->userWithRole('Sales', 'Sales Person');
        $hr = $this->userWithRole('HR', 'HR Person');
        $conversation = $this->directChat($sales, $hr);
        $this->actingAs($sales)->post("/conversations/{$conversation->id}/messages", ['body' => 'Hello']);

        // No permission at all: no button, and the endpoint refuses.
        $this->actingAs($sales)->get('/chat?conversation='.$conversation->id)->assertDontSee('data-clear-chat-button', false);
        $this->actingAs($sales)->post(route('chat-clear.store', ['conversation', $conversation->id]))->assertForbidden();

        // A different module's permission doesn't help either.
        $sales->givePermissionTo('chat_clear.group_chat');
        $this->actingAs($sales)->post(route('chat-clear.store', ['conversation', $conversation->id]))->assertForbidden();

        $sales->givePermissionTo('chat_clear.direct_chat');
        $this->actingAs($sales)->post(route('chat-clear.store', ['conversation', $conversation->id]))->assertRedirect();
        $this->assertSame(0, Message::count());
    }

    public function test_permission_alone_does_not_let_a_user_clear_a_chat_they_are_not_in(): void
    {
        $admin = $this->admin();
        $sales = $this->userWithRole('Sales', 'Sales Person');
        $hr = $this->userWithRole('HR', 'HR Person');
        $outsider = $this->userWithRole('Sales', 'Outsider');
        $outsider->givePermissionTo('chat_clear.direct_chat');

        $conversation = $this->directChat($sales, $hr);
        $this->actingAs($sales)->post("/conversations/{$conversation->id}/messages", ['body' => 'Private']);

        $this->actingAs($outsider)->post(route('chat-clear.store', ['conversation', $conversation->id]))->assertForbidden();
        $this->assertSame(1, Message::count());
    }

    public function test_role_permission_grants_clear_on_a_work_order_discussion(): void
    {
        $admin = $this->admin();
        Role::findByName('Sales')->givePermissionTo('chat_clear.work_order_discussion');
        $sales = $this->userWithRole('Sales', 'Sales Person');
        $workOrder = $this->workOrder($admin);

        $this->actingAs($sales)->get("/work-orders/{$workOrder->id}")->assertOk()->assertSee('data-clear-chat-button', false);
        $discussion = app(ConversationService::class)->discussionFor($workOrder);
        app(ConversationService::class)->postMessage($discussion, $admin, 'WO note');

        $this->actingAs($sales)->post(route('chat-clear.store', ['conversation', $discussion->id]))->assertRedirect();

        $this->assertSame(0, $discussion->messages()->count());
        $this->assertSame('work_order_discussion', ChatClear::firstOrFail()->chat_type);
    }

    public function test_ticket_discussion_clear_is_separate_and_scoped_for_clients_to_public_replies(): void
    {
        $admin = $this->admin();
        $workOrder = $this->workOrder($admin);
        $this->actingAs($admin)->post("/clients/{$workOrder->client_id}/portal-access")->assertRedirect();
        $clientUser = ClientLogin::where('client_id', $workOrder->client_id)->firstOrFail()->user;

        $ticket = Ticket::create([
            'work_order_id' => $workOrder->id, 'type' => 'quality', 'priority' => 'medium', 'title' => 'Leak',
            'raised_by_type' => 'internal', 'raised_by' => $admin->id, 'status' => 'open',
        ]);
        $ticket->comments()->create(['comment' => 'Public reply', 'user_id' => $admin->id]);
        $ticket->comments()->create(['comment' => 'Internal staff note', 'user_id' => $admin->id, 'is_internal' => true]);

        // Client role doesn't get Clear Chat by default.
        $this->actingAs($clientUser)->get(route('portal.tickets.show', $ticket))->assertOk()->assertDontSee('data-clear-chat-button', false);
        $this->actingAs($clientUser)->post(route('chat-clear.store', ['ticket', $ticket->id]))->assertForbidden();

        // Once granted, a client clears only what they can see.
        $clientUser->givePermissionTo('chat_clear.ticket_discussion');
        $this->actingAs($clientUser)->get(route('portal.tickets.show', $ticket))->assertSee('data-clear-chat-button', false);
        $this->actingAs($clientUser)->post(route('chat-clear.store', ['ticket', $ticket->id]))->assertRedirect();

        $this->assertSame(['Internal staff note'], TicketComment::pluck('comment')->all());
        $this->assertSame(2, TicketComment::withCleared()->count());

        // Admin on the internal page has the button too.
        $this->actingAs($admin)->get(route('tickets.show', $ticket))->assertOk()->assertSee('data-clear-chat-button', false);
    }

    public function test_approval_request_discussion_can_be_cleared(): void
    {
        $admin = $this->admin();
        $workOrder = $this->workOrder($admin);
        $approval = ApprovalRequest::create([
            'work_order_id' => $workOrder->id, 'title' => 'Paint color', 'direction' => 'company_to_client',
            'requested_by' => $admin->id, 'status' => 'pending',
        ]);
        $approval->comments()->create(['comment' => 'Blue please', 'user_id' => $admin->id]);

        $this->actingAs($admin)->get("/work-orders/{$workOrder->id}?tab=approvals")->assertOk()->assertSee('data-clear-chat-button', false);
        $this->actingAs($admin)->post(route('chat-clear.store', ['approval-request', $approval->id]))->assertRedirect();

        $this->assertSame(0, $approval->comments()->count());
        $this->assertSame(1, $approval->comments()->withCleared()->count());
    }

    public function test_admin_can_review_and_restore_a_cleared_chat(): void
    {
        $admin = $this->admin();
        $sales = $this->userWithRole('Sales', 'Sales Person');
        $sales->givePermissionTo('chat_clear.direct_chat');
        $hr = $this->userWithRole('HR', 'HR Person');
        $conversation = $this->directChat($sales, $hr);
        $this->actingAs($sales)->post("/conversations/{$conversation->id}/messages", ['body' => 'Recover me']);
        $this->actingAs($sales)->post(route('chat-clear.store', ['conversation', $conversation->id]));
        $clear = ChatClear::firstOrFail();

        // Normal users can't see the audit screen.
        $this->actingAs($sales)->get(route('admin.chat-clears.index'))->assertForbidden();
        $this->actingAs($sales)->post(route('admin.chat-clears.restore', $clear))->assertForbidden();

        $this->actingAs($admin)->get(route('admin.chat-clears.index'))->assertOk()->assertSee('Direct Chat')->assertSee('Sales Person');
        $this->actingAs($admin)->get(route('admin.chat-clears.show', $clear))->assertOk()->assertSee('Recover me');

        $this->actingAs($admin)->post(route('admin.chat-clears.restore', $clear))->assertRedirect();

        $this->assertNotNull($clear->fresh()->restored_at);
        $this->actingAs($hr)->get('/chat?conversation='.$conversation->id)->assertSee('Recover me');
    }
}
