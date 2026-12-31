<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use App\Models\VendorQuotation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class VendorQuotationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(\Database\Seeders\DepartmentSeeder::class);
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $this->admin = $this->user(['Admin']);
    }

    private function user(array $roles = [], array $permissions = []): User
    {
        $user = User::create(['name' => 'U '.uniqid(), 'email' => uniqid().'@example.com', 'password' => bcrypt('x'), 'department_id' => Department::first()->id, 'is_active' => true]);
        $user->syncRoles($roles);
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'category' => 'material', 'vendor_name' => 'Sri Balaji Traders', 'contact_person' => 'Ravi', 'phone' => '9876543210',
            'city' => 'Chennai', 'location' => 'Guindy', 'trade' => 'Cement', 'item_name' => 'OPC 53 Cement', 'brand' => 'UltraTech',
            'rate' => 410, 'rate_unit' => 'per_bag', 'quantity' => 100, 'gst_percent' => 28,
            'quotation_date' => '2026-12-20', 'valid_until' => '2027-01-20', 'source' => 'builder_expo', 'source_detail' => 'Chennai Expo',
            'status' => 'received',
        ];
    }

    public function test_all_three_categories_are_saved_with_totals_documents_and_details(): void
    {
        $this->actingAs($this->admin)->post('/vendor-quotations', $this->payload() + [
            'documents' => [UploadedFile::fake()->create('quote.pdf', 50, 'application/pdf'), UploadedFile::fake()->create('rates.xlsx', 20)],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $material = VendorQuotation::firstOrFail();
        $this->assertStringStartsWith('VQ-', $material->quotation_no);
        $this->assertEquals(41000, $material->subtotal);
        $this->assertEquals(11480, $material->gst_amount);
        $this->assertEquals(52480, $material->total_amount);
        $this->assertCount(2, $material->getMedia('documents'));

        $this->actingAs($this->admin)->post('/vendor-quotations', $this->payload([
            'category' => 'labour', 'vendor_name' => 'Murugan Mason Team', 'trade' => 'Mason Team', 'item_name' => 'Brickwork', 'brand' => null,
            'team_size' => 6, 'rate' => 55, 'rate_unit' => 'per_sqft', 'quantity' => null, 'gst_percent' => null, 'source' => 'reference',
        ]))->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/vendor-quotations', $this->payload([
            'category' => 'service', 'vendor_name' => 'Fast Movers', 'trade' => 'Transport', 'item_name' => 'Tipper lorry', 'rate' => 3500,
            'rate_unit' => 'per_trip', 'quantity' => null, 'gst_percent' => 18, 'source' => 'direct_contact',
        ]))->assertSessionHasNoErrors();

        $labour = VendorQuotation::where('category', 'labour')->firstOrFail();
        $this->assertSame(6, $labour->team_size);
        $this->assertEquals(55, $labour->total_amount, 'No quantity, no GST: total is the rate.');

        $this->actingAs($this->admin)->get('/vendor-quotations')->assertOk()
            ->assertSee('Sri Balaji Traders')->assertSee('Murugan Mason Team')->assertSee('Fast Movers');
        $this->actingAs($this->admin)->get('/vendor-quotations?category=labour')->assertOk()
            ->assertSee('Murugan Mason Team')->assertDontSee('Fast Movers');
        $this->actingAs($this->admin)->get("/vendor-quotations/{$material->id}")->assertOk()->assertSee('quote.pdf')->assertSee('Chennai Expo');

        // Validation: validity before quotation date, bad document type.
        $this->actingAs($this->admin)->post('/vendor-quotations', $this->payload(['valid_until' => '2026-12-01']))->assertSessionHasErrors('valid_until');
        $this->actingAs($this->admin)->post('/vendor-quotations', $this->payload() + ['documents' => [UploadedFile::fake()->create('x.exe', 5)]])->assertSessionHasErrors('documents.0');
    }

    public function test_comparison_ranks_by_rate_including_gst(): void
    {
        $this->actingAs($this->admin)->post('/vendor-quotations', $this->payload(['vendor_name' => 'Dearer Cement Co', 'rate' => 430, 'gst_percent' => 28]));
        $this->actingAs($this->admin)->post('/vendor-quotations', $this->payload(['vendor_name' => 'Cheaper Cement Co', 'rate' => 400, 'gst_percent' => 28]));
        $this->actingAs($this->admin)->post('/vendor-quotations', $this->payload(['vendor_name' => 'Mid Cement Co', 'rate' => 415, 'gst_percent' => 28]));

        $page = $this->actingAs($this->admin)->get('/vendor-quotations/compare?category=material&q=Cement')->assertOk();
        $page->assertSeeInOrder(['Cheaper Cement Co', 'Mid Cement Co', 'Dearer Cement Co'])->assertSee('Lowest ₹512.00');

        $ids = VendorQuotation::whereIn('vendor_name', ['Dearer Cement Co', 'Cheaper Cement Co'])->pluck('id')->all();
        $this->actingAs($this->admin)->get('/vendor-quotations/compare?'.http_build_query(['ids' => $ids]))->assertOk()
            ->assertSee('data-side-by-side', false)->assertSee('Lowest rate')->assertSeeInOrder(['Cheaper Cement Co', 'Dearer Cement Co']);
    }

    public function test_category_and_action_permissions(): void
    {
        $this->actingAs($this->admin)->post('/vendor-quotations', $this->payload());
        $this->actingAs($this->admin)->post('/vendor-quotations', $this->payload(['category' => 'labour', 'vendor_name' => 'Labour Guys', 'rate_unit' => 'per_day']));
        $material = VendorQuotation::where('category', 'material')->firstOrFail();
        $labour = VendorQuotation::where('category', 'labour')->firstOrFail();

        // Labour-only viewer.
        $viewer = $this->user([], ['vendor_quotations.view', 'vendor_quotations.labour']);
        $this->actingAs($viewer)->get('/vendor-quotations')->assertOk()->assertSee('Labour Guys')->assertDontSee('Sri Balaji Traders');
        $this->actingAs($viewer)->get("/vendor-quotations/{$material->id}")->assertForbidden();
        $this->actingAs($viewer)->get("/vendor-quotations/{$labour->id}")->assertOk()->assertDontSee(route('vendor-quotations.edit', $labour), false);
        $this->actingAs($viewer)->post('/vendor-quotations', $this->payload(['category' => 'labour']))->assertForbidden();

        // Creator for labour can't file a material quotation.
        $creator = $this->user([], ['vendor_quotations.view', 'vendor_quotations.create', 'vendor_quotations.labour']);
        $this->actingAs($creator)->post('/vendor-quotations', $this->payload(['category' => 'material']))->assertSessionHasErrors('category');
        $this->actingAs($creator)->post('/vendor-quotations', $this->payload(['category' => 'labour', 'rate_unit' => 'per_day']))->assertSessionHasNoErrors();
        $this->actingAs($creator)->delete("/vendor-quotations/{$labour->id}")->assertForbidden();

        // No access at all -> no menu.
        $nobody = $this->user(['Sales']);
        $this->actingAs($nobody)->get('/vendor-quotations')->assertForbidden();
        $this->actingAs($nobody)->get('/dashboard')->assertOk()->assertDontSee('Supplier &amp; Contractor Quotations', false);
        $this->actingAs($this->admin)->get('/dashboard')->assertOk()->assertSee('Supplier &amp; Contractor Quotations', false);
        $this->assertTrue(Role::findByName('Admin')->hasPermissionTo('vendor_quotations.service'));
    }
}
