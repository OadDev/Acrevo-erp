<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\Enquiry;
use App\Models\ExecutiveTeam;
use App\Models\Quotation;
use App\Models\Site;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteRemovalTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DepartmentSeeder::class);
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $this->admin = $this->user('Admin');
    }

    private function user(string $role): User
    {
        $user = User::create(['name' => $role, 'email' => uniqid().'@example.com', 'password' => bcrypt('x'), 'department_id' => Department::first()->id, 'is_active' => true]);
        $user->syncRoles([$role]);

        return $user;
    }

    /** @return array{Client, Site, WorkOrder, Enquiry, Quotation} */
    private function siteWithActiveWorkOrder(): array
    {
        $client = Client::create(['name' => 'Test Client', 'email' => uniqid().'@example.com', 'phone' => '1', 'is_active' => true, 'created_by' => $this->admin->id]);
        $enquiry = Enquiry::create(['client_id' => $client->id, 'service_type' => 'S', 'contact_name' => 'C', 'contact_phone' => '1', 'status' => 'new', 'source' => 'website', 'created_by' => $this->admin->id]);
        $quotation = Quotation::create(['enquiry_id' => $enquiry->id, 'client_id' => $client->id, 'status' => 'approved', 'total_amount' => 100, 'created_by' => $this->admin->id]);
        $site = Site::create(['client_id' => $client->id, 'quotation_id' => $quotation->id, 'address' => 'Addr', 'created_by' => $this->admin->id]);
        $workOrder = WorkOrder::create([
            'client_id' => $client->id, 'site_id' => $site->id, 'quotation_id' => $quotation->id, 'enquiry_id' => $enquiry->id,
            'title' => 'Stray WO', 'priority' => 'medium', 'type' => 'new', 'status' => 'team_assigned', 'created_by' => $this->admin->id,
        ]);

        return [$client, $site, $workOrder, $enquiry, $quotation];
    }

    public function test_admin_sees_what_blocks_and_can_remove_site_work_orders_and_client(): void
    {
        [$client, $site, $workOrder, $enquiry, $quotation] = $this->siteWithActiveWorkOrder();
        $team = ExecutiveTeam::create(['team_number' => 'ET-1', 'name' => 'T', 'team_leader_id' => $this->admin->id, 'is_active' => true]);
        $workOrder->executiveTeams()->create(['executive_team_id' => $team->id, 'assigned_at' => now(), 'assigned_by' => $this->admin->id]);

        $this->actingAs($this->admin)->get("/sites/{$site->id}")->assertSee(route('sites.removal.show', $site), false);

        $this->actingAs($this->admin)->get("/sites/{$site->id}/removal")->assertOk()
            ->assertSee($workOrder->work_order_no)
            ->assertSee('name="remove_client"', false);

        // Wrong confirmation does nothing.
        $this->actingAs($this->admin)->delete("/sites/{$site->id}/removal", ['confirm_site_no' => 'nope', 'remove_client' => '1'])->assertSessionHasErrors('confirm_site_no');
        $this->assertNotNull(Site::find($site->id));

        $this->actingAs($this->admin)->delete("/sites/{$site->id}/removal", ['confirm_site_no' => $site->site_no, 'remove_client' => '1'])
            ->assertRedirect(route('clients.index'));

        $this->assertNull(Site::find($site->id));
        $this->assertSoftDeleted($workOrder);
        $this->assertSoftDeleted($quotation);
        $this->assertSoftDeleted($enquiry);
        $this->assertSoftDeleted($client);
        $this->assertNotNull($workOrder->executiveTeams()->first()->unassigned_at, 'Team assignment must be closed so the team can be removed later.');

        // The team is no longer stuck on a missing work order.
        $this->actingAs($this->admin)->get('/clients')->assertOk();
    }

    public function test_client_with_finance_records_or_other_sites_is_kept(): void
    {
        [$client, $site, $workOrder] = $this->siteWithActiveWorkOrder();
        Site::create(['client_id' => $client->id, 'address' => 'Other', 'created_by' => $this->admin->id]);

        $this->actingAs($this->admin)->get("/sites/{$site->id}/removal")->assertOk()
            ->assertDontSee('name="remove_client"', false)
            ->assertSee('other site(s)');

        $this->actingAs($this->admin)->delete("/sites/{$site->id}/removal", ['confirm_site_no' => $site->site_no, 'remove_client' => '1'])->assertStatus(422);
        $this->assertNotNull(Site::find($site->id));

        $this->actingAs($this->admin)->delete("/sites/{$site->id}/removal", ['confirm_site_no' => $site->site_no])->assertRedirect(route('sites.index'));
        $this->assertNull(Site::find($site->id));
        $this->assertSoftDeleted($workOrder);
        $this->assertNotSoftDeleted($client);
    }

    public function test_only_admin_can_use_it(): void
    {
        [, $site] = $this->siteWithActiveWorkOrder();
        $manager = $this->user('Sales');
        $manager->givePermissionTo('work_orders.edit');

        $this->actingAs($manager)->get("/sites/{$site->id}/removal")->assertForbidden();
        $this->actingAs($manager)->delete("/sites/{$site->id}/removal", ['confirm_site_no' => $site->site_no])->assertForbidden();
    }
}
