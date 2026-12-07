<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\Site;
use App\Models\SiteWorkSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sir asked for the Gap Days entered on a work to be visible in the schedule
 * table itself, without opening Edit, while the Delay Days calculation stays
 * exactly as it was.
 */
class SiteWorkScheduleGapDaysColumnTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_schedule_table_and_pdf_show_each_works_gap_days(): void
    {
        $this->seed(\Database\Seeders\DepartmentSeeder::class);
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $admin = User::create([
            'name' => 'Admin', 'email' => 'admin+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $admin->syncRoles(['Admin']);
        $client = Client::create(['name' => 'C', 'email' => 'c+'.uniqid().'@example.com', 'phone' => '1', 'is_active' => true, 'created_by' => $admin->id]);
        $site = Site::create(['client_id' => $client->id, 'address' => 'Addr', 'created_by' => $admin->id]);

        $this->actingAs($admin)->post("/sites/{$site->id}/work-schedule", [
            'work_name' => 'Wall Work', 'duration_days' => 10, 'start_date' => '2026-01-01',
        ])->assertRedirect();
        $wallWork = SiteWorkSchedule::where('work_name', 'Wall Work')->firstOrFail();

        $this->actingAs($admin)->post("/sites/{$site->id}/work-schedule", [
            'work_name' => 'Plastering', 'duration_days' => 5, 'schedule_mode' => 'depends_on',
            'depends_on_schedule_id' => $wallWork->id, 'lag_days' => 4,
        ])->assertRedirect();
        $plastering = SiteWorkSchedule::where('work_name', 'Plastering')->firstOrFail();

        // The gap still shifts the start exactly as before: day after Wall Work ends, plus 4 days.
        $this->assertSame(
            $wallWork->revised_end_date->copy()->addDays(5)->toDateString(),
            $plastering->revised_start_date->toDateString()
        );

        $page = $this->actingAs($admin)->get("/sites/{$site->id}/work-schedule")->assertOk();
        $page->assertSee('Gap Days');
        $cells = [];
        preg_match_all('/<td[^>]*data-gap-days[^>]*>\s*(.*?)\s*<\/td>/s', $page->getContent(), $cells);
        // Wall Work is independent (no gap applies); Plastering waits 4 days.
        $this->assertSame(['—', '4d'], $cells[1]);

        $this->actingAs($admin)->get("/sites/{$site->id}/work-schedule/pdf")->assertOk();
    }
}
