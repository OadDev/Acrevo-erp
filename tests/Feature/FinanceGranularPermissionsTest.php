<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\CompanyLedger;
use App\Models\Department;
use App\Models\Enquiry;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class FinanceGranularPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private WorkOrder $workOrder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\DepartmentSeeder::class);
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);

        $this->admin = $this->user('Admin');
        $client = Client::create(['name' => 'C', 'email' => 'c+'.uniqid().'@example.com', 'phone' => '1', 'is_active' => true, 'created_by' => $this->admin->id]);
        $enquiry = Enquiry::create(['client_id' => $client->id, 'service_type' => 'S', 'contact_name' => 'C', 'contact_phone' => '1', 'status' => 'new', 'source' => 'website', 'created_by' => $this->admin->id]);
        $this->workOrder = WorkOrder::create([
            'client_id' => $client->id, 'title' => 'WO', 'priority' => 'medium',
            'enquiry_id' => $enquiry->id, 'type' => 'new', 'status' => 'in_progress', 'created_by' => $this->admin->id,
        ]);
    }

    private function user(?string $role, array $permissions = []): User
    {
        $user = User::create([
            'name' => ($role ?? 'Custom').' User', 'email' => 'u+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        if ($role) {
            $user->syncRoles([$role]);
        }
        if ($permissions) {
            $user->givePermissionTo($permissions);
        }

        return $user;
    }

    private function ledgerEntry(): CompanyLedger
    {
        $this->actingAs($this->admin)->post(route('work-orders.company-ledger.store', $this->workOrder), [
            'entry_date' => now()->format('Y-m-d'), 'type' => 'debit', 'amount' => 500, 'description' => 'Cement',
        ])->assertRedirect();

        return CompanyLedger::firstOrFail();
    }

    public function test_the_permission_screens_list_view_create_edit_remove_for_both_modules(): void
    {
        $page = $this->actingAs($this->admin)->get(route('admin.roles.create'))->assertOk();

        foreach (['finance', 'company_ledger'] as $module) {
            foreach (['view', 'create', 'edit', 'remove'] as $action) {
                $page->assertSee("value=\"{$module}.{$action}\"", false);
            }
        }
        $page->assertDontSee('value="finance.manage"', false);
    }

    public function test_finance_view_alone_is_read_only(): void
    {
        $viewer = $this->user(null, ['finance.view']);

        $page = $this->actingAs($viewer)->get(route('finance.index'))->assertOk();
        $page->assertDontSee('action="'.route('finance.payments.store').'"', false);
        $page->assertDontSee('action="'.route('finance.expenses.store').'"', false);
        $page->assertDontSee('Record Payment');

        $this->actingAs($viewer)->post(route('finance.payments.store'), [])->assertForbidden();
        $this->actingAs($viewer)->post(route('finance.expenses.store'), [])->assertForbidden();
        $this->actingAs($viewer)->post(route('finance.invoices.store'), [])->assertForbidden();
        $this->actingAs($viewer)->post(route('finance.vendor-payments.store'), [])->assertForbidden();
    }

    public function test_create_edit_and_remove_are_granted_independently(): void
    {
        $creator = $this->user(null, ['finance.view', 'finance.create']);

        $this->actingAs($creator)->get(route('finance.index'))->assertOk()->assertSee('Record Payment');
        // Reaches validation (redirect back with errors), not a 403.
        $this->actingAs($creator)->post(route('finance.payments.store'), [])->assertRedirect();
        $expense = \App\Models\Expense::create(['type' => 'debit', 'category' => 'Office', 'amount' => 100, 'balance' => -100, 'expense_date' => now(), 'paid_by' => $this->admin->id]);
        $this->actingAs($creator)->put(route('finance.expenses.update', $expense), [])->assertForbidden();
        $this->actingAs($creator)->delete(route('finance.expenses.destroy', $expense))->assertForbidden();

        $editor = $this->user(null, ['finance.view', 'finance.edit']);
        $this->actingAs($editor)->post(route('finance.payments.store'), [])->assertForbidden();
        $this->actingAs($editor)->delete(route('finance.expenses.destroy', $expense))->assertForbidden();
        $this->assertNotSame(403, $this->actingAs($editor)->put(route('finance.expenses.update', $expense), [])->status());

        $remover = $this->user(null, ['finance.view', 'finance.remove']);
        $this->actingAs($remover)->put(route('finance.expenses.update', $expense), [])->assertForbidden();
        $this->assertNotSame(403, $this->actingAs($remover)->delete(route('finance.expenses.destroy', $expense))->status());
    }

    public function test_default_roles_keep_their_finance_access(): void
    {
        $finance = $this->user('Finance');
        foreach (['finance.view', 'finance.create', 'finance.edit', 'finance.remove', 'company_ledger.view', 'company_ledger.create', 'company_ledger.edit', 'company_ledger.remove'] as $permission) {
            $this->assertTrue($finance->can($permission), "Finance role should have {$permission}");
        }

        foreach (['Management', 'Auditor'] as $role) {
            $user = $this->user($role);
            $this->assertTrue($user->can('finance.view'));
            $this->assertFalse($user->can('finance.create') || $user->can('finance.edit') || $user->can('finance.remove'), "{$role} must stay read-only");
            $this->assertFalse($user->can('company_ledger.view'), "{$role} must not see the Company Ledger by default");
        }
    }

    public function test_company_ledger_is_hidden_without_its_view_permission(): void
    {
        $sales = $this->user('Sales');

        $this->actingAs($sales)->get(route('work-orders.show', $this->workOrder))->assertOk()
            ->assertDontSee(route('work-orders.company-ledger.export', $this->workOrder), false);
        $this->actingAs($sales)->get(route('work-orders.company-ledger.pdf', $this->workOrder))->assertForbidden();
        $this->actingAs($sales)->get(route('work-orders.pdf.section', [$this->workOrder, 'company-ledger']))->assertNotFound();
    }

    public function test_company_ledger_actions_follow_each_permission(): void
    {
        $entry = $this->ledgerEntry();

        // View only: sees the tab and its entries, no add / edit / delete.
        $viewer = $this->user('Sales', ['company_ledger.view']);
        $page = $this->actingAs($viewer)->get(route('work-orders.show', $this->workOrder))->assertOk();
        $page->assertSee(route('work-orders.company-ledger.export', $this->workOrder), false);
        $page->assertSee('Cement');
        $page->assertDontSee('action="'.route('work-orders.company-ledger.store', $this->workOrder).'"', false);
        // Edit and Delete post to the same address, so check the buttons.
        $page->assertDontSee('editLedger ===', false);
        $page->assertDontSee('Remove this company ledger entry?', false);
        $this->actingAs($viewer)->get(route('work-orders.company-ledger.pdf', $this->workOrder))->assertOk();
        $this->actingAs($viewer)->post(route('work-orders.company-ledger.store', $this->workOrder), [])->assertForbidden();
        $this->actingAs($viewer)->put(route('work-orders.company-ledger.update', [$this->workOrder, $entry]), [])->assertForbidden();
        $this->actingAs($viewer)->delete(route('work-orders.company-ledger.destroy', [$this->workOrder, $entry]))->assertForbidden();

        // Edit, but no Remove.
        $editor = $this->user('Sales', ['company_ledger.view', 'company_ledger.edit']);
        $this->actingAs($editor)->get(route('work-orders.show', $this->workOrder))
            ->assertSee('editLedger ===', false)
            ->assertDontSee('Remove this company ledger entry?', false);
        $this->actingAs($editor)->put(route('work-orders.company-ledger.update', [$this->workOrder, $entry]), [
            'entry_date' => now()->format('Y-m-d'), 'type' => 'debit', 'amount' => 750, 'description' => 'Cement bags',
        ])->assertRedirect();
        $this->assertSame('Cement bags', $entry->fresh()->description);
        $this->actingAs($editor)->delete(route('work-orders.company-ledger.destroy', [$this->workOrder, $entry]))->assertForbidden();

        // Remove.
        $remover = $this->user('Sales', ['company_ledger.view', 'company_ledger.remove']);
        $this->actingAs($remover)->delete(route('work-orders.company-ledger.destroy', [$this->workOrder, $entry]))->assertRedirect();
        $this->assertNull(CompanyLedger::find($entry->id));
    }

    public function test_migration_moves_finance_manage_holders_to_create_edit_remove(): void
    {
        $manage = Permission::create(['name' => 'finance.manage', 'guard_name' => 'web']);
        Permission::whereIn('name', ['finance.create', 'finance.edit', 'finance.remove', 'company_ledger.view', 'company_ledger.create', 'company_ledger.edit', 'company_ledger.remove'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $customRole = Role::create(['name' => 'Accounts Helper', 'guard_name' => 'web']);
        $customRole->givePermissionTo(['finance.view', $manage]);
        $direct = $this->user(null, ['finance.view', 'finance.manage']);
        $viewOnly = $this->user('Management');

        (require database_path('migrations/2026_12_21_060000_split_finance_and_company_ledger_permissions.php'))->up();

        $this->assertNull(Permission::where('name', 'finance.manage')->first());
        $holder = $this->user('Accounts Helper');
        foreach ([$holder, $direct->fresh()] as $user) {
            $this->assertTrue($user->can('finance.create') && $user->can('finance.edit') && $user->can('finance.remove'));
            $this->assertFalse($user->can('company_ledger.view'));
        }
        $this->assertFalse($viewOnly->fresh()->can('finance.create'));
        $this->assertTrue($this->user('Finance')->can('company_ledger.remove'));
        $this->assertTrue($this->admin->fresh()->can('company_ledger.view'));
    }
}
