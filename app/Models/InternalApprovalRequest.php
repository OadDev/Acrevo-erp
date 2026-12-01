<?php

namespace App\Models;

use App\Models\Concerns\HasSequenceNumber;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * An internal, non-work-order approval sent by one employee to a specific
 * colleague - e.g. "sign off on this expense claim" - as opposed to
 * App\Models\ApprovalRequest, which is always scoped to a work order and
 * exchanged with a client. Pending/Resubmitted both mean "awaiting the
 * assigned colleague's decision"; Modification Requested means it's back
 * with the requester to edit and resubmit.
 */
class InternalApprovalRequest extends Model
{
    use HasFactory, HasSequenceNumber, HasUuids, LogsActivity, SoftDeletes;

    protected $sequencePrefix = 'IAR';

    protected $sequenceColumn = 'request_no';

    public const STATUSES = ['pending', 'approved', 'rejected', 'modification_requested', 'resubmitted'];

    public const AWAITING_REVIEW_STATUSES = ['pending', 'resubmitted'];

    protected $fillable = [
        'request_no', 'title', 'description', 'requested_by', 'assigned_to',
        'status', 'response_note', 'responded_by', 'responded_at',
    ];

    protected function casts(): array
    {
        return ['responded_at' => 'datetime'];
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
