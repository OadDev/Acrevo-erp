<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\Enquiry;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\PdfDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Bold Tamil text used to render as boxes (missing glyphs) across every
 * PDF export - mPDF's own auto-font-switching maps Tamil to a bundled
 * "freeserif" font whose Bold variant has almost no Tamil coverage.
 * PdfDocument now points that same "freeserif" mapping at Noto Sans
 * Tamil instead, so every PDF built through it (Tickets, Work Orders,
 * Quotations, Reports) gets proper Tamil glyphs in both weights without
 * each view needing to opt in.
 */
class TamilPdfFontTest extends TestCase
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

    private function workOrder(User $admin): WorkOrder
    {
        $client = Client::create(['name' => 'C', 'email' => 'c+'.uniqid().'@example.com', 'phone' => '1', 'is_active' => true, 'created_by' => $admin->id]);
        $enquiry = Enquiry::create(['client_id' => $client->id, 'service_type' => 'S', 'contact_name' => 'C', 'contact_phone' => '1', 'status' => 'new', 'source' => 'website', 'created_by' => $admin->id]);

        return WorkOrder::create([
            'client_id' => $client->id, 'title' => 'WO', 'priority' => 'medium',
            'enquiry_id' => $enquiry->id, 'type' => 'new', 'status' => 'in_progress', 'created_by' => $admin->id,
        ]);
    }

    public function test_a_ticket_pdf_with_bold_tamil_text_embeds_noto_sans_tamil_in_both_weights(): void
    {
        $admin = $this->admin();
        $workOrder = $this->workOrder($admin);

        $ticket = Ticket::create([
            'work_order_id' => $workOrder->id, 'type' => 'quality', 'priority' => 'high', 'title' => 'சுவரில் விரிசல்',
            'description' => '<p>Normal Tamil: தமிழ் வணக்கம் - ஓர் சோதனை ஆவணம்.</p>'
                .'<p><strong>Bold Tamil: முக்கியம் - ஃ ஸ்ரீ க்ஷ</strong></p>',
            'raised_by_type' => 'internal', 'raised_by' => $admin->id, 'status' => 'open',
        ]);

        $response = $this->actingAs($admin)->get(route('tickets.pdf', $ticket));
        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));

        $pdfBytes = $response->getContent();
        $this->assertStringContainsString('NotoSansTamil-Regular', $pdfBytes);
        $this->assertStringContainsString('NotoSansTamil-Bold', $pdfBytes);
    }

    public function test_bold_and_regular_tamil_render_without_throwing_across_sample_text(): void
    {
        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>'
            .'<p>பெயர்: குமார்</p><p>வணக்கம்</p>'
            .'<p><strong>முக்கியம்: இன்று வேலை முடிந்தது</strong></p>'
            .'<p><b>தமிழ்நாடு சென்னை - ஃ ஸ்ரீ க்ஷ</b></p>'
            .'</body></html>';

        $pdfBytes = (new PdfDocument($html))->output();

        $this->assertStringContainsString('NotoSansTamil-Regular', $pdfBytes);
        $this->assertStringContainsString('NotoSansTamil-Bold', $pdfBytes);
    }
}
