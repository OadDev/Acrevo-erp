<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\InternalApprovalRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sir asked for a new, internal-only approval workflow - separate from the
 * existing work-order-scoped Approval Requests - that lets an Admin or any
 * authorized employee send an approval request to a specific colleague for
 * a non-work-order matter, with independent Approve/Modify/Reject rights
 * and a Modification Requested -> Resubmitted cycle.
 */
class InternalApprovalRequestTest extends TestCase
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

    private function staffUser(User $admin, string $role): User
    {
        $this->actingAs($admin)->post('/admin/users', [
            'name' => "{$role} Person", 'email' => strtolower(str_replace(' ', '', $role)).'+'.uniqid().'@example.com', 'role' => $role,
        ])->assertRedirect();

        return User::where('name', "{$role} Person")->firstOrFail();
    }

    public function test_an_employee_can_send_an_approval_request_to_a_specific_colleague(): void
    {
        $admin = $this->admin();
        $sales = $this->staffUser($admin, 'Sales');
        $finance = $this->staffUser($admin, 'Finance');

        $this->actingAs($sales)->post('/internal-approval-requests', [
            'title' => 'Sign off on vendor payment', 'description' => 'Please review and approve.', 'assigned_to' => $finance->id,
        ])->assertRedirect();

        $this->assertDatabaseHas('internal_approval_requests', [
            'title' => 'Sign off on vendor payment', 'requested_by' => $sales->id, 'assigned_to' => $finance->id, 'status' => 'pending',
        ]);

        $this->assertSame(1, $finance->fresh()->notifications()->count());

        $this->actingAs($sales)->get('/internal-approval-requests')->assertOk()->assertSee('Sign off on vendor payment')->assertSee('Sent By Me');
        $this->actingAs($finance)->get('/internal-approval-requests')->assertOk()->assertSee('Sign off on vendor payment')->assertSee('For My Review');
    }

    public function test_the_assigned_colleague_can_approve_it_and_the_requester_sees_the_outcome(): void
    {
        $admin = $this->admin();
        $sales = $this->staffUser($admin, 'Sales');
        $finance = $this->staffUser($admin, 'Finance');

        $request = InternalApprovalRequest::create([
            'title' => 'Approve travel claim', 'requested_by' => $sales->id, 'assigned_to' => $finance->id, 'status' => 'pending',
        ]);

        $this->actingAs($finance)->post("/internal-approval-requests/{$request->id}/review", [
            'status' => 'approved', 'response_note' => 'Looks good.',
        ])->assertRedirect();

        $fresh = $request->fresh();
        $this->assertSame('approved', $fresh->status);
        $this->assertSame($finance->id, $fresh->responded_by);
        $this->assertNotNull($fresh->responded_at);

        $this->actingAs($sales)->get('/internal-approval-requests')->assertOk()->assertSee('Looks good.');
    }

    public function test_the_assigned_colleague_can_reject_it(): void
    {
        $admin = $this->admin();
        $sales = $this->staffUser($admin, 'Sales');
        $finance = $this->staffUser($admin, 'Finance');

        $request = InternalApprovalRequest::create([
            'title' => 'Approve travel claim', 'requested_by' => $sales->id, 'assigned_to' => $finance->id, 'status' => 'pending',
        ]);

        $this->actingAs($finance)->post("/internal-approval-requests/{$request->id}/review", [
            'status' => 'rejected', 'response_note' => 'Missing receipts.',
        ])->assertRedirect();

        $this->assertSame('rejected', $request->fresh()->status);
    }

    public function test_requesting_modification_lets_the_requester_edit_and_resubmit(): void
    {
        $admin = $this->admin();
        $sales = $this->staffUser($admin, 'Sales');
        $finance = $this->staffUser($admin, 'Finance');

        $request = InternalApprovalRequest::create([
            'title' => 'Approve travel claim', 'requested_by' => $sales->id, 'assigned_to' => $finance->id, 'status' => 'pending',
        ]);

        $this->actingAs($finance)->post("/internal-approval-requests/{$request->id}/review", [
            'status' => 'modification_requested', 'response_note' => 'Please attach the bills.',
        ])->assertRedirect();

        $this->assertSame('modification_requested', $request->fresh()->status);

        // Still awaiting review, so the assigned colleague can't act on it
        // again until the requester resubmits.
        $this->actingAs($finance)->post("/internal-approval-requests/{$request->id}/review", [
            'status' => 'approved',
        ])->assertStatus(422);

        $this->actingAs($sales)->put("/internal-approval-requests/{$request->id}/resubmit", [
            'title' => 'Approve travel claim (with bills attached)', 'description' => 'Bills attached as requested.',
        ])->assertRedirect();

        $fresh = $request->fresh();
        $this->assertSame('resubmitted', $fresh->status);
        $this->assertSame('Approve travel claim (with bills attached)', $fresh->title);

        // Now it can be reviewed again.
        $this->actingAs($finance)->post("/internal-approval-requests/{$request->id}/review", [
            'status' => 'approved',
        ])->assertRedirect();
        $this->assertSame('approved', $request->fresh()->status);
    }

    public function test_only_the_assigned_colleague_can_review_a_request_sent_to_someone_else(): void
    {
        $admin = $this->admin();
        $sales = $this->staffUser($admin, 'Sales');
        $finance = $this->staffUser($admin, 'Finance');
        $hr = $this->staffUser($admin, 'HR');

        $request = InternalApprovalRequest::create([
            'title' => 'Approve travel claim', 'requested_by' => $sales->id, 'assigned_to' => $finance->id, 'status' => 'pending',
        ]);

        $this->actingAs($hr)->post("/internal-approval-requests/{$request->id}/review", ['status' => 'approved'])->assertForbidden();
        $this->assertSame('pending', $request->fresh()->status);

        // Admin can act on anyone's behalf.
        $this->actingAs($admin)->post("/internal-approval-requests/{$request->id}/review", ['status' => 'approved'])->assertRedirect();
        $this->assertSame('approved', $request->fresh()->status);
    }

    public function test_a_requester_can_withdraw_their_own_pending_request_but_not_a_decided_one(): void
    {
        $admin = $this->admin();
        $sales = $this->staffUser($admin, 'Sales');
        $finance = $this->staffUser($admin, 'Finance');

        $pending = InternalApprovalRequest::create([
            'title' => 'Pending request', 'requested_by' => $sales->id, 'assigned_to' => $finance->id, 'status' => 'pending',
        ]);
        $this->actingAs($sales)->delete("/internal-approval-requests/{$pending->id}")->assertRedirect();
        $this->assertNull(InternalApprovalRequest::find($pending->id));

        $approved = InternalApprovalRequest::create([
            'title' => 'Approved request', 'requested_by' => $sales->id, 'assigned_to' => $finance->id,
            'status' => 'approved', 'responded_by' => $finance->id, 'responded_at' => now(),
        ]);
        $this->actingAs($sales)->delete("/internal-approval-requests/{$approved->id}")->assertStatus(422);
        $this->assertNotNull(InternalApprovalRequest::find($approved->id));
    }

    public function test_admin_can_remove_any_request_regardless_of_status(): void
    {
        $admin = $this->admin();
        $sales = $this->staffUser($admin, 'Sales');
        $finance = $this->staffUser($admin, 'Finance');

        $approved = InternalApprovalRequest::create([
            'title' => 'Approved request', 'requested_by' => $sales->id, 'assigned_to' => $finance->id,
            'status' => 'approved', 'responded_by' => $finance->id, 'responded_at' => now(),
        ]);

        $this->actingAs($admin)->delete("/internal-approval-requests/{$approved->id}")->assertRedirect();
        $this->assertNull(InternalApprovalRequest::find($approved->id));
    }

    public function test_a_non_requester_without_remove_permission_cannot_withdraw_someone_elses_request(): void
    {
        $admin = $this->admin();
        $sales = $this->staffUser($admin, 'Sales');
        $finance = $this->staffUser($admin, 'Finance');
        $hr = $this->staffUser($admin, 'HR');

        $request = InternalApprovalRequest::create([
            'title' => 'Pending request', 'requested_by' => $sales->id, 'assigned_to' => $finance->id, 'status' => 'pending',
        ]);

        $this->actingAs($hr)->delete("/internal-approval-requests/{$request->id}")->assertForbidden();
        $this->assertNotNull(InternalApprovalRequest::find($request->id));
    }

    public function test_client_role_cannot_reach_internal_approval_requests(): void
    {
        $admin = $this->admin();
        $client = User::create([
            'name' => 'Client User', 'email' => 'client+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $client->syncRoles(['Client']);

        $this->actingAs($client)->get('/internal-approval-requests')->assertForbidden();
    }

    public function test_cannot_send_an_approval_request_to_oneself(): void
    {
        $admin = $this->admin();
        $sales = $this->staffUser($admin, 'Sales');

        $this->actingAs($sales)->post('/internal-approval-requests', [
            'title' => 'Self review', 'assigned_to' => $sales->id,
        ])->assertStatus(422);
    }
}
