<?php

namespace App\Models;

use App\Models\Concerns\HasSequenceNumber;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * An internal, non-work-order approval sent by one employee to a specific
 * colleague - e.g. "sign off on this expense claim" - as opposed to
 * App\Models\ApprovalRequest, which is always scoped to a work order and
 * exchanged with a client. Pending/Resubmitted both mean "awaiting the
 * assigned colleague's decision"; Modification Requested means it's back
 * with the requester to edit and resubmit.
 */
class InternalApprovalRequest extends Model implements HasMedia
{
    use HasFactory, HasSequenceNumber, HasUuids, InteractsWithMedia, LogsActivity, SoftDeletes;

    /**
     * Supporting documents. Every file keeps the submission round it was
     * uploaded with (custom property 'round') and who uploaded it, and
     * resubmitting only ever adds files - so the full set from every round
     * stays on the request's history. Removing a request is a soft delete,
     * which Spatie leaves the files alone for.
     */
    public const ATTACHMENT_RULES = ['file', 'max:20480', 'mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,csv,txt,ppt,pptx,zip,dwg'];

    public const MAX_ATTACHMENTS_PER_UPLOAD = 10;

    protected $sequencePrefix = 'IAR';

    protected $sequenceColumn = 'request_no';

    public const STATUSES = ['pending', 'approved', 'rejected', 'modification_requested', 'resubmitted'];

    public const AWAITING_REVIEW_STATUSES = ['pending', 'resubmitted'];

    protected $fillable = [
        'request_no', 'title', 'description', 'requested_by', 'assigned_to',
        'status', 'submission_round', 'response_note', 'responded_by', 'responded_at',
    ];

    protected function casts(): array
    {
        return ['responded_at' => 'datetime', 'submission_round' => 'integer'];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('attachments');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(InternalApprovalRequestHistory::class)->orderBy('created_at')->orderBy('id');
    }

    /**
     * @param  array<int, \Illuminate\Http\UploadedFile>  $files
     */
    public function addAttachments(array $files, User $uploader): int
    {
        foreach ($files as $file) {
            $this->addMedia($file)
                ->withCustomProperties(['round' => $this->submission_round ?: 1, 'uploaded_by' => $uploader->id, 'uploaded_by_name' => $uploader->name])
                ->toMediaCollection('attachments');
        }

        return count($files);
    }

    /**
     * Attachments grouped by the submission round they came in with,
     * oldest round first.
     *
     * @return Collection<int, Collection>
     */
    public function attachmentsByRound(): Collection
    {
        return $this->getMedia('attachments')
            ->groupBy(fn ($media) => (int) $media->getCustomProperty('round', 1))
            ->sortKeys();
    }

    public function recordHistory(string $action, ?User $user, array $attributes = []): InternalApprovalRequestHistory
    {
        return $this->histories()->create($attributes + [
            'round' => $this->submission_round ?: 1,
            'action' => $action,
            'status' => $this->status,
            'user_id' => $user?->id,
        ]);
    }

    /**
     * Who may open this request (detail page, attachments, PDF): the
     * requester, the colleague it was sent to, anyone with company-wide
     * View or Remove, and Admin.
     */
    public function isAccessibleBy(User $user): bool
    {
        return (int) $this->requested_by === $user->id
            || (int) $this->assigned_to === $user->id
            || $user->can('internal_approval_requests.view')
            || $user->can('internal_approval_requests.remove')
            || $user->hasRole('Admin');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function respondedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by');
    }

    public function isAwaitingReview(): bool
    {
        return in_array($this->status, self::AWAITING_REVIEW_STATUSES, true);
    }
}
