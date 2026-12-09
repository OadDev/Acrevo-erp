<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use App\Models\UserWfhGrant;
use App\Support\WfhAutoLogout;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * WFH could only be turned on role-wide (or permanently on an Employee
 * record). Admin can now enable it for one individual user for a set
 * number of days, without touching their role.
 */
class UserWiseWfhTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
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

    public function test_admin_enables_wfh_for_one_user_for_a_set_number_of_days(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00', 'Asia/Kolkata'));
        $admin = $this->admin();
        $priya = $this->userWithRole('Sales', 'Priya');
        $ravi = $this->userWithRole('Sales', 'Ravi');

        $this->actingAs($admin)->get(route('admin.wfh-users.index'))->assertOk()->assertSee('Enable WFH for a User');

        $this->actingAs($admin)->post(route('admin.wfh-users.store'), [
            'user_id' => $priya->id, 'start_date' => '2026-12-10', 'days' => 2, 'remarks' => 'Plumbing work at home',
        ])->assertRedirect(route('admin.wfh-users.index'));

        $grant = UserWfhGrant::firstOrFail();
        $this->assertSame('2026-12-10', $grant->start_date->toDateString());
        $this->assertSame('2026-12-11', $grant->end_date->toDateString());
        $this->assertSame($admin->id, $grant->granted_by);

        // Only Priya - not everyone else in her role.
        $this->assertTrue(WfhAutoLogout::appliesTo($priya));
        $this->assertSame('user', WfhAutoLogout::source($priya));
        $this->assertFalse(WfhAutoLogout::appliesTo($ravi));

        // Still on for day 2...
        Carbon::setTestNow(Carbon::parse('2026-12-11 23:00', 'Asia/Kolkata'));
        $this->assertTrue(WfhAutoLogout::appliesTo($priya->fresh()));

        // ...and switches off by itself after the last permitted day.
        Carbon::setTestNow(Carbon::parse('2026-12-12 00:30', 'Asia/Kolkata'));
        $this->assertFalse(WfhAutoLogout::appliesTo($priya->fresh()));
        $this->assertSame('expired', $grant->fresh()->status());
    }

    public function test_an_individual_wfh_user_gets_the_idle_logout_enforced(): void
    {
        $admin = $this->admin();
        $priya = $this->userWithRole('Sales', 'Priya');
        UserWfhGrant::create(['user_id' => $priya->id, 'start_date' => UserWfhGrant::today(), 'end_date' => UserWfhGrant::today(), 'days' => 1, 'granted_by' => $admin->id]);

        $this->actingAs($priya)
            ->withSession(['wfh_last_activity_at' => now()->subMinutes(30)->toIso8601String()])
            ->get('/dashboard')
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_wfh_can_be_revoked_early_and_overlaps_are_refused(): void
    {
        $admin = $this->admin();
        $priya = $this->userWithRole('Sales', 'Priya');
        $today = UserWfhGrant::today();

        $this->actingAs($admin)->post(route('admin.wfh-users.store'), ['user_id' => $priya->id, 'start_date' => $today, 'days' => 5]);
        $this->actingAs($admin)->post(route('admin.wfh-users.store'), ['user_id' => $priya->id, 'start_date' => $today, 'days' => 1])
            ->assertSessionHasErrors('start_date');
        $this->assertSame(1, UserWfhGrant::count());

        $grant = UserWfhGrant::firstOrFail();
        $this->actingAs($admin)->post(route('admin.wfh-users.revoke', $grant))->assertRedirect();

        $this->assertSame('revoked', $grant->fresh()->status());
        $this->assertFalse(WfhAutoLogout::appliesTo($priya->fresh()));
        $this->assertSame(1, UserWfhGrant::count(), 'Revoking keeps the history row.');
    }

    public function test_managing_individual_wfh_needs_its_own_permission(): void
    {
        $admin = $this->admin();
        $hr = $this->userWithRole('HR', 'HR Person');
        $priya = $this->userWithRole('Sales', 'Priya');

        $this->actingAs($hr)->get(route('admin.wfh-users.index'))->assertForbidden();
        $this->actingAs($hr)->post(route('admin.wfh-users.store'), ['user_id' => $priya->id, 'start_date' => UserWfhGrant::today(), 'days' => 1])->assertForbidden();

        $hr->givePermissionTo('wfh_users.manage');
        $this->actingAs($hr)->get(route('admin.wfh-users.index'))->assertOk();
        $this->actingAs($hr)->post(route('admin.wfh-users.store'), ['user_id' => $priya->id, 'start_date' => UserWfhGrant::today(), 'days' => 1])->assertRedirect();
        $this->assertTrue(WfhAutoLogout::appliesTo($priya->fresh()));
    }
}
