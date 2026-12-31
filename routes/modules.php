<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\LoginActivityController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\LoginPageSettingController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\TaskScheduleController;
use App\Http\Controllers\Admin\CompanyController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\ItemController;
use App\Http\Controllers\Admin\LedgerCategoryController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\WfhUserController;
use App\Http\Controllers\AssetChangeRequestController;
use App\Http\Controllers\AssetController;
use App\Http\Controllers\AssetMovementController;
use App\Http\Controllers\AssetRepairController;
use App\Http\Controllers\AssetVerificationController;
use App\Http\Controllers\EquipmentRequestController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\MyAttendanceController;
use App\Http\Controllers\CandidateController;
use App\Http\Controllers\ChatClearController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\SubcontractorController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\CompanyRecordController;
use App\Http\Controllers\DeliveryChallanController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EnquiryController;
use App\Http\Controllers\EnquiryFollowUpController;
use App\Http\Controllers\ExecutiveTeamController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\InternalApprovalRequestController;
use App\Http\Controllers\LeaveRequestController;
use App\Http\Controllers\PaymentApprovalRequestController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\MyPayrollController;
use App\Http\Controllers\MyWorkOrderController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\ProformaInvoiceController;
use App\Http\Controllers\Portal\PortalApprovalRequestController;
use App\Http\Controllers\Portal\PortalInvoiceController;
use App\Http\Controllers\Portal\PortalQuotationController;
use App\Http\Controllers\Portal\PortalTicketController;
use App\Http\Controllers\Portal\PortalWorkOrderController;
use App\Http\Controllers\Portal\PortalWorkOrderDiscussionController;
use App\Http\Controllers\QcInspectionController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\QuotationMediaController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SiteDocumentController;
use App\Http\Controllers\SiteVisitController;
use App\Http\Controllers\SiteWorkScheduleController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TaxInvoiceController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\WorkOrder\ApprovalRequestController;
use App\Http\Controllers\WorkOrder\CompanyLedgerController;
use App\Http\Controllers\WorkOrder\DailyChecklistController;
use App\Http\Controllers\WorkOrder\DailyChecklistItemController;
use App\Http\Controllers\WorkOrder\DailyProgressController;
use App\Http\Controllers\WorkOrder\LabourEntryController;
use App\Http\Controllers\WorkOrder\LedgerController;
use App\Http\Controllers\WorkOrder\MaterialEntryController;
use App\Http\Controllers\WorkOrder\MaterialUsageEntryController;
use App\Http\Controllers\WorkOrder\MeasurementBookController;
use App\Http\Controllers\WorkOrder\MeasurementBookItemController;
use App\Http\Controllers\WorkOrder\WorkOrderAttendanceController;
use App\Http\Controllers\WorkOrder\WorkOrderMediaController;
use App\Http\Controllers\WorkOrder\WorkOrderPdfController;
use App\Http\Controllers\WorkOrder\WorkOrderZipController;
use App\Http\Controllers\WorkOrder\WorkOrderSummaryController;
use App\Http\Controllers\WorkOrderController;
use App\Http\Controllers\WorkOrderEquipmentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Sales & Marketing
|--------------------------------------------------------------------------
*/
// A single enquiries.view gate used to cover the whole resource, which
// also let anyone with just that permission create, edit, and delete any
// enquiry (and, via the clients.* routes below, browse/create Clients
// too). Each action now needs its own permission, including a delete
// permission independent of Admin-only hardcoding. The literal /create
// and /{enquiry}/edit paths must be registered before the /{enquiry}
// wildcard below, or Laravel's route matching binds them to the model
// parameter first (see the /sites/create note further down this file for
// the same pitfall).
Route::middleware('permission:enquiries.view')->group(function () {
    Route::resource('enquiries', EnquiryController::class)->only(['index']);
});
Route::middleware('permission:enquiries.create')->group(function () {
    Route::resource('enquiries', EnquiryController::class)->only(['create', 'store']);
});
Route::middleware('permission:enquiries.edit')->group(function () {
    Route::resource('enquiries', EnquiryController::class)->only(['edit', 'update']);
    Route::post('enquiries/{enquiry}/follow-ups', [EnquiryFollowUpController::class, 'store'])->name('enquiries.follow-ups.store');
});
Route::middleware('permission:enquiries.delete')->group(function () {
    Route::resource('enquiries', EnquiryController::class)->only(['destroy']);
});
Route::middleware('permission:enquiries.view')->group(function () {
    Route::resource('enquiries', EnquiryController::class)->only(['show']);
});

// A single site_visits.view gate used to cover the whole resource, so
// anyone who could merely see Site Visits could also schedule, edit,
// complete, and (incidentally, though it was blocked again by the
// hardcoded Admin-only check below) remove any of them. View is now
// strictly read-only.
Route::middleware('permission:site_visits.view')->group(function () {
    Route::resource('site-visits', SiteVisitController::class)->only(['index']);
});
Route::middleware('permission:site_visits.create')->group(function () {
    Route::resource('site-visits', SiteVisitController::class)->only(['create', 'store']);
});
Route::middleware('permission:site_visits.edit')->group(function () {
    Route::resource('site-visits', SiteVisitController::class)->only(['edit', 'update']);
    Route::post('site-visits/{siteVisit}/complete', [SiteVisitController::class, 'complete'])->name('site-visits.complete');
});
Route::middleware('permission:site_visits.delete')->group(function () {
    Route::resource('site-visits', SiteVisitController::class)->only(['destroy']);
});

// Same fix as Site Visits above - quotations.view used to cover the whole
// resource plus send/approve/reject/revise/media, so anyone who could see
// a quotation could also send it to the client, approve/reject it, or
// revise it. Each action now needs its own permission; View is strictly
// read-only. The literal /create path must be registered before the
// /{quotation} wildcard, so quotations.view's own 'show'/'pdf' routes are
// registered last (same pitfall as Enquiries/Clients above).
Route::middleware('permission:quotations.view')->group(function () {
    Route::resource('quotations', QuotationController::class)->only(['index']);
});
Route::middleware('permission:quotations.create')->group(function () {
    Route::resource('quotations', QuotationController::class)->only(['create', 'store']);
});
Route::middleware('permission:quotations.edit')->group(function () {
    Route::resource('quotations', QuotationController::class)->only(['edit', 'update']);
    Route::post('quotations/{quotation}/revise', [QuotationController::class, 'revise'])->name('quotations.revise');
    Route::post('quotations/{quotation}/media', [QuotationMediaController::class, 'store'])->name('quotations.media.store');
});
Route::middleware('permission:quotations.send')->group(function () {
    Route::post('quotations/{quotation}/send', [QuotationController::class, 'send'])->name('quotations.send');
});
Route::middleware('permission:quotations.approve')->group(function () {
    Route::post('quotations/{quotation}/approve', [QuotationController::class, 'approve'])->name('quotations.approve');
    Route::post('quotations/{quotation}/reject', [QuotationController::class, 'reject'])->name('quotations.reject');
});
Route::middleware('permission:quotations.delete')->group(function () {
    Route::resource('quotations', QuotationController::class)->only(['destroy']);
    Route::delete('quotations/{quotation}/media/{media}', [QuotationMediaController::class, 'destroy'])->name('quotations.media.destroy');
});
Route::middleware('permission:quotations.view')->group(function () {
    Route::resource('quotations', QuotationController::class)->only(['show']);
    Route::get('quotations/{quotation}/pdf', [QuotationController::class, 'pdf'])->name('quotations.pdf');
});

/*
|--------------------------------------------------------------------------
| Proforma Invoice / Tax Invoice / Delivery Challan
|--------------------------------------------------------------------------
*/
// The literal /create path must be registered before the /{model}
// wildcard below, or Laravel's route matching binds "create" to the
// model parameter first (see the /sites/create note earlier in this
// file for the same pitfall).
Route::middleware('permission:proforma_invoices.view')->group(function () {
    Route::get('proforma-invoices', [ProformaInvoiceController::class, 'index'])->name('proforma-invoices.index');
});
Route::middleware('permission:proforma_invoices.create')->group(function () {
    Route::get('proforma-invoices/create', [ProformaInvoiceController::class, 'create'])->name('proforma-invoices.create');
    Route::post('proforma-invoices', [ProformaInvoiceController::class, 'store'])->name('proforma-invoices.store');
});
Route::middleware('permission:proforma_invoices.edit')->group(function () {
    Route::get('proforma-invoices/{proformaInvoice}/edit', [ProformaInvoiceController::class, 'edit'])->name('proforma-invoices.edit');
    Route::put('proforma-invoices/{proformaInvoice}', [ProformaInvoiceController::class, 'update'])->name('proforma-invoices.update');
});
Route::middleware('permission:proforma_invoices.convert')->group(function () {
    Route::post('proforma-invoices/{proformaInvoice}/convert', [ProformaInvoiceController::class, 'convert'])->name('proforma-invoices.convert');
});
Route::middleware('permission:proforma_invoices.delete')->group(function () {
    Route::delete('proforma-invoices/{proformaInvoice}', [ProformaInvoiceController::class, 'destroy'])->name('proforma-invoices.destroy');
});
Route::middleware('permission:proforma_invoices.view')->group(function () {
    Route::get('proforma-invoices/{proformaInvoice}', [ProformaInvoiceController::class, 'show'])->name('proforma-invoices.show');
    Route::get('proforma-invoices/{proformaInvoice}/pdf', [ProformaInvoiceController::class, 'pdf'])->name('proforma-invoices.pdf');
});

Route::middleware('permission:tax_invoices.view')->group(function () {
    Route::get('tax-invoices', [TaxInvoiceController::class, 'index'])->name('tax-invoices.index');
});
Route::middleware('permission:tax_invoices.create')->group(function () {
    Route::get('tax-invoices/create', [TaxInvoiceController::class, 'create'])->name('tax-invoices.create');
    Route::post('tax-invoices', [TaxInvoiceController::class, 'store'])->name('tax-invoices.store');
});
Route::middleware('permission:tax_invoices.edit')->group(function () {
    Route::get('tax-invoices/{taxInvoice}/edit', [TaxInvoiceController::class, 'edit'])->name('tax-invoices.edit');
    Route::put('tax-invoices/{taxInvoice}', [TaxInvoiceController::class, 'update'])->name('tax-invoices.update');
});
Route::middleware('permission:tax_invoices.delete')->group(function () {
    Route::delete('tax-invoices/{taxInvoice}', [TaxInvoiceController::class, 'destroy'])->name('tax-invoices.destroy');
});
Route::middleware('permission:tax_invoices.view')->group(function () {
    Route::get('tax-invoices/{taxInvoice}', [TaxInvoiceController::class, 'show'])->name('tax-invoices.show');
    Route::get('tax-invoices/{taxInvoice}/pdf', [TaxInvoiceController::class, 'pdf'])->name('tax-invoices.pdf');
});

Route::middleware('permission:delivery_challans.view')->group(function () {
    Route::get('delivery-challans', [DeliveryChallanController::class, 'index'])->name('delivery-challans.index');
});
Route::middleware('permission:delivery_challans.create')->group(function () {
    Route::get('delivery-challans/create', [DeliveryChallanController::class, 'create'])->name('delivery-challans.create');
    Route::post('delivery-challans', [DeliveryChallanController::class, 'store'])->name('delivery-challans.store');
});
Route::middleware('permission:delivery_challans.edit')->group(function () {
    Route::get('delivery-challans/{deliveryChallan}/edit', [DeliveryChallanController::class, 'edit'])->name('delivery-challans.edit');
    Route::put('delivery-challans/{deliveryChallan}', [DeliveryChallanController::class, 'update'])->name('delivery-challans.update');
});
Route::middleware('permission:delivery_challans.delete')->group(function () {
    Route::delete('delivery-challans/{deliveryChallan}', [DeliveryChallanController::class, 'destroy'])->name('delivery-challans.destroy');
});
Route::middleware('permission:delivery_challans.view')->group(function () {
    Route::get('delivery-challans/{deliveryChallan}', [DeliveryChallanController::class, 'show'])->name('delivery-challans.show');
    Route::get('delivery-challans/{deliveryChallan}/pdf', [DeliveryChallanController::class, 'pdf'])->name('delivery-challans.pdf');
});

// Clients used to ride on enquiries.view too - anyone with just the
// Enquiry permission got the full Clients menu and New Client button for
// free. Clients.view/create are their own permissions now, granted by
// migration to whoever already has enquiries.view so net access today
// doesn't change, but independently revocable from here on. As with
// Enquiries above, the literal /create path must be registered before
// the /{client} wildcard, so clients.view's own 'show' route is
// registered last, after clients.create's.
Route::middleware('permission:clients.view')->group(function () {
    Route::resource('clients', ClientController::class)->only(['index']);
});
Route::middleware('permission:clients.create')->group(function () {
    Route::resource('clients', ClientController::class)->only(['create', 'store']);
});
// Edit/remove and portal access/permissions are split out from the plain
// clients.view/create gates above - clients.manage is Admin-only.
Route::middleware('permission:clients.manage')->group(function () {
    Route::resource('clients', ClientController::class)->only(['edit', 'update', 'destroy']);
    Route::post('clients/{client}/portal-access', [ClientController::class, 'generatePortalAccess'])->name('clients.portal-access');
    Route::put('clients/{client}/portal-permissions', [ClientController::class, 'updatePortalPermissions'])->name('clients.portal-permissions');
});
Route::middleware('permission:clients.view')->group(function () {
    Route::resource('clients', ClientController::class)->only(['show']);
});

// The literal /sites/create path must be registered before the /sites/{site}
// wildcard below, or Laravel's route matching binds "create" to {site} first.
Route::middleware('permission:work_orders.edit')->group(function () {
    Route::resource('sites', SiteController::class)->only(['create', 'store', 'update', 'destroy']);
    Route::post('sites/{site}/complete', [SiteController::class, 'complete'])->name('sites.complete');
    Route::get('sites/{site}/removal', [\App\Http\Controllers\SiteRemovalController::class, 'show'])->name('sites.removal.show');
    Route::delete('sites/{site}/removal', [\App\Http\Controllers\SiteRemovalController::class, 'destroy'])->name('sites.removal.destroy');
    Route::post('sites/{site}/documents', [SiteDocumentController::class, 'store'])->name('sites.documents.store');
    Route::delete('sites/{site}/documents/{media}', [SiteDocumentController::class, 'destroy'])->name('sites.documents.destroy');
});

Route::middleware('permission:work_orders.view')->group(function () {
    Route::resource('sites', SiteController::class)->only(['index', 'show']);
    Route::get('sites/{site}/pdf', [SiteController::class, 'pdf'])->name('sites.pdf');
    Route::get('sites/{site}/zip', [SiteController::class, 'zip'])->name('sites.zip');
});

/*
|--------------------------------------------------------------------------
| Site Work Schedule Planner
|--------------------------------------------------------------------------
| Site-level access (who can see which site's schedule at all) is enforced
| inside SiteWorkScheduleController via accessibleSiteIds(), not here - the
| permission middleware below only gates whether the feature is reachable
| at all for this role, same split used throughout Equipment & Assets.
*/
Route::middleware('permission:work_schedules.view_overall')->group(function () {
    Route::get('work-schedules', [SiteWorkScheduleController::class, 'overall'])->name('work-schedules.overall');
    Route::get('work-schedules/pdf', [SiteWorkScheduleController::class, 'overallPdf'])->name('work-schedules.overall.pdf');
});
Route::middleware('permission:work_schedules.view_site')->group(function () {
    Route::get('sites/{site}/work-schedule', [SiteWorkScheduleController::class, 'show'])->name('sites.work-schedule.show');
    Route::get('sites/{site}/work-schedule/pdf', [SiteWorkScheduleController::class, 'pdf'])->name('sites.work-schedule.pdf');
});
// work_schedules.manage used to gate adding, editing/reordering, and
// removing a work all at once - split into Create/Edit/Remove so Admin can
// grant e.g. a Project Manager the ability to correct dates without also
// handing them the ability to delete a work item.
Route::middleware('permission:work_schedules.create')->group(function () {
    Route::post('sites/{site}/work-schedule', [SiteWorkScheduleController::class, 'store'])->name('sites.work-schedule.store');
});
Route::middleware('permission:work_schedules.edit')->group(function () {
    Route::put('sites/{site}/work-schedule/{workSchedule}', [SiteWorkScheduleController::class, 'update'])->name('sites.work-schedule.update');
    Route::patch('sites/{site}/work-schedule/{workSchedule}/move', [SiteWorkScheduleController::class, 'move'])->name('sites.work-schedule.move');
});
Route::middleware('permission:work_schedules.remove')->group(function () {
    Route::delete('sites/{site}/work-schedule/{workSchedule}', [SiteWorkScheduleController::class, 'destroy'])->name('sites.work-schedule.destroy');
});

Route::middleware('permission:work_orders.view')->group(function () {
    Route::get('work-orders/completed', [WorkOrderController::class, 'completed'])->name('work-orders.completed');
    Route::resource('work-orders', WorkOrderController::class)->except(['destroy', 'show'])->parameters(['work-orders' => 'workOrder']);
    Route::post('work-orders/{workOrder}/cancel', [WorkOrderController::class, 'cancel'])->name('work-orders.cancel');
    Route::post('work-orders/{workOrder}/rework', [WorkOrderController::class, 'createRework'])->name('work-orders.rework');
    Route::post('work-orders/{workOrder}/complete', [WorkOrderController::class, 'complete'])->name('work-orders.complete');
    Route::delete('work-orders/{workOrder}', [WorkOrderController::class, 'destroy'])->name('work-orders.destroy');
});

// Feedback is submitted by the client who owns the work order, so it is
// authorized via WorkOrderPolicy rather than the work_orders.view permission.
Route::middleware('permission:work_orders.view|client_portal.access')->group(function () {
    Route::post('work-orders/{workOrder}/feedback', [WorkOrderController::class, 'storeFeedback'])->name('work-orders.feedback');
});

// Viewing a single work order is authorized by WorkOrderPolicy (covers sales,
// management, the assigned executive team, and the owning client), not by a
// single module permission — so it stays outside the permission-gated group
// above. Registered last so the static segments (create/completed/{id}/edit)
// still win over this catch-all {workOrder} wildcard.
Route::get('work-orders/{workOrder}', [WorkOrderController::class, 'show'])->name('work-orders.show');

// PDF exports share the same WorkOrderPolicy 'view' authorization as the
// show route above, checked inside WorkOrderPdfController itself.
Route::get('work-orders/{workOrder}/pdf', [WorkOrderPdfController::class, 'full'])->name('work-orders.pdf');
Route::get('work-orders/{workOrder}/pdf/{section}', [WorkOrderPdfController::class, 'section'])->name('work-orders.pdf.section');
Route::get('work-orders/{workOrder}/zip', WorkOrderZipController::class)->name('work-orders.zip');
Route::get('work-orders/{workOrder}/zip/{section}', [WorkOrderZipController::class, 'section'])->name('work-orders.zip.section');

// Team/sub-contractor assignment and unassignment is restricted to
// worker_assignment.manage alone (Admin + HR by default) - previously
// work_orders.edit also granted it, which let any role with general WO
// edit rights (e.g. Sales) unassign another user's team, a real
// operational problem reported in production.
Route::middleware('permission:worker_assignment.manage')->group(function () {
    Route::post('work-orders/{workOrder}/assign-team', [WorkOrderController::class, 'assignTeam'])->name('work-orders.assign-team');
    Route::delete('work-orders/{workOrder}/unassign-team/{assignment}', [WorkOrderController::class, 'unassignTeam'])->name('work-orders.unassign-team');
    Route::post('work-orders/{workOrder}/assign-sub-contractor', [WorkOrderController::class, 'assignSubContractor'])->name('work-orders.assign-sub-contractor');
    Route::delete('work-orders/{workOrder}/unassign-sub-contractor/{assignment}', [WorkOrderController::class, 'unassignSubContractor'])->name('work-orders.unassign-sub-contractor');
});

Route::middleware('permission:work_orders.edit')->group(function () {
    Route::patch('work-orders/{workOrder}/site', [WorkOrderController::class, 'updateSite'])->name('work-orders.site.update');
});

Route::middleware('permission:daily_progress.edit|work_orders.edit')->group(function () {
    Route::post('work-orders/{workOrder}/submit-for-qc', [WorkOrderController::class, 'submitForQc'])->name('work-orders.submit-for-qc');
});

/*
|--------------------------------------------------------------------------
| Executive Team execution (shared: sales can view, executive can edit)
|--------------------------------------------------------------------------
*/
Route::prefix('work-orders/{workOrder}')->name('work-orders.')->group(function () {
    // Daily Work with Checklist used to share one blanket
    // daily_checklist.manage permission for everything - it's now four
    // independently grantable permissions, so e.g. marking items done can
    // be granted (via Edit) without also granting Delete.
    Route::middleware('permission:daily_checklist.view')->group(function () {
        Route::get('checklists', [DailyChecklistController::class, 'index'])->name('checklists.index');
    });
    Route::middleware('permission:daily_checklist.create')->group(function () {
        Route::post('checklists', [DailyChecklistController::class, 'store'])->name('checklists.store');
    });
    Route::middleware('permission:daily_checklist.edit')->group(function () {
        Route::put('checklists/{checklist}', [DailyChecklistController::class, 'update'])->name('checklists.update');
        Route::put('checklist-items/{item}', [DailyChecklistItemController::class, 'update'])->name('checklist-items.update');
        Route::post('checklist-items/{item}/done', [DailyChecklistItemController::class, 'markDone'])->name('checklist-items.done');
    });
    Route::middleware('permission:daily_checklist.delete')->group(function () {
        Route::delete('checklists/{checklist}', [DailyChecklistController::class, 'destroy'])->name('checklists.destroy');
        Route::delete('checklist-items/{item}', [DailyChecklistItemController::class, 'destroy'])->name('checklist-items.destroy');
        Route::delete('checklist-items/{item}/proof', [DailyChecklistItemController::class, 'destroyProof'])->name('checklist-items.proof.destroy');
    });
    // Progress & Media used to share daily_progress.manage for the Daily
    // Progress Report plus a separate media.upload for the Media Gallery/
    // Details Upload section of the same tab - the two are now folded
    // into one four-permission set covering the whole tab, since every
    // role that held one always held the other too.
    Route::middleware('permission:daily_progress.view')->group(function () {
        Route::get('progress', [DailyProgressController::class, 'index'])->name('progress.index');
    });
    Route::middleware('permission:daily_progress.create')->group(function () {
        Route::post('progress', [DailyProgressController::class, 'store'])->name('progress.store');
        Route::post('media', [WorkOrderMediaController::class, 'store'])->name('media.store');
    });
    Route::middleware('permission:daily_progress.edit')->group(function () {
        Route::put('progress/{report}', [DailyProgressController::class, 'update'])->name('progress.update');
    });
    Route::middleware('permission:daily_progress.delete')->group(function () {
        Route::delete('progress/{report}', [DailyProgressController::class, 'destroy'])->name('progress.destroy');
        Route::delete('progress/{report}/media/{media}', [DailyProgressController::class, 'destroyMedia'])->name('progress.media.destroy');
        Route::delete('media/{media}', [WorkOrderMediaController::class, 'destroy'])->name('media.destroy');
    });
    // Material Inward / Daily Material Used Entry, Used Man Power (labour),
    // Measurement Book, Site Ledger, and Worker Attendance each used to
    // share one blanket site_records.manage permission for everything -
    // view, create, edit, and delete. They're now four independently
    // grantable permissions per module, so a role or user can be given
    // e.g. Measurement Book data entry without also getting Delete on the
    // Site Ledger.
    Route::middleware('permission:wo_materials.view')->group(function () {
        Route::get('materials', [MaterialEntryController::class, 'index'])->name('materials.index');
        Route::get('materials/pdf', [MaterialEntryController::class, 'pdf'])->name('materials.pdf');
    });
    Route::middleware('permission:wo_materials.create')->group(function () {
        Route::post('materials', [MaterialEntryController::class, 'store'])->name('materials.store');
        Route::post('material-usage', [MaterialUsageEntryController::class, 'store'])->name('material-usage.store');
    });
    Route::middleware('permission:wo_materials.edit')->group(function () {
        Route::put('materials/{material}', [MaterialEntryController::class, 'update'])->name('materials.update');
        Route::put('material-usage/{usage}', [MaterialUsageEntryController::class, 'update'])->name('material-usage.update');
    });
    Route::middleware('permission:wo_materials.delete')->group(function () {
        Route::delete('materials/{material}', [MaterialEntryController::class, 'destroy'])->name('materials.destroy');
        Route::delete('material-usage/{usage}', [MaterialUsageEntryController::class, 'destroy'])->name('material-usage.destroy');
    });

    Route::middleware('permission:wo_manpower.view')->group(function () {
        Route::get('labour', [LabourEntryController::class, 'index'])->name('labour.index');
    });
    Route::middleware('permission:wo_manpower.create')->group(function () {
        Route::post('labour', [LabourEntryController::class, 'store'])->name('labour.store');
    });
    Route::middleware('permission:wo_manpower.edit')->group(function () {
        Route::put('labour/{labour}', [LabourEntryController::class, 'update'])->name('labour.update');
    });
    Route::middleware('permission:wo_manpower.delete')->group(function () {
        Route::delete('labour/{labour}', [LabourEntryController::class, 'destroy'])->name('labour.destroy');
    });

    Route::middleware('permission:wo_measurement_book.view')->group(function () {
        Route::get('measurement-books', [MeasurementBookController::class, 'index'])->name('measurement-books.index');
    });
    Route::middleware('permission:wo_measurement_book.create')->group(function () {
        Route::post('measurement-books', [MeasurementBookController::class, 'store'])->name('measurement-books.store');
        Route::post('measurement-books/{measurementBook}/items', [MeasurementBookItemController::class, 'store'])->name('measurement-books.items.store');
    });
    Route::middleware('permission:wo_measurement_book.edit')->group(function () {
        Route::put('measurement-books/{measurementBook}', [MeasurementBookController::class, 'update'])->name('measurement-books.update');
        Route::put('measurement-books/{measurementBook}/items/{item}', [MeasurementBookItemController::class, 'update'])->name('measurement-books.items.update');
    });
    Route::middleware('permission:wo_measurement_book.delete')->group(function () {
        Route::delete('measurement-books/{measurementBook}', [MeasurementBookController::class, 'destroy'])->name('measurement-books.destroy');
        Route::delete('measurement-books/{measurementBook}/items/{item}', [MeasurementBookItemController::class, 'destroy'])->name('measurement-books.items.destroy');
    });

    Route::middleware('permission:wo_ledger.view')->group(function () {
        Route::get('ledger', [LedgerController::class, 'index'])->name('ledger.index');
        Route::get('ledger/export', [LedgerController::class, 'export'])->name('ledger.export');
        Route::get('ledger/pdf', [LedgerController::class, 'pdf'])->name('ledger.pdf');
    });
    Route::middleware('permission:wo_ledger.create')->group(function () {
        Route::post('ledger', [LedgerController::class, 'store'])->name('ledger.store');
    });
    Route::middleware('permission:wo_ledger.edit')->group(function () {
        Route::put('ledger/{ledger}', [LedgerController::class, 'update'])->name('ledger.update');
    });
    Route::middleware('permission:wo_ledger.delete')->group(function () {
        Route::delete('ledger/{ledger}', [LedgerController::class, 'destroy'])->name('ledger.destroy');
        Route::delete('ledger/{ledger}/bill', [LedgerController::class, 'destroyBill'])->name('ledger.bill.destroy');
    });

    Route::middleware('permission:wo_attendance.view')->group(function () {
        Route::get('attendance/pdf', [WorkOrderAttendanceController::class, 'pdf'])->name('attendance.pdf');
    });
    Route::middleware('permission:wo_attendance.create')->group(function () {
        Route::post('attendance', [WorkOrderAttendanceController::class, 'store'])->name('attendance.store');
    });
    Route::middleware('permission:wo_attendance.edit')->group(function () {
        Route::put('attendance/{attendance}', [WorkOrderAttendanceController::class, 'update'])->name('attendance.update');
    });
    Route::middleware('permission:wo_attendance.delete')->group(function () {
        Route::delete('attendance/{attendance}', [WorkOrderAttendanceController::class, 'destroy'])->name('attendance.destroy');
    });
    // Company Ledger tracks the company's own expenses against a work order
    // and is restricted to Finance and Admin only (enforced in the
    // controller) - it deliberately has no permission:* middleware here,
    // keeping it independent of the wo_* Site Ledger permissions the other
    // WO entry routes use.
    Route::post('company-ledger', [CompanyLedgerController::class, 'store'])->name('company-ledger.store');
    Route::put('company-ledger/{companyLedger}', [CompanyLedgerController::class, 'update'])->name('company-ledger.update');
    Route::delete('company-ledger/{companyLedger}', [CompanyLedgerController::class, 'destroy'])->name('company-ledger.destroy');
    Route::delete('company-ledger/{companyLedger}/bill', [CompanyLedgerController::class, 'destroyBill'])->name('company-ledger.bill.destroy');
    Route::get('company-ledger/export', [CompanyLedgerController::class, 'export'])->name('company-ledger.export');
    Route::get('company-ledger/pdf', [CompanyLedgerController::class, 'pdf'])->name('company-ledger.pdf');
    // Old ledger files (Site / Company Ledger) - permissions checked per
    // ledger type in the controller.
    Route::post('ledger-files/{ledgerType}', [\App\Http\Controllers\WorkOrder\LedgerFileController::class, 'store'])->whereIn('ledgerType', ['site', 'company'])->name('ledger-files.store');
    Route::get('ledger-files/{ledgerType}/{media}', [\App\Http\Controllers\WorkOrder\LedgerFileController::class, 'download'])->whereIn('ledgerType', ['site', 'company'])->name('ledger-files.download');
    Route::post('ledger-files/{ledgerType}/{media}/replace', [\App\Http\Controllers\WorkOrder\LedgerFileController::class, 'replace'])->whereIn('ledgerType', ['site', 'company'])->name('ledger-files.replace');
    Route::delete('ledger-files/{ledgerType}/{media}', [\App\Http\Controllers\WorkOrder\LedgerFileController::class, 'destroy'])->whereIn('ledgerType', ['site', 'company'])->name('ledger-files.destroy');
    // Monthly Summary is entered by the office (Sales/HR/Admin by default,
    // enforced via its own four permissions below), not the site team, so
    // it skips the wo_*/daily_* permission middleware the other WO entry
    // routes use.
    Route::middleware('permission:work_orders.summary_create')->group(function () {
        Route::post('summary', [WorkOrderSummaryController::class, 'store'])->name('summary.store');
    });
    Route::middleware('permission:work_orders.summary_edit')->group(function () {
        Route::put('summary/{summary}', [WorkOrderSummaryController::class, 'update'])->name('summary.update');
    });
    Route::middleware('permission:work_orders.summary_delete')->group(function () {
        Route::delete('summary/{summary}', [WorkOrderSummaryController::class, 'destroy'])->name('summary.destroy');
    });
    Route::middleware('permission:approval_requests.create')->group(function () {
        Route::post('approval-requests', [ApprovalRequestController::class, 'store'])->name('approval-requests.store');
    });
    // Responding, editing, and downloading an existing approval request
    // record all use the Edit permission - whoever can correct an entry
    // can also approve/reject it and pull its PDF/ZIP.
    Route::middleware('permission:approval_requests.edit')->group(function () {
        Route::post('approval-requests/{approvalRequest}/respond', [ApprovalRequestController::class, 'respond'])->name('approval-requests.respond');
        Route::put('approval-requests/{approvalRequest}', [ApprovalRequestController::class, 'update'])->name('approval-requests.update');
        Route::get('approval-requests/approved-pdf', [ApprovalRequestController::class, 'approvedPdf'])->name('approval-requests.approved-pdf');
        Route::get('approval-requests/{approvalRequest}/pdf', [ApprovalRequestController::class, 'pdf'])->name('approval-requests.pdf');
        Route::get('approval-requests/{approvalRequest}/zip', [ApprovalRequestController::class, 'zip'])->name('approval-requests.zip');
        Route::get('approval-requests/{approvalRequest}/discussion/pdf', [ApprovalRequestController::class, 'discussionPdf'])->name('approval-requests.discussion.pdf');
        Route::get('approval-requests/{approvalRequest}/discussion/zip', [ApprovalRequestController::class, 'discussionZip'])->name('approval-requests.discussion.zip');
    });
    Route::middleware('permission:approval_requests.delete')->group(function () {
        Route::delete('approval-requests/{approvalRequest}', [ApprovalRequestController::class, 'destroy'])->name('approval-requests.destroy');
    });
    // Discussion on an Approval Request - posting needs the same Edit
    // permission as responding/correcting the request itself. Editing/
    // removing a comment (or its attachments) afterwards is always scoped
    // to the commenter's own comment via ApprovalRequestCommentPolicy;
    // these permissions just gate whether the ability exists for this
    // role at all.
    Route::middleware('permission:approval_requests.edit')->group(function () {
        Route::post('approval-requests/{approvalRequest}/comments', [ApprovalRequestController::class, 'addComment'])->name('approval-requests.comments.store');
    });
    Route::middleware('permission:approval_requests.comments.edit|approval_requests.comment_attachments.edit')->group(function () {
        Route::put('approval-requests/{approvalRequest}/comments/{comment}', [ApprovalRequestController::class, 'updateComment'])->name('approval-requests.comments.update');
    });
    Route::middleware('permission:approval_requests.comments.delete')->group(function () {
        Route::delete('approval-requests/{approvalRequest}/comments/{comment}', [ApprovalRequestController::class, 'destroyComment'])->name('approval-requests.comments.destroy');
    });
    Route::middleware('permission:approval_requests.comment_attachments.delete')->group(function () {
        Route::delete('approval-requests/{approvalRequest}/comments/{comment}/media/{media}', [ApprovalRequestController::class, 'destroyCommentMedia'])->name('approval-requests.comments.media.destroy');
    });

    // Work Order-wise Equipment (Phase 6): current equipment at this site,
    // plus the broader Movement/Repair/Missing history that touched it -
    // read-only, so it shares the WorkOrderPolicy 'view' check the WO show
    // page itself uses (authorized inside the controller) on top of these
    // Asset-module permissions.
    Route::middleware('permission:assets.view')->group(function () {
        Route::get('equipment', [WorkOrderEquipmentController::class, 'index'])->name('equipment.index');
        Route::get('equipment/pdf', [WorkOrderEquipmentController::class, 'pdf'])->name('equipment.pdf');
        Route::get('equipment/summary/pdf', [WorkOrderEquipmentController::class, 'summaryPdf'])->name('equipment.summary.pdf');
    });
    Route::middleware('permission:assets.view_history')->group(function () {
        Route::get('equipment/history', [WorkOrderEquipmentController::class, 'history'])->name('equipment.history');
        Route::get('equipment/history/pdf', [WorkOrderEquipmentController::class, 'historyPdf'])->name('equipment.history.pdf');
    });
});

Route::middleware('permission:assigned_work.view')->group(function () {
    Route::get('my-work-orders', [MyWorkOrderController::class, 'index'])->name('my-work-orders.index');
    Route::get('my-work-orders/{workOrder}', [MyWorkOrderController::class, 'show'])->name('my-work-orders.show');
});
// Dedicated self-service permissions, independently grantable per role or
// user, rather than riding on tasks.view (which every internal role holds
// regardless of whether Admin actually wants them seeing their own
// attendance/payroll).
Route::middleware('permission:my_payroll.view')->group(function () {
    Route::get('my-payroll', [MyPayrollController::class, 'index'])->name('my-payroll.index');
    Route::get('my-payroll/{payroll}/pdf', [MyPayrollController::class, 'pdf'])->name('my-payroll.pdf');
});
Route::middleware('permission:my_attendance.view')->group(function () {
    Route::get('my-attendance', [MyAttendanceController::class, 'index'])->name('my-attendance.index');
});

/*
|--------------------------------------------------------------------------
| Human Resources
|--------------------------------------------------------------------------
*/
Route::middleware('permission:employees.view')->group(function () {
    Route::resource('employees', EmployeeController::class);
    Route::delete('employees/{employee}/remove', [EmployeeController::class, 'remove'])->name('employees.remove');
    Route::delete('employees/{employee}/media/{media}', [EmployeeController::class, 'destroyMedia'])->name('employees.media.destroy');

    Route::resource('candidates', CandidateController::class);
    Route::delete('candidates/{candidate}/media/{media}', [CandidateController::class, 'destroyMedia'])->name('candidates.media.destroy');
    Route::post('candidates/{candidate}/decide', [CandidateController::class, 'decide'])->name('candidates.decide');
    Route::get('candidates/{candidate}/hire', [CandidateController::class, 'hireForm'])->name('candidates.hire-form');
    Route::post('candidates/{candidate}/hire', [CandidateController::class, 'hire'])->name('candidates.hire');
    Route::post('candidates/{candidate}/link-user', [CandidateController::class, 'linkUser'])->name('candidates.link-user');
});
Route::middleware('permission:attendance.view')->group(function () {
    Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::post('attendance', [AttendanceController::class, 'store'])->name('attendance.store');
    Route::get('attendance/pdf', [AttendanceController::class, 'pdf'])->name('attendance.pdf');
});
// Payroll is two independent sections - WO Workers Payroll and Employee
// Payroll - each with its own View/Create/Edit/Delete/Payment permissions
// (worker_payroll.* / employee_payroll.*). Each listing page needs its own
// section's View; every per-row action below is additionally checked in
// PayrollController against the section the row's person belongs to, so
// Worker Payroll access never reaches an employee's salary. Create vs Edit
// on store()/generate-from-attendance() depends on whether a row already
// exists, so that's decided in the controller too.
Route::middleware('permission:worker_payroll.view')->group(function () {
    Route::get('payroll', [PayrollController::class, 'index'])->name('payroll.index');
    // Registered before payroll/{payroll}/pdf below - otherwise "report"
    // would bind as the {payroll} route parameter and 404.
    Route::get('payroll/report/pdf', [PayrollController::class, 'reportPdf'])->name('payroll.report.pdf');
});
Route::middleware('permission:employee_payroll.view')->group(function () {
    Route::get('payroll/employees', [PayrollController::class, 'employeeIndex'])->name('payroll.employee-index');
});
Route::middleware('permission:worker_payroll.view|employee_payroll.view')->group(function () {
    Route::post('payroll', [PayrollController::class, 'store'])->name('payroll.store');
    Route::post('payroll/generate-from-attendance', [PayrollController::class, 'generateFromAttendance'])->name('payroll.generate-from-attendance');
    Route::post('payroll/{payroll}/record-payment', [PayrollController::class, 'recordPayment'])->name('payroll.record-payment');
    Route::delete('payroll/{payroll}/payments/{payment}', [PayrollController::class, 'destroyPayment'])->name('payroll.payments.destroy');
    Route::get('payroll/{payroll}/pdf', [PayrollController::class, 'pdf'])->name('payroll.pdf');
    Route::delete('payroll/{payroll}', [PayrollController::class, 'destroy'])->name('payroll.destroy');
});
Route::middleware('permission:executive_teams.view')->group(function () {
    Route::resource('executive-teams', ExecutiveTeamController::class);
    Route::post('executive-teams/{executiveTeam}/members', [ExecutiveTeamController::class, 'addMember'])->name('executive-teams.members.store');
    Route::delete('executive-teams/{executiveTeam}/members/{member}', [ExecutiveTeamController::class, 'removeMember'])->name('executive-teams.members.destroy');
});

/*
|--------------------------------------------------------------------------
| Subcontractors (Admin)
|--------------------------------------------------------------------------
*/
Route::middleware('permission:subcontractors.view')->group(function () {
    Route::get('subcontractors', [SubcontractorController::class, 'index'])->name('subcontractors.index');
    Route::get('subcontractors/{subcontractor}', [SubcontractorController::class, 'show'])->name('subcontractors.show');
});
Route::middleware('permission:subcontractors.manage')->group(function () {
    Route::put('subcontractors/{subcontractor}', [SubcontractorController::class, 'update'])->name('subcontractors.update');
    Route::delete('subcontractors/{subcontractor}/media/{media}', [SubcontractorController::class, 'destroyMedia'])->name('subcontractors.media.destroy');
    Route::post('subcontractors/{subcontractor}/verify', [SubcontractorController::class, 'verify'])->name('subcontractors.verify');
    Route::post('subcontractors/{subcontractor}/unverify', [SubcontractorController::class, 'unverify'])->name('subcontractors.unverify');
    Route::post('subcontractors/{subcontractor}/assign-site', [SubcontractorController::class, 'assignSite'])->name('subcontractors.assign-site');
    Route::delete('subcontractors/{subcontractor}/unassign-site/{assignment}', [SubcontractorController::class, 'unassignSite'])->name('subcontractors.unassign-site');
    Route::post('subcontractors/{subcontractor}/assign-work-order', [SubcontractorController::class, 'assignWorkOrder'])->name('subcontractors.assign-work-order');
    Route::delete('subcontractors/{subcontractor}/unassign-work-order/{assignment}', [SubcontractorController::class, 'unassignWorkOrder'])->name('subcontractors.unassign-work-order');
});

/*
|--------------------------------------------------------------------------
| Quality Control
|--------------------------------------------------------------------------
*/
Route::middleware('permission:qc.view')->group(function () {
    Route::resource('qc', QcInspectionController::class)->parameters(['qc' => 'qcInspection']);
});

/*
|--------------------------------------------------------------------------
| Tickets
|--------------------------------------------------------------------------
*/
// View, Create, Manage (comment), Edit, and Remove are six independent
// permissions - each route group below requires only the one permission
// that actually governs it, so e.g. a role holding Create and Manage but
// not View can still raise tickets and comment (previously every ticket
// route, including store and comments.store, was nested under a single
// tickets.view-gated group, so a role without View got a 403 on Create/
// Manage actions too even though it held those permissions). Per-ticket/
// per-work-order scoping for the *.assigned_* permissions is enforced in
// the controller via TicketPolicy and WorkOrder::canHaveTicketRaisedBy -
// Admin bypasses all of it, same as every other assignment-scoped rule.
Route::middleware('permission:tickets.all_view')->group(function () {
    Route::get('tickets', [TicketController::class, 'index'])->name('tickets.index');
});
Route::middleware('permission:tickets.assigned_create')->group(function () {
    Route::get('tickets/create', [TicketController::class, 'create'])->name('tickets.create');
    Route::post('tickets', [TicketController::class, 'store'])->name('tickets.store');
});
// Viewing a specific ticket (show/pdf/zip) needs either view permission -
// TicketPolicy::view() decides per-ticket which one actually applies.
Route::middleware('permission:tickets.all_view|tickets.assigned_view')->group(function () {
    Route::get('tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
    Route::get('tickets/{ticket}/pdf', [TicketController::class, 'pdf'])->name('tickets.pdf');
    Route::get('tickets/{ticket}/zip', [TicketController::class, 'zip'])->name('tickets.zip');
    Route::get('tickets/{ticket}/discussion/pdf', [TicketController::class, 'discussionPdf'])->name('tickets.discussion.pdf');
    Route::get('tickets/{ticket}/discussion/zip', [TicketController::class, 'discussionZip'])->name('tickets.discussion.zip');
});
// Commenting needs either tickets.all_view (global - comment on anything
// the global viewer can see) or tickets.assigned_manage (scoped to this
// ticket's work order) - TicketPolicy::comment() decides which applies.
Route::middleware('permission:tickets.all_view|tickets.assigned_manage')->group(function () {
    Route::post('tickets/{ticket}/comments', [TicketController::class, 'addComment'])->name('tickets.comments.store');
});
// Editing/removing a comment (or its attachments) is always scoped to the
// commenter's own comment - TicketCommentPolicy enforces that - these
// permissions just gate whether the ability exists for this role at all.
Route::middleware('permission:tickets.comments.edit|tickets.comment_attachments.edit')->group(function () {
    Route::put('tickets/{ticket}/comments/{comment}', [TicketController::class, 'updateComment'])->name('tickets.comments.update');
});
Route::middleware('permission:tickets.comments.delete')->group(function () {
    Route::delete('tickets/{ticket}/comments/{comment}', [TicketController::class, 'destroyComment'])->name('tickets.comments.destroy');
});
Route::middleware('permission:tickets.comment_attachments.delete')->group(function () {
    Route::delete('tickets/{ticket}/comments/{comment}/media/{media}', [TicketController::class, 'destroyCommentMedia'])->name('tickets.comments.media.destroy');
});
Route::middleware('permission:tickets.assigned_edit')->group(function () {
    Route::get('tickets/{ticket}/edit', [TicketController::class, 'edit'])->name('tickets.edit');
    Route::put('tickets/{ticket}', [TicketController::class, 'update'])->name('tickets.update');
    Route::post('tickets/{ticket}/status', [TicketController::class, 'updateStatus'])->name('tickets.status');
    Route::post('tickets/{ticket}/lock', [TicketController::class, 'lock'])->name('tickets.lock');
    Route::delete('tickets/{ticket}/media/{media}', [TicketController::class, 'destroyMedia'])->name('tickets.media.destroy');
});
Route::middleware('permission:tickets.assigned_remove')->group(function () {
    Route::delete('tickets/{ticket}', [TicketController::class, 'destroy'])->name('tickets.destroy');
});

/*
|--------------------------------------------------------------------------
| Management: Finance, Legal, Audit, Company Records
|--------------------------------------------------------------------------
*/
Route::middleware('permission:finance.view')->group(function () {
    Route::get('finance', [FinanceController::class, 'index'])->name('finance.index');
    Route::get('finance/invoices/pdf', [FinanceController::class, 'invoicesPdf'])->name('finance.invoices.pdf');
    Route::get('finance/invoices/csv', [FinanceController::class, 'invoicesCsv'])->name('finance.invoices.csv');
    Route::get('finance/payments/pdf', [FinanceController::class, 'paymentsPdf'])->name('finance.payments.pdf');
    Route::get('finance/payments/csv', [FinanceController::class, 'paymentsCsv'])->name('finance.payments.csv');
    Route::get('finance/vendor-payments/pdf', [FinanceController::class, 'vendorPaymentsPdf'])->name('finance.vendor-payments.pdf');
    Route::get('finance/vendor-payments/csv', [FinanceController::class, 'vendorPaymentsCsv'])->name('finance.vendor-payments.csv');
    Route::get('finance/expenses/pdf', [FinanceController::class, 'expensesPdf'])->name('finance.expenses.pdf');
    Route::get('finance/expenses/csv', [FinanceController::class, 'expensesCsv'])->name('finance.expenses.csv');
});
Route::middleware('permission:subcontractor_finance.view')->group(function () {
    Route::get('finance/my-payments', [FinanceController::class, 'myPayments'])->name('finance.my-payments');
});
// Writing finance records is split into Create / Edit / Remove so a role
// (e.g. a Finance Manager) can be given exactly the actions it needs.
// finance.view alone is read-only (Management/Auditor by default).
Route::middleware('permission:finance.create')->group(function () {
    Route::post('finance/invoices', [FinanceController::class, 'storeInvoice'])->name('finance.invoices.store');
    Route::post('finance/payments', [FinanceController::class, 'storePayment'])->name('finance.payments.store');
    Route::post('finance/vendor-payments', [FinanceController::class, 'storeVendorPayment'])->name('finance.vendor-payments.store');
    Route::post('finance/expenses', [FinanceController::class, 'storeExpense'])->name('finance.expenses.store');
});
Route::middleware('permission:finance.edit')->group(function () {
    Route::put('finance/invoices/{invoice}/status', [FinanceController::class, 'updateInvoiceStatus'])->name('finance.invoices.status');
    Route::put('finance/payments/{payment}', [FinanceController::class, 'updatePayment'])->name('finance.payments.update');
    Route::put('finance/vendor-payments/{vendorPayment}', [FinanceController::class, 'updateVendorPayment'])->name('finance.vendor-payments.update');
    Route::put('finance/expenses/{expense}', [FinanceController::class, 'updateExpense'])->name('finance.expenses.update');
});
Route::middleware('permission:finance.remove')->group(function () {
    Route::delete('finance/invoices/{invoice}', [FinanceController::class, 'destroyInvoice'])->name('finance.invoices.destroy');
    Route::delete('finance/payments/{payment}', [FinanceController::class, 'destroyPayment'])->name('finance.payments.destroy');
    Route::delete('finance/vendor-payments/{vendorPayment}', [FinanceController::class, 'destroyVendorPayment'])->name('finance.vendor-payments.destroy');
    Route::delete('finance/expenses/{expense}', [FinanceController::class, 'destroyExpense'])->name('finance.expenses.destroy');
});

Route::middleware('permission:legal.view')->group(function () {
    Route::get('legal', [LegalController::class, 'index'])->name('legal.index');
});
Route::middleware('permission:legal.manage')->group(function () {
    Route::post('legal', [LegalController::class, 'store'])->name('legal.store');
    Route::get('legal/{legalDocument}/edit', [LegalController::class, 'edit'])->name('legal.edit');
    Route::put('legal/{legalDocument}', [LegalController::class, 'update'])->name('legal.update');
    Route::delete('legal/{legalDocument}', [LegalController::class, 'destroy'])->name('legal.destroy');
    Route::delete('legal/{legalDocument}/media/{media}', [LegalController::class, 'destroyMedia'])->name('legal.media.destroy');
});

// The 'create' route must be registered before the wildcard 'audits/{audit}'
// show route below, or GET /audits/create matches show with "create" as the
// {audit} id and 404s on binding instead of running the create action.
Route::middleware('permission:audit.manage')->group(function () {
    Route::resource('audits', AuditController::class)->only(['create', 'store', 'edit', 'update']);
    Route::delete('audits/{audit}/media/{media}', [AuditController::class, 'destroyMedia'])->name('audits.media.destroy');
});
// Split out from audit.manage so Auditor (who keeps audit.manage for create
// and edit) does not get delete for free - old audit records must stay
// protected from removal, Admin-only.
Route::middleware('permission:audit.delete')->group(function () {
    Route::resource('audits', AuditController::class)->only(['destroy']);
});
Route::middleware('permission:audit.view')->group(function () {
    Route::resource('audits', AuditController::class)->only(['index', 'show']);
});

Route::middleware('permission:company_records.view')->group(function () {
    Route::resource('company-records', CompanyRecordController::class)->except('show');
    Route::delete('company-records/{companyRecord}/media/{media}', [CompanyRecordController::class, 'destroyMedia'])->name('company-records.media.destroy');
});

/*
|--------------------------------------------------------------------------
| Equipment & Asset Management
|--------------------------------------------------------------------------
*/
// The 'create' route must be registered before the wildcard 'assets/{asset}'
// show route below, or GET /assets/create matches show with "create" as the
// {asset} id and 404s on binding instead of running the create action.
Route::middleware('permission:assets.create')->group(function () {
    Route::get('assets/create', [AssetController::class, 'create'])->name('assets.create');
    Route::post('assets', [AssetController::class, 'store'])->name('assets.store');
});
Route::middleware('permission:assets.view')->group(function () {
    Route::get('assets', [AssetController::class, 'index'])->name('assets.index');
    Route::get('assets/{asset}', [AssetController::class, 'show'])->name('assets.show');
});
Route::middleware('permission:assets.download_pdf')->group(function () {
    Route::get('assets/{asset}/pdf', [AssetController::class, 'pdf'])->name('assets.pdf');
    Route::get('assets/{asset}/stock/pdf', [AssetController::class, 'stockPdf'])->name('assets.stock.pdf');
});
Route::middleware('permission:assets.edit')->group(function () {
    Route::get('assets/{asset}/edit', [AssetController::class, 'edit'])->name('assets.edit');
    // update() checks hasRole('Admin') itself and 403s a non-Admin who
    // somehow posts here directly; requestUpdate() is the route the edit
    // form actually submits to for anyone else holding assets.edit.
    Route::put('assets/{asset}', [AssetController::class, 'update'])->name('assets.update');
    Route::put('assets/{asset}/request-update', [AssetController::class, 'requestUpdate'])->name('assets.request-update');
    Route::delete('assets/{asset}/media/{media}', [AssetController::class, 'destroyMedia'])->name('assets.media.destroy');
});
Route::middleware('permission:assets.update_status')->group(function () {
    Route::post('assets/{asset}/status', [AssetController::class, 'updateStatus'])->name('assets.status.update');
});
Route::middleware('permission:assets.delete_status_log')->group(function () {
    Route::delete('asset-status-logs/{statusLog}', [AssetController::class, 'destroyStatusLog'])->name('asset-status-logs.destroy');
});
Route::middleware('permission:assets.delete')->group(function () {
    Route::delete('assets/{asset}', [AssetController::class, 'destroy'])->name('assets.destroy');
});
Route::middleware('permission:assets.restore')->group(function () {
    Route::post('assets/{id}/restore', [AssetController::class, 'restore'])->name('assets.restore');
    Route::delete('assets/{id}/force-delete', [AssetController::class, 'forceDelete'])->name('assets.force-delete');
});
Route::middleware('permission:assets.approve')->group(function () {
    Route::get('asset-change-requests', [AssetChangeRequestController::class, 'index'])->name('asset-change-requests.index');
    Route::post('asset-change-requests/{changeRequest}/approve', [AssetChangeRequestController::class, 'approve'])->name('asset-change-requests.approve');
    Route::post('asset-change-requests/{changeRequest}/reject', [AssetChangeRequestController::class, 'reject'])->name('asset-change-requests.reject');
});
// Registered as a top-level "missing-equipment" path rather than nested
// under assets/ so it can't collide with the assets/{asset} wildcard route.
Route::middleware('permission:assets.view_missing')->group(function () {
    Route::get('missing-equipment', [AssetController::class, 'missing'])->name('assets.missing');
    Route::get('missing-equipment/pdf', [AssetController::class, 'missingPdf'])->name('assets.missing.pdf');
});

Route::middleware('permission:movements.view')->group(function () {
    Route::get('asset-movements', [AssetMovementController::class, 'index'])->name('asset-movements.index');
});
Route::middleware('permission:movements.download_pdf')->group(function () {
    Route::get('asset-movements/pdf', [AssetMovementController::class, 'indexPdf'])->name('asset-movements.pdf');
    Route::get('assets/{asset}/movements/pdf', [AssetMovementController::class, 'pdf'])->name('assets.movements.pdf');
});
Route::middleware('permission:movements.create')->group(function () {
    Route::post('assets/{asset}/movements', [AssetMovementController::class, 'store'])->name('assets.movements.store');
});
Route::middleware('permission:movements.edit')->group(function () {
    Route::get('asset-movements/{movement}/edit', [AssetMovementController::class, 'edit'])->name('asset-movements.edit');
    Route::put('asset-movements/{movement}', [AssetMovementController::class, 'update'])->name('asset-movements.update');
});
Route::middleware('permission:movements.approve')->group(function () {
    Route::post('asset-movements/{movement}/confirm', [AssetMovementController::class, 'confirm'])->name('asset-movements.confirm');
    Route::post('asset-movements/{movement}/cancel', [AssetMovementController::class, 'cancel'])->name('asset-movements.cancel');
});
Route::middleware('permission:movements.delete')->group(function () {
    Route::delete('asset-movements/{movement}', [AssetMovementController::class, 'destroy'])->name('asset-movements.destroy');
});

Route::middleware('permission:repairs.view')->group(function () {
    Route::get('asset-repairs', [AssetRepairController::class, 'index'])->name('asset-repairs.index');
});
Route::middleware('permission:repairs.download_pdf')->group(function () {
    Route::get('asset-repairs/pdf', [AssetRepairController::class, 'indexPdf'])->name('asset-repairs.pdf');
    Route::get('assets/{asset}/repairs/pdf', [AssetRepairController::class, 'pdf'])->name('assets.repairs.pdf');
});
Route::middleware('permission:repairs.create')->group(function () {
    Route::post('assets/{asset}/repairs', [AssetRepairController::class, 'store'])->name('assets.repairs.store');
});
Route::middleware('permission:repairs.edit')->group(function () {
    Route::get('asset-repairs/{repair}/edit', [AssetRepairController::class, 'edit'])->name('asset-repairs.edit');
    Route::put('asset-repairs/{repair}', [AssetRepairController::class, 'update'])->name('asset-repairs.update');
});
Route::middleware('permission:repairs.update_status')->group(function () {
    Route::post('asset-repairs/{repair}/status', [AssetRepairController::class, 'updateStatus'])->name('asset-repairs.status.update');
});
Route::middleware('permission:repairs.delete')->group(function () {
    Route::delete('asset-repairs/{repair}', [AssetRepairController::class, 'destroy'])->name('asset-repairs.destroy');
});

Route::middleware('permission:verifications.view')->group(function () {
    Route::get('asset-verifications', [AssetVerificationController::class, 'index'])->name('asset-verifications.index');
});
Route::middleware('permission:verifications.download_pdf')->group(function () {
    Route::get('asset-verifications/pdf', [AssetVerificationController::class, 'indexPdf'])->name('asset-verifications.pdf');
    Route::get('assets/{asset}/verifications/pdf', [AssetVerificationController::class, 'pdf'])->name('assets.verifications.pdf');
});
Route::middleware('permission:verifications.create')->group(function () {
    Route::post('assets/{asset}/verifications', [AssetVerificationController::class, 'store'])->name('assets.verifications.store');
});
Route::middleware('permission:verifications.edit')->group(function () {
    Route::get('asset-verifications/{verification}/edit', [AssetVerificationController::class, 'edit'])->name('asset-verifications.edit');
    Route::put('asset-verifications/{verification}', [AssetVerificationController::class, 'update'])->name('asset-verifications.update');
});
Route::middleware('permission:verifications.delete')->group(function () {
    Route::delete('asset-verifications/{verification}', [AssetVerificationController::class, 'destroy'])->name('asset-verifications.destroy');
});

Route::middleware('permission:equipment_requests.view')->group(function () {
    Route::get('equipment-requests', [EquipmentRequestController::class, 'index'])->name('equipment-requests.index');
});
Route::middleware('permission:equipment_requests.download_pdf')->group(function () {
    Route::get('equipment-requests/pdf', [EquipmentRequestController::class, 'pdf'])->name('equipment-requests.pdf');
});
Route::middleware('permission:equipment_requests.create')->group(function () {
    Route::post('equipment-requests', [EquipmentRequestController::class, 'store'])->name('equipment-requests.store');
    Route::post('equipment-requests/{equipmentRequest}/cancel', [EquipmentRequestController::class, 'cancel'])->name('equipment-requests.cancel');
});
Route::middleware('permission:equipment_requests.approve')->group(function () {
    Route::post('equipment-requests/{equipmentRequest}/approve', [EquipmentRequestController::class, 'approve'])->name('equipment-requests.approve');
    Route::post('equipment-requests/{equipmentRequest}/mark-available', [EquipmentRequestController::class, 'markAvailable'])->name('equipment-requests.mark-available');
    Route::post('equipment-requests/{equipmentRequest}/dispatch', [EquipmentRequestController::class, 'dispatch'])->name('equipment-requests.dispatch');
});
Route::middleware('permission:equipment_requests.receive')->group(function () {
    Route::post('equipment-requests/{equipmentRequest}/receive', [EquipmentRequestController::class, 'receive'])->name('equipment-requests.receive');
    Route::post('equipment-requests/{equipmentRequest}/complete', [EquipmentRequestController::class, 'complete'])->name('equipment-requests.complete');
});
Route::middleware('permission:equipment_requests.edit')->group(function () {
    Route::get('equipment-requests/{equipmentRequest}/edit', [EquipmentRequestController::class, 'edit'])->name('equipment-requests.edit');
    Route::put('equipment-requests/{equipmentRequest}', [EquipmentRequestController::class, 'update'])->name('equipment-requests.update');
});
Route::middleware('permission:equipment_requests.delete')->group(function () {
    Route::delete('equipment-requests/{equipmentRequest}', [EquipmentRequestController::class, 'destroy'])->name('equipment-requests.destroy');
});

/*
|--------------------------------------------------------------------------
| Task Management (Common Task + Calendar Task)
|--------------------------------------------------------------------------
*/
// Supplier & Contractor Quotations (material suppliers, labour contractors,
// service providers). Category access is checked in the controller.
Route::middleware('permission:vendor_quotations.create')->group(function () {
    Route::get('vendor-quotations/create', [\App\Http\Controllers\VendorQuotationController::class, 'create'])->name('vendor-quotations.create');
    Route::post('vendor-quotations', [\App\Http\Controllers\VendorQuotationController::class, 'store'])->name('vendor-quotations.store');
});
Route::middleware('permission:vendor_quotations.view')->group(function () {
    Route::get('vendor-quotations', [\App\Http\Controllers\VendorQuotationController::class, 'index'])->name('vendor-quotations.index');
    Route::get('vendor-quotations/compare', [\App\Http\Controllers\VendorQuotationController::class, 'compare'])->name('vendor-quotations.compare');
    Route::get('vendor-quotations/{vendorQuotation}', [\App\Http\Controllers\VendorQuotationController::class, 'show'])->name('vendor-quotations.show');
});
Route::middleware('permission:vendor_quotations.edit')->group(function () {
    Route::get('vendor-quotations/{vendorQuotation}/edit', [\App\Http\Controllers\VendorQuotationController::class, 'edit'])->name('vendor-quotations.edit');
    Route::put('vendor-quotations/{vendorQuotation}', [\App\Http\Controllers\VendorQuotationController::class, 'update'])->name('vendor-quotations.update');
    Route::post('vendor-quotations/{vendorQuotation}/documents', [\App\Http\Controllers\VendorQuotationController::class, 'uploadDocuments'])->name('vendor-quotations.documents.store');
    Route::delete('vendor-quotations/{vendorQuotation}/documents/{media}', [\App\Http\Controllers\VendorQuotationController::class, 'destroyDocument'])->name('vendor-quotations.documents.destroy');
});
Route::middleware('permission:vendor_quotations.delete')->group(function () {
    Route::delete('vendor-quotations/{vendorQuotation}', [\App\Http\Controllers\VendorQuotationController::class, 'destroy'])->name('vendor-quotations.destroy');
});

Route::middleware('permission:tasks.create')->group(function () {
    Route::get('tasks/create', [TaskController::class, 'create'])->name('tasks.create');
    Route::post('tasks', [TaskController::class, 'store'])->name('tasks.store');
    Route::get('tasks/{task}/edit', [TaskController::class, 'edit'])->name('tasks.edit');
    Route::put('tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
    Route::delete('tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
    Route::delete('tasks/{task}/media/{media}', [TaskController::class, 'destroyMedia'])->name('tasks.media.destroy');
});
Route::middleware('permission:tasks.manage')->group(function () {
    Route::get('tasks/pdf', [TaskController::class, 'pdf'])->name('tasks.pdf');
});
Route::middleware('permission:tasks.view')->group(function () {
    Route::get('tasks', [TaskController::class, 'index'])->name('tasks.index');
    Route::get('tasks/{task}', [TaskController::class, 'show'])->name('tasks.show');
    Route::post('tasks/{task}/complete', [TaskController::class, 'complete'])->name('tasks.complete');
    Route::post('tasks/{task}/progress', [\App\Http\Controllers\TaskProgressController::class, 'store'])->name('tasks.progress.store');
    Route::put('tasks/{task}/progress/{progress}', [\App\Http\Controllers\TaskProgressController::class, 'update'])->name('tasks.progress.update');
    Route::delete('tasks/{task}/progress/{progress}', [\App\Http\Controllers\TaskProgressController::class, 'destroy'])->name('tasks.progress.destroy');
    Route::post('tasks/{task}/delay', [TaskController::class, 'reportDelay'])->name('tasks.delay');
    Route::post('tasks/{task}/verify', [TaskController::class, 'verify'])->name('tasks.verify');
    Route::post('tasks/{task}/retask', [TaskController::class, 'retask'])->name('tasks.retask');
});
// Leave Request has its own four independently grantable permissions
// (view own / create / approve / reject) rather than riding on tasks.view
// and attendance.manage - the index route accepts any one of them since
// each ability alone needs to reach the page (to see their own requests,
// to submit one, or to review others').
Route::middleware('permission:leave_requests.view|leave_requests.create|leave_requests.approve|leave_requests.reject')->group(function () {
    Route::get('leave-requests', [LeaveRequestController::class, 'index'])->name('leave-requests.index');
    Route::delete('leave-requests/{leaveRequest}', [LeaveRequestController::class, 'destroy'])->name('leave-requests.destroy');
});
Route::middleware('permission:leave_requests.create')->group(function () {
    Route::post('leave-requests', [LeaveRequestController::class, 'store'])->name('leave-requests.store');
});
Route::middleware('permission:leave_requests.approve|leave_requests.reject')->group(function () {
    Route::post('leave-requests/{leaveRequest}/review', [LeaveRequestController::class, 'review'])->name('leave-requests.review');
});

// Internal Approval Requests - a separate, non-work-order module from the
// existing (work-order-scoped) App\Models\ApprovalRequest. Six
// independently grantable permissions: view (the oversight list),
// create_apply (send one), approve/modify/reject (respond to one sent to
// you), and remove. The index route accepts any one of the first five
// since each alone needs to reach the page (to see requests sent to/by
// you, to send one, or to review one).
Route::middleware('permission:internal_approval_requests.view|internal_approval_requests.create_apply|internal_approval_requests.approve|internal_approval_requests.modify|internal_approval_requests.reject|internal_approval_requests.remove')->group(function () {
    Route::get('internal-approval-requests', [InternalApprovalRequestController::class, 'index'])->name('internal-approval-requests.index');
    // Detail page, attachments and the approved-request PDF - further
    // scoped per request by InternalApprovalRequest::isAccessibleBy().
    Route::get('internal-approval-requests/{internalApprovalRequest}', [InternalApprovalRequestController::class, 'show'])->name('internal-approval-requests.show');
    Route::get('internal-approval-requests/{internalApprovalRequest}/attachments/{media}', [InternalApprovalRequestController::class, 'downloadAttachment'])->name('internal-approval-requests.attachments.download');
    Route::get('internal-approval-requests/{internalApprovalRequest}/pdf', [InternalApprovalRequestController::class, 'pdf'])->name('internal-approval-requests.pdf');
});
Route::middleware('permission:internal_approval_requests.create_apply')->group(function () {
    Route::post('internal-approval-requests', [InternalApprovalRequestController::class, 'store'])->name('internal-approval-requests.store');
    Route::put('internal-approval-requests/{internalApprovalRequest}/resubmit', [InternalApprovalRequestController::class, 'resubmit'])->name('internal-approval-requests.resubmit');
    Route::post('internal-approval-requests/{internalApprovalRequest}/attachments', [InternalApprovalRequestController::class, 'addAttachments'])->name('internal-approval-requests.attachments.store');
});
Route::middleware('permission:internal_approval_requests.approve|internal_approval_requests.modify|internal_approval_requests.reject')->group(function () {
    Route::post('internal-approval-requests/{internalApprovalRequest}/review', [InternalApprovalRequestController::class, 'review'])->name('internal-approval-requests.review');
});
// Remove has its own permission, but destroy() also lets a requester
// withdraw their own undecided request via create_apply alone - see
// InternalApprovalRequestController::destroy().
Route::middleware('permission:internal_approval_requests.remove|internal_approval_requests.create_apply')->group(function () {
    Route::delete('internal-approval-requests/{internalApprovalRequest}', [InternalApprovalRequestController::class, 'destroy'])->name('internal-approval-requests.destroy');
});

// Payment Approval Requests - routed to whichever Admin/Management user
// gets to it first (not one named recipient, unlike Internal Approval
// Requests above), with Finance additionally able to Mark as Paid once
// approved. The index route doubles as the dashboard for reviewers and
// the "my requests" list for requesters, so it accepts any permission
// that alone needs to reach it.
Route::middleware('permission:payment_approval_requests.view|payment_approval_requests.create|payment_approval_requests.approve|payment_approval_requests.reject|payment_approval_requests.request_clarification')->group(function () {
    Route::get('payment-approval-requests', [PaymentApprovalRequestController::class, 'index'])->name('payment-approval-requests.index');
    Route::get('payment-approval-requests/export/pdf', [PaymentApprovalRequestController::class, 'exportPdf'])->name('payment-approval-requests.export-pdf');
});
Route::middleware('permission:payment_approval_requests.create')->group(function () {
    Route::post('payment-approval-requests', [PaymentApprovalRequestController::class, 'store'])->name('payment-approval-requests.store');
    Route::put('payment-approval-requests/{paymentApprovalRequest}/resubmit', [PaymentApprovalRequestController::class, 'resubmit'])->name('payment-approval-requests.resubmit');
});
Route::middleware('permission:payment_approval_requests.approve|payment_approval_requests.reject|payment_approval_requests.request_clarification')->group(function () {
    Route::post('payment-approval-requests/{paymentApprovalRequest}/review', [PaymentApprovalRequestController::class, 'review'])->name('payment-approval-requests.review');
});
Route::middleware('permission:payment_approval_requests.mark_paid')->group(function () {
    Route::post('payment-approval-requests/{paymentApprovalRequest}/mark-paid', [PaymentApprovalRequestController::class, 'markPaid'])->name('payment-approval-requests.mark-paid');
});
// Remove has its own permission, but destroy() also lets a requester
// withdraw their own undecided request via create alone - see
// PaymentApprovalRequestController::destroy().
Route::middleware('permission:payment_approval_requests.remove|payment_approval_requests.create')->group(function () {
    Route::delete('payment-approval-requests/{paymentApprovalRequest}', [PaymentApprovalRequestController::class, 'destroy'])->name('payment-approval-requests.destroy');
});

/*
|--------------------------------------------------------------------------
| Communication (Chat, Groups, Discussions)
|--------------------------------------------------------------------------
*/
Route::middleware('permission:chat.access')->group(function () {
    Route::get('chat', [ChatController::class, 'index'])->name('chat.index');
    Route::get('chat/unread-count', [ChatController::class, 'unreadCount'])->name('chat.unread-count');
    Route::post('chat/direct', [ChatController::class, 'startDirect'])->name('chat.direct');
    Route::post('chat/groups', [ChatController::class, 'storeGroup'])->name('chat.groups.store');

    Route::post('conversations/{conversation}/participants', [ChatController::class, 'addParticipant'])->name('conversations.participants.store');
    Route::delete('conversations/{conversation}/participants/{participant}', [ChatController::class, 'removeParticipant'])->name('conversations.participants.destroy');
    Route::post('conversations/{conversation}/leave', [ChatController::class, 'leaveGroup'])->name('conversations.leave');
    Route::post('conversations/{conversation}/messages', [ChatController::class, 'store'])->name('conversations.messages.store');
    Route::get('conversations/{conversation}/poll', [ChatController::class, 'poll'])->name('conversations.poll');
    Route::delete('conversations/{conversation}/media/{media}', [ChatController::class, 'destroyMedia'])->name('conversations.media.destroy');
});
// Clear Chat - one route for every chat surface (internal and client
// portal). Each chat module has its own chat_clear.* permission and the
// thread-level access check, both enforced in ChatClearService::canClear().
// Clearing only hides messages; Admin reviews/restores them below.
Route::post('chat-clear/{kind}/{id}', [ChatClearController::class, 'store'])
    ->whereIn('kind', array_keys(\App\Services\ChatClearService::THREAD_KINDS))
    ->name('chat-clear.store');
Route::middleware('permission:chat_clear.history_view')->group(function () {
    Route::get('admin/cleared-chats', [ChatClearController::class, 'index'])->name('admin.chat-clears.index');
    Route::get('admin/cleared-chats/{chatClear}', [ChatClearController::class, 'show'])->name('admin.chat-clears.show');
});
Route::middleware('permission:chat_clear.restore')->group(function () {
    Route::post('admin/cleared-chats/{chatClear}/restore', [ChatClearController::class, 'restore'])->name('admin.chat-clears.restore');
});
Route::middleware('permission:tasks.manage')->group(function () {
    Route::resource('admin/task-schedules', TaskScheduleController::class)
        ->except('show')
        ->names('admin.task-schedules')
        ->parameters(['task-schedules' => 'taskSchedule']);
});

/*
|--------------------------------------------------------------------------
| Reports
|--------------------------------------------------------------------------
*/
Route::middleware('permission:reports.view')->group(function () {
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/work-orders/export', [ReportController::class, 'exportWorkOrders'])->name('reports.work-orders.export');
    Route::get('reports/payroll/export', [ReportController::class, 'exportPayroll'])->name('reports.payroll.export');
    Route::get('reports/tickets/export', [ReportController::class, 'exportTickets'])->name('reports.tickets.export');
});

/*
|--------------------------------------------------------------------------
| Administration
|--------------------------------------------------------------------------
*/
Route::middleware('permission:users.view')->group(function () {
    Route::resource('admin/users', UserController::class)->except('show')->names('admin.users');
    Route::post('admin/users/{user}/deactivate', [UserController::class, 'deactivate'])->name('admin.users.deactivate');
});
// Granting/revoking individual permissions on a user (on top of their role)
// is its own, more sensitive action than editing name/email/role - gated by
// the dedicated permissions.manage permission rather than users.view.
Route::middleware('permission:permissions.manage')->group(function () {
    Route::put('admin/users/{user}/permissions', [UserController::class, 'updatePermissions'])->name('admin.users.permissions.update');
});
Route::middleware('permission:roles.view')->group(function () {
    Route::resource('admin/roles', RoleController::class)->except('show')->names('admin.roles');
});
Route::middleware('permission:masters.manage')->group(function () {
    Route::resource('admin/departments', DepartmentController::class)->except(['create', 'edit', 'show'])->names('admin.departments');
    Route::post('admin/ledger-categories', [LedgerCategoryController::class, 'store'])->name('admin.ledger-categories.store');
    Route::delete('admin/ledger-categories/{ledgerCategory}', [LedgerCategoryController::class, 'destroy'])->name('admin.ledger-categories.destroy');
});
Route::middleware('permission:companies.manage')->group(function () {
    Route::resource('admin/companies', CompanyController::class)->except(['create', 'edit', 'show'])->names('admin.companies');
});
Route::middleware('permission:items.manage')->group(function () {
    Route::resource('admin/items', ItemController::class)->except(['create', 'edit', 'show'])->names('admin.items');
});
Route::middleware('permission:activity_logs.view')->group(function () {
    Route::get('admin/activity-logs', [ActivityLogController::class, 'index'])->name('admin.activity-logs.index');
    Route::get('admin/activity-logs/pdf', [ActivityLogController::class, 'pdf'])->name('admin.activity-logs.pdf');
});
Route::middleware('permission:audit_logs.view')->group(function () {
    Route::get('admin/login-activities', [LoginActivityController::class, 'index'])->name('admin.login-activities.index');
});
Route::middleware('permission:system_settings.manage')->group(function () {
    Route::get('admin/settings/mail', [SettingsController::class, 'editMail'])->name('admin.settings.mail.edit');
    Route::put('admin/settings/mail', [SettingsController::class, 'updateMail'])->name('admin.settings.mail.update');
    Route::post('admin/settings/mail/test', [SettingsController::class, 'sendTest'])->name('admin.settings.mail.test');
    Route::get('admin/settings/login-page', [LoginPageSettingController::class, 'edit'])->name('admin.settings.login-page.edit');
    Route::put('admin/settings/login-page', [LoginPageSettingController::class, 'update'])->name('admin.settings.login-page.update');
    Route::get('admin/settings/wfh-auto-logout', [SettingsController::class, 'editWfhAutoLogout'])->name('admin.settings.wfh-auto-logout.edit');
    Route::put('admin/settings/wfh-auto-logout', [SettingsController::class, 'updateWfhAutoLogout'])->name('admin.settings.wfh-auto-logout.update');
});
// User-wise WFH (one individual, for a set number of days) - its own
// permission so e.g. HR can grant WFH without full System Settings access.
Route::middleware('permission:wfh_users.manage')->group(function () {
    Route::get('admin/wfh-users', [WfhUserController::class, 'index'])->name('admin.wfh-users.index');
    Route::post('admin/wfh-users', [WfhUserController::class, 'store'])->name('admin.wfh-users.store');
    Route::post('admin/wfh-users/{grant}/revoke', [WfhUserController::class, 'revoke'])->name('admin.wfh-users.revoke');
});

/*
|--------------------------------------------------------------------------
| Client Portal
|--------------------------------------------------------------------------
*/
Route::middleware('permission:client_portal.access')->prefix('portal')->name('portal.')->group(function () {
    Route::get('quotations', [PortalQuotationController::class, 'index'])->name('quotations.index');
    Route::get('quotations/{quotation}', [PortalQuotationController::class, 'show'])->name('quotations.show');
    Route::get('quotations/{quotation}/pdf', [PortalQuotationController::class, 'pdf'])->name('quotations.pdf');
    Route::post('quotations/{quotation}/approve', [PortalQuotationController::class, 'approve'])->name('quotations.approve');
    Route::post('quotations/{quotation}/reject', [PortalQuotationController::class, 'reject'])->name('quotations.reject');
    Route::get('work-orders', [PortalWorkOrderController::class, 'index'])->name('work-orders.index');
    Route::get('work-orders/{workOrder}', [PortalWorkOrderController::class, 'show'])->name('work-orders.show');
    Route::post('work-orders/{workOrder}/accept', [PortalWorkOrderController::class, 'accept'])->name('work-orders.accept');
    Route::post('work-orders/{workOrder}/approval-requests', [PortalApprovalRequestController::class, 'store'])->name('work-orders.approval-requests.store');
    Route::post('work-orders/{workOrder}/approval-requests/{approvalRequest}/respond', [PortalApprovalRequestController::class, 'respond'])->name('work-orders.approval-requests.respond');
    Route::get('work-orders/{workOrder}/approval-requests/approved-pdf', [PortalApprovalRequestController::class, 'approvedPdf'])->name('work-orders.approval-requests.approved-pdf');
    Route::get('work-orders/{workOrder}/approval-requests/{approvalRequest}/pdf', [PortalApprovalRequestController::class, 'pdf'])->name('work-orders.approval-requests.pdf');
    Route::get('work-orders/{workOrder}/approval-requests/{approvalRequest}/zip', [PortalApprovalRequestController::class, 'zip'])->name('work-orders.approval-requests.zip');
    Route::post('work-orders/{workOrder}/approval-requests/{approvalRequest}/comments', [PortalApprovalRequestController::class, 'addComment'])->name('work-orders.approval-requests.comments.store');
    Route::put('work-orders/{workOrder}/approval-requests/{approvalRequest}/comments/{comment}', [PortalApprovalRequestController::class, 'updateComment'])->name('work-orders.approval-requests.comments.update');
    Route::delete('work-orders/{workOrder}/approval-requests/{approvalRequest}/comments/{comment}', [PortalApprovalRequestController::class, 'destroyComment'])->name('work-orders.approval-requests.comments.destroy');
    Route::delete('work-orders/{workOrder}/approval-requests/{approvalRequest}/comments/{comment}/media/{media}', [PortalApprovalRequestController::class, 'destroyCommentMedia'])->name('work-orders.approval-requests.comments.media.destroy');
    Route::post('work-orders/{workOrder}/discussion/messages', [PortalWorkOrderDiscussionController::class, 'store'])->name('work-orders.discussion.messages.store');
    Route::get('work-orders/{workOrder}/discussion/poll', [PortalWorkOrderDiscussionController::class, 'poll'])->name('work-orders.discussion.poll');
    Route::get('tickets', [PortalTicketController::class, 'index'])->name('tickets.index');
    Route::post('tickets', [PortalTicketController::class, 'store'])->name('tickets.store');
    Route::get('tickets/{ticket}', [PortalTicketController::class, 'show'])->name('tickets.show');
    Route::post('tickets/{ticket}/comments', [PortalTicketController::class, 'addComment'])->name('tickets.comments.store');
    Route::put('tickets/{ticket}/comments/{comment}', [PortalTicketController::class, 'updateComment'])->name('tickets.comments.update');
    Route::delete('tickets/{ticket}/comments/{comment}', [PortalTicketController::class, 'destroyComment'])->name('tickets.comments.destroy');
    Route::delete('tickets/{ticket}/comments/{comment}/media/{media}', [PortalTicketController::class, 'destroyCommentMedia'])->name('tickets.comments.media.destroy');
    Route::get('invoices', [PortalInvoiceController::class, 'index'])->name('invoices.index');
});
