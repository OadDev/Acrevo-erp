<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\Enquiry;
use App\Models\Site;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sir reported that anyone who could see a Work Order at all could also see
 * the Client's name on its Site Details tab, with no permission of its own
 * guarding it - confidential, and should be a separate tickbox like the
 * existing WO Overview permission, enforced at both frontend and API
 * levels.
 */
class WorkOrderClientDetailsPermissionTest extends TestCase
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

    private function workOrder(User $admin, string $clientName = 'Acme Corp'): WorkOrder
    {
        $client = Client::create(['name' => $clientName, 'email' => 'c+'.uniqid().'@example.com', 'phone' => '1', 'is_active' => true, 'created_by' => $admin->id]);
        $enquiry = Enquiry::create(['client_id' => $client->id, 'service_type' => 'S', 'contact_name' => 'C', 'contact_phone' => '1', 'status' => 'new', 'source' => 'website', 'created_by' => $admin->id]);
        $site = Site::create(['client_id' => $client->id, 'address' => 'Addr', 'created_by' => $admin->id]);

        return WorkOrder::create([
            'client_id' => $client->id, 'site_id' => $site->id, 'title' => 'WO', 'priority' => 'medium',
            'enquiry_id' => $enquiry->id, 'type' => 'new', 'status' => 'in_progress', 'created_by' => $admin->id,
        ]);
    }

    private function userWithOnly(array $permissions, string $name = 'Limited User'): User
    {
        $user = User::create([
            'name' => $name, 'email' => strtolower(str_replace(' ', '', $name)).'+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $user->givePermissionTo($permissions);

        return $user;
    }

    public function test_a_user_without_client_details_permission_does_not_see_the_client_name_on_the_site_tab(): void
    {
        $admin = $this->admin();
        $workOrder = $this->workOrder($admin, 'Confidential Client Pvt Ltd');

        $viewer = $this->userWithOnly(['work_orders.view']);

        $this->actingAs($viewer)->get("/work-orders/{$workOrder->id}?tab=site")
            ->assertOk()
            ->assertDontSee('Confidential Client Pvt Ltd');

        $this->actingAs($admin)->get("/work-orders/{$workOrder->id}?tab=site")
            ->assertOk()
            ->assertSee('Confidential Client Pvt Ltd');
    }

    public function test_granting_client_details_view_to_a_custom_role_reveals_the_client_name(): void
    {
        $admin = $this->admin();
        $workOrder = $this->workOrder($admin, 'Visible Client Co');

        $viewer = $this->userWithOnly(['work_orders.view', 'work_orders.client_details_view']);

        $this->actingAs($viewer)->get("/work-orders/{$workOrder->id}?tab=site")
            ->assertOk()
            ->assertSee('Visible Client Co');
    }

    public function test_the_work_order_api_omits_client_without_the_permission_and_includes_it_with(): void
    {
        $admin = $this->admin();
        $workOrder = $this->workOrder($admin, 'Api Hidden Client');

        $viewer = $this->userWithOnly(['work_orders.view']);
        $this->actingAs($viewer)->getJson("/api/work-orders/{$workOrder->id}")
            ->assertOk()
            ->assertJsonMissingPath('data.client');

        $withPermission = $this->userWithOnly(['work_orders.view', 'work_orders.client_details_view']);
        $this->actingAs($withPermission)->getJson("/api/work-orders/{$workOrder->id}")
            ->assertOk()
            ->assertJsonPath('data.client.name', 'Api Hidden Client');
    }
}
