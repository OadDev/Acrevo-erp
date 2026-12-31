<?php

namespace App\Models;

use App\Events\WorkOrderStatusChanged;
use App\Models\Concerns\HasSequenceNumber;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class WorkOrder extends Model implements HasMedia
{
    use HasFactory, HasSequenceNumber, HasUuids, InteractsWithMedia, LogsActivity, SoftDeletes;

    protected $sequencePrefix = 'WO';

    protected $sequenceColumn = 'work_order_no';

    /**
     * The centralized workflow status pipeline. Every department reads and
     * writes this single field to move a Work Order through the business flow.
     */
    public const SITE_LEDGER_FILES = 'site_ledger_files';

    public const COMPANY_LEDGER_FILES = 'company_ledger_files';

    public const STATUSES = [
        'pending_hr_assignment',
        'team_assigned',
        'in_progress',
        'qc_pending',
        'qc_passed',
        'qc_failed',
        'client_review',
        'ticket_raised',
        'rework_in_progress',
        'final_qc',
        'completed',
        'cancelled',
    ];

    /**
     * How the work is actually carried out, chosen at creation time:
     * an in-house team, a sub-contractor, or the client executing it
     * themselves (with optional chargeable company support).
     */
    public const EXECUTION_WAYS = [
        'way_1' => 'Way 1 — In-house Executive Team',
        'way_2' => 'Way 2 — Sub-Contractor',
        'way_3' => 'Way 3 — Client Self-Execution',
    ];

    protected $fillable = [
        'work_order_no', 'quotation_id', 'site_id', 'enquiry_id', 'client_id', 'parent_work_order_id',
        'type', 'title', 'scope', 'execution_way', 'priority', 'start_date', 'deadline',
        'budget_amount', 'estimated_material_budget', 'estimated_labour_budget',
        'estimated_equipment_budget', 'estimated_transport_budget', 'estimated_misc_budget', 'status', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'deadline' => 'date',
            'budget_amount' => 'decimal:2',
            'estimated_material_budget' => 'decimal:2',
            'estimated_labour_budget' => 'decimal:2',
            'estimated_equipment_budget' => 'decimal:2',
            'estimated_transport_budget' => 'decimal:2',
            'estimated_misc_budget' => 'decimal:2',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['title', 'status', 'priority', 'deadline'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('documents');
        $this->addMediaCollection('images');
        $this->addMediaCollection('videos');
        $this->addMediaCollection('other');
        // Old ledger records (Excel/CSV/PDF exports from Google Sheets etc.)
        // kept for reference alongside the entries typed into the ERP.
        $this->addMediaCollection(self::SITE_LEDGER_FILES);
        $this->addMediaCollection(self::COMPANY_LEDGER_FILES);
    }

    /**
     * Move the work order to a new workflow status and record the transition,
     * so every department can see how and when the work order progressed.
     */
    public function transitionTo(string $status, ?string $remarks = null): void
    {
        $from = $this->status;

        $this->update(['status' => $status]);

        $this->statusLogs()->create([
            'from_status' => $from,
            'to_status' => $status,
            'changed_by' => Auth::id(),
            'remarks' => $remarks,
            'changed_at' => now(),
        ]);

        event(new WorkOrderStatusChanged($this, $from));
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(Enquiry::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class, 'parent_work_order_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(WorkOrder::class, 'parent_work_order_id');
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(WorkOrderStatusLog::class)->orderByDesc('changed_at');
    }

    public function executiveTeams(): HasMany
    {
        return $this->hasMany(WorkOrderExecutiveTeam::class);
    }

    // Every Asset currently assigned to this site - the "current equipment"
    // list. Historical equipment (transferred out, returned, etc.) lives in
    // AssetMovement rows referencing this work order, not here.
    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class, 'current_work_order_id');
    }

    public function subContractors(): HasMany
    {
        return $this->hasMany(WorkOrderSubContractor::class);
    }

    // Mirrors WorkOrderPolicy::view()'s assigned_work.view branch: an
    // Executive Team member/leader, or a Sub-Contractor, currently assigned
    // to this work order. Used to scope ticket Create/Manage to the work
    // orders a user is actually assigned to, independently of whether they
    // can otherwise view/edit the work order.
    public function isAssignedToUser(User $user): bool
    {
        return $this->executiveTeams()
            ->whereNull('unassigned_at')
            ->whereHas('executiveTeam.members', fn ($q) => $q->where('employee_id', $user->employee?->id))
            ->exists()
            || $this->executiveTeams()->whereNull('unassigned_at')
                ->whereHas('executiveTeam', fn ($q) => $q->where('team_leader_id', $user->id))
                ->exists()
            || $this->subContractors()->whereNull('unassigned_at')->where('user_id', $user->id)->exists();
    }

    // tickets.assigned_create lets a user raise a ticket at all; this
    // additionally scopes it to work orders they're assigned to - Admin
    // bypasses, same as every other assignment-scoped check in the app.
    public function canHaveTicketRaisedBy(User $user): bool
    {
        return $user->can('tickets.assigned_create') && ($user->hasRole('Admin') || $this->isAssignedToUser($user));
    }

    public function dailyChecklists(): HasMany
    {
        // Ordered by entry date (not insertion order), so a backdated entry
        // added later still lands in the right chronological place.
        return $this->hasMany(DailyChecklist::class)->orderBy('date')->orderBy('id');
    }

    public function dailyProgressReports(): HasMany
    {
        return $this->hasMany(DailyProgressReport::class)->orderBy('date')->orderBy('id');
    }

    public function materialEntries(): HasMany
    {
        // Ordered by entry date (not insertion order), so a backdated entry
        // added later still lands in the right chronological place.
        return $this->hasMany(MaterialEntry::class)->orderBy('entry_date')->orderBy('id');
    }

    public function materialUsageEntries(): HasMany
    {
        return $this->hasMany(MaterialUsageEntry::class)->orderBy('date')->orderBy('id');
    }

    public function labourEntries(): HasMany
    {
        return $this->hasMany(LabourEntry::class)->orderBy('entry_date')->orderBy('id');
    }

    public function timeSchedules(): HasMany
    {
        return $this->hasMany(WorkOrderTimeSchedule::class);
    }

    public function budgetItems(): HasMany
    {
        return $this->hasMany(WorkOrderBudgetItem::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class)->orderBy('date')->orderBy('id');
    }

    public function measurementBooks(): HasMany
    {
        return $this->hasMany(MeasurementBook::class)->orderBy('date')->orderBy('id');
    }

    public function ledgers(): HasMany
    {
        return $this->hasMany(Ledger::class)->orderBy('entry_date')->orderBy('id');
    }

    public function companyLedgers(): HasMany
    {
        return $this->hasMany(CompanyLedger::class)->orderBy('entry_date')->orderBy('id');
    }

    public function summaries(): HasMany
    {
        return $this->hasMany(WorkOrderSummary::class)->orderBy('entry_date')->orderBy('id');
    }

    public function qcInspections(): HasMany
    {
        return $this->hasMany(QcInspection::class)->orderBy('inspection_date')->orderBy('id');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /**
     * The Discussion tab's conversation (one per work order, created the
     * first time someone opens the tab).
     */
    public function discussion(): MorphOne
    {
        return $this->morphOne(Conversation::class, 'subject')->where('type', 'discussion');
    }

    public function approvalRequests(): HasMany
    {
        return $this->hasMany(ApprovalRequest::class)->latest();
    }

    public function clientReviews(): HasMany
    {
        return $this->hasMany(ClientReview::class);
    }

    public function completionCertificates(): HasMany
    {
        return $this->hasMany(CompletionCertificate::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * Whether a given PDF section (see WorkOrderPdfSections) has any files
     * attached, used to decide whether that section's "ZIP Download"
     * button is worth showing. Relies on the relations already being
     * eager-loaded (see LoadsWorkOrderPdfRelations) so this never queries.
     */
    public function hasAttachmentsForSection(string $section): bool
    {
        return match ($section) {
            'progress' => $this->media->isNotEmpty()
                || $this->dailyProgressReports->contains(fn (DailyProgressReport $report) => $report->getMedia('attachments')->isNotEmpty()),
            'checklist' => $this->dailyChecklists->contains(
                fn (DailyChecklist $checklist) => $checklist->checklistItems->contains(fn (DailyChecklistItem $item) => $item->getMedia('proof')->isNotEmpty())
            ),
            'ledger' => $this->ledgers->contains(fn (Ledger $entry) => $entry->getMedia('bill')->isNotEmpty()),
            'company-ledger' => $this->companyLedgers->contains(fn (CompanyLedger $entry) => $entry->getMedia('bill')->isNotEmpty()),
            'approvals' => $this->approvalRequests->contains(fn (ApprovalRequest $approval) => $approval->getMedia('attachment')->isNotEmpty()
                || $approval->comments->contains(fn ($comment) => $comment->getMedia('attachments')->isNotEmpty())),
            'tickets' => $this->tickets->contains(fn (Ticket $ticket) => $ticket->getMedia('attachments')->isNotEmpty()
                || $ticket->comments->contains(fn ($comment) => $comment->getMedia('attachments')->isNotEmpty())),
            'discussion' => (bool) $this->discussion?->messages->contains(fn ($message) => $message->getMedia('attachments')->isNotEmpty()),
            default => false,
        };
    }

    /**
     * Keeps this work order's status in step with its tickets: any open or
     * in-progress ticket keeps it in a ticket-driven state (ticket_raised,
     * or rework_in_progress once someone starts working the ticket), and
     * once none remain it returns to in_progress - but only if a ticket is
     * what put it into that state in the first place, so this never
     * overrides an unrelated status like qc_pending or client_review.
     */
    public function syncStatusFromTickets(): void
    {
        $activeStatuses = $this->tickets()->whereIn('status', ['open', 'in_progress'])->pluck('status');

        if ($activeStatuses->isEmpty()) {
            if (in_array($this->status, ['ticket_raised', 'rework_in_progress'], true)) {
                $this->transitionTo('in_progress', 'All tickets resolved — resuming normal work.');
            }

            return;
        }

        $desired = $activeStatuses->contains('in_progress') ? 'rework_in_progress' : 'ticket_raised';

        if ($this->status !== $desired) {
            $remarks = $desired === 'rework_in_progress'
                ? 'A ticket is being worked on — rework in progress.'
                : 'A ticket is open on this work order.';
            $this->transitionTo($desired, $remarks);
        }
    }
}
