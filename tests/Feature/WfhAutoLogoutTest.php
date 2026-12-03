<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\LoginActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sir asked for WFH employees (and any other role Admin extends it to)
 * to be auto-logged-out after a period of mouse/keyboard inactivity -
 * not screen/webcam recording - with a 1-minute warning, backend-
 * enforced so it can't be bypassed just by not running the page's JS,
 * and logged distinctly from an ordinary logout.
 */
class WfhAutoLogoutTest extends TestCase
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

    private function wfhUser(User $admin): User
    {
        $user = User::create([
            'name' => 'WFH Sales', 'email' => 'wfhsales+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $user->syncRoles(['Sales']);
        Employee::create([
            'employee_code' => 'EMP-'.uniqid(), 'user_id' => $user->id, 'name' => $user->name,
            'status' => 'active', 'is_wfh' => true, 'employment_type' => 'permanent', 'created_by' => $admin->id,
        ]);

        return $user;
    }

    public function test_an_idle_wfh_user_is_force_logged_out_and_the_session_is_logged_distinctly(): void
    {
        $admin = $this->admin();
        $user = $this->wfhUser($admin);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect();
        $activity = LoginActivity::where('user_id', $user->id)->firstOrFail();

        // Seed the session as if the user went idle well past the default
        // 10-minute window, then make another request - the middleware
        // runs on every 'web' request, so any navigation should catch it.
        $this->withSession(['wfh_last_activity_at' => now()->subMinutes(15)->toIso8601String()])
            ->get('/dashboard')
            ->assertRedirect(route('login'));

        $this->assertGuest();
        $activity->refresh();
        $this->assertSame('auto_logout_inactivity', $activity->status);
        $this->assertNotNull($activity->logout_at);
        $this->assertSame('auto_logout_inactivity', $activity->effectiveStatus());
        $this->assertSame('Auto Logout — Inactivity', $activity->effectiveStatusLabel());
    }

    public function test_a_wfh_user_who_is_still_active_is_not_logged_out(): void
    {
        $admin = $this->admin();
        $user = $this->wfhUser($admin);

        $this->actingAs($user)
            ->withSession(['wfh_last_activity_at' => now()->subMinutes(2)->toIso8601String()])
            ->get('/dashboard')
            ->assertOk();

        $this->assertAuthenticated();
    }

    public function test_a_non_wfh_user_with_no_extra_role_configured_is_never_auto_logged_out(): void
    {
        $admin = $this->admin();
        $regularUser = User::create([
            'name' => 'Office Sales', 'email' => 'officesales+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $regularUser->syncRoles(['Sales']);

        $this->actingAs($regularUser)
            ->withSession(['wfh_last_activity_at' => now()->subHours(2)->toIso8601String()])
            ->get('/dashboard')
            ->assertOk();

        $this->assertAuthenticated();
    }

    public function test_admin_can_extend_auto_logout_to_another_role_and_configure_the_idle_period(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->put('/admin/settings/wfh-auto-logout', [
            'idle_minutes' => 20, 'extra_roles' => ['Sales'],
        ])->assertRedirect();

        $this->assertSame(20, \App\Support\WfhAutoLogout::idleMinutes());
        $this->assertSame(['Sales'], \App\Support\WfhAutoLogout::extraRoles());

        // /login has 'guest' middleware - still authenticated as $admin
        // from the settings update above would redirect away before ever
        // attempting the next login.
        $this->post('/logout');

        $extendedUser = User::create([
            'name' => 'Office Sales Extended', 'email' => 'officesales2+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $extendedUser->syncRoles(['Sales']);

        $this->post('/login', ['email' => $extendedUser->email, 'password' => 'password'])->assertRedirect();

        $this->withSession(['wfh_last_activity_at' => now()->subMinutes(25)->toIso8601String()])
            ->get('/dashboard')
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_the_settings_page_is_gated_behind_system_settings_manage(): void
    {
        $admin = $this->admin();
        $limitedUser = User::create([
            'name' => 'No Access', 'email' => 'noaccess+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);

        $this->actingAs($limitedUser)->get('/admin/settings/wfh-auto-logout')->assertForbidden();
        $this->actingAs($admin)->get('/admin/settings/wfh-auto-logout')->assertOk();
    }

    public function test_the_heartbeat_route_refreshes_the_idle_timer_for_a_wfh_user(): void
    {
        $admin = $this->admin();
        $user = $this->wfhUser($admin);

        $response = $this->actingAs($user)
            ->withSession(['wfh_last_activity_at' => now()->subMinutes(2)->toIso8601String()])
            ->post('/heartbeat');
        $response->assertNoContent();

        $this->assertAuthenticated();
    }
}
