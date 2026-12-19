<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\Client;
use App\Models\Department;
use App\Models\Enquiry;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\DiscussionExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;
use ZipArchive;

class DiscussionDownloadTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private WorkOrder $workOrder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\DepartmentSeeder::class);
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);

        $this->admin = $this->user('Admin', 'Asha Admin');

        $client = Client::create(['name' => 'C', 'email' => 'c+'.uniqid().'@example.com', 'phone' => '1', 'is_active' => true, 'created_by' => $this->admin->id]);
        $enquiry = Enquiry::create(['client_id' => $client->id, 'service_type' => 'S', 'contact_name' => 'C', 'contact_phone' => '1', 'status' => 'new', 'source' => 'website', 'created_by' => $this->admin->id]);
        $this->workOrder = WorkOrder::create([
            'client_id' => $client->id, 'title' => 'WO', 'priority' => 'medium',
            'enquiry_id' => $enquiry->id, 'type' => 'new', 'status' => 'in_progress', 'created_by' => $this->admin->id,
        ]);
    }

    private function user(string $role, string $name): User
    {
        $user = User::create([
            'name' => $name, 'email' => 'u+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $user->syncRoles([$role]);

        return $user;
    }

    private function zipEntries(string $path): array
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $zip->close();
        sort($names);

        return $names;
    }

    public function test_ticket_discussion_downloads_as_pdf_and_zip_with_every_comment_and_file(): void
    {
        $this->actingAs($this->admin)->post('/tickets', [
            'work_order_id' => $this->workOrder->id, 'type' => 'quality', 'priority' => 'medium', 'title' => 'Cracked tile',
        ])->assertRedirect();
        $ticket = Ticket::where('title', 'Cracked tile')->firstOrFail();

        $this->actingAs($this->admin)->post("/tickets/{$ticket->id}/comments", [
            'comment' => 'Photos of the crack', 'files' => [UploadedFile::fake()->image('crack.jpg'), UploadedFile::fake()->create('report.pdf', 10, 'application/pdf')],
        ])->assertRedirect();
        $this->actingAs($this->admin)->post("/tickets/{$ticket->id}/comments", [
            'comment' => 'Site video', 'files' => [UploadedFile::fake()->create('walkthrough.mp4', 10, 'video/mp4')],
        ])->assertRedirect();

        $this->actingAs($this->admin)->get("/tickets/{$ticket->id}")->assertOk()
            ->assertSee('data-discussion-pdf', false)->assertSee('data-discussion-zip', false);

        $pdf = $this->actingAs($this->admin)->get("/tickets/{$ticket->id}/discussion/pdf")->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringContainsString($ticket->ticket_no.'-discussion.pdf', $pdf->headers->get('Content-Disposition'));

        $zip = $this->actingAs($this->admin)->get("/tickets/{$ticket->id}/discussion/zip")->assertOk();
        $entries = $this->zipEntries($zip->baseResponse->getFile()->getPathname());

        $this->assertContains('Discussion.pdf', $entries);
        $files = array_values(array_filter($entries, fn ($e) => str_starts_with($e, 'Discussion Attachments/')));
        $this->assertCount(3, $files);
        $this->assertMatchesRegularExpression('#^Discussion Attachments/001 - .+ - Asha Admin/crack\.jpg$#', $files[0]);
        $this->assertMatchesRegularExpression('#^Discussion Attachments/001 - .+ - Asha Admin/report\.pdf$#', $files[1]);
        $this->assertMatchesRegularExpression('#^Discussion Attachments/002 - .+ - Asha Admin/walkthrough\.mp4$#', $files[2]);
    }

    public function test_discussion_pdf_lists_each_comment_with_its_author_date_and_time(): void
    {
        $approval = ApprovalRequest::create([
            'work_order_id' => $this->workOrder->id, 'title' => 'Paint color', 'direction' => 'company_to_client',
            'requested_by' => $this->admin->id, 'status' => 'pending',
        ]);
        $first = $approval->comments()->create(['comment' => 'Blue please', 'user_id' => $this->admin->id]);
        $first->forceFill(['created_at' => '2026-12-18 09:15:00'])->save();
        $approval->comments()->create(['comment' => 'Client prefers white', 'user_id' => null]);

        $html = view('discussions.pdf', [
            'heading' => 'Approval Request', 'details' => [], 'clientLabel' => 'Client',
            'comments' => $approval->comments()->with(['user', 'media'])->get(),
        ])->render();

        $this->assertStringContainsString('Blue please', $html);
        $this->assertStringContainsString('Asha Admin', $html);
        $this->assertStringContainsString('18-Dec-2026 at 09:15 AM IST', $html);
        $this->assertStringContainsString('Client prefers white', $html);
        $this->assertSame('Client', DiscussionExporter::authorName($approval->comments()->get()[1]));
    }

    public function test_approval_request_discussion_downloads_as_pdf_and_zip(): void
    {
        $approval = ApprovalRequest::create([
            'work_order_id' => $this->workOrder->id, 'title' => 'Paint color', 'direction' => 'company_to_client',
            'requested_by' => $this->admin->id, 'status' => 'pending',
        ]);
        $this->actingAs($this->admin)->post("/work-orders/{$this->workOrder->id}/approval-requests/{$approval->id}/comments", [
            'comment' => 'Shade card attached', 'files' => [UploadedFile::fake()->image('shade.png')],
        ])->assertRedirect();

        $this->actingAs($this->admin)->get("/work-orders/{$this->workOrder->id}?tab=approvals")->assertOk()
            ->assertSee('data-discussion-pdf', false)->assertSee('data-discussion-zip', false);

        $base = "/work-orders/{$this->workOrder->id}/approval-requests/{$approval->id}/discussion";
        $pdf = $this->actingAs($this->admin)->get("{$base}/pdf")->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $zip = $this->actingAs($this->admin)->get("{$base}/zip")->assertOk();
        $entries = $this->zipEntries($zip->baseResponse->getFile()->getPathname());
        $this->assertContains('Discussion.pdf', $entries);
        $this->assertCount(1, array_filter($entries, fn ($e) => preg_match('#^Discussion Attachments/001 - .+ - Asha Admin/shade\.png$#', $e)));
    }

    public function test_discussion_downloads_need_the_same_access_as_the_record(): void
    {
        $approval = ApprovalRequest::create([
            'work_order_id' => $this->workOrder->id, 'title' => 'Paint color', 'direction' => 'company_to_client',
            'requested_by' => $this->admin->id, 'status' => 'pending',
        ]);
        $this->actingAs($this->admin)->post('/tickets', [
            'work_order_id' => $this->workOrder->id, 'type' => 'quality', 'priority' => 'medium', 'title' => 'Leak',
        ]);
        $ticket = Ticket::where('title', 'Leak')->firstOrFail();

        $outsider = User::create([
            'name' => 'No Role', 'email' => 'none+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);

        $this->actingAs($outsider)->get("/tickets/{$ticket->id}/discussion/pdf")->assertForbidden();
        $this->actingAs($outsider)->get("/tickets/{$ticket->id}/discussion/zip")->assertForbidden();
        $this->actingAs($outsider)->get("/work-orders/{$this->workOrder->id}/approval-requests/{$approval->id}/discussion/pdf")->assertForbidden();
        $this->actingAs($outsider)->get("/work-orders/{$this->workOrder->id}/approval-requests/{$approval->id}/discussion/zip")->assertForbidden();
    }
}
