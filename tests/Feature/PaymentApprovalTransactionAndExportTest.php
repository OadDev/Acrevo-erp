<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\PaymentApprovalRequest;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Payment Approval Requests: Admin Remove for mistaken requests, a PDF
 * export of the filtered list, and transaction details (Txn ID/UTR,
 * date, mode, bank reference, remarks, proof) captured on Mark as Paid.
 */
class PaymentApprovalTransactionAndExportTest extends TestCase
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

    private function approved(User $requester, User $admin, array $attributes = []): PaymentApprovalRequest
    {
        return PaymentApprovalRequest::create($attributes + [
            'amount' => 15000, 'purpose' => 'Cement purchase', 'category' => 'material', 'beneficiary' => 'Ram Traders',
            'requested_by' => $requester->id, 'status' => 'approved', 'responded_by' => $admin->id, 'responded_at' => now(),
        ]);
    }

    public function test_mark_as_paid_records_transaction_details_and_proof(): void
    {
        $admin = $this->admin();
        $sales = $this->userWithRole('Sales', 'Sales Person');
        $finance = $this->userWithRole('Finance', 'Finance Person');
        $par = $this->approved($sales, $admin);

        $this->actingAs($finance)->get('/payment-approval-requests')->assertOk()
            ->assertSee('Transaction ID / UTR Number')->assertSee('Payment Proof Attachment');

        $this->actingAs($finance)->post(route('payment-approval-requests.mark-paid', $par), [
            'payment_mode' => 'bank_transfer',
            'transaction_ref' => 'UTR998877665544',
            'payment_date' => '2026-12-04',
            'bank_reference' => 'HDFC A/c ending 1234',
            'payment_remarks' => 'Paid against invoice 77',
            'payment_proof' => [UploadedFile::fake()->image('transfer.png')],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $par->refresh();
        $this->assertSame('paid', $par->status);
        $this->assertSame('bank_transfer', $par->payment_mode);
        $this->assertSame('UTR998877665544', $par->transaction_ref);
        $this->assertSame('2026-12-04', $par->payment_date->toDateString());
        $this->assertSame('HDFC A/c ending 1234', $par->bank_reference);
        $this->assertSame('Paid against invoice 77', $par->payment_remarks);
        $this->assertSame($finance->id, $par->paid_by);
        $this->assertSame(['transfer.png'], $par->getMedia('payment_proof')->pluck('file_name')->all());

        // Shown on the record for later verification, to staff and the requester.
        $this->actingAs($finance)->get('/payment-approval-requests')->assertSee('UTR998877665544')->assertSee('HDFC A/c ending 1234');
        $this->actingAs($sales)->get('/payment-approval-requests')->assertSee('UTR998877665544');
    }

    public function test_transaction_reference_is_required_except_for_cash(): void
    {
        $admin = $this->admin();
        $sales = $this->userWithRole('Sales', 'Sales Person');
        $finance = $this->userWithRole('Finance', 'Finance Person');
        $upi = $this->approved($sales, $admin);
        $cash = $this->approved($sales, $admin);

        $this->actingAs($finance)->post(route('payment-approval-requests.mark-paid', $upi), ['payment_mode' => 'upi', 'payment_date' => now()->toDateString()])
            ->assertSessionHasErrorsIn('markPaid', 'transaction_ref');
        $this->assertSame('approved', $upi->fresh()->status);

        $this->actingAs($finance)->post(route('payment-approval-requests.mark-paid', $upi), [])
            ->assertSessionHasErrorsIn('markPaid', ['payment_mode', 'payment_date']);

        $this->actingAs($finance)->post(route('payment-approval-requests.mark-paid', $cash), ['payment_mode' => 'cash', 'payment_date' => now()->toDateString()])
            ->assertSessionHasNoErrors();
        $this->assertSame('paid', $cash->fresh()->status);
    }

    public function test_filtered_requests_export_as_a_pdf_with_payment_details(): void
    {
        $admin = $this->admin();
        $sales = $this->userWithRole('Sales', 'Sales Person');
        $this->approved($sales, $admin, ['status' => 'paid', 'paid_by' => $admin->id, 'paid_at' => now(), 'payment_mode' => 'upi', 'transaction_ref' => 'UTR-PDF-1', 'payment_date' => now()->toDateString()]);
        $this->approved($sales, $admin, ['category' => 'labour', 'purpose' => 'Labour advance']);

        $this->actingAs($admin)->get('/payment-approval-requests?category=material')->assertOk()
            ->assertSee(route('payment-approval-requests.export-pdf', ['category' => 'material']), false);

        $response = $this->actingAs($admin)->get(route('payment-approval-requests.export-pdf', ['category' => 'material', 'status' => 'paid']));
        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());

        // The PDF is built from exactly the filtered list.
        $html = view('payment-approval-requests.pdf', [
            'requests' => PaymentApprovalRequest::where('category', 'material')->where('status', 'paid')->get(),
            'filters' => ['Category' => 'material', 'Status' => 'Paid'],
        ])->render();
        $this->assertStringContainsString('UTR-PDF-1', $html);
        $this->assertStringNotContainsString('Labour advance', $html);

        // A requester-only user can't export the company-wide list.
        Role::create(['name' => 'Requester', 'guard_name' => 'web'])->givePermissionTo('payment_approval_requests.create');
        $requester = $this->userWithRole('Requester', 'Req');
        $this->actingAs($requester)->get(route('payment-approval-requests.export-pdf'))->assertForbidden();
    }

    public function test_admin_can_remove_a_mistaken_request_from_the_dashboard(): void
    {
        $admin = $this->admin();
        $sales = $this->userWithRole('Sales', 'Sales Person');
        $finance = $this->userWithRole('Finance', 'Finance Person');
        $par = $this->approved($sales, $admin);

        $this->actingAs($admin)->get('/payment-approval-requests')->assertOk()->assertSee('Remove');

        // Finance (no Remove permission) can't delete someone else's request.
        $this->actingAs($finance)->delete(route('payment-approval-requests.destroy', $par))->assertForbidden();

        $this->actingAs($admin)->delete(route('payment-approval-requests.destroy', $par))->assertRedirect();
        $this->assertSoftDeleted('payment_approval_requests', ['id' => $par->id]);
    }
}
