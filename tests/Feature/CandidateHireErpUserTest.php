<?php

namespace Tests\Feature;

use App\Models\Candidate;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sir reported that "Hire" only ever added a candidate as a Worker, with
 * no way to give them an ERP login instead - and no way to retroactively
 * link an account created outside this flow. These cover the new "Hire
 * as ERP User" path (auto-created login, temp password, chosen role,
 * linked Employee record kept in sync) and the retroactive link action.
 */
class CandidateHireErpUserTest extends TestCase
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

    private function selectedCandidate(User $admin, string $name = 'Ready To Hire'): Candidate
    {
        return Candidate::create([
            'name' => $name, 'status' => 'selected', 'phone' => '8888888888', 'email' => strtolower(str_replace(' ', '', $name)).'+'.uniqid().'@example.com',
            'position_applied' => 'Site Coordinator', 'qualification' => 'B.E. Civil', 'created_by' => $admin->id,
        ]);
    }

    public function test_a_candidate_can_be_hired_as_an_erp_user_with_a_temporary_password_and_role(): void
    {
        $admin = $this->admin();
        $candidate = $this->selectedCandidate($admin);

        $response = $this->actingAs($admin)->post("/candidates/{$candidate->id}/hire", [
            'hire_as' => 'erp_user', 'name' => $candidate->name, 'email' => $candidate->email,
            'designation' => 'Site Coordinator', 'role' => 'Sales',
            'employment_type' => 'permanent', 'salary_type' => 'monthly', 'salary_amount' => 25000,
        ]);
        $response->assertRedirect(route('admin.users.index'));
        $this->assertStringContainsString('Temporary password:', session('success'));

        $candidate->refresh();
        $this->assertSame('hired', $candidate->status);
        $this->assertSame('erp_user', $candidate->hire_type);
        $this->assertNotNull($candidate->user_id);
        $this->assertNotNull($candidate->employee_id);

        $user = User::findOrFail($candidate->user_id);
        $this->assertTrue($user->hasRole('Sales'));
        $this->assertTrue($user->must_change_password);
        $this->assertTrue($user->is_active);

        // The Sales role is tracked via an Employee record, and the HR
        // details this form collects (not just the provisioner's basic
        // contact fields) must be on it too.
        $employee = $user->employee;
        $this->assertNotNull($employee);
        $this->assertSame('permanent', $employee->employment_type);
        $this->assertSame('monthly', $employee->salary_type);
        $this->assertEquals(25000, $employee->salary_amount);
    }

    public function test_hiring_as_erp_user_requires_an_email_and_role(): void
    {
        $admin = $this->admin();
        $candidate = $this->selectedCandidate($admin, 'No Email Candidate');
        $candidate->update(['email' => null]);

        $this->actingAs($admin)->post("/candidates/{$candidate->id}/hire", [
            'hire_as' => 'erp_user', 'name' => $candidate->name,
            'employment_type' => 'permanent', 'salary_type' => 'monthly',
        ])->assertSessionHasErrors(['email', 'role']);

        $this->assertSame('selected', $candidate->fresh()->status);
    }

    public function test_hiring_as_erp_user_with_an_already_registered_email_fails_cleanly(): void
    {
        $admin = $this->admin();
        $existing = User::create([
            'name' => 'Existing', 'email' => 'taken@example.com', 'password' => bcrypt('password'),
            'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $candidate = $this->selectedCandidate($admin, 'Duplicate Email');
        $candidate->update(['email' => 'taken@example.com']);

        $this->actingAs($admin)->post("/candidates/{$candidate->id}/hire", [
            'hire_as' => 'erp_user', 'name' => $candidate->name, 'email' => 'taken@example.com',
            'role' => 'Sales', 'employment_type' => 'permanent', 'salary_type' => 'monthly',
        ])->assertSessionHasErrors('email');

        $this->assertSame('selected', $candidate->fresh()->status);
        $this->assertSame(1, User::where('email', 'taken@example.com')->count());
    }

    public function test_hiring_as_worker_still_works_without_creating_any_erp_user(): void
    {
        $admin = $this->admin();
        $candidate = $this->selectedCandidate($admin, 'Worker Only');

        $this->actingAs($admin)->post("/candidates/{$candidate->id}/hire", [
            'hire_as' => 'worker', 'name' => $candidate->name, 'designation' => 'Mason',
            'employment_type' => 'daily_wage', 'salary_type' => 'daily', 'salary_amount' => 800,
        ])->assertRedirect();

        $candidate->refresh();
        $this->assertSame('hired', $candidate->status);
        $this->assertSame('worker', $candidate->hire_type);
        $this->assertNotNull($candidate->employee_id);
        $this->assertNull($candidate->user_id);
    }

    public function test_an_existing_erp_user_can_be_linked_to_an_already_hired_candidate(): void
    {
        $admin = $this->admin();
        $candidate = $this->selectedCandidate($admin, 'Hired Without Login');
        $this->actingAs($admin)->post("/candidates/{$candidate->id}/hire", [
            'hire_as' => 'worker', 'name' => $candidate->name,
            'employment_type' => 'permanent', 'salary_type' => 'monthly',
        ])->assertRedirect();
        $candidate->refresh();
        $this->assertNull($candidate->user_id);

        $existingUser = User::create([
            'name' => 'Pre-existing Login', 'email' => 'prelogin+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $existingUser->syncRoles(['Sales']);

        $this->actingAs($admin)->get("/candidates/{$candidate->id}")->assertOk()->assertSee($existingUser->name);

        $this->actingAs($admin)->post("/candidates/{$candidate->id}/link-user", [
            'user_id' => $existingUser->id,
        ])->assertRedirect();

        $this->assertSame($existingUser->id, $candidate->fresh()->user_id);

        $this->actingAs($admin)->get("/candidates/{$candidate->id}")->assertOk()->assertSee('ERP Login')->assertSee($existingUser->email);
    }

    public function test_linking_a_user_before_hiring_is_rejected(): void
    {
        $admin = $this->admin();
        $candidate = $this->selectedCandidate($admin, 'Not Yet Hired');
        $user = User::create([
            'name' => 'Some User', 'email' => 'someuser+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);

        $this->actingAs($admin)->post("/candidates/{$candidate->id}/link-user", [
            'user_id' => $user->id,
        ])->assertStatus(422);

        $this->assertNull($candidate->fresh()->user_id);
    }
}
