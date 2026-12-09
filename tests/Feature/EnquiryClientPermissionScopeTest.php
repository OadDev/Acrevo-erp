<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\Enquiry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sir reported that enabling just the Enquiry View permission also leaked
 * full Enquiry create/edit/delete and the entire Clients menu/New Client
 * button, none of which had a permission of their own. These cover the
 * fix: enquiries.view/.create/.edit/.delete are each independently
 * enforced, and Clients gets its own clients.view/clients.create.
 */
class EnquiryClientPermissionScopeTest extends TestCase
{
    use RefreshDatabase;

    private function seedBase(): void
    {
        $this->seed(\Database\Seeders\DepartmentSeeder::class);
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
    }

    private function userWithOnly(array $permissions, string $name = 'Limited User'): User
    {
        $user = User::create([
            'name' => $name, 'email' => strtolower(str_replace(' ', '', $name)).'+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $user->givePermissionTo($permissions);

        // Which enquiry statuses a user may see is its own set of
        // tickboxes (see EnquiryStatusVisibilityTest) - these tests are
        // about the action permissions, so let them see every status.
        if (in_array('enquiries.view', $permissions, true)) {
            $user->givePermissionTo(array_map(fn ($s) => Enquiry::statusPermission($s), array_keys(Enquiry::STATUSES)));
        }

        return $user;
    }

    private function client(): Client
    {
        return Client::create([
            'name' => 'Scoped Client', 'email' => 'c+'.uniqid().'@example.com', 'phone' => '1',
            'type' => 'individual', 'is_active' => true,
        ]);
    }

    private function enquiry(Client $client): Enquiry
    {
        return Enquiry::create([
            'client_id' => $client->id, 'service_type' => 'S', 'contact_name' => 'C',
            'contact_phone' => '1', 'status' => 'new', 'source' => 'website',
        ]);
    }

    public function test_enquiries_view_alone_grants_read_only_access_and_no_client_menu(): void
    {
        $this->seedBase();
        $client = $this->client();
        $enquiry = $this->enquiry($client);

        $viewer = $this->userWithOnly(['enquiries.view']);

        $this->actingAs($viewer)->get('/enquiries')->assertOk()->assertDontSee('New Enquiry')->assertDontSee('Remove');
        $this->actingAs($viewer)->get("/enquiries/{$enquiry->id}")->assertOk();

        $this->actingAs($viewer)->get('/enquiries/create')->assertForbidden();
        $this->actingAs($viewer)->get("/enquiries/{$enquiry->id}/edit")->assertForbidden();
        $this->actingAs($viewer)->delete("/enquiries/{$enquiry->id}")->assertForbidden();

        // The leak: enquiries.view alone used to also open the whole
        // Clients area with no permission of its own.
        $this->actingAs($viewer)->get('/clients')->assertForbidden();
        $this->actingAs($viewer)->get('/clients/create')->assertForbidden();
    }

    public function test_granting_enquiries_create_and_edit_separately_enables_each_action(): void
    {
        $this->seedBase();
        $client = $this->client();
        $enquiry = $this->enquiry($client);

        $creator = $this->userWithOnly(['enquiries.view', 'enquiries.create'], 'Creator');
        $this->actingAs($creator)->get('/enquiries/create')->assertOk();
        $this->actingAs($creator)->post('/enquiries', [
            'client_id' => $client->id, 'service_type' => 'New', 'contact_name' => 'C',
            'contact_phone' => '1', 'status' => 'new', 'source' => 'website',
        ])->assertRedirect();
        $this->actingAs($creator)->delete("/enquiries/{$enquiry->id}")->assertForbidden();

        $editor = $this->userWithOnly(['enquiries.view', 'enquiries.edit'], 'Editor');
        $this->actingAs($editor)->get("/enquiries/{$enquiry->id}/edit")->assertOk();
        $this->actingAs($editor)->put("/enquiries/{$enquiry->id}", [
            'client_id' => $client->id, 'service_type' => 'Edited', 'contact_name' => 'C',
            'contact_phone' => '1', 'status' => 'contacted', 'source' => 'website',
        ])->assertRedirect();
        $this->assertSame('Edited', $enquiry->fresh()->service_type);
        $this->actingAs($editor)->get('/enquiries/create')->assertForbidden();
    }

    public function test_enquiries_delete_is_independent_and_logged(): void
    {
        $this->seedBase();
        $client = $this->client();
        $enquiry = $this->enquiry($client);

        $remover = $this->userWithOnly(['enquiries.view', 'enquiries.delete'], 'Remover');

        $this->actingAs($remover)->get('/enquiries')->assertOk()->assertSee('Remove');
        $this->actingAs($remover)->delete("/enquiries/{$enquiry->id}")->assertRedirect();
        $this->assertSoftDeleted('enquiries', ['id' => $enquiry->id]);

        $this->assertDatabaseHas('activity_log', [
            'subject_type' => Enquiry::class,
            'subject_id' => $enquiry->id,
            'event' => 'deleted',
        ]);
    }

    public function test_clients_view_and_create_are_independent_of_enquiries_permissions(): void
    {
        $this->seedBase();
        $client = $this->client();

        $clientViewer = $this->userWithOnly(['clients.view'], 'Client Viewer');
        $this->actingAs($clientViewer)->get('/clients')->assertOk()->assertDontSee('New Client');
        $this->actingAs($clientViewer)->get("/clients/{$client->id}")->assertOk();
        $this->actingAs($clientViewer)->get('/clients/create')->assertForbidden();
        // No Enquiry permission at all, yet Clients access works on its own.
        $this->actingAs($clientViewer)->get('/enquiries')->assertForbidden();

        $clientCreator = $this->userWithOnly(['clients.view', 'clients.create'], 'Client Creator');
        $this->actingAs($clientCreator)->get('/clients')->assertOk()->assertSee('New Client');
        $this->actingAs($clientCreator)->get('/clients/create')->assertOk();
    }

    public function test_marketing_and_sales_keep_their_client_menu_access_after_the_split(): void
    {
        $this->seedBase();

        $admin = User::create([
            'name' => 'Admin', 'email' => 'admin+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $admin->syncRoles(['Admin']);

        foreach (['Marketing', 'Sales'] as $roleName) {
            $this->actingAs($admin)->post('/admin/users', [
                'name' => "{$roleName} Person", 'email' => strtolower($roleName).'+'.uniqid().'@example.com', 'role' => $roleName,
            ])->assertRedirect();
            $user = User::where('name', "{$roleName} Person")->firstOrFail();

            $this->actingAs($user)->get('/clients')->assertOk();
        }
    }
}
