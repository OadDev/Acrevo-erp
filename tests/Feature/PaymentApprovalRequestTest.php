<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\Enquiry;
use App\Models\PaymentApprovalRequest;
use App\Models\Site;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sir asked for a Payment Approval Request module - amount/purpose/
 * category/beneficiary + attached bills, sent to Admin/Management for
 * Approve/Reject/Request Clarification, with a dashboard of Pending/
 * Approved/Rejected/Paid, supporting Work-Order-wise, Site-ID-wise, and
 * general company expense requests, filterable by Site ID/WO/category/
 * status.
 */
class PaymentApprovalRequestTest extends TestCase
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

    private function site(User $admin): Site
    {
        $client = Client::create(['name' => 'C', 'email' => 'c+'.uniqid().'@example.com', 'phone' => '1', 'is_active' => true, 'created_by' => $admin->id]);

        return Site::create(['client_id' => $client->id, 'address' => 'Addr', 'created_by' => $admin->id]);
    }

    private function workOrder(User $admin, Site $site): WorkOrder
    {
        $enquiry = Enquiry::create([
            'client_id' => $site->client_id, 'service_type' => 'S', 'contact_name' => 'C', 'contact_phone' => '1',
            'status' => 'new', 'source' => 'website', 'created_by' => $admin->id,
        ]);

        return WorkOrder::create([
            'client_id' => $site->client_id, 'site_id' => $site->id, 'title' => 'WO', 'priority' => 'medium',
            'enquiry_id' => $enquiry->id, 'type' => 'new', 'status' => 'in_progress', 'created_by' => $admin->id,
        ]);
    }

    public function test_a_sales_user_can_submit_a_company_expense_request_with_no_site_or_work_order(): void
    {
        $admin = $this->admin();
        $sales = $this->staffUser($admin, 'Sales');

        $this->actingAs($sales)->post('/payment-approval-requests', [
            'amount' => 1500, 'purpose' => 'Office stationery', 'category' => 'office', 'beneficiary' => 'ABC Stationers',
        ])->assertRedirect();

        $this->assertDatabaseHas('payment_approval_requests', [
            'purpose' => 'Office stationery', 'requested_by' => $sales->id, 'site_id' => null, 'work_order_id' => null, 'status' => 'pending',
        ]);

        $this->actingAs($sales)->get('/payment-approval-requests')->assertOk()->assertSee('Office stationery')->assertSee('My Requests');
    }

    public function test_a_work_order_wise_request_auto_fills_its_site_for_filtering(): void
    {
        $admin = $this->admin();
        $sales = $this->staffUser($admin, 'Sales');
        $site = $this->site($admin);
        $workOrder = $this->workOrder($admin, $site);

        $this->actingAs($sales)->post('/payment-approval-requests', [
            'work_order_id' => $workOrder->id, 'amount' => 5000, 'purpose' => 'Cement purchase',
        ])->assertRedirect();

        $this->assertDatabaseHas('payment_approval_requests', [
            'work_order_id' => $workOrder->id, 'site_id' => $site->id, 'purpose' => 'Cement purchase',
        ]);
    }

    public function test_management_can_approve_a_request_and_the_requester_sees_the_outcome(): void
    {
        $admin = $this->admin();
        $sales = $this->staffUser($admin, 'Sales');
        $management = $this->staffUser($admin, 'Management');

        $request = PaymentApprovalRequest::create([
            'amount' => 2000, 'purpose' => 'Travel reimbursement', 'requested_by' => $sales->id, 'status' => 'pending',
        ]);

        $this->actingAs($management)->get('/payment-approval-requests')->assertOk()->assertSee('Travel reimbursement');

        $this->actingAs($management)->post("/payment-approval-requests/{$request->id}/review", [
            'status' => 'approved', 'response_note' => 'Approved.',
        ])->assertRedirect();

        $fresh = $request->fresh();
        $this->assertSame('approved', $fresh->status);
        $this->assertSame($management->id, $fresh->responded_by);

        $this->actingAs($sales)->get('/payment-approval-requests')->assertOk()->assertSee('Approved.');
    }

    public function test_a_sales_user_cannot_approve_or_reject_a_request(): void
    {
        $admin = $this->admin();
        $sales = $this->staffUser($admin, 'Sales');

        $request = PaymentApprovalRequest::create([
            'amount' => 2000, 'purpose' => 'Travel reimbursement', 'requested_by' => $sales->id, 'status' => 'pending',
        ]);

        $this->actingAs($sales)->post("/payment-approval-requests/{$request->id}/review", ['status' => 'approved'])->assertForbidden();
        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_requesting_clarification_lets_the_requester_edit_and_resubmit(): void
    {
        $admin = $this->admin();
        $sales = $this->staffUser($admin, 'Sales');
        $management = $this->staffUser($admin, 'Management');

        $request = PaymentApprovalRequest::create([
            'amount' => 2000, 'purpose' => 'Travel reimbursement', 'requested_by' => $sales->id, 'status' => 'pending',
        ]);

        $this->actingAs($management)->post("/payment-approval-requests/{$request->id}/review", [
            'status' => 'clarification_requested', 'response_note' => 'Attach the tickets.',
        ])->assertRedirect();
        $this->assertSame('clarification_requested', $request->fresh()->status);

        $this->actingAs($sales)->put("/payment-approval-requests/{$request->id}/resubmit", [
            'amount' => 2200, 'purpose' => 'Travel reimbursement (tickets attached)',
        ])->assertRedirect();

        $fresh = $request->fresh();
        $this->assertSame('pending', $fresh->status);
        $this->assertSame('2200.00', $fresh->amount);

        $this->actingAs($management)->post("/payment-approval-requests/{$request->id}/review", ['status' => 'approved'])->assertRedirect();
        $this->assertSame('approved', $request->fresh()->status);
    }

    public function test_finance_can_mark_an_approved_request_as_paid_but_not_an_unapproved_one(): void
    {
        $admin = $this->admin();
        $sales = $this->staffUser($admin, 'Sales');
        $finance = $this->staffUser($admin, 'Finance');

        $pending = PaymentApprovalRequest::create([
            'amount' => 2000, 'purpose' => 'Travel reimbursement', 'requested_by' => $sales->id, 'status' => 'pending',
        ]);
        $this->actingAs($finance)->post("/payment-approval-requests/{$pending->id}/mark-paid")->assertStatus(422);

        $approved = PaymentApprovalRequest::create([
            'amount' => 2000, 'purpose' => 'Travel reimbursement', 'requested_by' => $sales->id,
            'status' => 'approved', 'responded_by' => $admin->id, 'responded_at' => now(),
        ]);
        $this->actingAs($finance)->post("/payment-approval-requests/{$approved->id}/mark-paid", [
            'payment_mode' => 'upi', 'transaction_ref' => 'UTR123456', 'payment_date' => now()->toDateString(),
        ])->assertRedirect();

        $fresh = $approved->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertSame($finance->id, $fresh->paid_by);
        $this->assertNotNull($fresh->paid_at);
    }

    public function test_a_management_user_cannot_mark_a_request_as_paid(): void
    {
        $admin = $this->admin();
        $sales = $this->staffUser($admin, 'Sales');
        $management = $this->staffUser($admin, 'Management');

        $approved = PaymentApprovalRequest::create([
            'amount' => 2000, 'purpose' => 'Travel reimbursement', 'requested_by' => $sales->id,
            'status' => 'approved', 'responded_by' => $admin->id, 'responded_at' => now(),
        ]);

        $this->actingAs($management)->post("/payment-approval-requests/{$approved->id}/mark-paid")->assertForbidden();
        $this->assertSame('approved', $approved->fresh()->status);
    }

    public function test_the_dashboard_can_be_filtered_by_site_work_order_category_and_status(): void
    {
        $admin = $this->admin();
        $sales = $this->staffUser($admin, 'Sales');
        $management = $this->staffUser($admin, 'Management');
        $site = $this->site($admin);
        $workOrder = $this->workOrder($admin, $site);

        PaymentApprovalRequest::create([
            'amount' => 1000, 'purpose' => 'Site overhead', 'category' => 'overhead', 'site_id' => $site->id,
            'requested_by' => $sales->id, 'status' => 'pending',
        ]);
        PaymentApprovalRequest::create([
            'amount' => 3000, 'purpose' => 'Cement purchase', 'category' => 'material', 'site_id' => $site->id,
            'work_order_id' => $workOrder->id, 'requested_by' => $sales->id, 'status' => 'approved',
            'responded_by' => $admin->id, 'responded_at' => now(),
        ]);
        PaymentApprovalRequest::create([
            'amount' => 500, 'purpose' => 'General stationery', 'category' => 'office',
            'requested_by' => $sales->id, 'status' => 'pending',
        ]);

        $this->actingAs($management)->get('/payment-approval-requests?site_id='.$site->id)
            ->assertOk()->assertSee('Site overhead')->assertSee('Cement purchase')->assertDontSee('General stationery');

        $this->actingAs($management)->get('/payment-approval-requests?work_order_id='.$workOrder->id)
            ->assertOk()->assertSee('Cement purchase')->assertDontSee('Site overhead');

        $this->actingAs($management)->get('/payment-approval-requests?category=office')
            ->assertOk()->assertSee('General stationery')->assertDontSee('Cement purchase');

        $this->actingAs($management)->get('/payment-approval-requests?status=approved')
            ->assertOk()->assertSee('Cement purchase')->assertDontSee('Site overhead')->assertDontSee('General stationery');
    }

    public function test_a_requester_can_withdraw_their_own_pending_request_but_not_a_decided_one(): void
    {
        $admin = $this->admin();
        $sales = $this->staffUser($admin, 'Sales');

        $pending = PaymentApprovalRequest::create([
            'amount' => 1000, 'purpose' => 'Pending request', 'requested_by' => $sales->id, 'status' => 'pending',
        ]);
        $this->actingAs($sales)->delete("/payment-approval-requests/{$pending->id}")->assertRedirect();
        $this->assertNull(PaymentApprovalRequest::find($pending->id));

        $approved = PaymentApprovalRequest::create([
            'amount' => 1000, 'purpose' => 'Approved request', 'requested_by' => $sales->id,
            'status' => 'approved', 'responded_by' => $admin->id, 'responded_at' => now(),
        ]);
        $this->actingAs($sales)->delete("/payment-approval-requests/{$approved->id}")->assertStatus(422);
        $this->assertNotNull(PaymentApprovalRequest::find($approved->id));
    }

    public function test_admin_can_remove_any_request_regardless_of_status(): void
    {
        $admin = $this->admin();
        $sales = $this->staffUser($admin, 'Sales');

        $approved = PaymentApprovalRequest::create([
            'amount' => 1000, 'purpose' => 'Approved request', 'requested_by' => $sales->id,
            'status' => 'approved', 'responded_by' => $admin->id, 'responded_at' => now(),
        ]);

        $this->actingAs($admin)->delete("/payment-approval-requests/{$approved->id}")->assertRedirect();
        $this->assertNull(PaymentApprovalRequest::find($approved->id));
    }

    public function test_client_role_cannot_reach_payment_approval_requests(): void
    {
        $admin = $this->admin();
        $client = User::create([
            'name' => 'Client User', 'email' => 'client+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $client->syncRoles(['Client']);

        $this->actingAs($client)->get('/payment-approval-requests')->assertForbidden();
    }
}
