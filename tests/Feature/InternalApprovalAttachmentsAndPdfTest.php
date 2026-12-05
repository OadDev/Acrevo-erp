<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\InternalApprovalRequest;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Internal Approval Requests: multiple supporting-document attachments
 * (upload, view, download), kept across every resubmission on the
 * approval history; a Remove action for mistaken requests; and an
 * Approved-PDF download for company records.
 */
class InternalApprovalAttachmentsAndPdfTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function admin(): User
    {
        $this->seed(DepartmentSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        return $this->userWithRole('Admin', 'Admin');
    }

    private function userWithRole(string $role, string $name): User
    {
        $user = User::create([
            'name' => $name, 'email' => strtolower(str_replace(' ', '', $name)).'+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $user->syncRoles([$role]);

        return $user;
    }

    private function sendWithFiles(User $from, User $to, array $files): InternalApprovalRequest
    {
        $this->actingAs($from)->post('/internal-approval-requests', [
            'title' => 'Vendor quote sign-off', 'description' => 'Two quotes attached.',
            'assigned_to' => $to->id, 'files' => $files,
        ])->assertRedirect()->assertSessionHasNoErrors();

        return InternalApprovalRequest::latest()->firstOrFail();
    }

    public function test_multiple_attachments_can_be_uploaded_viewed_and_downloaded(): void
    {
        $admin = $this->admin();
        $sales = $this->userWithRole('Sales', 'Sales Person');
        $finance = $this->userWithRole('Finance', 'Finance Person');
        Role::create(['name' => 'Requester Only', 'guard_name' => 'web'])->givePermissionTo('internal_approval_requests.create_apply');
        $stranger = $this->userWithRole('Requester Only', 'Stranger');

        $iar = $this->sendWithFiles($sales, $finance, [
            UploadedFile::fake()->create('quote-a.pdf', 50, 'application/pdf'),
            UploadedFile::fake()->create('quote-b.xlsx', 30),
        ]);

        $this->assertSame(2, $iar->getMedia('attachments')->count());
        $this->assertSame([1, 1], $iar->getMedia('attachments')->map(fn ($m) => $m->getCustomProperty('round'))->all());

        $this->actingAs($finance)->get(route('internal-approval-requests.show', $iar))
            ->assertOk()->assertSee('quote-a.pdf')->assertSee('quote-b.xlsx')->assertSee('Original Submission');

        $media = $iar->getMedia('attachments')->first();
        $this->actingAs($finance)->get(route('internal-approval-requests.attachments.download', [$iar, $media]))
            ->assertOk()->assertDownload('quote-a.pdf');

        // Someone unrelated to the request, without View, can't open it.
        $this->actingAs($stranger)->get(route('internal-approval-requests.show', $iar))->assertForbidden();
        $this->actingAs($stranger)->get(route('internal-approval-requests.attachments.download', [$iar, $media]))->assertForbidden();
    }

    public function test_attachments_from_every_round_are_kept_through_resubmission(): void
    {
        $admin = $this->admin();
        $sales = $this->userWithRole('Sales', 'Sales Person');
        $finance = $this->userWithRole('Finance', 'Finance Person');

        $iar = $this->sendWithFiles($sales, $finance, [UploadedFile::fake()->create('first.pdf', 10, 'application/pdf')]);

        $this->actingAs($finance)->post(route('internal-approval-requests.review', $iar), [
            'status' => 'modification_requested', 'response_note' => 'Need the signed copy',
        ])->assertRedirect();

        $this->actingAs($sales)->put(route('internal-approval-requests.resubmit', $iar), [
            'title' => 'Vendor quote sign-off (signed)', 'description' => 'Signed copy attached.',
            'files' => [UploadedFile::fake()->create('signed.pdf', 10, 'application/pdf')],
        ])->assertRedirect();

        $iar->refresh();
        $this->assertSame('resubmitted', $iar->status);
        $this->assertSame(2, $iar->submission_round);
        $this->assertSame(
            ['first.pdf' => 1, 'signed.pdf' => 2],
            $iar->getMedia('attachments')->mapWithKeys(fn ($m) => [$m->file_name => $m->getCustomProperty('round')])->all()
        );
        $this->assertSame(['submitted', 'modification_requested', 'resubmitted'], $iar->histories()->pluck('action')->all());

        $this->actingAs($finance)->get(route('internal-approval-requests.show', $iar))
            ->assertOk()->assertSee('first.pdf')->assertSee('signed.pdf')->assertSee('Resubmission 1')->assertSee('Need the signed copy');
    }

    public function test_an_approved_request_can_be_downloaded_as_a_pdf(): void
    {
        $admin = $this->admin();
        $sales = $this->userWithRole('Sales', 'Sales Person');
        $finance = $this->userWithRole('Finance', 'Finance Person');
        $iar = $this->sendWithFiles($sales, $finance, [UploadedFile::fake()->create('quote.pdf', 10, 'application/pdf')]);

        // Not before approval.
        $this->actingAs($sales)->get(route('internal-approval-requests.pdf', $iar))->assertStatus(422);

        $this->actingAs($finance)->post(route('internal-approval-requests.review', $iar), ['status' => 'approved', 'response_note' => 'OK to proceed']);

        $response = $this->actingAs($sales)->get(route('internal-approval-requests.pdf', $iar));
        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString($iar->request_no, $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());

        $this->actingAs($finance)->get(route('internal-approval-requests.index'))->assertSee(route('internal-approval-requests.pdf', $iar), false);
    }

    public function test_remove_hides_a_mistaken_request_but_keeps_it_and_its_files_on_record(): void
    {
        $admin = $this->admin();
        $sales = $this->userWithRole('Sales', 'Sales Person');
        $finance = $this->userWithRole('Finance', 'Finance Person');
        $iar = $this->sendWithFiles($sales, $finance, [UploadedFile::fake()->create('oops.pdf', 10, 'application/pdf')]);

        // Admin (holds Remove) sees a Remove button in the list.
        $this->actingAs($admin)->get(route('internal-approval-requests.index'))->assertOk()->assertSee('Remove');

        // Others without Remove can't remove someone else's request.
        $this->actingAs($finance)->delete(route('internal-approval-requests.destroy', $iar))->assertForbidden();

        $this->actingAs($admin)->delete(route('internal-approval-requests.destroy', $iar))->assertRedirect(route('internal-approval-requests.index'));

        $this->assertSoftDeleted('internal_approval_requests', ['id' => $iar->id]);
        $trashed = InternalApprovalRequest::withTrashed()->findOrFail($iar->id);
        $this->assertSame(1, $trashed->getMedia('attachments')->count());
        $this->assertSame('removed', $trashed->histories()->get()->last()->action);
    }
}
