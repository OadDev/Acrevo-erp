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
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * A request to spend company money - for a specific Work Order, a Site in
 * general (not tied to one Work Order), or neither (a general company
 * expense) - routed to whichever Admin/Management user gets to it first,
 * rather than one specific assigned reviewer (contrast with
 * App\Models\InternalApprovalRequest, which is always sent to one named
 * colleague).
 */
class PaymentApprovalRequest extends Model implements HasMedia
{
    use HasFactory, HasSequenceNumber, HasUuids, InteractsWithMedia, LogsActivity, SoftDeletes;

    protected $sequencePrefix = 'PAR';

    protected $sequenceColumn = 'request_no';

    public const STATUSES = ['pending', 'approved', 'rejected', 'clarification_requested', 'paid'];

    protected $fillable = [
        'request_no', 'site_id', 'work_order_id', 'amount', 'purpose', 'category', 'beneficiary', 'remarks',
        'requested_by', 'status', 'response_note', 'responded_by', 'responded_at', 'paid_by', 'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'responded_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('bills');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function respondedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by');
    }

    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function isAwaitingReview(): bool
    {
        return $this->status === 'pending';
    }
}
