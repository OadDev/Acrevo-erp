<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\Enquiry;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Status-wise Enquiry visibility: a tickbox per status (New, Contacted,
 * Site Visit Scheduled, Quoted, Converted, Lost), configurable per role
 * and per user. Users only see enquiries in the statuses they hold.
 */
class EnquiryStatusVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private function seedBase(): void
    {
        $this->seed(DepartmentSeeder::class);
        $this->seed(RolePermissionSeeder::class);
        $this->admin = $this->userWithRole('Admin', 'Admin');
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

    private function roleWithStatuses(string $name, array $statuses): Role
    {
        $role = Role::create(['name' => $name, 'guard_name' => 'web']);
        $role->givePermissionTo(['enquiries.view', 'enquiries.edit', ...array_map(fn ($s) => Enquiry::statusPermission($s), $statuses)]);

        return $role;
    }

    /** @return array<string, Enquiry> one enquiry per status, keyed by status */
    private function enquiriesInEveryStatus(): array
    {
        $client = Client::create(['name' => 'C', 'email' => 'c+'.uniqid().'@example.com', 'phone' => '1', 'is_active' => true, 'created_by' => $this->admin->id]);

        $enquiries = [];
        foreach (array_keys(Enquiry::STATUSES) as $status) {
            $enquiries[$status] = Enquiry::create([
                'client_id' => $client->id, 'service_type' => 'S', 'contact_name' => 'Contact '.$status, 'contact_phone' => '1',
                'status' => $status, 'source' => 'website', 'created_by' => $this->admin->id,
            ]);
        }

        return $enquiries;
    }

    public function test_each_role_only_sees_the_enquiry_statuses_ticked_for_it(): void
    {
        $this->seedBase();
        $enquiries = $this->enquiriesInEveryStatus();

        $this->roleWithStatuses('Marketing Team', ['new']);
        $this->roleWithStatuses('Sales Team', ['contacted', 'site_visit_scheduled', 'quoted']);
        $this->roleWithStatuses('Project Manager', ['converted']);

        $marketing = $this->userWithRole('Marketing Team', 'Mark');
        $sales = $this->userWithRole('Sales Team', 'Sam');
        $pm = $this->userWithRole('Project Manager', 'Pam');

        $this->actingAs($marketing)->get('/enquiries')->assertOk()
            ->assertSee('Contact new')->assertDontSee('Contact contacted')->assertDontSee('Contact converted');

        $this->actingAs($sales)->get('/enquiries')->assertOk()
            ->assertSee('Contact contacted')->assertSee('Contact site_visit_scheduled')->assertSee('Contact quoted')
            ->assertDontSee('Contact new')->assertDontSee('Contact converted')->assertDontSee('Contact lost');

        $this->actingAs($pm)->get('/enquiries')->assertOk()
            ->assertSee('Contact converted')->assertDontSee('Contact quoted');

        // Not just hidden from the list - the record itself is off-limits.
        $this->actingAs($marketing)->get(route('enquiries.show', $enquiries['converted']))->assertForbidden();
        $this->actingAs($marketing)->get(route('enquiries.edit', $enquiries['converted']))->assertForbidden();
        $this->actingAs($pm)->get(route('enquiries.show', $enquiries['converted']))->assertOk();
        $this->actingAs($marketing)->get(route('enquiries.show', $enquiries['new']))->assertOk();

        // The status filter only offers the statuses they can see.
        $this->actingAs($marketing)->get('/enquiries')->assertDontSee('<option value="converted"', false);

        // Global search follows the same rule.
        // (The page echoes the query back, so check for the record's number.)
        $this->actingAs($marketing)->get('/search?q=Contact+converted')->assertOk()->assertDontSee($enquiries['converted']->enquiry_no);
        $this->actingAs($pm)->get('/search?q=Contact+converted')->assertOk()->assertSee($enquiries['converted']->enquiry_no);
    }

    public function test_statuses_can_also_be_granted_to_an_individual_user(): void
    {
        $this->seedBase();
        $enquiries = $this->enquiriesInEveryStatus();
        $this->roleWithStatuses('Marketing Team', ['new']);
        $mark = $this->userWithRole('Marketing Team', 'Mark');
        $other = $this->userWithRole('Marketing Team', 'Other');

        // Admin ticks "Lost" for Mark only, from his user page.
        $this->actingAs($this->admin)->put(route('admin.users.permissions.update', $mark), [
            'permissions' => [Enquiry::statusPermission('lost')],
        ])->assertRedirect();

        $this->actingAs($mark)->get(route('enquiries.show', $enquiries['lost']))->assertOk();
        $this->actingAs($other)->get(route('enquiries.show', $enquiries['lost']))->assertForbidden();
    }

    public function test_default_roles_keep_seeing_every_status_until_admin_narrows_them(): void
    {
        $this->seedBase();
        $enquiries = $this->enquiriesInEveryStatus();
        $sales = $this->userWithRole('Sales', 'Default Sales');

        foreach ($enquiries as $enquiry) {
            $this->actingAs($sales)->get(route('enquiries.show', $enquiry))->assertOk();
        }
    }

    public function test_a_follow_up_that_moves_an_enquiry_out_of_view_lands_back_on_the_list(): void
    {
        $this->seedBase();
        $enquiries = $this->enquiriesInEveryStatus();
        $this->roleWithStatuses('Marketing Team', ['new']);
        $marketing = $this->userWithRole('Marketing Team', 'Mark');

        $this->actingAs($marketing)->post(route('enquiries.follow-ups.store', $enquiries['new']), ['note' => 'Called the client'])
            ->assertRedirect(route('enquiries.index'));

        $this->assertSame('contacted', $enquiries['new']->fresh()->status);
        $this->actingAs($marketing)->get(route('enquiries.show', $enquiries['new']))->assertForbidden();
    }
}
