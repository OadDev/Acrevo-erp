<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\Enquiry;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class LedgerFilesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private WorkOrder $workOrder;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(\Database\Seeders\DepartmentSeeder::class);
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $this->admin = $this->user(['Admin']);
        $client = Client::create(['name' => 'C', 'email' => uniqid().'@example.com', 'phone' => '1', 'is_active' => true, 'created_by' => $this->admin->id]);
        $enquiry = Enquiry::create(['client_id' => $client->id, 'service_type' => 'S', 'contact_name' => 'C', 'contact_phone' => '1', 'status' => 'new', 'source' => 'website', 'created_by' => $this->admin->id]);
        $this->workOrder = WorkOrder::create(['client_id' => $client->id, 'enquiry_id' => $enquiry->id, 'title' => 'WO', 'priority' => 'medium', 'type' => 'new', 'status' => 'in_progress', 'created_by' => $this->admin->id]);
    }

    private function user(array $roles = [], array $permissions = []): User
    {
        $user = User::create(['name' => 'U '.uniqid(), 'email' => uniqid().'@example.com', 'password' => bcrypt('x'), 'department_id' => Department::first()->id, 'is_active' => true]);
        $user->syncRoles($roles);
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function url(string $type, string $suffix = ''): string
    {
        return "/work-orders/{$this->workOrder->id}/ledger-files/{$type}{$suffix}";
    }

    public function test_admin_attaches_views_replaces_and_removes_files_in_both_ledgers(): void
    {
        $this->actingAs($this->admin)->post($this->url('site'), [
            'files' => [UploadedFile::fake()->create('site-2025.xlsx', 20), UploadedFile::fake()->create('site-2025.csv', 5, 'text/csv')],
            'note' => 'From Google Sheets',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post($this->url('company'), ['files' => [UploadedFile::fake()->create('company-book.pdf', 30, 'application/pdf')]])
            ->assertSessionHasNoErrors();

        $site = $this->workOrder->fresh()->getMedia(WorkOrder::SITE_LEDGER_FILES);
        $company = $this->workOrder->fresh()->getMedia(WorkOrder::COMPANY_LEDGER_FILES);
        $this->assertCount(2, $site);
        $this->assertCount(1, $company);
        $this->assertSame('From Google Sheets', $site->first()->getCustomProperty('note'));

        $this->actingAs($this->admin)->get("/work-orders/{$this->workOrder->id}")->assertOk()
            ->assertSee('Site Ledger Files (2)')->assertSee('Company Ledger Files (1)')->assertSee('site-2025.xlsx')->assertSee('company-book.pdf');

        $this->actingAs($this->admin)->get($this->url('site', '/'.$site->first()->id))->assertOk()->assertDownload($site->first()->file_name);

        // A file can only be reached through the ledger it belongs to.
        $this->actingAs($this->admin)->get($this->url('site', '/'.$company->first()->id))->assertNotFound();

        $this->actingAs($this->admin)->post($this->url('company', '/'.$company->first()->id.'/replace'), ['file' => UploadedFile::fake()->create('company-book-v2.pdf', 30, 'application/pdf')])
            ->assertSessionHasNoErrors();
        $after = $this->workOrder->fresh()->getMedia(WorkOrder::COMPANY_LEDGER_FILES);
        $this->assertSame(['company-book-v2.pdf'], $after->pluck('file_name')->all());
        $this->assertSame('company-book.pdf', $after->first()->getCustomProperty('replaced'));

        $this->actingAs($this->admin)->delete($this->url('site', '/'.$site->first()->id))->assertRedirect();
        $this->assertCount(1, $this->workOrder->fresh()->getMedia(WorkOrder::SITE_LEDGER_FILES));

        $this->actingAs($this->admin)->post($this->url('site'), ['files' => [UploadedFile::fake()->create('virus.exe', 5)]])->assertSessionHasErrors('files.0');
    }

    public function test_permissions_are_separate_per_ledger_and_action(): void
    {
        $this->actingAs($this->admin)->post($this->url('site'), ['files' => [UploadedFile::fake()->create('a.xlsx', 5)]]);
        $this->actingAs($this->admin)->post($this->url('company'), ['files' => [UploadedFile::fake()->create('b.xlsx', 5)]]);
        $siteFile = $this->workOrder->fresh()->getFirstMedia(WorkOrder::SITE_LEDGER_FILES);
        $companyFile = $this->workOrder->fresh()->getFirstMedia(WorkOrder::COMPANY_LEDGER_FILES);

        // View only on the Site Ledger.
        $viewer = $this->user([], ['work_orders.view', 'wo_ledger.view']);
        $this->actingAs($viewer)->get($this->url('site', '/'.$siteFile->id))->assertOk();
        $this->actingAs($viewer)->get($this->url('company', '/'.$companyFile->id))->assertForbidden();
        $this->actingAs($viewer)->post($this->url('site'), ['files' => [UploadedFile::fake()->create('c.xlsx', 5)]])->assertForbidden();
        $this->actingAs($viewer)->delete($this->url('site', '/'.$siteFile->id))->assertForbidden();

        // Upload without remove: can attach, can't remove or replace.
        $uploader = $this->user([], ['work_orders.view', 'company_ledger.view', 'company_ledger.files_upload']);
        $this->actingAs($uploader)->post($this->url('company'), ['files' => [UploadedFile::fake()->create('d.csv', 5, 'text/csv')]])->assertSessionHasNoErrors();
        $this->actingAs($uploader)->delete($this->url('company', '/'.$companyFile->id))->assertForbidden();
        $this->actingAs($uploader)->post($this->url('company', '/'.$companyFile->id.'/replace'), ['file' => UploadedFile::fake()->create('e.csv', 5, 'text/csv')])->assertForbidden();
        $this->actingAs($uploader)->post($this->url('site'), ['files' => [UploadedFile::fake()->create('f.csv', 5, 'text/csv')]])->assertForbidden();

        // Seeded defaults: Finance gets the company ledger file permissions.
        $this->assertTrue(Role::findByName('Finance')->hasPermissionTo('company_ledger.files_upload'));
    }

    public function test_full_wo_zip_includes_both_ledgers_files_in_original_format(): void
    {
        $this->actingAs($this->admin)->post($this->url('site'), ['files' => [UploadedFile::fake()->create('old-site-ledger.xlsx', 5)]]);
        $this->actingAs($this->admin)->post($this->url('company'), ['files' => [UploadedFile::fake()->create('old-company-ledger.csv', 5, 'text/csv')]]);

        $path = $this->actingAs($this->admin)->get("/work-orders/{$this->workOrder->id}/zip")->assertOk()->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }

        $this->assertNotEmpty(preg_grep('#Site Ledger Files/old-site-ledger\.xlsx$#', $names), implode("\n", $names));
        $this->assertNotEmpty(preg_grep('#Company Ledger Files/old-company-ledger\.csv$#', $names));
    }
}
