<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\DailyChecklist;
use App\Models\DailyChecklistItem;
use App\Models\Department;
use App\Models\Enquiry;
use App\Models\ExecutiveTeam;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class DailyChecklistLongTextTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $projectManager;

    private WorkOrder $workOrder;

    private ExecutiveTeam $team;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\DepartmentSeeder::class);
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);

        $this->admin = $this->user('Admin');

        // A custom role like the client's "Project Manager", given the
        // checklist permissions from the role screen.
        Role::create(['name' => 'Project Manager', 'guard_name' => 'web'])
            ->givePermissionTo(['work_orders.view', 'daily_checklist.view', 'daily_checklist.create', 'daily_checklist.edit']);
        $this->projectManager = $this->user('Project Manager');

        $client = Client::create(['name' => 'C', 'email' => 'c+'.uniqid().'@example.com', 'phone' => '1', 'is_active' => true, 'created_by' => $this->admin->id]);
        $enquiry = Enquiry::create(['client_id' => $client->id, 'service_type' => 'S', 'contact_name' => 'C', 'contact_phone' => '1', 'status' => 'new', 'source' => 'website', 'created_by' => $this->admin->id]);
        $this->workOrder = WorkOrder::create([
            'client_id' => $client->id, 'title' => 'WO', 'priority' => 'medium',
            'enquiry_id' => $enquiry->id, 'type' => 'new', 'status' => 'in_progress', 'created_by' => $this->admin->id,
        ]);
        $this->team = ExecutiveTeam::create(['team_number' => 'ET-'.uniqid(), 'name' => 'Team A', 'team_leader_id' => $this->admin->id, 'is_active' => true]);
    }

    private function user(string $role): User
    {
        $user = User::create([
            'name' => $role.' User', 'email' => 'u+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $user->syncRoles([$role]);

        return $user;
    }

    private function saveChecklist(array $overrides = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->projectManager)->post("/work-orders/{$this->workOrder->id}/checklists", $overrides + [
            'executive_team_id' => $this->team->id,
            'date' => now()->toDateString(),
            'title' => 'Daily work',
            'items' => [['description' => 'Short point']],
        ]);
    }

    public function test_thirty_long_points_and_a_long_name_save_for_a_project_manager(): void
    {
        $title = Str::repeat('Ground floor plastering and curing work, ', 12); // ~490 chars
        $title = Str::repeat('t', DailyChecklist::TITLE_MAX - 11).' plastering';
        $items = collect(range(1, DailyChecklist::MAX_ITEMS))->map(fn ($i) => [
            'description' => Str::limit("Point {$i}: ".Str::repeat('Check the wall surface, level and finishing before the next coat. ', 40), DailyChecklistItem::DESCRIPTION_MAX, ''),
            'upload_required' => $i % 2 ? '1' : null,
        ])->all();

        $this->saveChecklist(['title' => $title, 'items' => $items])->assertRedirect()->assertSessionHasNoErrors();

        $checklist = DailyChecklist::firstOrFail();
        $this->assertSame($title, $checklist->title);
        $this->assertSame(DailyChecklist::MAX_ITEMS, $checklist->checklistItems()->count());
        $first = $checklist->checklistItems()->orderBy('sort_order')->first();
        $this->assertSame(DailyChecklistItem::DESCRIPTION_MAX, mb_strlen($first->description));
        $this->assertTrue((bool) $first->upload_required);
    }

    public function test_over_the_limits_gives_a_clear_message_not_a_500(): void
    {
        $tooMany = array_fill(0, DailyChecklist::MAX_ITEMS + 1, ['description' => 'Point']);
        $this->saveChecklist(['items' => $tooMany])->assertRedirect()->assertSessionHasErrors('items');

        $this->saveChecklist(['items' => [['description' => 'ok'], ['description' => Str::repeat('a', DailyChecklistItem::DESCRIPTION_MAX + 1)]]])
            ->assertRedirect()->assertSessionHasErrors('items.1.description');
        $this->assertStringContainsString('Checklist point 2 is too long', session('errors')->first('items.1.description'));

        $this->saveChecklist(['title' => Str::repeat('t', DailyChecklist::TITLE_MAX + 1)])->assertSessionHasErrors('title');

        $this->assertSame(0, DailyChecklist::count());
    }

    public function test_editing_a_point_or_name_accepts_long_text(): void
    {
        $this->saveChecklist()->assertSessionHasNoErrors();
        $checklist = DailyChecklist::firstOrFail();
        $item = $checklist->checklistItems()->firstOrFail();

        $long = trim(Str::repeat('Detailed instruction. ', 90)); // ~1,980 chars
        $this->actingAs($this->projectManager)->put("/work-orders/{$this->workOrder->id}/checklist-items/{$item->id}", ['description' => $long])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($long, $item->fresh()->description);

        $this->actingAs($this->projectManager)->put("/work-orders/{$this->workOrder->id}/checklist-items/{$item->id}", ['description' => Str::repeat('x', DailyChecklistItem::DESCRIPTION_MAX + 1)])
            ->assertSessionHasErrors('description');

        $longTitle = Str::repeat('n', DailyChecklist::TITLE_MAX);
        $this->actingAs($this->projectManager)->put("/work-orders/{$this->workOrder->id}/checklists/{$checklist->id}", [
            'title' => $longTitle, 'executive_team_id' => $this->team->id, 'date' => now()->toDateString(),
        ])->assertSessionHasNoErrors();
        $this->assertSame($longTitle, $checklist->fresh()->title);
    }

    public function test_the_form_shows_the_limits_counters_and_bulk_paste(): void
    {
        $page = $this->actingAs($this->admin)->get("/work-orders/{$this->workOrder->id}?tab=checklist")->assertOk();

        $page->assertSee('data-char-counter="'.DailyChecklist::TITLE_MAX.'"', false);
        $page->assertSee('data-char-counter="'.DailyChecklistItem::DESCRIPTION_MAX.'"', false);
        $page->assertSee('0 / 2,000 characters used');
        $page->assertSee('Paste many points at once');
        $page->assertSee('Up to 30 points at a time');
    }
}
