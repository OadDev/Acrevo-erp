<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\Enquiry;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class TicketEditFormTest extends TestCase
{
    use RefreshDatabase;

    private function setUpTicket(): array
    {
        $this->seed(\Database\Seeders\DepartmentSeeder::class);
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);

        $admin = User::create([
            'name' => 'Admin', 'email' => 'admin+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $admin->syncRoles(['Admin']);

        $client = Client::create(['name' => 'C', 'email' => 'c+'.uniqid().'@example.com', 'phone' => '1', 'is_active' => true, 'created_by' => $admin->id]);
        $enquiry = Enquiry::create(['client_id' => $client->id, 'service_type' => 'S', 'contact_name' => 'C', 'contact_phone' => '1', 'status' => 'new', 'source' => 'website', 'created_by' => $admin->id]);
        $workOrder = WorkOrder::create([
            'client_id' => $client->id, 'title' => 'WO', 'priority' => 'medium',
            'enquiry_id' => $enquiry->id, 'type' => 'new', 'status' => 'in_progress', 'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)->post('/tickets', [
            'work_order_id' => $workOrder->id, 'type' => 'quality', 'priority' => 'medium',
            'title' => 'Cracked tile', 'description' => '<p>Old text</p>',
            'files' => [UploadedFile::fake()->image('crack1.jpg')],
        ])->assertRedirect();

        return [$admin, $workOrder, Ticket::where('title', 'Cracked tile')->firstOrFail()];
    }

    public function test_edit_page_does_not_nest_the_attachment_remove_forms_inside_the_ticket_form(): void
    {
        [$admin, , $ticket] = $this->setUpTicket();

        $html = $this->actingAs($admin)->get("/tickets/{$ticket->id}/edit")->assertOk()->assertSee('crack1.jpg')->getContent();
        file_put_contents(getenv('DUMP_EDIT_HTML') ?: '/dev/null', $html);

        // A <form> inside another <form> is dropped by browsers and its
        // closing tag ends the outer form early, leaving Save outside it.
        $start = strpos($html, 'action="'.route('tickets.update', $ticket).'"');
        $this->assertNotFalse($start);
        $end = strpos($html, '</form>', $start);
        $ticketForm = substr($html, $start, $end - $start);

        $this->assertStringNotContainsString('<form', $ticketForm);
        $this->assertStringContainsString('Save Ticket', $ticketForm);
        $this->assertStringContainsString('Remove', $ticketForm);
    }

    public function test_saving_the_edit_updates_the_ticket_and_keeps_its_comments_and_attachments(): void
    {
        [$admin, $workOrder, $ticket] = $this->setUpTicket();
        $this->actingAs($admin)->post("/tickets/{$ticket->id}/comments", ['comment' => 'First reply'])->assertRedirect();

        $this->actingAs($admin)->put("/tickets/{$ticket->id}", [
            'work_order_id' => $workOrder->id, 'type' => 'material', 'priority' => 'high',
            'title' => 'Cracked floor tile', 'description' => '<p>New text</p>',
        ])->assertRedirect(route('tickets.show', $ticket));

        $ticket->refresh();
        $this->assertSame('Cracked floor tile', $ticket->title);
        $this->assertSame('material', $ticket->type);
        $this->assertSame('high', $ticket->priority);
        $this->assertStringContainsString('New text', $ticket->description);
        $this->assertSame(1, $ticket->comments()->count());
        $this->assertSame(1, $ticket->media()->count());
    }

    public function test_removing_an_attachment_from_the_edit_page_keeps_the_ticket(): void
    {
        [$admin, , $ticket] = $this->setUpTicket();
        $media = $ticket->media()->firstOrFail();

        $this->actingAs($admin)->delete("/tickets/{$ticket->id}/media/{$media->id}")->assertRedirect();

        $this->assertNotNull(Ticket::find($ticket->id));
        $this->assertSame(0, $ticket->media()->count());
    }
}
