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

    private function seedWorkOrderThreads(): array
    {
        $this->actingAs($this->admin)->post('/tickets', [
            'work_order_id' => $this->workOrder->id, 'type' => 'quality', 'priority' => 'high', 'title' => 'Cracked tile',
            'description' => '<p>Tile cracked near door</p>', 'files' => [UploadedFile::fake()->image('ticket-own.jpg')],
        ])->assertRedirect();
        $ticket = Ticket::where('title', 'Cracked tile')->firstOrFail();
        $this->actingAs($this->admin)->post("/tickets/{$ticket->id}/comments", [
            'comment' => 'Ticket reply with photo', 'files' => [UploadedFile::fake()->image('ticket-comment.jpg')],
        ])->assertRedirect();

        $approval = ApprovalRequest::create([
            'work_order_id' => $this->workOrder->id, 'title' => 'Paint color', 'description' => '<p>Choose a shade</p>',
            'direction' => 'company_to_client', 'requested_by' => $this->admin->id, 'status' => 'pending',
        ]);
        $this->actingAs($this->admin)->post("/work-orders/{$this->workOrder->id}/approval-requests/{$approval->id}/comments", [
            'comment' => 'Approval reply with video', 'files' => [UploadedFile::fake()->create('approval-comment.mp4', 10, 'video/mp4')],
        ])->assertRedirect();

        $discussion = app(\App\Services\ConversationService::class)->discussionFor($this->workOrder, $this->admin);
        $message = $discussion->messages()->create(['user_id' => $this->admin->id, 'body' => 'WO discussion note']);
        $message->addMedia(UploadedFile::fake()->create('site-plan.pdf', 10, 'application/pdf'))->toMediaCollection('attachments');

        return [$ticket, $approval];
    }

    public function test_work_order_pdf_includes_full_ticket_and_approval_details_with_every_comment(): void
    {
        [$ticket, $approval] = $this->seedWorkOrderThreads();

        $this->actingAs($this->admin)->get("/work-orders/{$this->workOrder->id}/pdf")->assertOk();
        foreach (['tickets', 'approvals', 'discussion'] as $section) {
            $this->actingAs($this->admin)->get("/work-orders/{$this->workOrder->id}/pdf/{$section}")->assertOk();
        }

        $workOrder = WorkOrder::find($this->workOrder->id);
        (new class { use \App\Http\Controllers\Concerns\LoadsWorkOrderPdfRelations { loadWorkOrderPdfRelations as public; } })->loadWorkOrderPdfRelations($workOrder);
        $html = view('work-orders.pdf.full', ['workOrder' => $workOrder, 'sections' => ['tickets', 'approvals', 'discussion']])->render();

        // Ticket: full details, own file, and its comments with author and time.
        $this->assertStringContainsString('Tile cracked near door', $html);
        $this->assertStringContainsString('ticket-own.jpg', $html);
        $this->assertStringContainsString('Ticket reply with photo', $html);
        $this->assertStringContainsString('ticket-comment.jpg', $html);
        // Approval request: details and its discussion.
        $this->assertStringContainsString('Choose a shade', $html);
        $this->assertStringContainsString('Approval reply with video', $html);
        $this->assertStringContainsString('approval-comment.mp4', $html);
        // WO Discussion tab.
        $this->assertStringContainsString('WO discussion note', $html);
        $this->assertStringContainsString('site-plan.pdf', $html);
        $this->assertStringContainsString('Asha Admin', $html);
        $this->assertMatchesRegularExpression('/\d{2}-[A-Z][a-z]{2}-\d{4} at \d{2}:\d{2} [AP]M IST/', $html);
    }

    public function test_work_order_zips_include_every_comment_and_discussion_attachment(): void
    {
        [$ticket, $approval] = $this->seedWorkOrderThreads();

        $full = $this->zipEntries($this->actingAs($this->admin)->get("/work-orders/{$this->workOrder->id}/zip")->assertOk()->baseResponse->getFile()->getPathname());
        $joined = implode("\n", $full);
        $this->assertContains('WO Details.pdf', $full);
        $this->assertContains('Ticket Attachments/ticket-own.jpg', $full);
        $this->assertMatchesRegularExpression("#^Ticket Attachments/{$ticket->ticket_no} Comments/001 - .+ - Asha Admin/ticket-comment\.jpg$#m", $joined);
        $this->assertMatchesRegularExpression("#^Approval Attachments/{$approval->approval_no} Discussion/001 - .+ - Asha Admin/approval-comment\.mp4$#m", $joined);
        $this->assertMatchesRegularExpression('#^Discussion Attachments/001 - .+ - Asha Admin/site-plan\.pdf$#m', $joined);

        // Each section's own ZIP button.
        foreach (['tickets' => 'ticket-comment.jpg', 'approvals' => 'approval-comment.mp4', 'discussion' => 'site-plan.pdf'] as $section => $file) {
            $entries = $this->zipEntries($this->actingAs($this->admin)->get("/work-orders/{$this->workOrder->id}/zip/{$section}")->assertOk()->baseResponse->getFile()->getPathname());
            $this->assertNotEmpty(array_filter($entries, fn ($e) => str_ends_with($e, '/'.$file)), "{$section} ZIP is missing {$file}");
        }

        // The Discussion tab shows once, even though it's also a download option.
        $tabBar = $this->actingAs($this->admin)->get("/work-orders/{$this->workOrder->id}")->getContent();
        $this->assertSame(1, substr_count($tabBar, "@click=\"tab = 'discussion'\""));

        // The WO page offers a ZIP for those sections now that they hold files.
        $page = $this->actingAs($this->admin)->get("/work-orders/{$this->workOrder->id}")->assertOk();
        foreach (['tickets', 'approvals', 'discussion'] as $section) {
            $page->assertSee(route('work-orders.zip.section', [$this->workOrder, $section]), false);
        }
    }

    public function test_ticket_and_approval_zips_carry_their_details_pdf_and_comment_files(): void
    {
        [$ticket, $approval] = $this->seedWorkOrderThreads();

        $ticketZip = $this->zipEntries($this->actingAs($this->admin)->get("/tickets/{$ticket->id}/zip")->assertOk()->baseResponse->getFile()->getPathname());
        $this->assertContains("{$ticket->ticket_no}.pdf", $ticketZip);
        $this->assertContains('Attachments/ticket-own.jpg', $ticketZip);
        $this->assertMatchesRegularExpression('#^Discussion Attachments/001 - .+ - Asha Admin/ticket-comment\.jpg$#m', implode("\n", $ticketZip));

        $approvalZip = $this->zipEntries($this->actingAs($this->admin)->get("/work-orders/{$this->workOrder->id}/approval-requests/{$approval->id}/zip")->assertOk()->baseResponse->getFile()->getPathname());
        $this->assertContains("{$approval->approval_no}.pdf", $approvalZip);
        $this->assertMatchesRegularExpression('#^Discussion Attachments/001 - .+ - Asha Admin/approval-comment\.mp4$#m', implode("\n", $approvalZip));
    }
}
