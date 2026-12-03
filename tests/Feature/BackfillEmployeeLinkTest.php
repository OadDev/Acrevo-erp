<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Sir reported that a user on a newly created custom role (Project
 * Manager) still couldn't see My Attendance/My Payroll, and didn't show
 * up in HR > Attendance, even with the right permissions enabled.
 * ErpUserProvisioner::syncLinkedEmployeeRecord() already handles this
 * correctly for any user created or edited through Admin > Users from
 * here on - but it was never retroactive, so a user whose role was
 * assigned (or whose role became custom) before that fix shipped is
 * still sitting with no linked Employee record. This covers the
 * migration that backfills exactly that gap.
 */
class BackfillEmployeeLinkTest extends TestCase
{
    use RefreshDatabase;

    private function legacyUser(string $role): User
    {
        $this->seed(\Database\Seeders\DepartmentSeeder::class);
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);

        \Spatie\Permission\Models\Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);

        // Simulates a user who existed before ErpUserProvisioner's
        // custom-role Employee-linking existed at all - created and
        // role-assigned directly, bypassing the controller/provisioner
        // entirely, so no Employee record was ever created for them.
        $user = User::create([
            'name' => 'Legacy PM', 'email' => 'legacy+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id,
            'phone' => '9999999999', 'designation' => 'Project Manager', 'is_active' => true,
        ]);
        $user->syncRoles([$role]);

        return $user;
    }

    public function test_backfill_links_an_existing_user_on_a_custom_role_with_no_employee_record(): void
    {
        $user = $this->legacyUser('Project Manager');
        $this->assertNull($user->employee);

        Artisan::call('users:backfill-employee-links');

        $user->refresh();
        $this->assertNotNull($user->employee, 'Backfill should have linked an Employee record.');
        $this->assertSame('Legacy PM', $user->employee->name);
        $this->assertSame('Project Manager', $user->employee->designation);

        $staffIds = Employee::staff()->pluck('id');
        $this->assertTrue($staffIds->contains($user->employee->id), 'Backfilled employee should now show up in HR > Attendance staff scope.');
    }

    public function test_backfill_links_an_existing_user_on_a_known_linked_built_in_role(): void
    {
        $user = $this->legacyUser('Marketing');
        $this->assertNull($user->employee);

        Artisan::call('users:backfill-employee-links');

        $user->refresh();
        $this->assertNotNull($user->employee);
    }

    public function test_backfill_does_not_link_a_role_deliberately_kept_out(): void
    {
        $user = $this->legacyUser('Legal');

        Artisan::call('users:backfill-employee-links');

        $user->refresh();
        $this->assertNull($user->employee, 'Legal is a built-in role deliberately excluded from Employee linking.');
    }

    public function test_backfill_does_not_touch_a_user_who_already_has_an_employee_link(): void
    {
        $user = $this->legacyUser('Project Manager');
        $employee = Employee::create([
            'user_id' => $user->id, 'name' => 'Already Linked', 'status' => 'active', 'created_by' => $user->id,
        ]);

        Artisan::call('users:backfill-employee-links');

        $user->refresh();
        $this->assertSame($employee->id, $user->employee->id);
        $this->assertSame('Already Linked', $user->employee->name, 'Should not overwrite an existing link.');
    }
}
