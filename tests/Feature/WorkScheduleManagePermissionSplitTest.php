<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\Site;
use App\Models\SiteWorkSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Sir asked for the Work Schedule Planner's single "manage" permission
 * (bundling add, edit/reorder, and remove into one tickbox, Admin-only in
 * practice) to be split into independently grantable Create/Edit/Remove
 * permissions, so e.g. a Project Manager can correct dates without also
 * being able to delete a work item.
 */
class WorkScheduleManagePermissionSplitTest extends TestCase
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

    private function site(User $admin): Site
    {
        $client = Client::create(['name' => 'C', 'email' => 'c+'.uniqid().'@example.com', 'phone' => '1', 'is_active' => true, 'created_by' => $admin->id]);

        return Site::create(['client_id' => $client->id, 'address' => 'Addr', 'created_by' => $admin->id]);
    }

    private function projectManager(array $permissions): User
    {
        $role = Role::create(['name' => 'Project Manager', 'guard_name' => 'web']);
        $role->syncPermissions($permissions);

        $user = User::create([
            'name' => 'PM', 'email' => 'pm+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $user->syncRoles(['Project Manager']);

        return $user;
    }

    public function test_a_custom_role_with_only_edit_can_correct_a_work_but_not_create_or_remove_one(): void
    {
        $admin = $this->admin();
        $site = $this->site($admin);

        $this->actingAs($admin)->post("/sites/{$site->id}/work-schedule", [
            'work_name' => 'Wall Work', 'duration_days' => 10, 'start_date' => '2026-10-01',
        ])->assertRedirect();
        $schedule = SiteWorkSchedule::where('work_name', 'Wall Work')->firstOrFail();

        $editorOnly = $this->projectManager(['work_schedules.view_site', 'work_schedules.edit']);
        $site->client->update(['assigned_sales_user_id' => $editorOnly->id]);

        $this->actingAs($editorOnly)->post("/sites/{$site->id}/work-schedule", [
            'work_name' => 'New Work', 'duration_days' => 5, 'start_date' => '2026-10-01',
        ])->assertForbidden();

        $this->actingAs($editorOnly)->delete("/sites/{$site->id}/work-schedule/{$schedule->id}")
            ->assertForbidden();

        $this->actingAs($editorOnly)->put("/sites/{$site->id}/work-schedule/{$schedule->id}", [
            'work_name' => 'Wall Work', 'duration_days' => 12, 'schedule_mode' => 'independent',
            'start_date' => '2026-10-01', 'status' => 'in_progress',
        ])->assertRedirect();

        $this->assertSame(12, $schedule->fresh()->revised_duration_days);
    }

    public function test_a_custom_role_with_only_create_can_add_a_work_but_not_edit_or_remove_one(): void
    {
        $admin = $this->admin();
        $site = $this->site($admin);

        $this->actingAs($admin)->post("/sites/{$site->id}/work-schedule", [
            'work_name' => 'Foundation', 'duration_days' => 5, 'start_date' => '2026-10-01',
        ])->assertRedirect();
        $schedule = SiteWorkSchedule::where('work_name', 'Foundation')->firstOrFail();

        $creatorOnly = $this->projectManager(['work_schedules.view_site', 'work_schedules.create']);
        $site->client->update(['assigned_sales_user_id' => $creatorOnly->id]);

        $this->actingAs($creatorOnly)->post("/sites/{$site->id}/work-schedule", [
            'work_name' => 'Plastering', 'duration_days' => 5, 'schedule_mode' => 'depends_on',
            'depends_on_schedule_id' => $schedule->id, 'lag_days' => 0,
        ])->assertRedirect();
        $this->assertDatabaseHas('site_work_schedules', ['work_name' => 'Plastering']);

        $this->actingAs($creatorOnly)->put("/sites/{$site->id}/work-schedule/{$schedule->id}", [
            'work_name' => 'Foundation', 'duration_days' => 7, 'schedule_mode' => 'independent',
            'start_date' => '2026-10-01', 'status' => 'in_progress',
        ])->assertForbidden();

        $this->actingAs($creatorOnly)->delete("/sites/{$site->id}/work-schedule/{$schedule->id}")
            ->assertForbidden();
    }

    public function test_a_custom_role_with_only_remove_can_delete_a_work_but_not_create_or_edit_one(): void
    {
        $admin = $this->admin();
        $site = $this->site($admin);

        $this->actingAs($admin)->post("/sites/{$site->id}/work-schedule", [
            'work_name' => 'Wall Work', 'duration_days' => 10, 'start_date' => '2026-10-01',
        ])->assertRedirect();
        $schedule = SiteWorkSchedule::where('work_name', 'Wall Work')->firstOrFail();

        $removerOnly = $this->projectManager(['work_schedules.view_site', 'work_schedules.remove']);
        $site->client->update(['assigned_sales_user_id' => $removerOnly->id]);

        $this->actingAs($removerOnly)->post("/sites/{$site->id}/work-schedule", [
            'work_name' => 'New Work', 'duration_days' => 5, 'start_date' => '2026-10-01',
        ])->assertForbidden();

        $this->actingAs($removerOnly)->put("/sites/{$site->id}/work-schedule/{$schedule->id}", [
            'work_name' => 'Wall Work', 'duration_days' => 12, 'schedule_mode' => 'independent',
            'start_date' => '2026-10-01', 'status' => 'in_progress',
        ])->assertForbidden();

        $this->actingAs($removerOnly)->delete("/sites/{$site->id}/work-schedule/{$schedule->id}")
            ->assertRedirect();
        $this->assertDatabaseMissing('site_work_schedules', ['id' => $schedule->id]);
    }
}
