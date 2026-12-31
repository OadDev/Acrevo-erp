<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use App\Models\VendorQuotation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UploadProgressTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(\Database\Seeders\DepartmentSeeder::class);
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $this->admin = User::create(['name' => 'Admin', 'email' => 'a@example.com', 'password' => bcrypt('x'), 'department_id' => Department::first()->id, 'is_active' => true]);
        $this->admin->syncRoles(['Admin']);
    }

    private function quotation(array $overrides = []): array
    {
        return $overrides + ['category' => 'material', 'vendor_name' => 'Supplier', 'item_name' => 'Cement', 'rate' => 400, 'rate_unit' => 'per_bag', 'status' => 'received'];
    }

    public function test_background_upload_gets_the_redirect_as_json_and_the_flash_message_survives(): void
    {
        $response = $this->actingAs($this->admin)
            ->withHeaders(['X-Upload-Progress' => '1', 'Accept' => 'text/html'])
            ->post('/vendor-quotations', $this->quotation(['documents' => [UploadedFile::fake()->create('quote.pdf', 200, 'application/pdf')]]));

        $quotation = VendorQuotation::firstOrFail();
        $response->assertOk()->assertExactJson(['redirect' => route('vendor-quotations.show', $quotation), 'error' => null]);
        $this->assertCount(1, $quotation->getMedia('documents'));

        // The browser then opens that page and still sees the success message.
        $this->actingAs($this->admin)->get(route('vendor-quotations.show', $quotation))->assertOk()->assertSee('quote.pdf')->assertSessionMissing('errors');
    }

    public function test_validation_failure_is_reported_as_an_error_not_completed(): void
    {
        $this->actingAs($this->admin)->from('/vendor-quotations/create')
            ->withHeaders(['X-Upload-Progress' => '1', 'Accept' => 'text/html'])
            ->post('/vendor-quotations', $this->quotation(['documents' => [UploadedFile::fake()->create('virus.exe', 10)]]))
            ->assertOk()
            ->assertJsonPath('redirect', url('/vendor-quotations/create'))
            ->assertJson(fn ($json) => $json->whereType('error', 'string')->etc());
        $this->assertSame(0, VendorQuotation::count());
    }

    public function test_normal_form_submits_are_unchanged(): void
    {
        $this->actingAs($this->admin)->post('/vendor-quotations', $this->quotation())->assertRedirect();
    }
}
