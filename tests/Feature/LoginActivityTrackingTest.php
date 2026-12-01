<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\LoginActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sir asked for a full login/logout session audit - user, role,
 * login/logout date-time, session duration, IP, device/browser, and
 * status including interrupted/auto-expired - filterable by user and
 * date.
 */
class LoginActivityTrackingTest extends TestCase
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

    public function test_logging_in_records_the_session_with_role_ip_and_device(): void
    {
        $this->seed(\Database\Seeders\DepartmentSeeder::class);
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);

        $user = User::create([
            'name' => 'Sales Person', 'email' => 'salesperson+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $user->syncRoles(['Sales']);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->post('/login', ['email' => $user->email, 'password' => 'password'], [
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0 Safari/537.36',
            ])
            ->assertRedirect(route('dashboard', absolute: false));

        // Exactly one row for this login - not two, however many times the
        // Login event happens to actually fire for it under the hood.
        $this->assertSame(1, LoginActivity::where('user_id', $user->id)->count());

        $activity = LoginActivity::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('Sales Person', $activity->user_name);
        $this->assertSame('Sales', $activity->role_name);
        $this->assertSame('203.0.113.9', $activity->ip_address);
        $this->assertSame('Windows - Chrome', $activity->device);
        $this->assertSame('active', $activity->status);
        $this->assertNull($activity->logout_at);
    }

    public function test_logging_out_closes_the_session_with_a_duration(): void
    {
        $admin = $this->admin();

        $this->post('/login', ['email' => $admin->email, 'password' => 'password'])->assertRedirect();
        $activity = LoginActivity::where('user_id', $admin->id)->firstOrFail();
        $this->assertSame('active', $activity->status);

        $activity->update(['login_at' => now()->subMinutes(5)]);

        $this->actingAs($admin)->post('/logout')->assertRedirect('/');

        $activity->refresh();
        $this->assertSame('logged_out', $activity->status);
        $this->assertNotNull($activity->logout_at);
        $this->assertSame('5m', $activity->durationLabel());
        $this->assertSame('logged_out', $activity->effectiveStatus());
    }

    public function test_a_session_past_its_lifetime_with_no_logout_shows_as_interrupted(): void
    {
        $admin = $this->admin();
        $activity = LoginActivity::create([
            'user_id' => $admin->id, 'user_name' => $admin->name, 'user_email' => $admin->email,
            'role_name' => 'Admin', 'login_at' => now()->subMinutes((int) config('session.lifetime') + 30),
            'status' => 'active',
        ]);

        $this->assertSame('interrupted', $activity->effectiveStatus());
        $this->assertSame('Interrupted / Auto-Expired', $activity->effectiveStatusLabel());
    }

    public function test_a_recent_session_with_no_logout_shows_as_active(): void
    {
        $admin = $this->admin();
        $activity = LoginActivity::create([
            'user_id' => $admin->id, 'user_name' => $admin->name, 'user_email' => $admin->email,
            'role_name' => 'Admin', 'login_at' => now()->subMinutes(2), 'status' => 'active',
        ]);

        $this->assertSame('active', $activity->effectiveStatus());
    }

    public function test_the_login_activity_page_is_gated_behind_audit_logs_view_and_can_filter_by_user_and_date(): void
    {
        $admin = $this->admin();
        $other = User::create([
            'name' => 'Other Person', 'email' => 'other+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);

        LoginActivity::create([
            'user_id' => $admin->id, 'user_name' => $admin->name, 'user_email' => $admin->email,
            'role_name' => 'Admin', 'login_at' => '2026-08-05 10:00:00', 'status' => 'logged_out', 'logout_at' => '2026-08-05 11:00:00',
        ]);
        LoginActivity::create([
            'user_id' => $other->id, 'user_name' => $other->name, 'user_email' => $other->email,
            'role_name' => null, 'login_at' => '2026-08-10 09:00:00', 'status' => 'active',
        ]);

        $limitedUser = User::create([
            'name' => 'No Access', 'email' => 'noaccess+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $this->actingAs($limitedUser)->get('/admin/login-activities')->assertForbidden();

        // The user-filter dropdown always lists every user by name as an
        // option, so assert by each row's own login date/time instead of
        // by name, which would otherwise match the dropdown too.
        $this->actingAs($admin)->get('/admin/login-activities')
            ->assertOk()->assertSee('05 Aug 2026')->assertSee('10 Aug 2026');

        $this->actingAs($admin)->get('/admin/login-activities?user_id='.$admin->id)
            ->assertOk()->assertSee('05 Aug 2026')->assertDontSee('10 Aug 2026');

        $this->actingAs($admin)->get('/admin/login-activities?from=2026-08-09&to=2026-08-11')
            ->assertOk()->assertSee('10 Aug 2026')->assertDontSee('05 Aug 2026');
    }
}
