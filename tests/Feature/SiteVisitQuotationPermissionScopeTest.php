<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\Enquiry;
use App\Models\Quotation;
use App\Models\SiteVisit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sir reported that enabling just the Site Visit or Quotation View
 * permission also leaked create/edit/complete (Site Visit) or
 * create/edit/send/approve/reject/revise (Quotation), none of which had a
 * permission of their own at the route level. These cover the fix: each
 * action is independently enforced and View is strictly read-only.
 */
class SiteVisitQuotationPermissionScopeTest extends TestCase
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

        return $user;
    }

    private function enquiry(): Enquiry
    {
        $client = Client::create(['name' => 'C', 'email' => 'c+'.uniqid().'@example.com', 'phone' => '1', 'type' => 'individual', 'is_active' => true]);

        return Enquiry::create([
            'client_id' => $client->id, 'service_type' => 'S', 'contact_name' => 'C',
            'contact_phone' => '1', 'status' => 'new', 'source' => 'website',
        ]);
    }

    private function siteVisit(Enquiry $enquiry): SiteVisit
    {
        $admin = User::create([
            'name' => 'Visit Admin', 'email' => 'visitadmin+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);

        return SiteVisit::create([
            'enquiry_id' => $enquiry->id, 'scheduled_at' => now()->addDay(), 'status' => 'scheduled',
            'assigned_to' => $admin->id,
        ]);
    }

    private function quotation(Enquiry $enquiry): Quotation
    {
        return Quotation::create([
            'enquiry_id' => $enquiry->id, 'client_id' => $enquiry->client_id,
            'discount_type' => 'flat', 'status' => 'sent',
        ]);
    }

    public function test_site_visits_view_alone_is_read_only(): void
    {
        $this->seedBase();
        $enquiry = $this->enquiry();
        $siteVisit = $this->siteVisit($enquiry);

        $viewer = $this->userWithOnly(['site_visits.view']);

        $this->actingAs($viewer)->get('/site-visits')->assertOk()->assertDontSee('Edit')->assertDontSee('Mark Complete');
        $this->actingAs($viewer)->get("/site-visits/create?enquiry_id={$enquiry->id}")->assertForbidden();
        $this->actingAs($viewer)->get("/site-visits/{$siteVisit->id}/edit")->assertForbidden();
        $this->actingAs($viewer)->put("/site-visits/{$siteVisit->id}", [
            'enquiry_id' => $enquiry->id, 'scheduled_at' => now()->addDays(2)->format('Y-m-d H:i:s'), 'assigned_to' => $siteVisit->assigned_to,
        ])->assertForbidden();
        $this->actingAs($viewer)->post("/site-visits/{$siteVisit->id}/complete")->assertForbidden();
        $this->actingAs($viewer)->delete("/site-visits/{$siteVisit->id}")->assertForbidden();
    }

    public function test_granting_site_visits_create_and_edit_separately_enables_each_action(): void
    {
        $this->seedBase();
        $enquiry = $this->enquiry();
        $siteVisit = $this->siteVisit($enquiry);

        $creator = $this->userWithOnly(['site_visits.view', 'site_visits.create'], 'Creator');
        $this->actingAs($creator)->get("/site-visits/create?enquiry_id={$enquiry->id}")->assertOk();
        $this->actingAs($creator)->post('/site-visits', [
            'enquiry_id' => $enquiry->id, 'scheduled_at' => now()->addDay()->format('Y-m-d H:i:s'), 'assigned_to' => $creator->id,
        ])->assertRedirect();
        $this->actingAs($creator)->get("/site-visits/{$siteVisit->id}/edit")->assertForbidden();

        $editor = $this->userWithOnly(['site_visits.view', 'site_visits.edit'], 'Editor');
        $this->actingAs($editor)->get("/site-visits/{$siteVisit->id}/edit")->assertOk();
        $this->actingAs($editor)->put("/site-visits/{$siteVisit->id}", [
            'enquiry_id' => $enquiry->id, 'scheduled_at' => now()->addDays(3)->format('Y-m-d H:i:s'), 'assigned_to' => $editor->id,
        ])->assertRedirect();
        $this->actingAs($editor)->post("/site-visits/{$siteVisit->id}/complete")->assertRedirect();
        $this->assertSame('completed', $siteVisit->fresh()->status);
        $this->actingAs($editor)->get("/site-visits/create?enquiry_id={$enquiry->id}")->assertForbidden();
    }

    public function test_site_visits_delete_is_admin_only_by_default(): void
    {
        $this->seedBase();
        $enquiry = $this->enquiry();
        $siteVisit = $this->siteVisit($enquiry);

        $editor = $this->userWithOnly(['site_visits.view', 'site_visits.edit'], 'Editor');
        $this->actingAs($editor)->get('/site-visits')->assertOk()->assertDontSee('Remove');
        $this->actingAs($editor)->delete("/site-visits/{$siteVisit->id}")->assertForbidden();

        $remover = $this->userWithOnly(['site_visits.view', 'site_visits.delete'], 'Remover');
        $this->actingAs($remover)->get('/site-visits')->assertOk()->assertSee('Remove');
        $this->actingAs($remover)->delete("/site-visits/{$siteVisit->id}")->assertRedirect();
        $this->assertNull(SiteVisit::find($siteVisit->id));
    }

    public function test_quotations_view_alone_is_read_only(): void
    {
        $this->seedBase();
        $enquiry = $this->enquiry();
        $quotation = $this->quotation($enquiry);

        $viewer = $this->userWithOnly(['quotations.view']);

        $this->actingAs($viewer)->get('/quotations')->assertOk();
        $this->actingAs($viewer)->get("/quotations/{$quotation->id}")->assertOk();
        $this->actingAs($viewer)->get("/quotations/create?enquiry_id={$enquiry->id}")->assertForbidden();
        $this->actingAs($viewer)->get("/quotations/{$quotation->id}/edit")->assertForbidden();
        $this->actingAs($viewer)->post("/quotations/{$quotation->id}/send")->assertForbidden();
        $this->actingAs($viewer)->post("/quotations/{$quotation->id}/approve")->assertForbidden();
        $this->actingAs($viewer)->post("/quotations/{$quotation->id}/reject", ['rejected_reason' => 'x'])->assertForbidden();
        $this->actingAs($viewer)->post("/quotations/{$quotation->id}/revise")->assertForbidden();
        $this->actingAs($viewer)->delete("/quotations/{$quotation->id}")->assertForbidden();
    }

    public function test_quotations_send_and_approve_are_independent_of_edit(): void
    {
        $this->seedBase();
        $enquiry = $this->enquiry();
        $quotation = $this->quotation($enquiry);

        $sender = $this->userWithOnly(['quotations.view', 'quotations.send'], 'Sender');
        $this->actingAs($sender)->post("/quotations/{$quotation->id}/approve")->assertForbidden();
        $this->actingAs($sender)->get("/quotations/{$quotation->id}/edit")->assertForbidden();

        $approver = $this->userWithOnly(['quotations.view', 'quotations.approve'], 'Approver');
        $this->actingAs($approver)->post("/quotations/{$quotation->id}/approve")->assertRedirect();
        $this->assertSame('approved', $quotation->fresh()->status);
    }

    public function test_quotations_delete_is_admin_only_by_default(): void
    {
        $this->seedBase();
        $enquiry = $this->enquiry();
        $quotation = $this->quotation($enquiry);

        $editor = $this->userWithOnly(['quotations.view', 'quotations.edit'], 'Editor');
        $this->actingAs($editor)->get('/quotations')->assertOk()->assertDontSee('Permanently remove this quotation');
        $this->actingAs($editor)->delete("/quotations/{$quotation->id}")->assertForbidden();

        $remover = $this->userWithOnly(['quotations.view', 'quotations.delete'], 'Remover');
        $this->actingAs($remover)->delete("/quotations/{$quotation->id}")->assertRedirect();
        $this->assertSoftDeleted('quotations', ['id' => $quotation->id]);
    }
}
